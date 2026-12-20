<?php
/**
 * Topic Map: groups keywords into clusters by shared words and finds which keywords already have a post. Rule-based, no AI, no outside call.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class TopicMap {

	public const MAX = 200;

	/**
	 * Words that carry no topic.
	 *
	 * @return string[]
	 */
	private static function stop_words(): array {
		return array( 'a', 'an', 'the', 'of', 'for', 'to', 'in', 'on', 'at', 'and', 'or', 'with', 'by', 'is', 'are', 'how', 'what', 'why', 'which', 'do', 'does', 'can', 'my', 'your', 'vs', 'from', 'as', 'it' );
	}

	/**
	 * Topic words of a keyword: lower case, no stop words, a trailing "s" removed from longer words.
	 *
	 * @param string $keyword Keyword.
	 * @return string[]
	 */
	public static function tokens( string $keyword ): array {
		preg_match_all( '/[\p{L}\p{N}]+/u', mb_strtolower( $keyword ), $found );
		$out = array();
		foreach ( $found[0] as $word ) {
			if ( mb_strlen( $word ) < 2 || in_array( $word, self::stop_words(), true ) ) {
				continue;
			}
			if ( mb_strlen( $word ) > 3 && 's' === mb_substr( $word, -1 ) && 'ss' !== mb_substr( $word, -2 ) ) {
				$word = mb_substr( $word, 0, -1 );
			}
			$out[ $word ] = $word;
		}
		return array_values( $out );
	}

	/**
	 * Cluster keywords. A keyword whose words all appear in other keywords is the pillar of those keywords; what is left is grouped by a shared word.
	 *
	 * @param array<int,array<string,string>> $rows Keyword rows (id, keyword, intent).
	 * @return array{clusters:array<int,array{label:string,pillar:?array,items:array}>,standalone:array}
	 */
	public static function clusters( array $rows ): array {
		$left       = array();
		$standalone = array();
		foreach ( $rows as $row ) {
			$t = self::tokens( (string) $row['keyword'] );
			if ( $t ) {
				$left[ (int) $row['id'] ] = array(
					'row' => $row,
					't'   => $t,
				);
			} else {
				$standalone[] = $row;
			}
		}
		$order = array_keys( $left );
		usort( $order, static function ( int $a, int $b ) use ( $left ): int {
			return array( count( $left[ $a ]['t'] ), $left[ $a ]['row']['keyword'] ) <=> array( count( $left[ $b ]['t'] ), $left[ $b ]['row']['keyword'] );
		} );
		$clusters = array();
		foreach ( $order as $id ) {
			if ( ! isset( $left[ $id ] ) ) {
				continue;
			}
			$members = array();
			foreach ( $left as $other => $o ) {
				if ( $other !== $id && ! array_diff( $left[ $id ]['t'], $o['t'] ) ) {
					$members[] = $other;
				}
			}
			if ( ! $members ) {
				continue;
			}
			$items = array();
			foreach ( $members as $m ) {
				$items[] = $left[ $m ]['row'];
				unset( $left[ $m ] );
			}
			$clusters[] = array(
				'label'  => (string) $left[ $id ]['row']['keyword'],
				'pillar' => $left[ $id ]['row'],
				'items'  => $items,
			);
			unset( $left[ $id ] );
		}
		$by_word = array();
		foreach ( $left as $id => $item ) {
			foreach ( $item['t'] as $word ) {
				$by_word[ $word ][] = $id;
			}
		}
		uksort( $by_word, static function ( string $a, string $b ) use ( $by_word ): int {
			return array( count( $by_word[ $b ] ), $a ) <=> array( count( $by_word[ $a ] ), $b );
		} );
		foreach ( $by_word as $word => $ids ) {
			$ids = array_values( array_filter( $ids, static function ( int $id ) use ( $left ): bool {
				return isset( $left[ $id ] );
			} ) );
			if ( count( $ids ) < 2 ) {
				continue;
			}
			$items = array();
			foreach ( $ids as $id ) {
				$items[] = $left[ $id ]['row'];
				unset( $left[ $id ] );
			}
			$clusters[] = array(
				'label'  => (string) $word,
				'pillar' => null,
				'items'  => $items,
			);
		}
		foreach ( $left as $item ) {
			$standalone[] = $item['row'];
		}
		return array(
			'clusters'   => $clusters,
			'standalone' => $standalone,
		);
	}

	/**
	 * The site's posts, light: id, title, status and the keyword id AI Writer made it for.
	 *
	 * @return array<int,array{id:int,title:string,status:string,kwid:int}>
	 */
	public static function posts(): array {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 1000,
				'no_found_rows'  => true,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		) as $post ) {
			$out[] = array(
				'id'     => (int) $post->ID,
				'title'  => (string) $post->post_title,
				'status' => (string) $post->post_status,
				'kwid'   => (int) get_post_meta( $post->ID, Writer::META_KW_ID, true ),
			);
		}
		return $out;
	}

	/**
	 * The first post that covers a keyword: made for it in AI Writer, or with the keyword inside its title.
	 *
	 * @param array $kw    Keyword row (id, keyword).
	 * @param array $posts From posts().
	 * @return array{id:int,title:string,status:string,kwid:int}|null
	 */
	public static function cover( array $kw, array $posts ): ?array {
		foreach ( $posts as $post ) {
			if ( $post['kwid'] > 0 && $post['kwid'] === (int) $kw['id'] ) {
				return $post;
			}
		}
		foreach ( $posts as $post ) {
			if ( '' !== $kw['keyword'] && false !== mb_stripos( $post['title'], (string) $kw['keyword'] ) ) {
				return $post;
			}
		}
		return null;
	}
}
