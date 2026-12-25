<?php
/**
 * Card on Revenue Manager > Earnings: optional read-only AdSense sync with the owner's own Google OAuth client.
 * Every action posts to admin-post.php with a nonce and the admin capability. The Google return address needs the capability and a one-time check value.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\EarningsAdsense;

defined( 'ABSPATH' ) || exit;

final class EarningsAdsensePage {

	public const SAVE    = 'autopotamus_adsense_save';
	public const CONNECT = 'autopotamus_adsense_connect';
	public const MANAGE  = 'autopotamus_adsense_manage';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::SAVE, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::CONNECT, array( self::class, 'connect' ) );
		add_action( 'admin_post_' . self::MANAGE, array( self::class, 'manage' ) );
		add_action( 'admin_post_' . EarningsAdsense::CALLBACK, array( self::class, 'callback' ) );
	}

	/**
	 * Permission check shared by every action.
	 */
	private static function guard(): void {
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Back to the Earnings screen.
	 */
	private static function back(): void {
		wp_safe_redirect( Menu::url( 'rev_earnings' ) );
		exit;
	}

	/**
	 * Save the OAuth client id and secret.
	 */
	public static function save(): void {
		check_admin_referer( self::SAVE );
		self::guard();
		$id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$secret = isset( $_POST['client_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) ) : '';
		if ( EarningsAdsense::save_client( $id, $secret ) ) {
			Notices::flash( 'success', __( 'Saved. The client secret is stored encrypted and is not shown again. Now click Connect.', 'autopotamus' ) );
		} else {
			Notices::flash( 'error', __( 'Enter the client ID, and the client secret the first time.', 'autopotamus' ) );
		}
		self::back();
	}

	/**
	 * Send the owner to Google's sign-in page.
	 */
	public static function connect(): void {
		check_admin_referer( self::CONNECT );
		self::guard();
		$url = EarningsAdsense::begin();
		if ( is_wp_error( $url ) ) {
			Notices::flash( 'error', $url->get_error_message() );
			self::back();
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google's sign-in page, built from a constant address.
		exit;
	}

	/**
	 * Where Google sends the owner back.
	 */
	public static function callback(): void {
		self::guard();
		$q = array();
		foreach ( array( 'state', 'code', 'error' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Google's return address; the one-time state value is checked in finish().
				$q[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}
		$done = EarningsAdsense::finish( $q );
		if ( is_wp_error( $done ) ) {
			Notices::flash( 'error', $done->get_error_message() );
		} else {
			Notices::flash( 'success', __( 'Connected to Google AdSense (read-only).', 'autopotamus' ) );
		}
		self::back();
	}

	/**
	 * Daily switch, Sync now and Disconnect.
	 */
	public static function manage(): void {
		check_admin_referer( self::MANAGE );
		self::guard();
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'disconnect' === $op ) {
			EarningsAdsense::disconnect();
			Notices::flash( 'success', __( 'Disconnected. The tokens and the client secret were deleted. Earnings already in your ledger stay.', 'autopotamus' ) );
		} elseif ( 'sync' === $op ) {
			$r = EarningsAdsense::sync();
			Notices::flash( $r['ok'] ? 'success' : 'error', $r['message'] );
		} else {
			EarningsAdsense::set_daily( ! empty( $_POST['daily'] ) );
			Notices::flash( 'success', __( 'Saved.', 'autopotamus' ) );
		}
		self::back();
	}

	/**
	 * Render the card.
	 */
	public static function render(): void {
		$st = EarningsAdsense::state();
		echo '<div class="ap-card">';
		$connected = EarningsAdsense::connected() && EarningsAdsense::has_client();
		Ui::card_head( __( 'Earnings from Google AdSense (automatic)', 'autopotamus' ), $connected ? __( 'Connected', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $connected ? 'ok' : 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'Optional. Instead of importing a file, the plugin can read your daily estimated AdSense earnings, read-only, with a Google sign-in you set up yourself. Nothing is sent until you connect. Only a sign-in and a report request go to Google; no visitor data and no post content. Importing the AdSense CSV file above works without any of this.', 'autopotamus' ) . '</p>';
		if ( ! $connected ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '" />';
			wp_nonce_field( self::SAVE );
			echo '<p class="ap-muted">' . esc_html__( 'In Google Cloud Console, enable the AdSense Management API and create an OAuth client of type Web application. Add this address as an authorized redirect URI:', 'autopotamus' ) . '</p>';
			echo '<p><input type="text" class="large-text code" readonly="readonly" aria-label="' . esc_attr__( 'Redirect address', 'autopotamus' ) . '" value="' . esc_attr( EarningsAdsense::redirect_uri() ) . '" /></p>';
			echo '<p><label for="ap-as-id">' . esc_html__( 'Client ID', 'autopotamus' ) . '</label><br /><input type="text" id="ap-as-id" class="large-text" name="client_id" autocomplete="off" value="' . esc_attr( $st['client_id'] ) . '" /></p>';
			echo '<p><label for="ap-as-secret">' . esc_html__( 'Client secret', 'autopotamus' ) . '</label><br /><input type="password" id="ap-as-secret" class="large-text" name="client_secret" autocomplete="off" value="" placeholder="' . esc_attr( EarningsAdsense::has_client() ? __( 'Saved. Leave empty to keep it.', 'autopotamus' ) : '' ) . '" /></p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save client', 'autopotamus' ) . '</button></p></form>';
			if ( EarningsAdsense::has_client() ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::CONNECT ) . '" />';
				wp_nonce_field( self::CONNECT );
				echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Connect to Google AdSense', 'autopotamus' ) . '</button></p></form>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::MANAGE ) . '" />';
				wp_nonce_field( self::MANAGE );
				echo '<p><button type="submit" class="button" name="op" value="disconnect">' . esc_html__( 'Remove the saved client', 'autopotamus' ) . '</button></p></form>';
			}
			if ( '' !== $st['message'] && ! $st['ok'] ) {
				echo '<p class="ap-muted">' . esc_html( $st['message'] ) . '</p>';
			}
			echo '</div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::MANAGE ) . '" />';
		wp_nonce_field( self::MANAGE );
		Ui::toggle( 'daily', $st['on'], __( 'Sync every day', 'autopotamus' ), __( 'Once a day the last 31 days are read. A day is added once and changed when Google changes its estimate.', 'autopotamus' ) );
		if ( $st['last'] > 0 ) {
			/* translators: 1: date and time, 2: result. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Last sync %1$s: %2$s', 'autopotamus' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $st['last'] ), $st['message'] ) ) . '</p>';
		} elseif ( '' !== $st['message'] ) {
			echo '<p class="ap-muted">' . esc_html( $st['message'] ) . '</p>';
		}
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="sync">' . esc_html__( 'Sync now', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="disconnect">' . esc_html__( 'Disconnect', 'autopotamus' ) . '</button></p></form></div>';
	}
}
