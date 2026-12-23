<?php
/**
 * Admin assets. Styles load only on Autopotamus screens, except the small menu stylesheet.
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
	 * @param string $rel Path inside the plugin, for example assets/css/admin-ui.css.
	 */
	public static function ver( string $rel ): string {
		$file = AUTOPOTAMUS_DIR . $rel;
		return AUTOPOTAMUS_VERSION . ( is_readable( $file ) ? '.' . (string) filemtime( $file ) : '' );
	}

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_menu' ) );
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
	 * The hidden submenu rows (module screens) are hidden on every admin page, because WordPress prints the menu there. The stylesheet holds no colours.
	 */
	public static function enqueue_menu(): void {
		wp_enqueue_style( 'autopotamus-menu', AUTOPOTAMUS_URL . 'assets/css/admin-menu.css', array(), self::ver( 'assets/css/admin-menu.css' ) );
	}

	/**
	 * Enqueue the skin tokens and the admin styles on Autopotamus screens only.
	 */
	public static function enqueue(): void {
		if ( ! self::is_screen() ) {
			return;
		}
		// The tokens come from the skin engine (core/skins) as inline CSS on an empty handle; the other styles depend on this handle.
		wp_register_style( self::TOKENS_HANDLE, false, array(), AUTOPOTAMUS_VERSION );
		wp_enqueue_style( self::TOKENS_HANDLE );
		wp_add_inline_style( self::TOKENS_HANDLE, Skins\Skin::css() );
		wp_enqueue_style( 'autopotamus-shell', AUTOPOTAMUS_URL . 'assets/css/admin-shell.css', array( self::TOKENS_HANDLE ), self::ver( 'assets/css/admin-shell.css' ) );
		wp_enqueue_style( 'autopotamus-ui', AUTOPOTAMUS_URL . 'assets/css/admin-ui.css', array( self::TOKENS_HANDLE ), self::ver( 'assets/css/admin-ui.css' ) );
		wp_enqueue_script( 'autopotamus-shell', AUTOPOTAMUS_URL . 'assets/js/admin-shell.js', array(), self::ver( 'assets/js/admin-shell.js' ), true );
	}
}
