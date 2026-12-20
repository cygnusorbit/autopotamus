<?php
/**
 * Content Health: scores published posts with the Content Score and flags Low score, Stale and Thin. Read-only: it never changes a post.
 * No AI and no external call. "Stale" means age only; real decay needs Search Console data (not built).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ContentHealth {

	public const META = '_autopotamus_health';

	private const DAY = 86400;

	/**
	 * Flags for one post. Pure function.
	 *
	 * @param bool  $rated    The score could be calculated.
	 * @param int   $score    0 to 100.
	 * @param int   $words    Word count.
	 * @param int   $modified Last modified, Unix time.
	 * @param int   $now      Unix time.
	 * @param array $limits   low_score, stale_months, word_min.
	 * @return string[] Any of low, stale, thin.
	 */
	public static function flags( bool $rated, int $score, int $words, int $modified, int $now, array $limits ): array {
		$flags = array();
		$low   = (int) ( $limits['low_score'] ?? 0 );
		if ( $rated && $low > 0 && $score < $low ) {
			$flags[] = 'low';
		}
		$months = (int) ( $limits['stale_months'] ?? 0 );
		if ( $months > 0 && $modified > 0 && $modified < $now - $months * 30 * self::DAY ) {
			$flags[] = 'stale';
		}
		$min = (int) ( $limits['word_min'] ?? 0 );
		if ( $min > 0 && $words < $min ) {
			$flags[] = 'thin';
		}
		return $flags;
	}

	/**
	 * Most flags first, then the lowest score first (an unrated post counts as 0 flags and sorts last), then the oldest update.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows from rows().
	 * @return array<int,array<string,mixed>>
	 */
	public static function sort_rows( array $rows ): array {
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$by_flags = count( $b['flags'] ) <=> count( $a['flags'] );
				if ( 0 !== $by_flags ) {
					return $by_flags;
				}
				$sa = null === $a['score'] ? 101 : (int) $a['score'];
				$sb = null === $b['score'] ? 101 : (int) $b['score'];
				if ( $sa !== $sb ) {
					return $sa <=> $sb;
				}
				return (int) $a['modified'] <=> (int) $b['modified'];
			}
		);
		return $rows;
	}

	/**
	 * Counts for the tiles and the Dashboard.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array{total:int,flagged:int,low:int,stale:int,thin:int}
	 */
	public static function summary( array $rows ): array {
		$out = array(
			'total'   => count( $rows ),
			'flagged' => 0,
			'low'     => 0,
			'stale'   => 0,
			'thin'    => 0,
		);
		foreach ( $rows as $row ) {
			if ( $row['flags'] ) {
				++$out['flagged'];
			}
			foreach ( array( 'low', 'stale', 'thin' ) as $flag ) {
				if ( in_array( $flag, $row['flags'], true ) ) {
					++$out[ $flag ];
				}
			}
		}
		return $out;
	}

	/**
	 * Limits from the settings and the Site Profile.
	 *
	 * @return array{low_score:int,stale_months:int,word_min:int}
	 */
	public static function limits(): array {
		return array(
			'low_score'    => (int) Settings::get( 'health_low_score' ),
			'stale_months' => (int) Settings::get( 'health_stale_months' ),
			'word_min'     => (int) SiteProfile::get( 'word_min' ),
		);
	}

	/**
	 * The keyword a post targets: the one saved by the AI Writer, else the focus keyword of an SEO plugin.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function keyword_for( \WP_Post $post ): string {
		$keyword = trim( (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true ) );
		if ( '' !== $keyword ) {
			return $keyword;
		}
		foreach ( SeoAdapters::adapters() as $adapter ) {
			$key = (string) ( $adapter['keys']['focus'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$keyword = trim( (string) get_post_meta( $post->ID, $key, true ) );
			if ( '' !== $keyword ) {
				return $keyword;
			}
		}
		return '';
	}

	/**
	 * Score one post. The result is cached in post meta and reused while the text, keyword, word range and rules are unchanged.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $keyword Target keyword, may be empty.
	 * @return array{score:int|null,rated:bool,words:int,fixes:string[]}
	 */
	public static function rate_post( \WP_Post $post, string $keyword ): array {
		$min    = (int) SiteProfile::get( 'word_min' );
		$max    = (int) SiteProfile::get( 'word_max' );
		$rules  = ContentScore::rules();
		$key    = sha1( Versions::post_hash( $post ) . '|' . $keyword . '|' . $min . '|' . $max . '|' . wp_json_encode( $rules ) );
		$cached = json_decode( (string) get_post_meta( $post->ID, self::META, true ), true );
		if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key && isset( $cached['result']['words'] ) ) {
			return $cached['result'];
		}
		$rating = ContentScore::rate(
			array(
				'title'    => $post->post_title,
				'content'  => $post->post_content,
				'keyword'  => $keyword,
				'word_min' => $min,
				'word_max' => $max,
				'similar'  => null,
			)
		);
		$fixes  = array();
		foreach ( $rating['checks'] as $check ) {
			if ( $check['applies'] && $check['points'] < $check['max'] && count( $fixes ) < 3 ) {
				$fixes[] = (string) $check['label'];
			}
		}
		$result = array(
			'score' => $rating['rated'] ? (int) $rating['score'] : null,
			'rated' => (bool) $rating['rated'],
			'words' => (int) $rating['words'],
			'fixes' => $fixes,
		);
		update_post_meta( $post->ID, self::META, wp_slash( wp_json_encode( array( 'key' => $key, 'result' => $result ) ) ) );
		return $result;
	}

	/**
	 * Rows for the screen: published posts, scored and flagged, most urgent first.
	 *
	 * @param int|null $now Unix time.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( ?int $now = null ): array {
		$now    = null === $now ? time() : $now;
		$cap    = max( 1, (int) apply_filters( 'autopotamus_health_cap', 200 ) );
		$limits = self::limits();
		$posts  = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $cap,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$rows   = array();
		foreach ( $posts as $post ) {
			$keyword  = self::keyword_for( $post );
			$result   = self::rate_post( $post, $keyword );
			$modified = (int) strtotime( $post->post_modified_gmt . ' UTC' );
			$rows[]   = array(
				'id'       => (int) $post->ID,
				'title'    => (string) $post->post_title,
				'keyword'  => $keyword,
				'score'    => $result['rated'] ? (int) $result['score'] : null,
				'rated'    => (bool) $result['rated'],
				'words'    => (int) $result['words'],
				'modified' => $modified,
				'flags'    => self::flags( (bool) $result['rated'], (int) $result['score'], (int) $result['words'], $modified, $now, $limits ),
				'fixes'    => (array) $result['fixes'],
				'proposal' => Refresh::status( Refresh::proposal( (int) $post->ID ), Versions::post_hash( $post ) ),
				'lost'     => Refresh::lost_markup( (string) $post->post_content ),
			);
		}
		return self::sort_rows( $rows );
	}
}
