<?php
/**
 * Shared admin components. Every on/off setting uses toggle(): a Toggle-Slide switch, never a check mark box.
 * Markup follows keylion UI::toggle (hidden 0 input first, then a role="switch" checkbox, then track and thumb).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

defined( 'ABSPATH' ) || exit;

final class Ui {

	/**
	 * Print a card header: the title on the left and an optional status badge on the right. Call it right after opening a .ap-card.
	 *
	 * @param string $title   Title (plain text).
	 * @param string $badge   Optional badge text.
	 * @param string $variant Badge look: ok, bad, warn or info.
	 * @param string $url     Optional address; when set the title is a link.
	 */
	public static function card_head( string $title, string $badge = '', string $variant = 'info', string $url = '' ): void {
		$variant = in_array( $variant, array( 'ok', 'bad', 'warn', 'info' ), true ) ? $variant : 'info';
		echo '<div class="ap-card__head"><h2 class="ap-card__title">' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</h2>';
		if ( '' !== $badge ) {
			echo '<span class="ap-badge ap-badge--' . esc_attr( $variant ) . '">' . esc_html( $badge ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Print a screen's own tabs as a card on the left and the chosen tab's content on the right.
	 *
	 * @param array<string,array{0:string,1:string}> $tabs    Tab id => array( label, url ).
	 * @param string                                  $current Id of the open tab.
	 * @param callable                                $body    Prints the open tab's content.
	 * @param string                                  $label   Accessible name of the tab list.
	 */
	public static function with_tabs( array $tabs, string $current, callable $body, string $label = '' ): void {
		$label = '' !== $label ? $label : __( 'Sections', 'autopotamus' );
		echo '<div class="ap-layout"><nav class="ap-tabs" aria-label="' . esc_attr( $label ) . '"><ul class="ap-tabs__list">';
		foreach ( $tabs as $id => $tab ) {
			$is_current = (string) $id === $current;
			echo '<li><a class="ap-tabs__link' . ( $is_current ? ' is-current' : '' ) . '" href="' . esc_url( $tab[1] ) . '"' . ( $is_current ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab[0] ) . '</a></li>';
		}
		echo '</ul></nav><div class="ap-layout__body">';
		call_user_func( $body );
		echo '</div></div>';
	}

	/**
	 * Print a screen's own sections as a row of pills above the content (used inside a module, where the left column is the module's own).
	 *
	 * @param array<string,array{0:string,1:string}> $tabs    Tab id => array( label, url ).
	 * @param string                                  $current Id of the open tab.
	 * @param callable                                $body    Prints the open tab's content.
	 * @param string                                  $label   Accessible name of the list.
	 */
	public static function sub_tabs( array $tabs, string $current, callable $body, string $label = '' ): void {
		$label = '' !== $label ? $label : __( 'Sections', 'autopotamus' );
		echo '<nav class="ap-filters" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $tabs as $id => $tab ) {
			echo '<a href="' . esc_url( $tab[1] ) . '"' . ( (string) $id === $current ? ' aria-current="true"' : '' ) . '>' . esc_html( $tab[0] ) . '</a>';
		}
		echo '</nav>';
		call_user_func( $body );
	}

	/**
	 * Print a Toggle-Slide switch. Posts 1 when on and 0 when off.
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked Current state.
	 * @param string $label   Visible label.
	 * @param string $desc    Optional help text.
	 * @param array  $args    Options: disabled (bool).
	 */
	public static function toggle( string $name, bool $checked, string $label, string $desc = '', array $args = array() ): void {
		$id       = 'ap-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
		$disabled = ! empty( $args['disabled'] );
		echo '<div class="ap-field ap-field--toggle"><label class="ap-toggle" for="' . esc_attr( $id ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
		echo '<input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . ( $disabled ? ' disabled="disabled"' : '' ) . ' />';
		echo '<span class="ap-toggle__track" aria-hidden="true"><span class="ap-toggle__thumb"></span></span>';
		echo '<span class="ap-toggle__text"><span class="ap-toggle__label">' . esc_html( $label ) . '</span>';
		if ( '' !== $desc ) {
			echo '<span class="ap-toggle__desc">' . esc_html( $desc ) . '</span>';
		}
		echo '</span></label></div>';
	}
}
