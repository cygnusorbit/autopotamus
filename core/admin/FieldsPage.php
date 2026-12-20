<?php
/**
 * Custom Fields: add or delete the extra facts you keep about a contact. The values are filled in on the contact.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\LeadFields;

defined( 'ABSPATH' ) || exit;

final class FieldsPage {

	public const ACTION = 'autopotamus_field';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add or delete a field, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'delete' === $op ) {
			$ok = LeadFields::delete( isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '' );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Field deleted.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
		} else {
			$res = LeadFields::add(
				isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
				isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '',
				isset( $_POST['choices'] ) ? sanitize_textarea_field( wp_unslash( $_POST['choices'] ) ) : ''
			);
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Field added.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'leads_fields' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$all = LeadFields::all();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Custom fields', 'autopotamus' ), (string) count( $all ) );
		if ( ! $all ) {
			echo '<p class="ap-muted">' . esc_html__( 'No custom fields yet. Add one below, then fill it in on a contact.', 'autopotamus' ) . '</p>';
		} else {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Label', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Type', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Choices', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $all as $slug => $def ) {
				echo '<tr><td>' . esc_html( $def['label'] ) . '</td><td>' . esc_html( (string) ( LeadFields::types()[ $def['type'] ] ?? $def['type'] ) ) . '</td><td>' . esc_html( implode( ', ', $def['options'] ) ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this field? Values already saved on contacts are no longer shown.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Add a field', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-field-label">' . esc_html__( 'Label', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-field-label" name="label" maxlength="' . esc_attr( (string) LeadFields::LABEL_MAX ) . '" required /></p>';
		echo '<p><label for="ap-field-type">' . esc_html__( 'Type', 'autopotamus' ) . '</label><br /><select id="ap-field-type" name="type">';
		foreach ( LeadFields::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="ap-field-choices">' . esc_html__( 'Choices (Select and Radio only, one on each line)', 'autopotamus' ) . '</label><br /><textarea id="ap-field-choices" name="choices" rows="4" class="large-text"></textarea></p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="add">' . esc_html__( 'Add field', 'autopotamus' ) . '</button></p></form>';
	}
}
