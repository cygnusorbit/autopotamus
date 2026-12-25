<?php
/**
 * Form Matching: for each connected popup, say where each of its fields goes.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\FormMatch;
use Autopotamus\Core\LeadFields;
use Autopotamus\Core\Terms;

defined( 'ABSPATH' ) || exit;

final class FormMatchPage {

	public const ACTION = 'autopotamus_form_match';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or remove one popup's matching, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$key = isset( $_POST['form'] ) ? sanitize_text_field( wp_unslash( $_POST['form'] ) ) : '';
		if ( isset( $_POST['op'] ) && 'delete' === sanitize_key( wp_unslash( $_POST['op'] ) ) ) {
			$ok = FormMatch::delete( $key );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Popup removed.', 'autopotamus' ) : __( 'It could not be removed.', 'autopotamus' ) );
		} else {
			$map    = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['map'] ) ) : array();
			$errors = FormMatch::save_map( $key, $map );
			Notices::flash( $errors ? 'error' : 'success', $errors ? implode( ' ', $errors ) : __( 'Matching saved.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'leads_forms' ) );
		exit;
	}

	/**
	 * Render the screen: one popup's matching, or the list of popups.
	 */
	public static function render(): void {
		Notices::show();
		$key  = isset( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of which popup to show.
		$form = FormMatch::get( $key );
		if ( null === $form ) {
			self::overview();
		} else {
			self::matching( $key, $form );
		}
	}

	/**
	 * Names of the lists a popup sends to.
	 *
	 * @param array $ids List ids.
	 */
	private static function list_names( array $ids ): string {
		$names = array();
		foreach ( Terms::all( 'list' ) as $list ) {
			if ( in_array( (int) $list['id'], $ids, true ) ) {
				$names[] = $list['name'];
			}
		}
		return $names ? implode( ', ', $names ) : __( 'No list', 'autopotamus' );
	}

	/**
	 * The connected popups.
	 */
	private static function overview(): void {
		$all = FormMatch::all();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Connected popups', 'autopotamus' ), (string) count( $all ) );
		if ( ! $all ) {
			echo '<p class="ap-muted">' . esc_html__( 'No popup is connected yet. In ZapPopPop, switch on sending to Autopotamus and press Match fields.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Popup', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Lists', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Matching', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $all as $key => $form ) {
			echo '<tr><td>' . esc_html( $form['title'] ) . '</td><td>' . esc_html( self::list_names( $form['list_ids'] ) ) . '</td>';
			echo '<td><span class="ap-badge ap-badge--' . ( $form['saved'] ? 'ok">' . esc_html__( 'Saved', 'autopotamus' ) : 'warn">' . esc_html__( 'Please check', 'autopotamus' ) ) . '</span></td>';
			echo '<td><a class="button" href="' . esc_url( add_query_arg( 'form', rawurlencode( $key ), Menu::url( 'leads_forms' ) ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * One popup's fields and where each goes.
	 *
	 * @param string $key  Form key.
	 * @param array  $form Registered form.
	 */
	private static function matching( string $key, array $form ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $form['title'], $form['saved'] ? __( 'Saved', 'autopotamus' ) : __( 'Please check', 'autopotamus' ), $form['saved'] ? 'ok' : 'warn' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="form" value="' . esc_attr( $key ) . '" />';
		wp_nonce_field( self::ACTION );
		/* translators: %s: list names. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Sign-ups go to: %s. Change the lists in the popup plugin.', 'autopotamus' ), self::list_names( $form['list_ids'] ) ) ) . '</p>';
		echo '<table class="ap-table ap-table--plain"><thead><tr><th scope="col">' . esc_html__( 'Popup field', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Goes to', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $form['fields'] as $name => $field ) {
			echo '<tr><td><label for="ap-map-' . esc_attr( $name ) . '">' . esc_html( $field['label'] ) . '</label></td><td>';
			if ( FormMatch::is_email( $name, $field['type'] ) ) {
				echo '<span id="ap-map-' . esc_attr( $name ) . '">' . esc_html__( 'Email', 'autopotamus' ) . '</span></td></tr>';
				continue;
			}
			$choices = array( 'name' => __( 'Name', 'autopotamus' ) );
			foreach ( LeadFields::all() as $slug => $def ) {
				$choices[ $slug ] = $def['label'];
			}
			$choices['_new']  = __( 'Create new field', 'autopotamus' );
			$choices['_skip'] = __( 'Skip', 'autopotamus' );
			echo '<select id="ap-map-' . esc_attr( $name ) . '" name="map[' . esc_attr( $name ) . ']">';
			foreach ( $choices as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) ( $form['map'][ $name ] ?? '_skip' ), (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-actions"><button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Remove this popup? New sign-ups then join no list until you match it again.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Remove', 'autopotamus' ) . '</button> <button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save matching', 'autopotamus' ) . '</button></p></form>';
	}
}
