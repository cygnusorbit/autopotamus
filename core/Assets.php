<?php
/**
 * Admin assets. Styles load only on Autopotamus screens.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public const TOKENS_HANDLE = 'autopotamus-tokens';

	/**
	 * Cache-busting version for a bundled file: plugin version plus the file's change time.
	 *
	 * @param string $rel Path inside the plugin, for example assets/css/wee-tokens.css.
	 */
	public static function ver( string $rel ): string {
		$file = AUTOPOTAMUS_DIR . $rel;
		return AUTOPOTAMUS_VERSION . ( is_readable( $file ) ? '.' . (string) filemtime( $file ) : '' );
	}

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * True on an Autopotamus admin screen (page slug "autopotamus" or "autopotamus-<page>").
	 */
	public static function is_screen(): bool {
		if ( ! is_admin() || ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
			return false;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 'autopotamus' === $page || 0 === strpos( $page, 'autopotamus-' );
	}

	/**
	 * Enqueue the token stylesheet on Autopotamus screens only.
	 */
	public static function enqueue(): void {
		if ( ! self::is_screen() ) {
			return;
		}
		wp_enqueue_style( self::TOKENS_HANDLE, AUTOPOTAMUS_URL . 'assets/css/wee-tokens.css', array(), self::ver( 'assets/css/wee-tokens.css' ) );
		wp_enqueue_style( 'autopotamus-shell', AUTOPOTAMUS_URL . 'assets/css/admin-shell.css', array( self::TOKENS_HANDLE ), self::ver( 'assets/css/admin-shell.css' ) );
		wp_enqueue_style( 'autopotamus-ui', AUTOPOTAMUS_URL . 'assets/css/admin-ui.css', array( self::TOKENS_HANDLE ), self::ver( 'assets/css/admin-ui.css' ) );
		wp_enqueue_script( 'autopotamus-shell', AUTOPOTAMUS_URL . 'assets/js/admin-shell.js', array(), self::ver( 'assets/js/admin-shell.js' ), true );
		wp_add_inline_script(
			'autopotamus-shell',
			'window.apShell = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'action'  => Admin\NavState::ACTION,
					'nonce'   => wp_create_nonce( Admin\NavState::ACTION ),
				)
			) . ';',
			'before'
		);
	}
}
