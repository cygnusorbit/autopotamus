<?php
/**
 * Lists and tags of contacts. One table holds both (kind list or tag); a second table links contacts to them.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Terms {

	public const NAME_MAX      = 60;
	public const DESC_MAX      = 255;
	public const MAX_PER_KIND  = 200;

	/**
	 * The two kinds.
	 *
	 * @return array<string,string>
	 */
	public static function kinds(): array {
		return array(
			'list' => __( 'List', 'autopotamus' ),
			'tag'  => __( 'Tag', 'autopotamus' ),
		);
	}

	/**
	 * All lists or all tags with the number of contacts in each, by name.
	 *
	 * @param string $kind list or tag.
	 * @return array<int,array>
	 */
	public static function all( string $kind ): array {
		global $wpdb;
		if ( ! isset( self::kinds()[ $kind ] ) ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT t.id, t.name, t.description, COUNT(m.lead_id) AS c FROM %i t LEFT JOIN %i m ON m.term_id = t.id WHERE t.kind = %s GROUP BY t.id, t.name, t.description ORDER BY t.name ASC', Db::table( 'terms' ), Db::table( 'term_map' ), $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( 'id' => (int) $row['id'], 'name' => (string) $row['name'], 'description' => (string) $row['description'], 'count' => (int) $row['c'] );
		}
		return $out;
	}

	/**
	 * One list or tag, or null.
	 *
	 * @param int $id Term id.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'terms' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Add (id 0) or change a list or tag. Returns the id, or a WP_Error: empty, exists, limit, db.
	 *
	 * @param string $kind list or tag.
	 * @param int    $id   Term id, or 0 for a new one.
	 * @param string $name Name.
	 * @param string $desc Description.
	 * @return int|\WP_Error
	 */
	public static function save( string $kind, int $id, string $name, string $desc ) {
		global $wpdb;
		if ( ! isset( self::kinds()[ $kind ] ) ) {
			return new \WP_Error( 'kind', __( 'Unknown kind.', 'autopotamus' ) );
		}
		$name = Leads::cut( trim( sanitize_text_field( $name ) ), self::NAME_MAX );
		$desc = Leads::cut( sanitize_text_field( $desc ), self::DESC_MAX );
		if ( '' === $name ) {
			return new \WP_Error( 'empty', __( 'Please type a name.', 'autopotamus' ) );
		}
		$table = Db::table( 'terms' );
		$dupe  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND name = %s AND id <> %d', $table, $kind, $name, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $dupe > 0 ) {
			return new \WP_Error( 'exists', __( 'That name is already used.', 'autopotamus' ) );
		}
		if ( $id > 0 ) {
			$current = self::get( $id );
			if ( null === $current || $current['kind'] !== $kind ) {
				return new \WP_Error( 'db', __( 'That item no longer exists.', 'autopotamus' ) );
			}
			$wpdb->update( $table, array( 'name' => $name, 'description' => $desc ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $id;
		}
		$have = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s', $table, $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $have >= self::MAX_PER_KIND ) {
			return new \WP_Error( 'limit', __( 'The limit of 200 is reached. Delete one first.', 'autopotamus' ) );
		}
		$ok = $wpdb->insert( $table, array( 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'kind' => $kind, 'name' => $name, 'description' => $desc ), array( '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'db', __( 'It could not be saved.', 'autopotamus' ) );
	}

	/**
	 * Delete a list or tag. Contacts stay; only the link goes.
	 *
	 * @param int $id Term id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		if ( null === self::get( $id ) ) {
			return false;
		}
		$wpdb->delete( Db::table( 'term_map' ), array( 'term_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$res = $wpdb->delete( Db::table( 'terms' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_int( $res ) && $res > 0;
	}

	/**
	 * Lists or tags of several contacts at once.
	 *
	 * @param int[]  $lead_ids Contact ids.
	 * @param string $kind     list or tag.
	 * @return array<int,array<int,string>> Contact id to (term id to name).
	 */
	public static function names_for_leads( array $lead_ids, string $kind ): array {
		global $wpdb;
		$lead_ids = array_values( array_filter( array_map( 'absint', $lead_ids ) ) );
		if ( ! $lead_ids || ! isset( self::kinds()[ $kind ] ) ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.lead_id, t.id, t.name FROM %i m INNER JOIN %i t ON t.id = m.term_id WHERE t.kind = %s AND m.lead_id IN ({$marks}) ORDER BY t.name ASC", array_merge( array( Db::table( 'term_map' ), Db::table( 'terms' ), $kind ), $lead_ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables; the marks are only %d.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['lead_id'] ][ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}

	/**
	 * Term ids of one contact.
	 *
	 * @param int    $lead_id Contact id.
	 * @param string $kind    list or tag.
	 * @return int[]
	 */
	public static function ids_for_lead( int $lead_id, string $kind ): array {
		$all = self::names_for_leads( array( $lead_id ), $kind );
		return isset( $all[ $lead_id ] ) ? array_keys( $all[ $lead_id ] ) : array();
	}

	/**
	 * Replace the lists (or tags) of a contact. Ids of another kind or that do not exist are ignored.
	 *
	 * @param int    $lead_id  Contact id.
	 * @param string $kind     list or tag.
	 * @param int[]  $term_ids Wanted term ids.
	 */
	public static function set_for_lead( int $lead_id, string $kind, array $term_ids ): void {
		global $wpdb;
		if ( $lead_id <= 0 || ! isset( self::kinds()[ $kind ] ) ) {
			return;
		}
		$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
		$valid    = array();
		if ( $term_ids ) {
			$marks = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
			$found = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE kind = %s AND id IN ({$marks})", array_merge( array( Db::table( 'terms' ), $kind ), $term_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; the marks are only %d.
			$valid = array_map( 'intval', is_array( $found ) ? $found : array() );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE m FROM %i m INNER JOIN %i t ON t.id = m.term_id WHERE m.lead_id = %d AND t.kind = %s', Db::table( 'term_map' ), Db::table( 'terms' ), $lead_id, $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables.
		foreach ( $valid as $term_id ) {
			$wpdb->insert( Db::table( 'term_map' ), array( 'lead_id' => $lead_id, 'term_id' => $term_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}
	}

	/**
	 * Remove every link of a contact (used before the contact is deleted).
	 *
	 * @param int $lead_id Contact id.
	 */
	public static function remove_lead( int $lead_id ): void {
		global $wpdb;
		$wpdb->delete( Db::table( 'term_map' ), array( 'lead_id' => $lead_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}
}
