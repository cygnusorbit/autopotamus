<?php
/**
 * Link Building: internal link ideas and orphaned posts. Pure text work over the site's own posts: no AI, no outside call, nothing is changed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class LinkBuilding {

	public const MAX_POSTS = 500;
	public const MAX_IDEAS = 100;
	public const PER_POST  = 3;

	/**
	 * A link's address as a key that matches a post's permalink key: lower-case path without a trailing slash, plus ?p= or ?page_id= for plain permalinks.
	 * An empty string means "not a link to this site".
	 *
	 * @param string $url  Link address.
	 * @param string $host This site's host, lower case, without "www.".
	 */
	public static function key( string $url, string $host ): string {
		$url = trim( $url );
		if ( '' === $url || '#' === $url[0] ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || ( isset( $p['scheme'] ) && ! in_array( strtolower( (string) $p['scheme'] ), array( 'http', 'https' ), true ) ) ) {
			return '';
		}
		$h = strtolower( (string) ( $p['host'] ?? '' ) );
		$h = 0 === strpos( $h, 'www.' ) ? substr( $h, 4 ) : $h;
		if ( '' !== $h && $h !== $host ) {
			return '';
		}
		$path = strtolower( rtrim( (string) ( $p['path'] ?? '' ), '/' ) );
		if ( '' !== $path && '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		$q = '';
		if ( isset( $p['query'] ) ) {
			parse_str( (string) $p['query'], $qs );
			foreach ( array( 'p', 'page_id' ) as $name ) {
				if ( isset( $qs[ $name ] ) && is_string( $qs[ $name ] ) && ctype_digit( $qs[ $name ] ) ) {
					$q = '?' . $name . '=' . $qs[ $name ];
					break;
				}
			}
		}
		return $path . $q;
	}

	/**
	 * Who links to whom, among the given posts.
	 *
	 * @param array<int,string> $html Post id => post content.
	 * @param array<string,int> $map  Permalink key => post id.
	 * @param string            $host This site's host.
	 * @return array{count:array<int,int>,links:array<int,array<int,bool>>} Linking posts per target, and the targets each post links to.
	 */
	public static function links( array $html, array $map, string $host ): array {
		$count = array();
		foreach ( $map as $id ) {
			$count[ (int) $id ] = 0;
		}
		$links = array();
		foreach ( $html as $source => $content ) {
			preg_match_all( '~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1~is', (string) $content, $found );
			foreach ( $found[2] as $href ) {
				$key = self::key( html_entity_decode( $href, ENT_QUOTES ), $host );
				if ( '' === $key || ! isset( $map[ $key ] ) || (int) $map[ $key ] === (int) $source ) {
					continue;
				}
				$target = (int) $map[ $key ];
				if ( empty( $links[ $source ][ $target ] ) ) {
					$links[ $source ][ $target ] = true;
					++$count[ $target ];
				}
			}
		}
		return array(
			'count' => $count,
			'links' => $links,
		);
	}

	/**
	 * Link ideas: post A's text holds the topic phrase of post B and A does not link to B. Posts that nobody links to come first.
	 *
	 * @param array<int,array{phrase:string,text:string}> $posts Post id => topic phrase and plain text.
	 * @param array{count:array<int,int>,links:array<int,array<int,bool>>} $graph From links().
	 * @return array<int,array{source:int,target:int,phrase:string}>
	 */
	public static function ideas( array $posts, array $graph ): array {
		$out = array();
		foreach ( $posts as $source => $a ) {
			$made = 0;
			foreach ( $posts as $target => $b ) {
				if ( $made >= self::PER_POST ) {
					break;
				}
				$phrase = trim( $b['phrase'] );
				if ( (int) $source === (int) $target || mb_strlen( $phrase ) < 4 || ! empty( $graph['links'][ $source ][ $target ] ) || false === mb_stripos( $a['text'], $phrase ) ) {
					continue;
				}
				$out[] = array(
					'source' => (int) $source,
					'target' => (int) $target,
					'phrase' => $phrase,
				);
				++$made;
			}
		}
		usort( $out, static function ( array $x, array $y ) use ( $graph ): int {
			return array( $graph['count'][ $x['target'] ] ?? 0, $x['phrase'], $x['source'] ) <=> array( $graph['count'][ $y['target'] ] ?? 0, $y['phrase'], $y['source'] );
		} );
		return array_slice( $out, 0, self::MAX_IDEAS );
	}

	/**
	 * Load the site's published posts and work out the link graph and the ideas.
	 *
	 * @return array{posts:array<int,\WP_Post>,graph:array,ideas:array}
	 */
	public static function analyse(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_POSTS,
				'no_found_rows'  => true,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$map  = array();
		$html = array();
		$text = array();
		$byid = array();
		foreach ( $posts as $post ) {
			$key = self::key( (string) get_permalink( $post ), $host );
			if ( '' !== $key ) {
				$map[ $key ] = (int) $post->ID;
			}
			$html[ (int) $post->ID ] = (string) $post->post_content;
			$kw                      = trim( (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true ) );
			$text[ (int) $post->ID ] = array(
				'phrase' => '' !== $kw ? $kw : (string) $post->post_title,
				'text'   => wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ),
			);
			$byid[ (int) $post->ID ] = $post;
		}
		$graph = self::links( $html, $map, $host );
		return array(
			'posts' => $byid,
			'graph' => $graph,
			'ideas' => self::ideas( $text, $graph ),
		);
	}
}
