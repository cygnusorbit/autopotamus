<?php
/**
 * Remembers which sidebar groups a user closed (user meta, per user). Saved through one AJAX action:
 * nonce, capability check, and every value checked against the known group ids.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;

defined( 'ABSPATH' ) || exit;

final class NavState {

	public const ACTION = 'autopotamus_nav_state';
	public const META   = 'autopotamus_nav_closed';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Group ids the current user closed, limited to groups that exist.
	 *
	 * @return string[]
	 */
	public static function closed(): array {
		$stored = get_user_meta( get_current_user_id(), self::META, true );
		return self::clean( $stored );
	}

	/**
	 * Keep only known group ids.
	 *
	 * @param mixed $raw Submitted or stored value.
	 * @return string[]
	 */
	public static function clean( $raw ): array {
		$known = array_keys( Menu::groups() );
		$out   = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id ) {
			$id = is_string( $id ) ? sanitize_key( $id ) : '';
			if ( '' !== $id && in_array( $id, $known, true ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * AJAX handler.
	 */
	public static function save(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! Caps::can( 'admin' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$raw = isset( $_POST['closed'] ) ? map_deep( wp_unslash( $_POST['closed'] ), 'sanitize_key' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above by check_ajax_referer().
		update_user_meta( get_current_user_id(), self::META, self::clean( $raw ) );
		wp_send_json_success();
	}
}
