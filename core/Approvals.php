<?php
/**
 * Approval requests: medium and high risk requests from REST, MCP or cron wait here until a person approves or rejects them.
 * The saved input stays in the site database for 90 days. Approve runs the saved request through Abilities::run_approved (permission, pause switch, version store, log).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Approvals {

	public const STATUSES = array( 'pending', 'approved', 'rejected', 'failed' );

	private const MAX_INPUT = 200000;

	/**
	 * Hook registration: old requests are cleaned up by the same daily job as the Activity Log.
	 */
	public static function init(): void {
		add_action( Runs::CRON, array( self::class, 'prune' ) );
	}

	/**
	 * Save a pending request. Returns its id, or 0 on failure.
	 *
	 * @param string $ability Ability id.
	 * @param array  $input   Input for the ability.
	 * @param string $source  rest, mcp or cron.
	 * @param int    $user_id Requesting user (0 for none).
	 * @param string $before  Short text of the current value, for the diff.
	 * @param string $after   Short text of the proposed value, for the diff.
	 */
	public static function create( string $ability, array $input, string $source, int $user_id, string $before, string $after ): int {
		global $wpdb;
		$json = wp_json_encode( $input );
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_INPUT ) {
			return 0;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'approvals' ),
			array(
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'ability'        => substr( sanitize_key( $ability ), 0, 64 ),
				'source'         => in_array( $source, Runs::SOURCES, true ) ? $source : 'rest',
				'user_id'        => $user_id,
				'input'          => $json,
				'preview_before' => mb_substr( $before, 0, 2000 ),
				'preview_after'  => mb_substr( $after, 0, 2000 ),
				'status'         => 'pending',
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One page of requests, newest first.
	 *
	 * @param string $status   One of STATUSES, or an empty string for all.
	 * @param int    $page     Page number from 1.
	 * @param int    $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function page( string $status, int $page, int $per_page ): array {
		global $wpdb;
		$offset = max( 0, ( max( 1, $page ) - 1 ) * $per_page );
		if ( in_array( $status, self::STATUSES, true ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', Db::table( 'approvals' ), $status, $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', Db::table( 'approvals' ), $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of requests with a status (or all).
	 *
	 * @param string $status One of STATUSES, or an empty string for all.
	 */
	public static function total( string $status ): int {
		global $wpdb;
		if ( in_array( $status, self::STATUSES, true ) ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Db::table( 'approvals' ), $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Db::table( 'approvals' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * Approve and run a pending request. The request is claimed first, so it can never run twice.
	 *
	 * @param int $id Request id.
	 * @return array|\WP_Error The ability's result.
	 */
	public static function approve( int $id ) {
		global $wpdb;
		$table = Db::table( 'approvals' );
		$row   = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'autopotamus_approval_missing', __( 'That request was not found. It may be older than 90 days.', 'autopotamus' ) );
		}
		$claimed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, decided_by = %d, decided_at = %s WHERE id = %d AND status = %s', $table, 'approved', get_current_user_id(), gmdate( 'Y-m-d H:i:s' ), $id, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( 1 !== (int) $claimed ) {
			return new \WP_Error( 'autopotamus_approval_done', __( 'That request was already decided.', 'autopotamus' ) );
		}
		$input  = json_decode( (string) $row['input'], true );
		$result = Abilities::run_approved( (string) $row['ability'], is_array( $input ) ? $input : array() );
		if ( is_wp_error( $result ) ) {
			$wpdb->update( $table, array( 'status' => 'failed', 'note' => mb_substr( $result->get_error_message(), 0, 255 ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}
		return $result;
	}

	/**
	 * Reject a pending request.
	 *
	 * @param int $id Request id.
	 * @return true|\WP_Error
	 */
	public static function reject( int $id ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, decided_by = %d, decided_at = %s WHERE id = %d AND status = %s', Db::table( 'approvals' ), 'rejected', get_current_user_id(), gmdate( 'Y-m-d H:i:s' ), $id, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( 1 !== (int) $done ) {
			return new \WP_Error( 'autopotamus_approval_done', __( 'That request was not found or was already decided.', 'autopotamus' ) );
		}
		return true;
	}

	/**
	 * Delete requests older than the retention period (default 90 days; 0 or less keeps everything).
	 */
	public static function prune(): void {
		global $wpdb;
		$days = (int) apply_filters( 'autopotamus_approvals_retention_days', 90 );
		if ( $days < 1 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Db::table( 'approvals' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, retention clean-up.
	}
}
