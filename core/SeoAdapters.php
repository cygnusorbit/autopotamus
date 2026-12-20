<?php
/**
 * SEO Adapters: when Yoast SEO, Rank Math or SEOPress is active, new AI drafts get that plugin's focus keyword and
 * meta description filled in (only fields that are still empty). Nothing is sent anywhere and no AI is used.
 * The SEO title is left alone on purpose: the plugin's own title template already uses the post title.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class SeoAdapters {

	/**
	 * Supported SEO plugins. Filter autopotamus_seo_adapters can add or change entries.
	 * Each: name, plugins (main plugin files, any one active counts), keys (focus, desc: post meta keys).
	 *
	 * @return array<string,array>
	 */
	public static function adapters(): array {
		$all    = array(
			'yoast'     => array(
				'name'    => 'Yoast SEO',
				'plugins' => array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ),
				'keys'    => array(
					'focus' => '_yoast_wpseo_focuskw',
					'desc'  => '_yoast_wpseo_metadesc',
				),
			),
			'rank_math' => array(
				'name'    => 'Rank Math SEO',
				'plugins' => array( 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ),
				'keys'    => array(
					'focus' => 'rank_math_focus_keyword',
					'desc'  => 'rank_math_description',
				),
			),
			'seopress'  => array(
				'name'    => 'SEOPress',
				'plugins' => array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ),
				'keys'    => array(
					'focus' => '_seopress_analysis_target_kw',
					'desc'  => '_seopress_titles_desc',
				),
			),
		);
		$custom = apply_filters( 'autopotamus_seo_adapters', $all );
		return is_array( $custom ) ? $custom : $all;
	}

	/**
	 * Is one of this adapter's plugin files active (site or network)?
	 *
	 * @param array $adapter Adapter definition.
	 */
	public static function is_active( array $adapter ): bool {
		$active  = (array) get_option( 'active_plugins', array() );
		$network = function_exists( 'get_site_option' ) ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
		foreach ( (array) ( $adapter['plugins'] ?? array() ) as $file ) {
			if ( in_array( $file, $active, true ) || in_array( $file, $network, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adapters whose plugin is active.
	 *
	 * @return array<string,array>
	 */
	public static function active(): array {
		return array_filter(
			self::adapters(),
			static function ( $adapter ): bool {
				return is_array( $adapter ) && self::is_active( $adapter );
			}
		);
	}

	/**
	 * Meta description from the first paragraph: plain text, one line, cut at a word near the limit.
	 *
	 * @param string $html Article body.
	 * @param int    $max  Largest length in characters.
	 */
	public static function describe( string $html, int $max = 155 ): string {
		$text = $html;
		if ( preg_match( '~<p\b[^>]*>(.*?)</p>~is', $html, $m ) ) {
			$text = $m[1];
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t,.;:-" ) . "\xE2\x80\xA6";
	}

	/**
	 * Read one field (focus or desc) of a post from the first active SEO plugin that has a value. Empty when none has.
	 *
	 * @param int    $post_id Post id.
	 * @param string $field   focus or desc.
	 */
	public static function read( int $post_id, string $field ): string {
		foreach ( self::active() as $adapter ) {
			$key   = is_array( $adapter['keys'] ?? null ) && isset( $adapter['keys'][ $field ] ) ? (string) $adapter['keys'][ $field ] : '';
			$value = '' !== $key ? trim( (string) get_post_meta( $post_id, $key, true ) ) : '';
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Fill the focus keyword and meta description of a new draft for every active SEO plugin. Existing values are kept.
	 *
	 * @param int    $post_id Post id.
	 * @param string $keyword Target keyword.
	 * @param string $body    Article body (HTML).
	 * @return array<string,string> Adapter id => name for each plugin that got at least one field.
	 */
	public static function apply( int $post_id, string $keyword, string $body ): array {
		if ( $post_id < 1 || ! Settings::get( 'seo_write' ) ) {
			return array();
		}
		$values = array(
			'focus' => $keyword,
			'desc'  => self::describe( $body ),
		);
		$done   = array();
		foreach ( self::active() as $id => $adapter ) {
			$keys  = is_array( $adapter['keys'] ?? null ) ? $adapter['keys'] : array();
			$wrote = false;
			foreach ( $values as $field => $value ) {
				$key = isset( $keys[ $field ] ) ? (string) $keys[ $field ] : '';
				if ( '' === $key || '' === $value || '' !== (string) get_post_meta( $post_id, $key, true ) ) {
					continue;
				}
				update_post_meta( $post_id, $key, sanitize_text_field( $value ) );
				$wrote = true;
			}
			if ( $wrote ) {
				$done[ (string) $id ] = (string) ( $adapter['name'] ?? $id );
			}
		}
		return $done;
	}
}
