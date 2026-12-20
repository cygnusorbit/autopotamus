<?php
/**
 * Database tables with versioned migrations. Bump VERSION and add the new table or column to migrate() (dbDelta is additive).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Db {

	public const VERSION = 5;
	public const OPTION  = 'autopotamus_db_version';

	/**
	 * Hook registration: migrate on the first request after install or update.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'maybe_migrate' ), 1 );
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Short name, for example "runs".
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'autopotamus_' . $name;
	}

	/**
	 * Run migrations when the stored version is behind.
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}
		self::migrate();
	}

	/**
	 * Create or update the tables.
	 */
	public static function migrate(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$runs    = self::table( 'runs' );
		dbDelta(
			"CREATE TABLE {$runs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  ability varchar(64) NOT NULL,
  source varchar(16) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(24) NOT NULL,
  summary varchar(255) NOT NULL DEFAULT '',
  provider varchar(32) NOT NULL DEFAULT '',
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  cost_micro bigint(20) unsigned NOT NULL DEFAULT 0,
  duration_ms int(10) unsigned NOT NULL DEFAULT 0,
  error varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY ability (ability)
) {$charset};"
		);
		$versions = self::table( 'versions' );
		dbDelta(
			"CREATE TABLE {$versions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  run_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_type varchar(16) NOT NULL,
  object_id varchar(191) NOT NULL,
  field varchar(64) NOT NULL DEFAULT '',
  before_value longtext NOT NULL,
  after_value longtext NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'applied',
  undone_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY run_id (run_id),
  KEY created_at (created_at)
) {$charset};"
		);
		$approvals = self::table( 'approvals' );
		dbDelta(
			"CREATE TABLE {$approvals} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  ability varchar(64) NOT NULL,
  source varchar(16) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  input longtext NOT NULL,
  preview_before text NOT NULL,
  preview_after text NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'pending',
  decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
  decided_at datetime NULL DEFAULT NULL,
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY status (status),
  KEY created_at (created_at)
) {$charset};"
		);
		$keywords = self::table( 'keywords' );
		dbDelta(
			"CREATE TABLE {$keywords} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  keyword varchar(191) NOT NULL,
  intent varchar(16) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'active',
  PRIMARY KEY  (id),
  UNIQUE KEY keyword (keyword),
  KEY status (status)
) {$charset};"
		);
		$offers = self::table( 'offers' );
		dbDelta(
			"CREATE TABLE {$offers} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  name varchar(120) NOT NULL,
  kind varchar(16) NOT NULL,
  network varchar(16) NOT NULL DEFAULT '',
  program varchar(60) NOT NULL DEFAULT '',
  url text NOT NULL,
  note varchar(255) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'active',
  PRIMARY KEY  (id),
  KEY status (status),
  KEY kind (kind)
) {$charset};"
		);
		update_option( self::OPTION, self::VERSION, false );
	}
}
