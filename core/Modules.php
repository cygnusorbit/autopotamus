<?php
/**
 * Module registry. Every module is off until the owner switches it on.
 *
 * A module definition:
 *   id (a-z, 0-9, underscore), name, api (must equal AUTOPOTAMUS_API_VERSION),
 *   min_core (version string), init (callable, runs on 'init' only when the module is on).
 *
 * Add-ons (including the separate Pro build) register on the 'autopotamus_register_modules' action.
 * Capability checks belong to the caller (admin screens, abilities), not to this class.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Modules {

	public const OPTION = 'autopotamus_modules';

	/** @var array<string,array> */
	private static array $defs = array();

	/** @var array<int,array{0:string,1:string}> Refused modules: name and reason. */
	private static array $refused = array();

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'run' ), 5 );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/**
	 * Why a definition cannot load, or null if it can.
	 *
	 * @param array $def Module definition.
	 */
	public static function check( array $def ): ?string {
		$id = isset( $def['id'] ) && is_string( $def['id'] ) ? $def['id'] : '';
		if ( ! preg_match( '/^[a-z][a-z0-9_]{1,30}$/', $id ) ) {
			return 'invalid module id';
		}
		if ( empty( $def['name'] ) || ! is_string( $def['name'] ) ) {
			return 'missing name';
		}
		if ( empty( $def['init'] ) || ! is_callable( $def['init'] ) ) {
			return 'init is not callable';
		}
		if ( ! isset( $def['api'] ) || (int) $def['api'] !== (int) AUTOPOTAMUS_API_VERSION ) {
			return 'built for extension API ' . (int) ( $def['api'] ?? 0 ) . ', core has ' . (int) AUTOPOTAMUS_API_VERSION;
		}
		$min = isset( $def['min_core'] ) && is_string( $def['min_core'] ) ? $def['min_core'] : '0.0.1';
		if ( version_compare( AUTOPOTAMUS_VERSION, $min, '<' ) ) {
			return 'needs Autopotamus ' . $min . ' or newer';
		}
		return null;
	}

	/**
	 * Register a module. Returns false (and records a notice) when it is refused; other modules keep working.
	 *
	 * @param array $def Module definition.
	 */
	public static function register( array $def ): bool {
		$reason = self::check( $def );
		if ( null === $reason && isset( self::$defs[ $def['id'] ] ) ) {
			$reason = 'a module with this id is already registered';
		}
		if ( null !== $reason ) {
			self::$refused[] = array( (string) ( $def['name'] ?? ( $def['id'] ?? 'unknown' ) ), $reason );
			return false;
		}
		self::$defs[ $def['id'] ] = $def;
		return true;
	}

	/**
	 * Let add-ons register, then start every module that is switched on.
	 */
	public static function run(): void {
		do_action( 'autopotamus_register_modules' );
		foreach ( self::$defs as $id => $def ) {
			if ( self::is_enabled( $id ) ) {
				call_user_func( $def['init'] );
			}
		}
		do_action( 'autopotamus_modules_ready' );
	}

	/**
	 * Registered module definitions, keyed by id.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		return self::$defs;
	}

	/**
	 * Registered module ids.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::$defs );
	}

	/**
	 * Whether a module is registered.
	 *
	 * @param string $id Module id.
	 */
	public static function has( string $id ): bool {
		return isset( self::$defs[ $id ] );
	}

	/**
	 * Whether the owner switched a module on. Off by default.
	 *
	 * @param string $id Module id.
	 */
	public static function is_enabled( string $id ): bool {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) && ! empty( $stored[ $id ] );
	}

	/**
	 * Switch a registered module on or off. Returns false for an unknown module.
	 *
	 * @param string $id Module id.
	 * @param bool   $on True to switch on.
	 */
	public static function set_enabled( string $id, bool $on ): bool {
		if ( ! self::has( $id ) ) {
			return false;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( $on ) {
			$stored[ $id ] = 1;
		} else {
			unset( $stored[ $id ] );
		}
		update_option( self::OPTION, $stored, false );
		return true;
	}

	/**
	 * Tell administrators about refused modules.
	 */
	public static function notices(): void {
		if ( ! self::$refused || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( self::$refused as $item ) {
			echo '<div class="notice notice-warning"><p>' . esc_html(
				sprintf(
					/* translators: 1: module name, 2: technical reason. */
					__( 'Autopotamus did not load the module "%1$s": %2$s.', 'autopotamus' ),
					$item[0],
					$item[1]
				)
			) . '</p></div>';
		}
	}
}
