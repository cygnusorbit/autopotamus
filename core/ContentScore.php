<?php
/**
 * Content Score: a 0 to 100 estimate from simple rules. No AI, no external call. Every check is listed with its result.
 * It is an estimate, not a ranking guarantee. Weights and limits can be changed with the filter autopotamus_content_score_rules.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ContentScore {

	public const META = '_autopotamus_score';

	/**
	 * Weights (points per check) and limits.
	 *
	 * @return array<string,mixed>
	 */
	public static function rules(): array {
		$rules    = array(
			'weights'       => array(
				'keyword_title'   => 15,
				'keyword_intro'   => 10,
				'keyword_heading' => 10,
				'length'          => 20,
				'headings'        => 15,
				'sentences'       => 10,
				'repeats'         => 10,
				'unique'          => 10,
			),
			'intro_words'   => 100,
			'min_headings'  => 3,
			'sentence_ok'   => 22,
			'sentence_max'  => 30,
			'length_slack'  => 0.2,
			'good_score'    => 70,
			'cache_seconds' => 3600,
		);
		$filtered = apply_filters( 'autopotamus_content_score_rules', $rules );
		return is_array( $filtered ) ? array_replace_recursive( $rules, $filtered ) : $rules;
	}

	/**
	 * Words of an HTML text (tags count as spaces).
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function words( string $html ): array {
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $html ), ENT_QUOTES, 'UTF-8' );
		return array_values( array_filter( (array) preg_split( '/\s+/u', trim( $text ) ), 'strlen' ) );
	}

	/**
	 * Rate one article. Pure function: same input, same result.
	 *
	 * @param array $a title, content (HTML), keyword, word_min, word_max, similar (count of similar posts, or null when unknown).
	 * @return array{score:int,good:bool,rated:bool,words:int,checks:array<int,array>}
	 */
	public static function rate( array $a ): array {
		$rules   = self::rules();
		$title   = (string) ( $a['title'] ?? '' );
		$html    = (string) ( $a['content'] ?? '' );
		$keyword = trim( (string) ( $a['keyword'] ?? '' ) );
		$min     = (int) ( $a['word_min'] ?? 0 );
		$max     = (int) ( $a['word_max'] ?? 0 );
		$similar = isset( $a['similar'] ) ? (int) $a['similar'] : null;
		$words   = self::words( $html );
		$count   = count( $words );
		$has_kw  = '' !== $keyword;
		$no_kw   = __( 'No keyword is saved with this draft.', 'autopotamus' );
		$checks  = array();

		$checks[] = self::check( 'keyword_title', __( 'Keyword in the title', 'autopotamus' ), $has_kw ? ( false !== mb_stripos( $title, $keyword ) ? 1.0 : 0.0 ) : null, $has_kw ? '' : $no_kw, $rules );

		$intro    = implode( ' ', array_slice( $words, 0, max( 1, (int) $rules['intro_words'] ) ) );
		$checks[] = self::check( 'keyword_intro', __( 'Keyword in the opening', 'autopotamus' ), $has_kw ? ( false !== mb_stripos( $intro, $keyword ) ? 1.0 : 0.0 ) : null, $has_kw ? '' : $no_kw, $rules );

		preg_match_all( '/<h([2-4])[^>]*>(.*?)<\/h\1>/is', $html, $heads );
		$in_heading = false;
		$sub        = 0;
		foreach ( $heads[2] as $i => $inner ) {
			if ( $has_kw && false !== mb_stripos( (string) preg_replace( '/<[^>]*>/', ' ', $inner ), $keyword ) ) {
				$in_heading = true;
			}
			if ( in_array( (int) $heads[1][ $i ], array( 2, 3 ), true ) ) {
				++$sub;
			}
		}
		$checks[] = self::check( 'keyword_heading', __( 'Keyword in a heading', 'autopotamus' ), $has_kw ? ( $in_heading ? 1.0 : 0.0 ) : null, $has_kw ? '' : $no_kw, $rules );

		$length_ratio = null;
		$length_note  = __( 'Set the minimum and maximum words in the Setup Wizard (Content rules) to check the length.', 'autopotamus' );
		if ( $min > 0 && $max >= $min ) {
			if ( $count >= $min && $count <= $max ) {
				$length_ratio = 1.0;
			} else {
				$gap          = $count < $min ? ( $min - $count ) / $min : ( $count - $max ) / $max;
				$length_ratio = $gap <= (float) $rules['length_slack'] ? 0.5 : 0.0;
			}
			/* translators: 1: words in the draft, 2: minimum words, 3: maximum words. */
			$length_note = sprintf( __( '%1$d words; your range is %2$d to %3$d.', 'autopotamus' ), $count, $min, $max );
		}
		$checks[] = self::check( 'length', __( 'Length within your range', 'autopotamus' ), $length_ratio, $length_note, $rules );

		$need     = max( 1, (int) $rules['min_headings'] );
		/* translators: 1: sub-headings found, 2: sub-headings wanted. */
		$checks[] = self::check( 'headings', __( 'Sub-headings', 'autopotamus' ), min( 1.0, $sub / $need ), sprintf( __( '%1$d found; aim for at least %2$d.', 'autopotamus' ), $sub, $need ), $rules );

		$parts     = preg_split( '/(?<=[.!?])\s+/u', implode( ' ', $words ), -1, PREG_SPLIT_NO_EMPTY );
		$sentences = is_array( $parts ) ? count( $parts ) : 0;
		$s_ratio   = null;
		$s_note    = __( 'Not enough sentence ends to measure.', 'autopotamus' );
		if ( $sentences >= 2 ) {
			$avg     = $count / $sentences;
			$s_ratio = $avg <= (float) $rules['sentence_ok'] ? 1.0 : ( $avg <= (float) $rules['sentence_max'] ? 0.5 : 0.0 );
			/* translators: %s: average words per sentence. */
			$s_note = sprintf( __( 'Average %s words per sentence.', 'autopotamus' ), (string) round( $avg, 1 ) );
		}
		$checks[] = self::check( 'sentences', __( 'Readable sentence length', 'autopotamus' ), $s_ratio, $s_note, $rules );

		preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $html, $paras );
		$seen    = array();
		$repeats = 0;
		foreach ( $paras[1] as $inner ) {
			$plain = mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/<[^>]*>/', ' ', $inner ) ) ) );
			if ( count( (array) preg_split( '/\s+/u', $plain ) ) < 8 ) {
				continue;
			}
			if ( isset( $seen[ $plain ] ) ) {
				++$repeats;
			}
			$seen[ $plain ] = true;
		}
		$r_ratio = count( $paras[1] ) >= 2 ? ( 0 === $repeats ? 1.0 : 0.0 ) : null;
		/* translators: %d: number of repeated paragraphs. */
		$checks[] = self::check( 'repeats', __( 'No repeated paragraphs', 'autopotamus' ), $r_ratio, $repeats > 0 ? sprintf( __( '%d repeated paragraphs.', 'autopotamus' ), $repeats ) : '', $rules );

		$checks[] = self::check( 'unique', __( 'No similar post on this keyword', 'autopotamus' ), null === $similar ? null : ( 0 === $similar ? 1.0 : 0.0 ), $similar ? __( 'Another post already targets this keyword.', 'autopotamus' ) : '', $rules );

		$total  = 0;
		$earned = 0;
		foreach ( $checks as $c ) {
			if ( $c['applies'] ) {
				$total  += $c['max'];
				$earned += $c['points'];
			}
		}
		$score = $total > 0 ? (int) round( 100 * $earned / $total ) : 0;
		return array(
			'score'  => $score,
			'good'   => $total > 0 && $score >= (int) $rules['good_score'],
			'rated'  => $total > 0,
			'words'  => $count,
			'checks' => $checks,
		);
	}

	/**
	 * One check line. A null ratio means the check does not apply and is left out of the score.
	 *
	 * @param string     $id    Check id (key of the weights).
	 * @param string     $label Label.
	 * @param float|null $ratio 0 to 1, or null.
	 * @param string     $note  Short reason.
	 * @param array      $rules Rules.
	 */
	private static function check( string $id, string $label, ?float $ratio, string $note, array $rules ): array {
		$max = (int) ( $rules['weights'][ $id ] ?? 0 );
		return array(
			'id'      => $id,
			'label'   => $label,
			'max'     => $max,
			'points'  => null === $ratio ? 0 : (int) round( $max * $ratio ),
			'applies' => null !== $ratio && $max > 0,
			'note'    => $note,
		);
	}

	/**
	 * Score of a saved post. The result is kept in post meta and reused while the text, the word range and the rules are unchanged (and for a limited time, because the similar-post check depends on other posts).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function for_post( \WP_Post $post ): array {
		$min    = (int) SiteProfile::get( 'word_min' );
		$max    = (int) SiteProfile::get( 'word_max' );
		$rules  = self::rules();
		$key    = sha1( Versions::post_hash( $post ) . '|' . $min . '|' . $max . '|' . wp_json_encode( $rules ) );
		$cached = json_decode( (string) get_post_meta( $post->ID, self::META, true ), true );
		if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key && isset( $cached['at'], $cached['result']['score'] ) && time() - (int) $cached['at'] < max( 0, (int) $rules['cache_seconds'] ) ) {
			return $cached['result'];
		}
		$keyword = (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true );
		$kw_id   = (int) get_post_meta( $post->ID, Writer::META_KW_ID, true );
		$similar = '' === $keyword ? null : count( Writer::similar_titles( array( 'id' => $kw_id, 'keyword' => $keyword ), (int) $post->ID ) );
		$result  = self::rate(
			array(
				'title'    => $post->post_title,
				'content'  => $post->post_content,
				'keyword'  => $keyword,
				'word_min' => $min,
				'word_max' => $max,
				'similar'  => $similar,
			)
		);
		update_post_meta( $post->ID, self::META, wp_slash( wp_json_encode( array( 'key' => $key, 'at' => time(), 'result' => $result ) ) ) );
		return $result;
	}
}
