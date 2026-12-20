<?php
/**
 * Segments: saved filters of Contacts (subscription status, one list or tag, search text). Kept in one option; the count is worked out when shown.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Segments {

	public const OPTION   = 'autopotamus_segments';
	public const MAX      = 20;
	public const NAME_MAX = 60;

	/**
	 * All segments: id to name, sub, term, q.
	 *
	 * @return array<string,array{name:string,sub:string,term:int,q:string}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $seg ) {
			if ( is_string( $id ) && is_array( $seg ) && isset( $seg['name'] ) ) {
				$out[ $id ] = array(
					'name' => (string) $seg['name'],
					'sub'  => isset( $seg['sub'] ) ? (string) $seg['sub'] : '',
					'term' => isset( $seg['term'] ) ? absint( $seg['term'] ) : 0,
					'q'    => isset( $seg['q'] ) ? (string) $seg['q'] : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Save a segment. Returns its id, or a WP_Error: name, empty, limit.
	 *
	 * @param string $name Name.
	 * @param string $sub  Subscription status or empty.
	 * @param int    $term List or tag id, or 0.
	 * @param string $q    Search text.
	 * @return string|\WP_Error
	 */
	public static function save( string $name, string $sub, int $term, string $q ) {
		$name = Leads::cut( trim( sanitize_text_field( $name ) ), self::NAME_MAX );
		$sub  = isset( Leads::sub_statuses()[ $sub ] ) ? $sub : '';
		$term = ( $term > 0 && null !== Terms::get( $term ) ) ? $term : 0;
		$q    = Leads::cut( trim( sanitize_text_field( $q ) ), 80 );
		if ( '' === $name ) {
			return new \WP_Error( 'name', __( 'Please type a name for the segment.', 'autopotamus' ) );
		}
		if ( '' === $sub && 0 === $term && '' === $q ) {
			return new \WP_Error( 'empty', __( 'Choose at least one filter for the segment.', 'autopotamus' ) );
		}
		$all = self::all();
		if ( count( $all ) >= self::MAX ) {
			return new \WP_Error( 'limit', __( 'The limit of 20 segments is reached. Delete one first.', 'autopotamus' ) );
		}
		$id         = 's' . substr( md5( $name . microtime() ), 0, 8 );
		$all[ $id ] = array( 'name' => $name, 'sub' => $sub, 'term' => $term, 'q' => $q );
		update_option( self::OPTION, $all, false );
		return $id;
	}

	/**
	 * Delete a segment.
	 *
	 * @param string $id Segment id.
	 */
	public static function delete( string $id ): bool {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
		return true;
	}
}
