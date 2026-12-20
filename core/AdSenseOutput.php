<?php
/**
 * Public output of AdSense units. Off until the owner switches AdSense on in Revenue Settings. Single posts only, in the main loop.
 * The saved code is printed exactly as saved (it was checked when saved and is checked again on every read). Only a wrapper and an optional label are added around it.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class AdSenseOutput {

	/**
	 * Hook registration. Priority 21 runs after the advert slots (priority 20); adverts add no paragraph tags, so paragraph numbers stay right.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'filter' ), 21 );
		add_shortcode( 'autopotamus_adsense', array( self::class, 'shortcode' ) );
	}

	/**
	 * Should AdSense print for this request?
	 */
	public static function active(): bool {
		if ( ! Settings::get( 'rev_adsense_on' ) || is_admin() || is_feed() || is_customize_preview() ) {
			return false;
		}
		return ! ( Settings::get( 'rev_adsense_hide_editors' ) && is_user_logged_in() && current_user_can( 'edit_posts' ) );
	}

	/**
	 * Add the units that sit in the text.
	 *
	 * @param string $content Post content.
	 */
	public static function filter( $content ): string {
		$content = (string) $content;
		if ( ! self::active() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$after = array();
		$end   = array();
		foreach ( AdSense::units() as $id => $unit ) {
			if ( empty( $unit['on'] ) ) {
				continue;
			}
			if ( 'after_paragraph' === $unit['place'] ) {
				$after[ (string) $id ] = $unit;
			} elseif ( 'end_of_post' === $unit['place'] ) {
				$end[ (string) $id ] = $unit;
			}
		}
		uasort( $after, static function ( array $a, array $b ): int {
			return $b['para'] <=> $a['para'];
		} );
		foreach ( $after as $unit ) {
			$content = Adverts::insert_after_paragraph( $content, (int) $unit['para'], self::unit_html( $unit ) );
		}
		foreach ( $end as $unit ) {
			$content .= self::unit_html( $unit );
		}
		return $content;
	}

	/**
	 * Shortcode [autopotamus_adsense unit="ID"].
	 *
	 * @param mixed $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		if ( ! self::active() || ! is_singular( 'post' ) ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'unit' => '' ), is_array( $atts ) ? $atts : array(), 'autopotamus_adsense' );
		$id    = sanitize_key( (string) $atts['unit'] );
		$units = AdSense::units();
		if ( '' === $id || empty( $units[ $id ]['on'] ) ) {
			return '';
		}
		return self::unit_html( $units[ $id ] );
	}

	/**
	 * Markup of one unit: a wrapper, the optional label, and the code exactly as saved.
	 *
	 * @param array $unit Unit.
	 */
	private static function unit_html( array $unit ): string {
		self::style();
		$label = Settings::get( 'rev_adsense_label' ) ? '<span class="ap-adsense__label">' . esc_html__( 'Advertisement', 'autopotamus' ) . '</span>' : '';
		return '<div class="ap-adsense">' . $label . $unit['code'] . '</div>';
	}

	/**
	 * Load the few lines of CSS, once, only on a page that prints a unit.
	 */
	private static function style(): void {
		if ( wp_style_is( 'autopotamus-adsense', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'autopotamus-adsense', false, array(), AUTOPOTAMUS_VERSION );
		wp_enqueue_style( 'autopotamus-adsense' );
		wp_add_inline_style( 'autopotamus-adsense', '.ap-adsense{display:block;margin:1.5em 0;text-align:center}.ap-adsense__label{display:block;font-size:.7em;letter-spacing:.06em;text-transform:uppercase;opacity:.7}' );
	}
}
