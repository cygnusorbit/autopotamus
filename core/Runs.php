<?php
/**
 * Activity log storage (table autopotamus_runs). Metadata only: never prompts, article text, keys or visitor data.
 * cost_micro is millionths of one US dollar, so money is stored as an integer.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Runs {

	public const CRON     = 'autopotamus_prune_runs';
	public const SOURCES  = array( 'admin', 'rest', 'mcp', 'cron', 'bulk' );
	public const STATUSES = array( 'ok', 'error', 'denied', 'pending_approval' );

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::CRON, array( self::class, 'prune' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Make sure the daily clean-up is scheduled.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Add one row. Returns the new id, or 0 on failure.
	 *
	 * @param array $row Fields: ability, source, user_id, status, summary, provider, tokens_in, tokens_out, cost_micro, duration_ms, error.
	 */
	public static function record( array $row ): int {
		global $wpdb;
		$source = isset( $row['source'] ) && in_array( $row['source'], self::SOURCES, true ) ? $row['source'] : 'admin';
		$status = isset( $row['status'] ) && in_array( $row['status'], self::STATUSES, true ) ? $row['status'] : 'error';
		$data   = array(
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			'ability'     => substr( sanitize_key( (string) ( $row['ability'] ?? '' ) ), 0, 64 ),
			'source'      => $source,
			'user_id'     => absint( $row['user_id'] ?? 0 ),
			'status'      => $status,
			'summary'     => substr( sanitize_text_field( (string) ( $row['summary'] ?? '' ) ), 0, 255 ),
			'provider'    => substr( sanitize_key( (string) ( $row['provider'] ?? '' ) ), 0, 32 ),
			'tokens_in'   => absint( $row['tokens_in'] ?? 0 ),
			'tokens_out'  => absint( $row['tokens_out'] ?? 0 ),
			'cost_micro'  => absint( $row['cost_micro'] ?? 0 ),
			'duration_ms' => absint( $row['duration_ms'] ?? 0 ),
			'error'       => substr( sanitize_text_field( (string) ( $row['error'] ?? '' ) ), 0, 255 ),
		);
		$ok     = $wpdb->insert( Db::table( 'runs' ), $data, array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		if ( 'ok' !== $status && 'pending_approval' !== $status ) {
			Log::add( 'error' === $status ? 'error' : 'warning', 'ai', ( '' !== $data['ability'] ? $data['ability'] : 'run' ) . ': ' . ( '' !== $data['error'] ? $data['error'] : $status ) );
		}
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One page of rows, newest first.
	 *
	 * @param int $page     Page number from 1.
	 * @param int $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function page( int $page, int $per_page ): array {
		global $wpdb;
		$offset = max( 0, ( max( 1, $page ) - 1 ) * $per_page );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', Db::table( 'runs' ), $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of rows.
	 */
	public static function total(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Db::table( 'runs' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * Sum of recorded cost (micro-dollars) for rows created at or after a time.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 */
	public static function cost_since( string $since ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(cost_micro),0) FROM %i WHERE created_at >= %s', Db::table( 'runs' ), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, budget check.
	}

	/**
	 * Sum of recorded cost (micro-dollars) of one action for rows created at or after a time.
	 *
	 * @param string $since   UTC datetime, Y-m-d H:i:s.
	 * @param string $ability Action id.
	 */
	public static function cost_since_ability( string $since, string $ability ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(cost_micro),0) FROM %i WHERE created_at >= %s AND ability = %s', Db::table( 'runs' ), $since, $ability ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, module cap check.
	}

	/**
	 * AI calls (rows with a provider) grouped by provider since a time: calls, tokens and cost.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 * @return array<int,array<string,string>> Rows with provider, calls, tokens_in, tokens_out, cost.
	 */
	public static function usage_by_provider( string $since ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT provider, COUNT(*) AS calls, COALESCE(SUM(tokens_in),0) AS tokens_in, COALESCE(SUM(tokens_out),0) AS tokens_out, COALESCE(SUM(cost_micro),0) AS cost FROM %i WHERE created_at >= %s AND provider <> '' GROUP BY provider ORDER BY cost DESC", Db::table( 'runs' ), $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, usage report.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * AI calls (rows with a provider) grouped by action since a time: calls, tokens and cost.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 * @return array<int,array<string,string>> Rows with ability, calls, tokens_in, tokens_out, cost.
	 */
	public static function usage_by_ability( string $since ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ability, COUNT(*) AS calls, COALESCE(SUM(tokens_in),0) AS tokens_in, COALESCE(SUM(tokens_out),0) AS tokens_out, COALESCE(SUM(cost_micro),0) AS cost FROM %i WHERE created_at >= %s AND provider <> '' GROUP BY ability ORDER BY cost DESC", Db::table( 'runs' ), $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, usage report.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The latest AI calls (rows with a provider), newest first.
	 *
	 * @param int $limit Most rows.
	 * @return array<int,array<string,string>>
	 */
	public static function ai_recent( int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE provider <> '' ORDER BY id DESC LIMIT %d", Db::table( 'runs' ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, usage report.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One page of writing runs (AI Writer and Refresh), newest first.
	 *
	 * @param int $page     Page number from 1.
	 * @param int $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function page_writing( int $page, int $per_page ): array {
		global $wpdb;
		$offset = max( 0, ( max( 1, $page ) - 1 ) * $per_page );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ability IN ('generate_article','refresh_propose','draft_save','draft_publish') ORDER BY id DESC LIMIT %d OFFSET %d", Db::table( 'runs' ), $per_page, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of writing runs (AI Writer and Refresh).
	 */
	public static function total_writing(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ability IN ('generate_article','refresh_propose','draft_save','draft_publish')", Db::table( 'runs' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * Cost and call count per UTC day for the last $days days, keyed by Y-m-d. Only days with rows are present.
	 *
	 * @param int $days Number of days.
	 * @param int $now  Unix time.
	 * @return array<string,array{calls:int,cost_micro:int}>
	 */
	public static function daily( int $days, int $now ): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d 00:00:00', $now - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(created_at) AS d, COUNT(*) AS calls, COALESCE(SUM(cost_micro),0) AS cost FROM %i WHERE created_at >= %s GROUP BY DATE(created_at)', Db::table( 'runs' ), $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, dashboard summary.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['d'] ] = array(
				'calls'      => (int) $row['calls'],
				'cost_micro' => (int) $row['cost'],
			);
		}
		return $out;
	}

	/**
	 * Autopilot article requests (queued or written) created at or after a time.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 */
	public static function count_autopilot_since( string $since ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND source = 'cron' AND ability = 'generate_article' AND status IN ('ok','pending_approval')", Db::table( 'runs' ), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, Autopilot weekly limit.
	}

	/**
	 * Successful rows created at or after a time, newest first.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 * @param int    $limit Most rows to return.
	 * @return array<int,array<string,string>>
	 */
	public static function ok_since( string $since, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE created_at >= %s AND status = 'ok' ORDER BY id DESC LIMIT %d", Db::table( 'runs' ), $since, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, weekly summary.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of rows that used an AI provider, created at or after a time.
	 *
	 * @param string $since UTC datetime, Y-m-d H:i:s.
	 */
	public static function count_ai_since( string $since ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND provider <> ''", Db::table( 'runs' ), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, dashboard summary.
	}

	/**
	 * Delete rows older than the retention period (Settings > Data and Privacy, default 90 days; 0 keeps everything).
	 */
	public static function prune(): void {
		global $wpdb;
		$days = (int) apply_filters( 'autopotamus_runs_retention_days', (int) Settings::get( 'runs_retention_days' ) );
		if ( $days < 1 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Db::table( 'runs' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, retention clean-up.
	}
}
