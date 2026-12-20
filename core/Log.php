<?php
/**
 * Debug log: the latest 300 problems, kept only while WP_DEBUG is on. Nothing leaves the site.
 * Messages are cut short and long key-like strings are hidden, so a key that ends up in an error text is not kept.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Log {

	public const OPTION = 'autopotamus_debug_log';
	public const MAX    = 300;
	public const LEVELS = array( 'error', 'warning', 'info' );

	/**
	 * Whether the log is on (WP_DEBUG).
	 */
	public static function enabled(): bool {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Hide long key-like strings (32 or more letters, digits, dashes or underscores in a row).
	 *
	 * @param string $text Text.
	 */
	public static function scrub( string $text ): string {
		return (string) preg_replace( '/[A-Za-z0-9_\-]{32,}/', '[hidden]', $text );
	}

	/**
	 * Add one entry (does nothing while WP_DEBUG is off).
	 *
	 * @param string $level   error, warning or info.
	 * @param string $module  Module id, for example ai, leads or social.
	 * @param string $message What happened.
	 */
	public static function add( string $level, string $module, string $message ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		array_unshift(
			$all,
			array(
				'at'      => gmdate( 'Y-m-d H:i:s' ),
				'level'   => in_array( $level, self::LEVELS, true ) ? $level : 'info',
				'module'  => substr( sanitize_key( $module ), 0, 24 ),
				'message' => Leads::cut( self::scrub( sanitize_text_field( $message ) ), 300 ),
			)
		);
		update_option( self::OPTION, array_slice( $all, 0, self::MAX ), false );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array<int,array{at:string,level:string,module:string,message:string}>
	 */
	public static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Remove every entry.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
