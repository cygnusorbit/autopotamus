<?php
/**
 * Capabilities. One default today (administrators); user roles are not defined in the plan yet, so none are invented.
 * Add-ons and later patches change who may use an area through the autopotamus_cap_<area> filter.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Caps {

	public const DEFAULT_CAP = 'manage_options';

	/**
	 * Capability needed for an area ("admin" covers every screen and action for now).
	 *
	 * @param string $area Area name.
	 */
	public static function required( string $area = 'admin' ): string {
		$area = sanitize_key( $area );
		$cap  = apply_filters( 'autopotamus_cap_' . $area, self::DEFAULT_CAP );
		return is_string( $cap ) && '' !== $cap ? $cap : self::DEFAULT_CAP;
	}

	/**
	 * Whether the current user may use an area.
	 *
	 * @param string $area Area name.
	 */
	public static function can( string $area = 'admin' ): bool {
		return current_user_can( self::required( $area ) );
	}
}
