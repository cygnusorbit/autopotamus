<?php
/**
 * Screens as slots. A screen names its blocks and their classic order; the active skin's layout "screen-<id>" may place them differently.
 * Without a layout in the skin the blocks stack in the classic order, which is the markup the screen always had.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Layout;

defined( 'ABSPATH' ) || exit;

final class Screens {

	/** @var array<string,string[]> Block names of each screen, in classic order. */
	private static array $order = array();

	/** @var int Screens drawn so far in this request. */
	private static int $drawn = 0;

	/**
	 * Define the blocks of a screen and print it.
	 *
	 * @param string                $id     Screen id (lowercase letters, digits, underscore).
	 * @param array<string,callable> $blocks Block name => renderer, in classic order. A renderer receives (array $props, array $ctx).
	 * @param array                 $ctx    Extra context for the blocks.
	 * @param string[]|null         $default Names of the blocks the classic layout shows, in order (default: all of them).
	 */
	public static function render( string $id, array $blocks, array $ctx = array(), ?array $default = null ): void {
		if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $id ) ) {
			return;
		}
		self::define( $id, $blocks, $default );
		++self::$drawn;
		echo Renderer::slot( 'screen-' . $id, $ctx ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each block escapes its own output.
	}

	/**
	 * Register the blocks of a screen without printing it.
	 *
	 * @param string                 $id     Screen id.
	 * @param array<string,callable> $blocks Block name => renderer.
	 * @param string[]|null          $default Names of the blocks the classic layout shows, in order (default: all of them).
	 */
	public static function define( string $id, array $blocks, ?array $default = null ): void {
		self::$order[ $id ] = array();
		foreach ( $blocks as $name => $callback ) {
			$name = (string) $name;
			if ( is_callable( $callback ) && Components::register( $id . '.' . $name, $callback ) && ( null === $default || in_array( $name, $default, true ) ) ) {
				self::$order[ $id ][] = $id . '.' . $name;
			}
		}
		if ( null !== $default ) {
			$rank = array_flip( $default );
			usort(
				self::$order[ $id ],
				static function ( string $a, string $b ) use ( $rank, $id ): int {
					return ( $rank[ substr( $a, strlen( $id ) + 1 ) ] ?? 0 ) <=> ( $rank[ substr( $b, strlen( $id ) + 1 ) ] ?? 0 );
				}
			);
		}
	}

	/**
	 * Block names of a screen in classic order.
	 *
	 * @param string $id Screen id.
	 * @return string[]
	 */
	public static function blocks( string $id ): array {
		return self::$order[ $id ] ?? array();
	}

	/**
	 * How many screens were drawn so far in this request.
	 */
	public static function drawn(): int {
		return self::$drawn;
	}

	/**
	 * Forget everything (tests).
	 */
	public static function reset(): void {
		self::$order = array();
		self::$drawn = 0;
	}
}
