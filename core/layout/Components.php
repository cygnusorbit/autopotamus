<?php
/**
 * Registry of components a layout can place. Modules register theirs on 'init'.
 * A renderer callback receives (array $props, array $ctx) and prints or returns escaped HTML.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Layout;

defined( 'ABSPATH' ) || exit;

final class Components {

	/** @var array<string,callable> */
	private static array $registry = array();

	/**
	 * Register a component. Names look like "shell.nav".
	 *
	 * @param string   $name     Component name.
	 * @param callable $callback Renderer.
	 */
	public static function register( string $name, callable $callback ): bool {
		if ( ! preg_match( '/^[a-z0-9_]+\.[a-z0-9_]+$/', $name ) ) {
			return false;
		}
		self::$registry[ $name ] = $callback;
		return true;
	}

	/**
	 * Whether a component exists.
	 *
	 * @param string $name Component name.
	 */
	public static function has( string $name ): bool {
		return isset( self::$registry[ $name ] );
	}

	/**
	 * Registered names.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_keys( self::$registry );
	}

	/**
	 * Render a component. Unknown names render nothing.
	 *
	 * @param string $name  Component name.
	 * @param array  $props Props from the layout.
	 * @param array  $ctx   Render context (module, args, sample).
	 */
	public static function render( string $name, array $props, array $ctx ): string {
		if ( ! isset( self::$registry[ $name ] ) ) {
			return '';
		}
		ob_start();
		$returned = call_user_func( self::$registry[ $name ], $props, $ctx );
		$printed  = (string) ob_get_clean();
		return $printed . ( is_string( $returned ) ? $returned : '' );
	}

	/**
	 * Forget everything (tests).
	 */
	public static function reset(): void {
		self::$registry = array();
	}
}
