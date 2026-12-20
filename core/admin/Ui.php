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
