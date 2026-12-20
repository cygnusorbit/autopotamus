<?php
/**
 * On-Page Audit: checks one post against one keyword. Pure text checks: no AI, no outside call, nothing is changed.
 * run() takes plain values so it can be tested without WordPress.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class OnPageAudit {

	public const PASS = 'pass';
	public const WARN = 'warn';
	public const FAIL = 'fail';

	/**
	 * Run the checks.
	 *
	 * @param array $in title, slug, html (post content), meta (meta description), keyword (may be empty), min_words, host (site host, for internal links).
	 * @return array{score:int,has_keyword:bool,words:int,checks:array<int,array{id:string,label:string,status:string,detail:string}>}
	 */
	public static function run( array $in ): array {
		$title   = trim( (string) ( $in['title'] ?? '' ) );
		$slug    = trim( (string) ( $in['slug'] ?? '' ) );
		$html    = (string) ( $in['html'] ?? '' );
		$meta    = trim( (string) ( $in['meta'] ?? '' ) );
		$keyword = mb_strtolower( trim( (string) ( $in['keyword'] ?? '' ) ) );
		$min     = max( 1, (int) ( $in['min_words'] ?? 300 ) );
		$host    = mb_strtolower( (string) ( $in['host'] ?? '' ) );
		$text    = self::plain( $html );
		$words   = self::words( $text );
		$count   = count( $words );
		$checks  = array();
		$add     = static function ( string $id, string $label, string $status, string $detail ) use ( &$checks ): void {
			$checks[] = array(
				'id'     => $id,
				'label'  => $label,
				'status' => $status,
				'detail' => $detail,
			);
		};

		$len = mb_strlen( $title );
		if ( 0 === $len ) {
			$add( 'title_len', __( 'Title length', 'autopotamus' ), self::FAIL, __( 'The post has no title.', 'autopotamus' ) );
		} else {
			/* translators: %d: characters. */
			$add( 'title_len', __( 'Title length', 'autopotamus' ), ( $len >= 30 && $len <= 60 ) ? self::PASS : self::WARN, sprintf( __( '%d characters. 30 to 60 fits a search result.', 'autopotamus' ), $len ) );
		}

		if ( '' === $meta ) {
			$add( 'meta', __( 'Meta description', 'autopotamus' ), self::FAIL, __( 'None found. Add one in your SEO plugin.', 'autopotamus' ) );
		} else {
			$mlen = mb_strlen( $meta );
			/* translators: %d: characters. */
			$add( 'meta', __( 'Meta description', 'autopotamus' ), ( $mlen >= 120 && $mlen <= 160 ) ? self::PASS : self::WARN, sprintf( __( '%d characters. 120 to 160 fits a search result.', 'autopotamus' ), $mlen ) );
		}

		/* translators: 1: words in the post, 2: smallest wanted. */
		$add( 'words', __( 'Length', 'autopotamus' ), $count >= $min ? self::PASS : ( $count >= $min / 2 ? self::WARN : self::FAIL ), sprintf( __( '%1$d words. At least %2$d is wanted.', 'autopotamus' ), $count, $min ) );

		preg_match_all( '~<h[2-3]\b[^>]*>(.*?)</h[2-3]>~is', $html, $hm );
		$heads = array_map( array( self::class, 'plain' ), $hm[1] );
		/* translators: %d: number of subheadings. */
		$add( 'headings', __( 'Subheadings', 'autopotamus' ), $heads ? self::PASS : self::WARN, $heads ? sprintf( _n( '%d subheading.', '%d subheadings.', count( $heads ), 'autopotamus' ), count( $heads ) ) : __( 'No H2 or H3 subheadings. They help readers and search engines.', 'autopotamus' ) );

		preg_match_all( '~<img\b[^>]*>~i', $html, $im );
		$no_alt = 0;
		foreach ( $im[0] as $tag ) {
			if ( ! preg_match( '~\balt\s*=\s*(["\'])(.*?)\1~is', $tag, $am ) || '' === trim( $am[2] ) ) {
				++$no_alt;
			}
		}
		if ( ! $im[0] ) {
			$add( 'images', __( 'Images', 'autopotamus' ), self::WARN, __( 'No images in the post.', 'autopotamus' ) );
		} else {
			/* translators: 1: images, 2: images without alt text. */
			$add( 'images', __( 'Images', 'autopotamus' ), 0 === $no_alt ? self::PASS : self::WARN, sprintf( __( '%1$d images, %2$d without alt text.', 'autopotamus' ), count( $im[0] ), $no_alt ) );
		}

		preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', $html, $lm );
		$internal = 0;
		foreach ( $lm[1] as $href ) {
			$href = trim( $href );
			if ( '' === $href || '#' === $href[0] ) {
				continue;
			}
			$h = mb_strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
			if ( '/' === $href[0] || ( '' !== $host && $h === $host ) ) {
				++$internal;
			}
		}
		/* translators: %d: number of links. */
		$add( 'links', __( 'Internal links', 'autopotamus' ), $internal > 0 ? self::PASS : self::WARN, $internal > 0 ? sprintf( _n( '%d link to another page of this site.', '%d links to other pages of this site.', $internal, 'autopotamus' ), $internal ) : __( 'No links to other pages of this site.', 'autopotamus' ) );

		if ( '' === $slug ) {
			$add( 'slug_set', __( 'Address (slug)', 'autopotamus' ), self::WARN, __( 'No address yet. WordPress sets it when the post is saved or published.', 'autopotamus' ) );
		}

		if ( '' !== $keyword ) {
			$in_title = false !== mb_stripos( $title, $keyword );
			$add( 'kw_title', __( 'Keyword in the title', 'autopotamus' ), $in_title ? self::PASS : self::FAIL, $in_title ? __( 'The title contains the keyword.', 'autopotamus' ) : __( 'The title does not contain the keyword.', 'autopotamus' ) );

			$first    = implode( ' ', array_slice( $words, 0, 100 ) );
			$in_first = false !== mb_stripos( $first, $keyword );
			$add( 'kw_intro', __( 'Keyword in the first 100 words', 'autopotamus' ), $in_first ? self::PASS : self::WARN, $in_first ? __( 'The opening uses the keyword.', 'autopotamus' ) : __( 'The opening does not use the keyword.', 'autopotamus' ) );

			$in_head = false;
			foreach ( $heads as $h ) {
				if ( false !== mb_stripos( $h, $keyword ) ) {
					$in_head = true;
				}
			}
			$add( 'kw_heading', __( 'Keyword in a subheading', 'autopotamus' ), $in_head ? self::PASS : self::WARN, $in_head ? __( 'A subheading contains the keyword.', 'autopotamus' ) : __( 'No subheading contains the keyword.', 'autopotamus' ) );

			if ( '' !== $slug ) {
				$slug_text = str_replace( array( '-', '_' ), ' ', mb_strtolower( $slug ) );
				$parts     = array_filter( explode( ' ', $keyword ) );
				$found     = 0;
				foreach ( $parts as $part ) {
					if ( false !== mb_strpos( $slug_text, $part ) ) {
						++$found;
					}
				}
				$status = ( $parts && $found === count( $parts ) ) ? self::PASS : ( $found > 0 ? self::WARN : self::FAIL );
				$add( 'kw_slug', __( 'Keyword in the address', 'autopotamus' ), $status, $parts && $found === count( $parts ) ? __( 'The address contains every word of the keyword.', 'autopotamus' ) : __( 'The address is missing some or all words of the keyword.', 'autopotamus' ) );
			}

			if ( '' !== $meta ) {
				$in_meta = false !== mb_stripos( $meta, $keyword );
				$add( 'kw_meta', __( 'Keyword in the meta description', 'autopotamus' ), $in_meta ? self::PASS : self::WARN, $in_meta ? __( 'The meta description contains the keyword.', 'autopotamus' ) : __( 'The meta description does not contain the keyword.', 'autopotamus' ) );
			}

			$times   = $count > 0 ? mb_substr_count( mb_strtolower( $text ), $keyword ) : 0;
			$density = $count > 0 ? $times * max( 1, count( array_filter( explode( ' ', $keyword ) ) ) ) / $count * 100 : 0;
			/* translators: 1: times the keyword appears, 2: percent of the words. */
			$detail = sprintf( __( 'Used %1$d times (%2$s%% of the words). Between 0.5%% and 3%% reads naturally.', 'autopotamus' ), $times, number_format_i18n( $density, 1 ) );
			$add( 'kw_density', __( 'Keyword use', 'autopotamus' ), 0 === $times ? self::FAIL : ( $density > 3 ? self::WARN : self::PASS ), $detail );
		}

		$points = 0.0;
		foreach ( $checks as $c ) {
			$points += self::PASS === $c['status'] ? 1 : ( self::WARN === $c['status'] ? 0.5 : 0 );
		}
		return array(
			'score'       => $checks ? (int) round( $points / count( $checks ) * 100 ) : 0,
			'has_keyword' => '' !== $keyword,
			'words'       => $count,
			'checks'      => $checks,
		);
	}

	/**
	 * Plain text of an HTML snippet: no scripts, styles or tags, entities decoded, one line.
	 *
	 * @param string $html HTML.
	 */
	public static function plain( string $html ): string {
		$html = (string) preg_replace( '~<(script|style)\b.*?</\1>~is', ' ', $html );
		$text = html_entity_decode( (string) preg_replace( '~<[^>]*>~', ' ', $html ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Words of a text.
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	private static function words( string $text ): array {
		preg_match_all( "/[\\p{L}\\p{N}'-]+/u", $text, $m );
		return $m[0];
	}
}
