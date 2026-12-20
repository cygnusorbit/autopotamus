<?php
/**
 * Settings > Import and Export: download the settings as a JSON file and load them on another site.
 * The file never holds keys, tokens, passwords or contacts. Loading never switches on anything that acts on the public site or sends email.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\DataTools;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsIoPage {

	public const EXPORT = 'autopotamus_settings_export';
	public const IMPORT = 'autopotamus_settings_import';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::EXPORT, array( self::class, 'export' ) );
		add_action( 'admin_post_' . self::IMPORT, array( self::class, 'import' ) );
	}

	/**
	 * Stop unless the person may do this.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		check_admin_referer( $action );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Send the settings file.
	 */
	public static function export(): void {
		self::guard( self::EXPORT );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autopotamus-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( DataTools::export_payload(), JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, not HTML.
		exit;
	}

	/**
	 * Load a settings file.
	 */
	public static function import(): void {
		self::guard( self::IMPORT );
		$back = Menu::url( 'set_io' );
		if ( empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
			Notices::flash( 'error', __( 'Switch on "Yes, replace my settings with the file" first.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$file  = isset( $_FILES['settings_file'] ) && is_array( $_FILES['settings_file'] ) ? $_FILES['settings_file'] : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part is checked below; the file is read from the PHP temp file only.
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp   = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name  = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			Notices::flash( 'error', __( 'Choose a settings file first.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) || $size > DataTools::MAX_BYTES ) {
			Notices::flash( 'error', __( 'Use a .json settings file of at most 200 KB.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$text   = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the PHP upload temp file, not a URL.
		$parsed = is_string( $text ) ? DataTools::parse( $text ) : new \WP_Error( 'read', __( 'The file cannot be read.', 'autopotamus' ) );
		if ( is_wp_error( $parsed ) ) {
			Notices::flash( 'error', $parsed->get_error_message() );
			wp_safe_redirect( $back );
			exit;
		}
		list( $merged, $count, $kept ) = DataTools::merge( $parsed );
		update_option( Settings::OPTION, $merged );
		$message = sprintf(
			/* translators: %d: number of settings. */
			_n( '%d setting was loaded from the file.', '%d settings were loaded from the file.', $count, 'autopotamus' ),
			$count
		);
		if ( $kept ) {
			$message .= ' ' . __( 'The file had autopilot, the weekly email, adverts, AdSense or the sign-up form switched on; they stay as they were here. Switch them on yourself when you are ready.', 'autopotamus' );
		}
		Notices::flash( 'success', $message );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Export settings', 'autopotamus' ), 'JSON', 'info' );
		echo '<p>' . esc_html__( 'Download your settings as a file to keep or to load on another site. The file holds no API keys, tokens or passwords, no contacts and no email addresses.', 'autopotamus' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::EXPORT ) . '" />';
		wp_nonce_field( self::EXPORT );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Download settings', 'autopotamus' ) . '</button></p></form></div>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Import settings', 'autopotamus' ), 'JSON', 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::IMPORT ) . '" />';
		wp_nonce_field( self::IMPORT );
		echo '<p><label for="ap-settings-file">' . esc_html__( 'Settings file (.json, at most 200 KB)', 'autopotamus' ) . '</label><br /><input type="file" id="ap-settings-file" name="settings_file" accept=".json,application/json" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Settings in the file replace the ones here. Provider keys, connected accounts and passwords are never in a file, so connect them again on this site. Autopilot, the weekly email, adverts, AdSense and the sign-up form are never switched on by a file.', 'autopotamus' ) . '</p>';
		Ui::toggle( 'confirm', false, __( 'Yes, replace my settings with the file', 'autopotamus' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Load settings', 'autopotamus' ) . '</button></p></form>';
	}
}
