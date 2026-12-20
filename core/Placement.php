<?php
/**
 * Smart Placement: a test of two paragraph positions for one slot. Posts are split by post number, so a post always shows the same position
 * (cache-safe). Counts come from the opt-in advert counts. A winner needs enough views in both positions and a clear difference. Nothing changes until the owner applies it.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Placement {

	public const OPTION    = 'autopotamus_placement_tests';
	public const MIN_VIEWS = 200;
	public const Z_LIMIT   = 1.96;

	/**
	 * Running tests: slot id => array( para_b, started ). Only slots that still exist, show after a paragraph and have a valid B position.
	 *
	 * @return array<string,array{para_b:int,started:string}>
	 */
	public static function tests(): array {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		$slots = Adverts::slots();
		foreach ( $raw as $id => $test ) {
			$id = sanitize_key( (string) $id );
			if ( ! is_array( $test ) || ! isset( $slots[ $id ] ) || 'after_paragraph' !== $slots[ $id ]['place'] ) {
				continue;
			}
			$b    = absint( $test['para_b'] ?? 0 );
			$date = isset( $test['started'] ) && is_string( $test['started'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $test['started'] ) ? $test['started'] : '';
			if ( $b < 2 || $b > 20 || (int) $slots[ $id ]['para'] === $b || '' === $date ) {
				continue;
			}
			$out[ $id ] = array(
				'para_b'  => $b,
				'started' => $date,
			);
		}
		return $out;
	}

	/**
	 * How many tests may run at once. One by default; an add-on can raise it with the autopotamus_placement_max_tests filter.
	 */
	public static function max_tests(): int {
		return max( 1, (int) apply_filters( 'autopotamus_placement_max_tests', 1 ) );
	}

	/**
	 * Is a test running for this slot?
	 *
	 * @param string $slot Slot id.
	 */
	public static function running( string $slot ): bool {
		return isset( self::tests()[ $slot ] );
	}

	/**
	 * Which position a post shows: "a" (the slot's own paragraph) or "b". The same post always gets the same answer.
	 *
	 * @param string $slot    Slot id.
	 * @param int    $post_id Post id.
	 */
	public static function variant( string $slot, int $post_id ): string {
		return 1 === ( (int) sprintf( '%u', crc32( $post_id . '|' . $slot ) ) % 2 ) ? 'b' : 'a';
	}

	/**
	 * Start a test.
	 *
	 * @param string $slot   Slot id.
	 * @param int    $para_b Position B: paragraph number 2 to 20.
	 * @return true|\WP_Error
	 */
	public static function start( string $slot, int $para_b ) {
		if ( count( self::tests() ) >= self::max_tests() && ! isset( self::tests()[ $slot ] ) ) {
			return new \WP_Error( 'autopotamus_placement', __( 'This site runs one test at a time. Stop or finish the running test first.', 'autopotamus' ) );
		}
		$slots = Adverts::slots();
		if ( ! isset( $slots[ $slot ] ) || 'after_paragraph' !== $slots[ $slot ]['place'] ) {
			return new \WP_Error( 'autopotamus_placement', __( 'Choose a slot that shows after a paragraph.', 'autopotamus' ) );
		}
		if ( ! AdvertStats::enabled() ) {
			return new \WP_Error( 'autopotamus_placement', __( 'A test needs the counts. Switch on adverts and "Count views and clicks on adverts" in Revenue Settings first.', 'autopotamus' ) );
		}
		if ( $para_b < 2 || $para_b > 20 ) {
			return new \WP_Error( 'autopotamus_placement', __( 'Choose a paragraph number from 2 to 20 for position B.', 'autopotamus' ) );
		}
		if ( (int) $slots[ $slot ]['para'] === $para_b ) {
			return new \WP_Error( 'autopotamus_placement', __( 'Position B must be a different paragraph from the slot\'s own paragraph.', 'autopotamus' ) );
		}
		$tests = self::tests();
		if ( isset( $tests[ $slot ] ) ) {
			return new \WP_Error( 'autopotamus_placement', __( 'This slot already has a test. Stop it first.', 'autopotamus' ) );
		}
		$tests[ $slot ] = array(
			'para_b'  => $para_b,
			'started' => gmdate( 'Y-m-d' ),
		);
		update_option( self::OPTION, $tests, false );
		return true;
	}

	/**
	 * Stop a test and keep the slot as it is.
	 *
	 * @param string $slot Slot id.
	 */
	public static function stop( string $slot ): bool {
		$tests = self::tests();
		if ( ! isset( $tests[ $slot ] ) ) {
			return false;
		}
		unset( $tests[ $slot ] );
		update_option( self::OPTION, $tests, false );
		return true;
	}

	/**
	 * Use the winning position and end the test.
	 *
	 * @param string $slot Slot id.
	 * @return string|\WP_Error The winning position, "a" or "b".
	 */
	public static function apply( string $slot ) {
		$tests = self::tests();
		if ( ! isset( $tests[ $slot ] ) ) {
			return new \WP_Error( 'autopotamus_placement', __( 'That test no longer exists.', 'autopotamus' ) );
		}
		$res    = self::result( $slot );
		$para_a = (int) ( Adverts::slots()[ $slot ]['para'] ?? 0 );
		if ( 'winner' !== $res['status'] ) {
			return new \WP_Error( 'autopotamus_placement', __( 'There is no clear winner yet.', 'autopotamus' ) );
		}
		if ( 'b' === $res['winner'] ) {
			$slots = Adverts::slots();
			$saved = Adverts::save_slot(
				$slot,
				array(
					'name'  => $slots[ $slot ]['name'],
					'place' => $slots[ $slot ]['place'],
					'para'  => $tests[ $slot ]['para_b'],
					'group' => $slots[ $slot ]['group'],
					'on'    => $slots[ $slot ]['on'],
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		$test = $tests[ $slot ];
		self::stop( $slot );
		do_action( 'autopotamus_placement_applied', $slot, $res, $test, $para_a );
		return $res['winner'];
	}

	/**
	 * Where a test stands.
	 *
	 * @param string $slot Slot id.
	 * @return array{a:array{views:int,clicks:int},b:array{views:int,clicks:int},status:string,winner:string}
	 */
	public static function result( string $slot ): array {
		$tests = self::tests();
		$since = isset( $tests[ $slot ] ) ? $tests[ $slot ]['started'] : gmdate( 'Y-m-d' );
		$a     = AdvertStats::totals( $slot . '_a', $since );
		$b     = AdvertStats::totals( $slot . '_b', $since );
		return array_merge(
			array(
				'a' => $a,
				'b' => $b,
			),
			self::compare( $a, $b )
		);
	}

	/**
	 * Compare two positions. Both need MIN_VIEWS views; a winner needs a two-proportion z score of at least Z_LIMIT (about 95% sure).
	 *
	 * @param array{views:int,clicks:int} $a Position A totals.
	 * @param array{views:int,clicks:int} $b Position B totals.
	 * @return array{status:string,winner:string}
	 */
	public static function compare( array $a, array $b ): array {
		$va = (int) $a['views'];
		$vb = (int) $b['views'];
		$ca = (int) $a['clicks'];
		$cb = (int) $b['clicks'];
		if ( $va < self::MIN_VIEWS || $vb < self::MIN_VIEWS ) {
			return array(
				'status' => 'collecting',
				'winner' => '',
			);
		}
		$pool = ( $ca + $cb ) / ( $va + $vb );
		$se   = sqrt( $pool * ( 1 - $pool ) * ( 1 / $va + 1 / $vb ) );
		if ( $se <= 0 ) {
			return array(
				'status' => 'no_clear',
				'winner' => '',
			);
		}
		$z = ( $cb / $vb - $ca / $va ) / $se;
		if ( abs( $z ) >= self::Z_LIMIT ) {
			return array(
				'status' => 'winner',
				'winner' => $z > 0 ? 'b' : 'a',
			);
		}
		return array(
			'status' => 'no_clear',
			'winner' => '',
		);
	}

	/**
	 * Readable name of a counted slot key such as "sabc123_b".
	 *
	 * @param string               $key   Key as stored.
	 * @param array<string,array> $slots Slots.
	 */
	public static function label( string $key, array $slots ): string {
		if ( isset( $slots[ $key ] ) ) {
			return (string) $slots[ $key ]['name'];
		}
		if ( 1 === preg_match( '/^(.+)_([ab])$/', $key, $m ) && isset( $slots[ $m[1] ] ) ) {
			/* translators: 1: slot name, 2: A or B. */
			return sprintf( __( '%1$s (position %2$s)', 'autopotamus' ), (string) $slots[ $m[1] ]['name'], strtoupper( $m[2] ) );
		}
		return $key;
	}
}
