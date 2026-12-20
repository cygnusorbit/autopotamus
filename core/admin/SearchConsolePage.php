<?php
/**
 * Search Console card on SEO Settings: connect, test, fetch now, disconnect. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\SearchConsole;
use Autopotamus\Core\Secrets;

defined( 'ABSPATH' ) || exit;

final class SearchConsolePage {

	public const ACTION = 'autopotamus_gsc';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Handle one button, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'save' === $op ) {
			self::save();
		} elseif ( 'fetch' === $op ) {
			$r = SearchConsole::run( false );
			Notices::flash( $r['ok'] ? 'success' : 'error', $r['message'] );
		} elseif ( 'disconnect' === $op ) {
			SearchConsole::disconnect();
			Notices::flash( 'success', __( 'Disconnected. The key and the stored positions are deleted.', 'autopotamus' ) );
		}
		SearchConsole::sync();
		wp_safe_redirect( Menu::url( 'seo_settings' ) );
		exit;
	}

	/**
	 * Save the property, the key (when one is pasted) and the switch.
	 */
	private static function save(): void {
		$site = isset( $_POST['site'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['site'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
		$json = isset( $_POST['key'] ) ? trim( (string) wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed and validated by parse_key(); only two fields are kept.
		$on   = ! empty( $_POST['on'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
		if ( '' !== $site && ! SearchConsole::valid_site( $site ) ) {
			Notices::flash( 'error', __( 'The property must look like sc-domain:example.com or https://example.com/.', 'autopotamus' ) );
			return;
		}
		if ( '' !== $json ) {
			$key = SearchConsole::parse_key( $json );
			if ( is_wp_error( $key ) ) {
				Notices::flash( 'error', $key->get_error_message() );
				return;
			}
			if ( ! Secrets::set( SearchConsole::SECRET, (string) wp_json_encode( array_merge( array( 'type' => 'service_account' ), $key ) ) ) ) {
				Notices::flash( 'error', __( 'The key could not be saved because encryption is not available on this server.', 'autopotamus' ) );
				return;
			}
		}
		if ( $on && ( '' === $site || 'ok' !== Secrets::status( SearchConsole::SECRET ) ) ) {
			SearchConsole::save( array( 'site' => $site, 'on' => false ) );
			Notices::flash( 'error', __( 'Enter the property and a readable key before switching Search Console on.', 'autopotamus' ) );
			return;
		}
		SearchConsole::save( array( 'site' => $site, 'on' => $on ) );
		Notices::flash( 'success', $on ? __( 'Saved. Search Console is on; use Fetch now for the first data.', 'autopotamus' ) : __( 'Saved. Search Console is off, so nothing is sent to Google.', 'autopotamus' ) );
	}

	/**
	 * The card.
	 */
	public static function card(): void {
		$st    = SearchConsole::state();
		$key   = Secrets::status( SearchConsole::SECRET );
		$data  = SearchConsole::rankings();
		$badge = $st['on'] ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Search Console', 'autopotamus' ), $badge, $st['on'] ? 'ok' : 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'Reads your own search positions for Rank Tracker and Ranking Health. It is off until you switch it on. Only Google is contacted, once a day and when you press Fetch now. No visitor data and no post content is sent.', 'autopotamus' ) . '</p>';
		echo '<ol class="ap-muted"><li>' . esc_html__( 'In Google Cloud, create a project, enable the Search Console API and create a service account with a JSON key.', 'autopotamus' ) . '</li><li>' . esc_html__( 'In Search Console, add the service account email as a user of your property (Restricted is enough).', 'autopotamus' ) . '</li><li>' . esc_html__( 'Paste the whole key file below and enter the property.', 'autopotamus' ) . '</li></ol>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="save" />';
		echo '<p><label for="ap-gsc-site">' . esc_html__( 'Property', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-gsc-site" name="site" value="' . esc_attr( $st['site'] ) . '" placeholder="sc-domain:example.com" autocomplete="off" /></p>';
		echo '<p><label for="ap-gsc-key">' . esc_html__( 'Service-account key (JSON)', 'autopotamus' ) . '</label><br /><textarea class="large-text code" rows="4" id="ap-gsc-key" name="key" autocomplete="off" spellcheck="false"></textarea></p>';
		if ( 'ok' === $key ) {
			echo '<p class="ap-muted">' . esc_html__( 'A key is stored (encrypted, never shown again). Leave the box empty to keep it.', 'autopotamus' ) . '</p>';
		} elseif ( 'unreadable' === $key ) {
			echo '<p class="ap-muted">' . esc_html__( 'A stored key can no longer be read. Paste it again.', 'autopotamus' ) . '</p>';
		}
		Ui::toggle( 'on', $st['on'], __( 'Search Console on', 'autopotamus' ), __( 'Reads your search queries once a day. Off sends nothing.', 'autopotamus' ) );
		submit_button( __( 'Save', 'autopotamus' ), 'primary', 'submit', false );
		echo '</form>';
		if ( $st['last_run'] ) {
			echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: 1: date and time, 2: result. */ __( 'Last fetch %1$s: %2$s', 'autopotamus' ), wp_date( 'Y-m-d H:i', $st['last_run'] ), $st['last_msg'] ) ) . '</p>';
		}
		if ( $data['updated'] ) {
			echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: %d: keywords. */ _n( 'Stored data for %d keyword.', 'Stored data for %d keywords.', count( $data['rows'] ), 'autopotamus' ), count( $data['rows'] ) ) ) . '</p>';
		}
		echo '<div class="ap-inline">';
		if ( $st['on'] ) {
			self::button( 'fetch', __( 'Fetch now', 'autopotamus' ), 'secondary' );
		}
		if ( 'missing' !== $key || $st['site'] ) {
			self::button( 'disconnect', __( 'Disconnect and delete data', 'autopotamus' ), 'delete' );
		}
		echo '</div></div>';
	}

	/**
	 * A small one-button form.
	 *
	 * @param string $op    Operation.
	 * @param string $label Button text.
	 * @param string $type  Button style.
	 */
	private static function button( string $op, string $label, string $type ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="' . esc_attr( $op ) . '" />';
		submit_button( $label, $type, 'submit', false );
		echo '</form>';
	}
}
