<?php
/**
 * Offers: the library of affiliate links, own offers and lead magnets. Stored in the autopotamus_offers table. Nothing here shows on the public site.
 * Archive is reversible (Restore). Every link is checked: http or https only, and an Amazon offer must be an Amazon address.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Offers {

	public const STATUSES = array( 'active', 'archived' );
	public const MAX      = 500;
	public const NAME_MAX = 120;
	public const URL_MAX  = 2000;

	/**
	 * Offer types.
	 *
	 * @return array<string,string>
	 */
	public static function kinds(): array {
		return array(
			'affiliate'   => __( 'Affiliate link', 'autopotamus' ),
			'own'         => __( 'Own offer', 'autopotamus' ),
			'lead_magnet' => __( 'Lead magnet', 'autopotamus' ),
		);
	}

	/**
	 * Clean and check a submitted offer. Returns the values to store, or an error that says what to fix.
	 *
	 * @param array $in name, kind, url, network, program, note.
	 * @return array<string,string>|\WP_Error
	 */
	public static function clean( array $in ) {
		$name = trim( mb_substr( sanitize_text_field( isset( $in['name'] ) && is_scalar( $in['name'] ) ? (string) $in['name'] : '' ), 0, self::NAME_MAX ) );
		$kind = isset( $in['kind'] ) && is_scalar( $in['kind'] ) ? (string) $in['kind'] : '';
		if ( '' === $name ) {
			return new \WP_Error( 'autopotamus_offer', __( 'Enter a name for the offer.', 'autopotamus' ) );
		}
		if ( ! isset( self::kinds()[ $kind ] ) ) {
			return new \WP_Error( 'autopotamus_offer', __( 'Choose what kind of offer this is.', 'autopotamus' ) );
		}
		$url = self::clean_url( isset( $in['url'] ) && is_scalar( $in['url'] ) ? (string) $in['url'] : '', $kind );
		if ( '' === $url ) {
			return new \WP_Error( 'autopotamus_offer', __( 'Enter a link that starts with https:// or http://. Own offers and lead magnets may also start with /.', 'autopotamus' ) );
		}
		$network = '';
		$program = '';
		if ( 'affiliate' === $kind ) {
			$network = isset( $in['network'] ) && is_scalar( $in['network'] ) ? sanitize_key( (string) $in['network'] ) : '';
			if ( ! Networks::get( $network ) ) {
				return new \WP_Error( 'autopotamus_offer', __( 'Choose the network this affiliate link belongs to.', 'autopotamus' ) );
			}
			if ( ! Networks::host_ok( $network, $url ) ) {
				return new \WP_Error( 'autopotamus_offer', __( 'That is not an Amazon address. If the link is right, choose Other network.', 'autopotamus' ) );
			}
			if ( 'other' === $network ) {
				$program = trim( mb_substr( sanitize_text_field( isset( $in['program'] ) && is_scalar( $in['program'] ) ? (string) $in['program'] : '' ), 0, 60 ) );
			}
		}
		return array(
			'name'    => $name,
			'kind'    => $kind,
			'network' => $network,
			'program' => $program,
			'url'     => $url,
			'note'    => trim( mb_substr( sanitize_text_field( isset( $in['note'] ) && is_scalar( $in['note'] ) ? (string) $in['note'] : '' ), 0, 255 ) ),
		);
	}

	/**
	 * A usable link, or an empty string. Own offers and lead magnets may be a path on this site.
	 *
	 * @param string $raw  Typed link.
	 * @param string $kind Offer kind.
	 */
	public static function clean_url( string $raw, string $kind ): string {
		$raw = trim( $raw );
		if ( '' === $raw || strlen( $raw ) > self::URL_MAX ) {
			return '';
		}
		if ( 'affiliate' !== $kind && 0 === strpos( $raw, '/' ) && 0 !== strpos( $raw, '//' ) ) {
			$raw = home_url( $raw );
		}
		$url = esc_url_raw( $raw, array( 'http', 'https' ) );
		return strlen( $url ) > self::URL_MAX ? '' : $url;
	}

	/**
	 * One offer by id, or null.
	 *
	 * @param int $id Offer id.
	 * @return array<string,string>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'offers' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Add an offer (id 0) or change one.
	 *
	 * @param int   $id Offer id, or 0 for a new offer.
	 * @param array $in Submitted values (see clean()).
	 * @return int|\WP_Error The id.
	 */
	public static function save( int $id, array $in ) {
		global $wpdb;
		$row = self::clean( $in );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( $id > 0 ) {
			if ( ! self::get( $id ) ) {
				return new \WP_Error( 'autopotamus_offer', __( 'That offer no longer exists.', 'autopotamus' ) );
			}
			$wpdb->update( Db::table( 'offers' ), $row, array( 'id' => $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $id;
		}
		if ( self::total( 'active' ) + self::total( 'archived' ) >= self::MAX ) {
			/* translators: %d: most offers. */
			return new \WP_Error( 'autopotamus_offer', sprintf( __( 'You can keep up to %d offers. Archive is not a delete, so remove old offers by editing them, or ask for a delete option.', 'autopotamus' ), self::MAX ) );
		}
		$ok = $wpdb->insert( Db::table( 'offers' ), array_merge( $row, array( 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'status' => 'active' ) ), array_merge( $formats, array( '%s', '%s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'autopotamus_offer', __( 'The offer could not be saved.', 'autopotamus' ) );
	}

	/**
	 * Archive or restore an offer.
	 *
	 * @param int    $id     Offer id.
	 * @param string $status active or archived.
	 */
	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) || ! self::get( $id ) ) {
			return false;
		}
		$wpdb->update( Db::table( 'offers' ), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Number of offers with a status.
	 *
	 * @param string $status active or archived.
	 */
	public static function total( string $status ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Db::table( 'offers' ), in_array( $status, self::STATUSES, true ) ? $status : 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * One page of offers with a status, newest first.
	 *
	 * @param string $status   active or archived.
	 * @param int    $page     Page number from 1.
	 * @param int    $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function page( string $status, int $page, int $per_page ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', Db::table( 'offers' ), in_array( $status, self::STATUSES, true ) ? $status : 'active', $per_page, max( 0, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts for the Analytics tab: active offers in total and by kind.
	 *
	 * @return array{active:int,archived:int,affiliate:int,own:int,lead_magnet:int}
	 */
	public static function summary(): array {
		global $wpdb;
		$out  = array(
			'active'      => 0,
			'archived'    => 0,
			'affiliate'   => 0,
			'own'         => 0,
			'lead_magnet' => 0,
		);
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, status, COUNT(*) AS n FROM %i GROUP BY kind, status', Db::table( 'offers' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin summary.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( 'active' === $row['status'] ) {
				$out['active'] += (int) $row['n'];
				if ( isset( $out[ $row['kind'] ] ) ) {
					$out[ $row['kind'] ] += (int) $row['n'];
				}
			} elseif ( 'archived' === $row['status'] ) {
				$out['archived'] += (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Active affiliate offers per network id.
	 *
	 * @return array<string,int>
	 */
	public static function count_by_network(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT network, COUNT(*) AS n FROM %i WHERE kind = 'affiliate' AND status = 'active' GROUP BY network", Db::table( 'offers' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin summary.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['network'] ] = (int) $row['n'];
		}
		return $out;
	}
}
