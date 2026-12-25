<?php
/**
 * Uninstall: keeps everything unless the owner switched on "delete data" in Settings. Content and tables are added here only when a patch creates them.
 *
 * @package Autopotamus
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'autopotamus_autopilot' );
wp_clear_scheduled_hook( 'autopotamus_weekly_email' );
wp_clear_scheduled_hook( 'autopotamus_gsc_daily' );
wp_clear_scheduled_hook( 'autopotamus_leads_prune' );
wp_clear_scheduled_hook( 'autopotamus_mail_tick' );
wp_clear_scheduled_hook( 'autopotamus_social_tick' );
wp_clear_scheduled_hook( 'autopotamus_social_refresh' );

$autopotamus_settings = get_option( 'autopotamus_settings' );
if ( ! is_array( $autopotamus_settings ) || empty( $autopotamus_settings['delete_data'] ) ) {
	return;
}

delete_option( 'autopotamus_settings' );
delete_option( 'autopotamus_version' );
delete_option( 'autopotamus_modules' );
delete_option( 'autopotamus_secrets' );
delete_option( 'autopotamus_key_checks' );
delete_option( 'autopotamus_db_version' );
wp_clear_scheduled_hook( 'autopotamus_prune_runs' );
global $wpdb;
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_runs' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_versions' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_approvals' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_keywords' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_offers' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_leads' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_terms' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_term_map' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_mail' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_earnings' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_sends' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_popup_views' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
delete_option( 'autopotamus_mailer' );
delete_option( 'autopotamus_mail_errors' );
delete_option( 'autopotamus_mail_next' );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_welcome' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
delete_option( 'autopotamus_welcome' );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_social' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'autopotamus_advert_stats' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, removed on uninstall because the owner opted in.
delete_option( 'autopotamus_social' );
delete_option( 'autopotamus_social_accounts' );
delete_option( 'autopotamus_social_apps' );
delete_option( 'autopotamus_placement_tests' );
delete_option( 'autopotamus_engine_values' );
delete_transient( 'autopotamus_eng_stats' );
delete_option( 'autopotamus_api' );
delete_transient( 'autopotamus_api_once' );
delete_option( 'autopotamus_lead_fields' );
delete_option( 'autopotamus_form_match' );
delete_option( 'autopotamus_segments' );
delete_option( 'autopotamus_scratch' );
delete_option( 'autopotamus_adsense_sync' );
wp_clear_scheduled_hook( 'autopotamus_adsense_daily' );
delete_option( 'autopotamus_autopilot_state' );
delete_option( 'autopotamus_weekly_email_state' );
delete_post_meta_by_key( '_autopotamus_health' );
delete_post_meta_by_key( '_autopotamus_refresh' );
delete_option( 'autopotamus_wizard' );
delete_option( 'autopotamus_templates' );
delete_option( 'autopotamus_bulk' );
delete_option( 'autopotamus_adverts' );
delete_option( 'autopotamus_adsense' );
delete_option( 'autopotamus_calendar' );
delete_option( 'autopotamus_gsc' );
delete_option( 'autopotamus_rankings' );
delete_option( 'autopotamus_gsc_pages' );
delete_option( 'autopotamus_debug_log' );
delete_option( 'autopotamus_redirects' );
delete_option( 'autopotamus_modules_off' );
delete_option( 'autopotamus_mcp_exposed' );
delete_option( 'autopotamus_agent_publish' );
delete_option( 'autopotamus_agent_publish_log_saved' );
delete_option( 'autopotamus_agent_publish_log_published' );
delete_post_meta_by_key( '_autopotamus_agent' );
delete_post_meta_by_key( '_autopotamus_agent_published' );
delete_option( 'autopotamus_agent_publish_lock' );
wp_clear_scheduled_hook( 'autopotamus_bulk_tick' );
delete_option( 'autopotamus_profile' );
delete_option( 'autopotamus_user_skins' );
delete_metadata( 'user', 0, 'autopotamus_scheme', '', true );
delete_metadata( 'user', 0, 'autopotamus_density', '', true );
delete_metadata( 'user', 0, 'autopotamus_nav_closed', '', true ); // Left over from the old in-page sidebar (removed in 0.0.1 development).
