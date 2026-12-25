<?php
/**
 * Competitor Check: counts what a page holds (words, headings, images, links, FAQ markup) and finds competitor headings a post does not cover.
 * It reads only addresses the owner typed, one request each, on a click. No search-results data source is used.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class CompetitorCheck {

	public const MAX_BYTES    = 1500000;
	public const TIMEOUT      = 10;
	public const TIME_BUDGET  = 45; // Seconds for one check, so the screen answers before the server gives up.

	/**
	 * Figures for one page of HTML. Pure function, no WordPress calls except text helpers.
	 *
	 * @param string $html Page HTML.
	 * @param string $url  Page address, used to tell internal links from outside ones.
	 * @return array{title:string,description:string,headings:array<int,array{level:int,text:string}>,words:int,links_in:int,links_out:int,images:int,faq:bool}
	 */
	public static function analyse( string $html, string $url = '' ): array {
		$title = '';
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$title = self::clean( $m[1], 200 );
		}
		$desc = '';
		if ( preg_match( '#<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)#i', $html, $m ) ) {
			$desc = self::clean( $m[1], 300 );
		}
		$headings = array();
		if ( preg_match_all( '#<h([1-3])\b[^>]*>(.*?)</h\1>#is', $html, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $h ) {
				$text = self::clean( $h[2], 150 );
				if ( '' !== $text && count( $headings ) < 40 ) {
					$headings[] = array( 'level' => (int) $h[1], 'text' => $text );
				}
			}
		}
		$body = (string) preg_replace( '#<!--.*?-->#s', '', $html );
		$body = (string) preg_replace( '#<head\b.*?</head>#is', ' ', $body );
		$body = (string) preg_replace( '#<(script|style|noscript|nav|footer|header|aside|svg|form)\b.*?</\1>#is', ' ', $body );
		$text = self::clean( (string) preg_replace( '#</?[a-z][^>]*>#i', ' ', $body ), 0 );
		$words = '' === $text ? 0 : count( (array) preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
		$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$in    = 0;
		$out   = 0;
		if ( preg_match_all( '#<a\s[^>]*href=["\']([^"\']+)#i', $body, $links ) ) {
			foreach ( $links[1] as $href ) {
				if ( 0 === strpos( $href, '#' ) || 0 === stripos( $href, 'javascript:' ) || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) ) {
					continue;
				}
				$h = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				if ( '' === $h || ( '' !== $host && $h === $host ) ) {
					++$in;
				} else {
					++$out;
				}
			}
		}
		return array(
			'title'       => $title,
			'description' => $desc,
			'headings'    => $headings,
			'words'       => $words,
			'links_in'    => $in,
			'links_out'   => $out,
			'images'      => (int) preg_match_all( '#<img\b#i', $body ),
			'faq'         => false !== stripos( $html, 'FAQPage' ),
		);
	}

	/**
	 * Competitor H2 and H3 headings the own text does not seem to cover: fewer than half of the heading's longer words appear in it.
	 *
	 * @param string               $own_text Own post text.
	 * @param array<int,array>     $pages    Results of analyse() for the competitors.
	 * @return string[] Up to 15 headings.
	 */
	public static function gaps( string $own_text, array $pages ): array {
		$own = function_exists( 'mb_strtolower' ) ? mb_strtolower( $own_text ) : strtolower( $own_text );
		$out = array();
		foreach ( $pages as $page ) {
			foreach ( $page['headings'] ?? array() as $h ) {
				if ( $h['level'] < 2 ) {
					continue;
				}
				$low   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $h['text'] ) : strtolower( $h['text'] );
				$words = array_filter( (array) preg_split( '/[^\p{L}\p{N}]+/u', $low, -1, PREG_SPLIT_NO_EMPTY ), static fn( $w ) => ( function_exists( 'mb_strlen' ) ? mb_strlen( $w ) : strlen( $w ) ) > 3 );
				if ( ! $words || false !== strpos( $own, $low ) ) {
					continue;
				}
				$hit = 0;
				foreach ( $words as $w ) {
					if ( false !== strpos( $own, $w ) ) {
						++$hit;
					}
				}
				if ( $hit * 2 < count( $words ) ) {
					$out[ $low ] = $h['text'];
				}
			}
		}
		return array_slice( array_values( $out ), 0, 15 );
	}

	/**
	 * Request every address in turn. There is no limit on how many; a request is not started when it could run past the time budget.
	 *
	 * @param string[]      $urls    Addresses typed by the owner.
	 * @param int           $seconds Time budget.
	 * @param callable|null $fetch   Replaces fetch() in tests.
	 * @param callable|null $clock   Replaces time() in tests.
	 * @return array<int,array> One row per address: figures, or url and error.
	 */
	public static function fetch_all( array $urls, int $seconds = self::TIME_BUDGET, ?callable $fetch = null, ?callable $clock = null ): array {
		$fetch = $fetch ?? array( self::class, 'fetch' );
		$clock = $clock ?? 'time';
		$start = $clock();
		$pages = array();
		foreach ( $urls as $url ) {
			if ( $clock() - $start + self::TIMEOUT > $seconds ) {
				$pages[] = array(
					'url'   => esc_url_raw( $url ),
					'error' => __( 'Not checked: the time for one check ran out. Check this address again.', 'autopotamus' ),
				);
				continue;
			}
			$res     = $fetch( $url );
			$pages[] = is_wp_error( $res ) ? array( 'url' => esc_url_raw( $url ), 'error' => $res->get_error_message() ) : $res;
		}
		return $pages;
	}

	/**
	 * Request one page and analyse it. Refuses local and private addresses.
	 *
	 * @param string $url Address typed by the owner.
	 * @return array|\WP_Error
	 */
	public static function fetch( string $url ) {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new \WP_Error( 'url', __( 'That is not a web address that starts with http:// or https://.', 'autopotamus' ) );
		}
		$res = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_BYTES,
				'user-agent'          => 'Autopotamus/' . AUTOPOTAMUS_VERSION . '; ' . home_url(),
				'headers'             => array( 'Accept' => 'text/html' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'request', $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'status', sprintf( __( 'The site answered with status %d.', 'autopotamus' ), $code ) );
		}
		if ( false === stripos( (string) wp_remote_retrieve_header( $res, 'content-type' ), 'html' ) ) {
			return new \WP_Error( 'type', __( 'The address is not a web page.', 'autopotamus' ) );
		}
		$page        = self::analyse( (string) wp_remote_retrieve_body( $res ), $url );
		$page['url'] = $url;
		return $page;
	}

	/**
	 * Plain text of a piece of HTML: tags removed, entities decoded, spaces collapsed, optionally cut.
	 *
	 * @param string $html Fragment.
	 * @param int    $max  Maximum length, 0 for none.
	 */
	private static function clean( string $html, int $max ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( $max > 0 && function_exists( 'mb_substr' ) ) {
			$text = mb_substr( $text, 0, $max );
		}
		return $text;
	}
}
