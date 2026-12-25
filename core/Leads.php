<?php
/**
 * Leads: one row per person who asked for emails (the email address is unique). Statuses: new, contacted, qualified, won, lost.
 * Dates are stored in UTC. The consent wording and time are stored with each lead.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Leads {

	public const CRON      = 'autopotamus_leads_prune';
	public const EMAIL_MAX = 190;
	public const NAME_MAX  = 80;
	public const NOTES_MAX = 2000;
	public const TEXT_MAX  = 191;
	public const UTM_MAX   = 100;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::CRON, array( self::class, 'prune' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Schedule the daily clean-up only while a retention period is set.
	 */
	public static function schedule(): void {
		$next = wp_next_scheduled( self::CRON );
		if ( (int) Settings::get( 'leads_retention_days' ) > 0 && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		} elseif ( (int) Settings::get( 'leads_retention_days' ) <= 0 && $next ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * Delete leads older than the retention period. Does nothing when the period is 0.
	 */
	public static function prune(): int {
		global $wpdb;
		$days = (int) Settings::get( 'leads_retention_days' );
		if ( $days <= 0 ) {
			return 0;
		}
		$cut = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$res = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Db::table( 'leads' ), $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_int( $res ) ? $res : 0;
	}

	/**
	 * The statuses, in order.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'new'       => __( 'New', 'autopotamus' ),
			'contacted' => __( 'Contacted', 'autopotamus' ),
			'qualified' => __( 'Qualified', 'autopotamus' ),
			'won'       => __( 'Won', 'autopotamus' ),
			'lost'      => __( 'Lost', 'autopotamus' ),
		);
	}

	/**
	 * A clean lower-case email address, or an empty string when it is not valid.
	 *
	 * @param string $email Typed address.
	 */
	public static function clean_email( string $email ): string {
		$email = strtolower( sanitize_email( trim( $email ) ) );
		return ( '' !== $email && is_email( $email ) && strlen( $email ) <= self::EMAIL_MAX ) ? $email : '';
	}

	/**
	 * Cut text to a length (characters).
	 *
	 * @param string $text Text.
	 * @param int    $max  Longest length.
	 */
	public static function cut( string $text, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * The article a contact came from, with its keyword. Both are empty when the post is not published.
	 *
	 * @param int $post_id Post id.
	 * @return array{post_id:int,keyword:string}
	 */
	public static function source_post( int $post_id ): array {
		$post_id = $post_id > 0 && 'publish' === get_post_status( $post_id ) ? $post_id : 0;
		return array( 'post_id' => $post_id, 'keyword' => $post_id > 0 ? (string) get_post_meta( $post_id, Writer::META_KEYWORD, true ) : '' );
	}

	/**
	 * A stored UTC time (Y-m-d H:i:s), or an empty string when it is not one.
	 *
	 * @param string $time Time.
	 */
	public static function utc_time( string $time ): string {
		$date = \DateTime::createFromFormat( '!Y-m-d H:i:s', $time, new \DateTimeZone( 'UTC' ) );
		return $date && $date->format( 'Y-m-d H:i:s' ) === $time ? $time : '';
	}

	/**
	 * Add a lead. Returns the new id, or a WP_Error: bad_email, or exists (the existing id is in the error data).
	 *
	 * @param array $data email, name, post_id, keyword, utm_source, utm_medium, utm_campaign, device, offer_id, consent_text, owner, consent_at (original UTC time of a consent given elsewhere).
	 * @return int|\WP_Error
	 */
	public static function add( array $data ) {
		global $wpdb;
		$email = self::clean_email( (string) ( $data['email'] ?? '' ) );
		if ( '' === $email ) {
			return new \WP_Error( 'bad_email', __( 'That is not a valid email address.', 'autopotamus' ) );
		}
		$table    = Db::table( 'leads' );
		$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s', $table, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $existing > 0 ) {
			return new \WP_Error( 'exists', __( 'That email address is already on the list.', 'autopotamus' ), $existing );
		}
		$device = in_array( (string) ( $data['device'] ?? '' ), array( 'mobile', 'desktop' ), true ) ? (string) $data['device'] : '';
		$now    = gmdate( 'Y-m-d H:i:s' );
		$given  = self::utc_time( (string) ( $data['consent_at'] ?? '' ) );
		$row    = array(
			'created_at'   => $now,
			'email'        => $email,
			'name'         => self::cut( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), self::NAME_MAX ),
			'status'       => 'new',
			'sub_status'   => isset( self::sub_statuses()[ (string) ( $data['sub_status'] ?? '' ) ] ) ? (string) $data['sub_status'] : 'subscribed',
			'post_id'      => absint( $data['post_id'] ?? 0 ),
			'keyword'      => self::cut( sanitize_text_field( (string) ( $data['keyword'] ?? '' ) ), self::TEXT_MAX ),
			'utm_source'   => self::cut( sanitize_text_field( (string) ( $data['utm_source'] ?? '' ) ), self::UTM_MAX ),
			'utm_medium'   => self::cut( sanitize_text_field( (string) ( $data['utm_medium'] ?? '' ) ), self::UTM_MAX ),
			'utm_campaign' => self::cut( sanitize_text_field( (string) ( $data['utm_campaign'] ?? '' ) ), self::UTM_MAX ),
			'device'       => $device,
			'offer_id'     => absint( $data['offer_id'] ?? 0 ),
			'consent_text' => self::cut( sanitize_text_field( (string) ( $data['consent_text'] ?? '' ) ), 300 ),
			'consent_at'   => '' !== $given ? $given : ( ! empty( $data['owner'] ) ? null : $now ),
			'notes'        => '',
			'fields'       => '',
		);
		$ok = $wpdb->insert( $table, $row, array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( ! $ok ) {
			return new \WP_Error( 'db', __( 'The lead could not be saved.', 'autopotamus' ) );
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'autopotamus_lead_added', $id );
		return $id;
	}

	/**
	 * One lead, or null.
	 *
	 * @param int $id Lead id.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'leads' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Set only the subscription status of a contact (used by the unsubscribe page).
	 *
	 * @param int    $id         Contact id.
	 * @param string $sub_status New status.
	 */
	public static function set_sub_status( int $id, string $sub_status ): bool {
		global $wpdb;
		if ( null === self::get( $id ) || ! isset( self::sub_statuses()[ $sub_status ] ) ) {
			return false;
		}
		return false !== $wpdb->update( Db::table( 'leads' ), array( 'sub_status' => $sub_status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * The contact with this email address, or null.
	 *
	 * @param string $email Email address.
	 */
	public static function find_by_email( string $email ): ?array {
		global $wpdb;
		$email = self::clean_email( $email );
		$row   = '' !== $email ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Db::table( 'leads' ), $email ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Which of these (already cleaned) addresses are on the list already.
	 *
	 * @param string[] $emails Cleaned addresses.
	 * @return array<string,true> Address to true.
	 */
	public static function existing_emails( array $emails ): array {
		global $wpdb;
		$found = array();
		foreach ( array_chunk( array_values( array_unique( $emails ) ), 200 ) as $chunk ) {
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT email FROM %i WHERE email IN ({$marks})", array_merge( array( Db::table( 'leads' ) ), $chunk ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; the marks are only %s.
			foreach ( is_array( $rows ) ? $rows : array() as $email ) {
				$found[ (string) $email ] = true;
			}
		}
		return $found;
	}

	/**
	 * Change the status and notes of a lead. False when the lead is missing or the status is unknown.
	 *
	 * @param int    $id     Lead id.
	 * @param string $status New status.
	 * @param string $notes  Notes.
	 */
	public static function save( int $id, string $status, string $notes ): bool {
		global $wpdb;
		if ( null === self::get( $id ) || ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}
		$notes = self::cut( sanitize_textarea_field( $notes ), self::NOTES_MAX );
		$res   = $wpdb->update( Db::table( 'leads' ), array( 'status' => $status, 'notes' => $notes ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return false !== $res;
	}

	/**
	 * Delete a lead.
	 *
	 * @param int $id Lead id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 ) {
			return false;
		}
		Terms::remove_lead( $id );
		$res = $wpdb->delete( Db::table( 'leads' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_int( $res ) && $res > 0;
	}

	/**
	 * The WHERE part for the inbox filters: status and a search text (email or name).
	 *
	 * @param array $filters status, q.
	 * @return array{0:string,1:array}
	 */
	private static function where( array $filters ): array {
		global $wpdb;
		$sql    = array( '1=1' );
		$args   = array();
		$status = (string) ( $filters['status'] ?? '' );
		if ( '' !== $status && isset( self::statuses()[ $status ] ) ) {
			$sql[]  = 'status = %s';
			$args[] = $status;
		}
		$sub = (string) ( $filters['sub'] ?? '' );
		if ( '' !== $sub && isset( self::sub_statuses()[ $sub ] ) ) {
			$sql[]  = 'sub_status = %s';
			$args[] = $sub;
		}
		if ( ! empty( $filters['nolist'] ) ) {
			$sql[]  = 'id NOT IN (SELECT m.lead_id FROM %i m INNER JOIN %i t ON t.id = m.term_id WHERE t.kind = %s)';
			$args[] = Db::table( 'term_map' );
			$args[] = Db::table( 'terms' );
			$args[] = 'list';
		}
		$term = absint( $filters['term'] ?? 0 );
		if ( $term > 0 ) {
			$sql[]  = 'id IN (SELECT lead_id FROM %i WHERE term_id = %d)';
			$args[] = Db::table( 'term_map' );
			$args[] = $term;
		}
		$q = trim( (string) ( $filters['q'] ?? '' ) );
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( $q ) . '%';
			$sql[]  = '(email LIKE %s OR name LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}
		return array( implode( ' AND ', $sql ), $args );
	}

	/**
	 * How many leads match the filters.
	 *
	 * @param array $filters status, q.
	 */
	public static function total( array $filters = array() ): int {
		global $wpdb;
		list( $where, $args ) = self::where( $filters );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( Db::table( 'leads' ) ), $args ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; the WHERE text is built only from fixed fragments and %s markers.
	}

	/**
	 * One page of leads, newest first.
	 *
	 * @param array $filters status, q.
	 * @param int   $page    Page number from 1.
	 * @param int   $per     Rows per page.
	 */
	public static function page( array $filters, int $page, int $per ): array {
		global $wpdb;
		list( $where, $args ) = self::where( $filters );
		$per    = max( 1, $per );
		$offset = max( 0, $page - 1 ) * $per;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( array( Db::table( 'leads' ) ), $args, array( $per, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; the WHERE text is built only from fixed fragments and %s markers.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of leads per status.
	 *
	 * @return array<string,int>
	 */
	public static function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i GROUP BY status', Db::table( 'leads' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Leads per day (UTC) for the last N days, only days that have leads, oldest first.
	 *
	 * @param int $days Period.
	 * @return array<string,int>
	 */
	public static function daily( int $days ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(created_at) AS d, COUNT(*) AS c FROM %i WHERE created_at >= %s GROUP BY DATE(created_at) ORDER BY d ASC', Db::table( 'leads' ), self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['d'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Articles that brought the most leads in the last N days.
	 *
	 * @param int $days  Period.
	 * @param int $limit Most rows.
	 * @return array<int,array{post_id:int,count:int}>
	 */
	public static function top_posts( int $days, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, COUNT(*) AS c FROM %i WHERE created_at >= %s AND post_id > 0 GROUP BY post_id ORDER BY c DESC, post_id ASC LIMIT %d', Db::table( 'leads' ), self::since( $days ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( 'post_id' => (int) $row['post_id'], 'count' => (int) $row['c'] );
		}
		return $out;
	}

	/**
	 * Keywords that brought the most leads in the last N days.
	 *
	 * @param int $days  Period.
	 * @param int $limit Most rows.
	 * @return array<int,array{keyword:string,count:int}>
	 */
	public static function top_keywords( int $days, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT keyword, COUNT(*) AS c FROM %i WHERE created_at >= %s AND keyword <> '' GROUP BY keyword ORDER BY c DESC, keyword ASC LIMIT %d", Db::table( 'leads' ), self::since( $days ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( 'keyword' => (string) $row['keyword'], 'count' => (int) $row['c'] );
		}
		return $out;
	}

	/**
	 * Where leads came from in the last N days: the first-visit source and medium, with counts.
	 *
	 * @param int $days  Period.
	 * @param int $limit Most rows.
	 * @return array<int,array{source:string,medium:string,count:int}>
	 */
	public static function sources( int $days, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT utm_source, utm_medium, COUNT(*) AS c FROM %i WHERE created_at >= %s GROUP BY utm_source, utm_medium ORDER BY c DESC, utm_source ASC LIMIT %d', Db::table( 'leads' ), self::since( $days ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( 'source' => (string) $row['utm_source'], 'medium' => (string) $row['utm_medium'], 'count' => (int) $row['c'] );
		}
		return $out;
	}

	/**
	 * The UTC date-time N days ago, in the stored format.
	 *
	 * @param int $days Days back.
	 */
	public static function since( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
	}

	/**
	 * The subscription statuses of a contact.
	 *
	 * @return array<string,string>
	 */
	public static function sub_statuses(): array {
		return array(
			'subscribed'   => __( 'Subscribed', 'autopotamus' ),
			'pending'      => __( 'Pending', 'autopotamus' ),
			'unsubscribed' => __( 'Unsubscribed', 'autopotamus' ),
			'bounced'      => __( 'Bounced', 'autopotamus' ),
			'complained'   => __( 'Complained', 'autopotamus' ),
		);
	}

	/**
	 * Number of contacts per subscription status.
	 *
	 * @return array<string,int>
	 */
	public static function sub_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT sub_status, COUNT(*) AS c FROM %i GROUP BY sub_status', Db::table( 'leads' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['sub_status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Change the name and subscription status of a contact. False when the contact is missing or the status is unknown.
	 *
	 * @param int    $id         Contact id.
	 * @param string $name       Name.
	 * @param string $sub_status New subscription status.
	 */
	public static function update_contact( int $id, string $name, string $sub_status ): bool {
		global $wpdb;
		if ( null === self::get( $id ) || ! isset( self::sub_statuses()[ $sub_status ] ) ) {
			return false;
		}
		$name = self::cut( sanitize_text_field( $name ), self::NAME_MAX );
		$res  = $wpdb->update( Db::table( 'leads' ), array( 'name' => $name, 'sub_status' => $sub_status ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return false !== $res;
	}

	/**
	 * The custom field values of a contact row.
	 *
	 * @param array $row Contact row.
	 * @return array<string,string>
	 */
	public static function fields( array $row ): array {
		$data = json_decode( (string) ( $row['fields'] ?? '' ), true );
		$out  = array();
		foreach ( is_array( $data ) ? $data : array() as $key => $value ) {
			if ( is_string( $key ) && is_string( $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * A contact confirmed with consent: move Pending to Subscribed and record when, if no consent was recorded yet.
	 *
	 * @param int    $id   Contact id.
	 * @param string $text Consent wording shown.
	 */
	public static function confirm( int $id, string $text ): void {
		global $wpdb;
		$row = self::get( $id );
		if ( null === $row || 'pending' !== $row['sub_status'] ) {
			return;
		}
		$data = array( 'sub_status' => 'subscribed' );
		if ( empty( $row['consent_at'] ) ) {
			$data['consent_at']   = gmdate( 'Y-m-d H:i:s' );
			$data['consent_text'] = self::cut( sanitize_text_field( $text ), 300 );
		}
		$wpdb->update( Db::table( 'leads' ), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Set the name of a contact that has none.
	 *
	 * @param int    $id   Contact id.
	 * @param string $name Name.
	 */
	public static function fill_name( int $id, string $name ): void {
		$row = self::get( $id );
		if ( null !== $row && '' === (string) $row['name'] && '' !== $name ) {
			self::update_contact( $id, $name, (string) $row['sub_status'] );
		}
	}

	/**
	 * Save the custom field values of a contact (already cleaned by LeadFields::clean_values).
	 *
	 * @param int   $id     Contact id.
	 * @param array $values Slug to value.
	 */
	public static function set_fields( int $id, array $values ): bool {
		global $wpdb;
		$res = $wpdb->update( Db::table( 'leads' ), array( 'fields' => (string) wp_json_encode( $values ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return false !== $res;
	}
}
