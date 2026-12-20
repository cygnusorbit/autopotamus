<?php
/**
 * Performance facts, read from this site: what Autopotamus adds to the public site, its scheduled jobs and its database size.
 * Read-only. Nothing is stored, sent or scheduled here.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Perf {

	/**
	 * Style rules added to the public site. Each is printed inline, only on a page that shows the feature, and no file is requested.
	 *
	 * @return array<int,array{0:string,1:string,2:bool}> Feature, when it loads, switched on.
	 */
	public static function front_end(): array {
		return array(
			array( __( 'Adverts', 'autopotamus' ), __( 'Single posts that show an advert', 'autopotamus' ), (bool) Settings::get( 'rev_adverts_on' ) ),
			array( __( 'AdSense units', 'autopotamus' ), __( 'Single posts that show an AdSense unit', 'autopotamus' ), (bool) Settings::get( 'rev_adsense_on' ) ),
			array( __( 'Sign-up form', 'autopotamus' ), __( 'Single posts after the text, and any page with the shortcode', 'autopotamus' ), (bool) Settings::get( 'leads_form_on' ) ),
		);
	}

	/**
	 * Scheduled jobs and the next time each runs (null when none is scheduled).
	 *
	 * @return array<int,array{0:string,1:string,2:?int}> Job, what it does, next run (Unix time).
	 */
	public static function jobs(): array {
		$jobs = array(
			array( __( 'Clean the Activity Log', 'autopotamus' ), Runs::CRON, __( 'Once a day: removes rows older than the retention period.', 'autopotamus' ) ),
			array( __( 'Clean old leads', 'autopotamus' ), Leads::CRON, __( 'Once a day, only while a retention period is set for leads.', 'autopotamus' ) ),
			array( __( 'Fetch Search Console data', 'autopotamus' ), SearchConsole::HOOK, __( 'Once a day, only while Search Console is connected.', 'autopotamus' ) ),
			array( __( 'Autopilot run', 'autopotamus' ), Autopilot::HOOK, __( 'Only while Autopilot is on.', 'autopotamus' ) ),
			array( __( 'Weekly email', 'autopotamus' ), WeeklyEmail::HOOK, __( 'Only while the weekly email is on.', 'autopotamus' ) ),
			array( __( 'Bulk writing check', 'autopotamus' ), Bulk::HOOK, __( 'Every hour, only while a bulk plan is on.', 'autopotamus' ) ),
			array( __( 'Email sending check', 'autopotamus' ), Sender::HOOK, __( 'Every minute, only while a campaign or welcome email is sending.', 'autopotamus' ) ),
			array( __( 'Social posting check', 'autopotamus' ), Social::HOOK, __( 'Every minute, only while a post is scheduled.', 'autopotamus' ) ),
		);
		$out = array();
		foreach ( $jobs as $job ) {
			$next  = wp_next_scheduled( $job[1] );
			$out[] = array( $job[0], $job[2], false === $next ? null : (int) $next );
		}
		return $out;
	}

	/**
	 * Size in bytes of all Autopotamus tables (data and indexes).
	 */
	public static function db_bytes(): int {
		global $wpdb;
		$bytes = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s AND table_name LIKE %s', DB_NAME, $wpdb->esc_like( $wpdb->prefix . 'autopotamus_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- owner-only screen, read-only size.
		return (int) $bytes;
	}
}
