<?php
/**
 * Settings > API and Webhooks: switch the API on, make or revoke the key, and see the routes. Outgoing webhooks come from add-ons (hook autopotamus_api_page).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Api;
use Autopotamus\Core\Caps;

defined( 'ABSPATH' ) || exit;

final class ApiPage {

	public const ACTION = 'autopotamus_api';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the switch, make a key or revoke it, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'create' === $op ) {
			if ( Api::create_key() ) {
				Notices::flash( 'success', __( 'New key made. Copy it now: it is shown only once. The old key no longer works.', 'autopotamus' ) );
			} else {
				Api::revoke();
				Notices::flash( 'error', __( 'The key could not be made because this site cannot encrypt it for display. Check the Status screen.', 'autopotamus' ) );
			}
		} elseif ( 'revoke' === $op ) {
			Api::revoke();
			Notices::flash( 'success', __( 'Key removed and the API is off.', 'autopotamus' ) );
		} elseif ( 'save' === $op ) {
			Api::set_on( isset( $_POST['api_on'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['api_on'] ) ) );
			Notices::flash( 'success', __( 'Saved.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'set_api' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$state = Api::state();
		$once  = Api::take_once();
		$form  = static function ( string $op ): void {
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="' . esc_attr( $op ) . '" />';
			wp_nonce_field( self::ACTION );
		};
		$url = esc_url( admin_url( 'admin-post.php' ) );
		if ( null !== $once ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Your new key', 'autopotamus' ), __( 'Shown once', 'autopotamus' ), 'warn' );
			echo '<p><code>' . esc_html( $once ) . '</code></p><p class="ap-muted">' . esc_html__( 'Copy it somewhere safe now. Only a fingerprint is kept here, so it cannot be shown again.', 'autopotamus' ) . '</p></div>';
		}
		echo '<form method="post" action="' . $url . '" class="ap-card">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		Ui::card_head( __( 'API access', 'autopotamus' ), Api::enabled() ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), Api::enabled() ? 'ok' : 'info' );
		$form( 'save' );
		echo '<p class="ap-muted">' . esc_html__( 'Lets your other tools talk to this site: read the status and add leads. Off until you switch it on. Autopotamus sends nothing out because of this switch.', 'autopotamus' ) . '</p>';
		Ui::toggle( 'api_on', 1 === $state['on'], __( 'Answer API requests', 'autopotamus' ), __( 'Requests need the key below in a header.', 'autopotamus' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus' ) . '</button></p></form>';
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Key', 'autopotamus' ), '' !== $state['hash'] ? __( 'Made', 'autopotamus' ) : __( 'None', 'autopotamus' ), '' !== $state['hash'] ? 'ok' : 'warn' );
		if ( '' !== $state['hash'] ) {
			/* translators: 1: date, 2: last four characters. */
			echo '<p>' . esc_html( sprintf( __( 'Made on %1$s. It ends with %2$s.', 'autopotamus' ), $state['created'], $state['last4'] ) ) . '</p>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'No key yet.', 'autopotamus' ) . '</p>';
		}
		echo '<form method="post" action="' . $url . '" style="display:inline">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		$form( 'create' );
		echo '<button type="submit" class="button button-primary">' . esc_html( '' !== $state['hash'] ? __( 'Replace the key', 'autopotamus' ) : __( 'Make a key', 'autopotamus' ) ) . '</button></form> ';
		if ( '' !== $state['hash'] ) {
			echo '<form method="post" action="' . $url . '" style="display:inline">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			$form( 'revoke' );
			echo '<button type="submit" class="button">' . esc_html__( 'Remove the key', 'autopotamus' ) . '</button></form>';
		}
		echo '</div>';
		$base = rest_url( 'autopotamus/v1/' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'What other tools can do', 'autopotamus' ) );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Request', 'autopotamus' ) . '</th><th>' . esc_html__( 'What it does', 'autopotamus' ) . '</th></tr></thead><tbody>';
		echo '<tr><td><code>GET ' . esc_html( $base ) . 'status</code></td><td>' . esc_html__( 'Plugin version and number of leads.', 'autopotamus' ) . '</td></tr>';
		echo '<tr><td><code>POST ' . esc_html( $base ) . 'lead</code></td><td>' . esc_html__( 'Adds a lead to the inbox. Send email and consent_text (the wording the person agreed to). Optional: name, post_id, keyword, utm_source, utm_medium, utm_campaign, device. A known email answers 409.', 'autopotamus' ) . '</td></tr>';
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'Send the key in a header, never in the address:', 'autopotamus' ) . ' <code>Authorization: Bearer YOUR_KEY</code> ' . esc_html__( 'or', 'autopotamus' ) . ' <code>X-Autopotamus-Key: YOUR_KEY</code>. ' . esc_html__( 'After 20 wrong keys from one address, that address waits ten minutes.', 'autopotamus' ) . '</p></div>';
		do_action( 'autopotamus_api_page' );
	}
}
