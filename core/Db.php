<?php
/**
 * Database tables with versioned migrations. Bump VERSION and add the new table or column to migrate() (dbDelta is additive).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Db {

	public const VERSION = 15;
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
		$leads = self::table( 'leads' );
		dbDelta(
			"CREATE TABLE {$leads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  email varchar(190) NOT NULL,
  name varchar(80) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'new',
  sub_status varchar(16) NOT NULL DEFAULT 'subscribed',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  keyword varchar(191) NOT NULL DEFAULT '',
  utm_source varchar(100) NOT NULL DEFAULT '',
  utm_medium varchar(100) NOT NULL DEFAULT '',
  utm_campaign varchar(100) NOT NULL DEFAULT '',
  device varchar(10) NOT NULL DEFAULT '',
  offer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  consent_text varchar(300) NOT NULL DEFAULT '',
  consent_at datetime NULL DEFAULT NULL,
  notes text NOT NULL,
  fields longtext NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY status (status),
  KEY created_at (created_at),
  KEY post_id (post_id)
) {$charset};"
		);
		$terms = self::table( 'terms' );
		dbDelta(
			"CREATE TABLE {$terms} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  kind varchar(8) NOT NULL,
  name varchar(60) NOT NULL,
  description varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY kind_name (kind,name),
  KEY kind (kind)
) {$charset};"
		);
		$term_map = self::table( 'term_map' );
		dbDelta(
			"CREATE TABLE {$term_map} (
  lead_id bigint(20) unsigned NOT NULL,
  term_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (lead_id,term_id),
  KEY term_id (term_id)
) {$charset};"
		);
		$mail = self::table( 'mail' );
		dbDelta(
			"CREATE TABLE {$mail} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  kind varchar(10) NOT NULL,
  name varchar(120) NOT NULL,
  category varchar(20) NOT NULL DEFAULT 'general',
  subject varchar(190) NOT NULL DEFAULT '',
  preheader varchar(190) NOT NULL DEFAULT '',
  body longtext NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'draft',
  audience varchar(40) NOT NULL DEFAULT 'all',
  PRIMARY KEY  (id),
  KEY kind_status (kind,status)
) {$charset};"
		);
		$sends = self::table( 'sends' );
		dbDelta(
			"CREATE TABLE {$sends} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL,
  lead_id bigint(20) unsigned NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'queued',
  error varchar(190) NOT NULL DEFAULT '',
  sent_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY campaign_lead (campaign_id,lead_id),
  KEY campaign_status (campaign_id,status)
) {$charset};"
		);
		$welcome = self::table( 'welcome' );
		dbDelta(
			"CREATE TABLE {$welcome} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  lead_id bigint(20) unsigned NOT NULL,
  step_no smallint(5) unsigned NOT NULL,
  due_at datetime NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'queued',
  error varchar(190) NOT NULL DEFAULT '',
  sent_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY lead_step (lead_id,step_no),
  KEY status_due (status,due_at)
) {$charset};"
		);
		$social = self::table( 'social' );
		dbDelta(
			"CREATE TABLE {$social} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  account_id varchar(20) NOT NULL DEFAULT '',
  content text NOT NULL,
  hashtags varchar(300) NOT NULL DEFAULT '',
  link varchar(500) NOT NULL DEFAULT '',
  image_url varchar(500) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'draft',
  scheduled_at datetime NULL DEFAULT NULL,
  published_at datetime NULL DEFAULT NULL,
  remote_id varchar(80) NOT NULL DEFAULT '',
  error varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY status_sched (status,scheduled_at)
) {$charset};"
		);
		$adv_stats = self::table( 'advert_stats' );
		dbDelta(
			"CREATE TABLE {$adv_stats} (
  day date NOT NULL,
  slot varchar(40) NOT NULL,
  offer_id bigint(20) unsigned NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  clicks int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,slot,offer_id)
) {$charset};"
		);
		$earnings = self::table( 'earnings' );
		dbDelta(
			"CREATE TABLE {$earnings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  earned_on date NOT NULL,
  source varchar(32) NOT NULL,
  amount_minor bigint(20) NOT NULL,
  currency char(3) NOT NULL DEFAULT 'USD',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  slot varchar(40) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  origin varchar(16) NOT NULL DEFAULT 'manual',
  ext_key varchar(64) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY origin_key (origin,ext_key),
  KEY earned_on (earned_on),
  KEY post_id (post_id)
) {$charset};"
		);
		$popup_views = self::table( 'popup_views' );
		dbDelta(
			"CREATE TABLE {$popup_views} (
  day date NOT NULL,
  popup_uid varchar(64) NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  views int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,popup_uid,post_id)
) {$charset};"
		);
		update_option( self::OPTION, self::VERSION, false );
	}
}
