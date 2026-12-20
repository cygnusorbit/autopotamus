<?php
/**
 * Autoloader: namespace Autopotamus\Core\Admin\Menu maps to core/admin/Menu.php.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	/**
	 * Register the autoloader for the Autopotamus\ namespace.
	 *
	 * @param string $base Plugin directory with trailing slash.
	 */
	public static function register( string $base ): void {
		$prefix = 'Autopotamus\\';
		spl_autoload_register(
			static function ( string $class_name ) use ( $base, $prefix ): void {
				if ( 0 !== strpos( $class_name, $prefix ) ) {
					return;
				}
				$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
				$file  = array_pop( $parts ) . '.php';
				$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
				$path  = $base . $dir . $file;
				if ( is_readable( $path ) ) {
					require_once $path;
				}
			}
		);
	}
}
