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
	public static function card_head( string $title, string $badge = '', string $variant = 'info', string $url = '', string $tools = '' ): void {
		$variant = in_array( $variant, array( 'ok', 'bad', 'warn', 'info' ), true ) ? $variant : 'info';
		echo '<div class="ap-card__head"><h2 class="ap-card__title">' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</h2>';
		if ( '' !== $badge ) {
			echo '<span class="ap-badge ap-badge--' . esc_attr( $variant ) . '">' . esc_html( $badge ) . '</span>';
		}
		if ( '' !== $tools ) {
			echo '<span class="ap-card__tools">' . wp_kses_post( $tools ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Print a screen's own tabs as a card on the left and the chosen tab's content on the right.
	 *
	 * @param array<string,array{0:string,1:string}> $tabs    Tab id => array( label, url ).
	 * @param string                                  $current Id of the open tab.
	 * @param callable                                $body    Prints the open tab's content.
	 * @param string                                  $label   Accessible name of the tab list; with a column, also the heading of the column.
	 * @param array                                   $column  Optional column from Menu::column(): section label => items. When set it replaces the flat list.
	 */
	public static function with_tabs( array $tabs, string $current, callable $body, string $label = '', array $column = array() ): void {
		$label = '' !== $label ? $label : __( 'Sections', 'autopotamus' );
		if ( array() !== $column ) {
			echo '<div class="ap-layout">';
			self::column( $column, $label );
			echo '<div class="ap-layout__body">';
			call_user_func( $body );
			echo '</div></div>';
			return;
		}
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
	 * Print a module's left column in the MxChat style: a header with the logo, name and version; sections whose label is small and grey (the first one is the
	 * module name); an icon in front of every item; a chevron button that opens or closes an item's sub-items (assets/js/admin-shell.js); on small screens a
	 * Menu button shows or hides the whole list.
	 *
	 * @param array  $column Section label => items (see Menu::column()).
	 * @param string $name   Module name.
	 */
	public static function column( array $column, string $name ): void {
		echo '<nav class="ap-tabs" aria-label="' . esc_attr( $name ) . '"><div class="ap-tabs__head"><img class="ap-bar__logo" src="' . esc_url( AUTOPOTAMUS_URL . 'assets/img/autopotamus-logo.png' ) . '" alt="" width="32" height="32" />';
		echo '<span class="ap-tabs__brand"><span class="ap-tabs__name">' . esc_html__( 'Autopotamus', 'autopotamus' ) . '</span><span class="ap-tabs__version">' . esc_html( 'v' . AUTOPOTAMUS_VERSION ) . '</span></span>';
		echo '<button type="button" class="ap-tabs__toggle" aria-expanded="false" aria-controls="ap-tabs-body">' . esc_html__( 'Menu', 'autopotamus' ) . '</button></div>';
		echo '<div class="ap-tabs__body" id="ap-tabs-body">';
		// One flat list: section names are not shown, the order of the items stays as Menu::column gives it.
		$flat = array();
		foreach ( $column as $items ) {
			foreach ( $items as $probe ) {
				$flat[] = $probe;
			}
		}
		$column = array( $flat );
		foreach ( $column as $items ) {
			echo '<div class="ap-tabs__section"><ul class="ap-tabs__list">';
			foreach ( $items as $item ) {
				$kids      = $item['children'];
				$child_now = false;
				foreach ( $kids as $kid ) {
					$child_now = $child_now || $kid[2];
				}
				$here     = $item['current'] && ! $child_now;
				$open     = $item['current'] && array() !== $kids;
				$class    = 'ap-tabs__link' . ( $here ? ' is-current' : ( $item['current'] ? ' is-open' : '' ) );
				echo '<li class="ap-tabs__item' . ( $open ? ' is-expanded' : '' ) . '"><div class="ap-tabs__row"><a class="' . esc_attr( $class ) . '" href="' . esc_url( $item['url'] ) . '"' . ( $here ? ' aria-current="page"' : '' ) . '>';
				echo '<span class="dashicons dashicons-' . esc_attr( sanitize_html_class( (string) $item['icon'] ) ) . '" aria-hidden="true"></span><span class="ap-tabs__text">' . esc_html( $item['label'] ) . '</span></a>';
				if ( array() !== $kids ) {
					/* translators: %s: name of a screen that has views. */
					echo '<button type="button" class="ap-tabs__chev" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-label="' . esc_attr( sprintf( __( 'Show or hide the views of %s', 'autopotamus' ), $item['label'] ) ) . '"></button>';
				}
				echo '</div>';
				if ( array() !== $kids ) {
					echo '<ul class="ap-tabs__sub"' . ( $open ? '' : ' hidden' ) . '>';
					foreach ( $kids as $kid ) {
						echo '<li><a class="ap-tabs__link' . ( $kid[2] ? ' is-current' : '' ) . '" href="' . esc_url( $kid[1] ) . '"' . ( $kid[2] ? ' aria-current="page"' : '' ) . '>' . esc_html( $kid[0] ) . '</a></li>';
					}
					echo '</ul>';
				}
				echo '</li>';
			}
			echo '</ul></div>';
		}
		echo '</div></nav>';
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
	 * Mini drawing of a page structure: header bar, module menu (primary colour) and screen. Decorative; the card text says the same in words.
	 *
	 * @param string $structure Structure id (classic, rail, right, top).
	 * @return string Escaped HTML.
	 */
	public static function sketch( string $structure ): string {
		$id = sanitize_html_class( '' !== $structure ? $structure : 'classic' );
		return '<span class="ap-sketch ap-sketch--' . esc_attr( $id ) . '" aria-hidden="true"><span class="ap-sketch__bar"></span><span class="ap-sketch__nav"></span><span class="ap-sketch__main"></span></span>';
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
