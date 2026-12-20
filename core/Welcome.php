<?php
/**
 * The welcome sequence: up to five emails sent after a person signs up through the public form with consent. Off by default.
 * Each email is checked again at send time: the person must still be Subscribed and the sender details complete.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Welcome {

	public const OPTION    = 'autopotamus_welcome';
	public const MAX_STEPS = 5;

	/**
	 * The saved sequence.
	 *
	 * @return array{on:int,steps:array<int,array{days:int,subject:string,preheader:string,body:string}>}
	 */
	public static function get(): array {
		$raw   = get_option( self::OPTION, array() );
		$raw   = is_array( $raw ) ? $raw : array();
		$steps = array();
		foreach ( isset( $raw['steps'] ) && is_array( $raw['steps'] ) ? $raw['steps'] : array() as $step ) {
			if ( is_array( $step ) && isset( $step['subject'], $step['body'] ) ) {
				$steps[] = array(
					'days'      => max( 0, min( 60, (int) ( $step['days'] ?? 0 ) ) ),
					'subject'   => (string) $step['subject'],
					'preheader' => (string) ( $step['preheader'] ?? '' ),
					'body'      => (string) $step['body'],
				);
			}
		}
		return array( 'on' => empty( $raw['on'] ) ? 0 : 1, 'steps' => array_slice( $steps, 0, self::MAX_STEPS ) );
	}

	/**
	 * Clean and save. Steps with no subject or no text are dropped; the sequence cannot be on with no steps.
	 *
	 * @param bool  $on    Switch.
	 * @param array $steps Posted steps (days, subject, preheader, body).
	 * @return string[] Problems found.
	 */
	public static function save( bool $on, array $steps ): array {
		$clean = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || count( $clean ) >= self::MAX_STEPS ) {
				continue;
			}
			$subject = Leads::cut( trim( sanitize_text_field( (string) ( $step['subject'] ?? '' ) ) ), 190 );
			$body    = wp_kses_post( (string) ( $step['body'] ?? '' ) );
			if ( '' === $subject || '' === trim( wp_strip_all_tags( $body ) ) ) {
				continue;
			}
			$clean[] = array(
				'days'      => max( 0, min( 60, absint( $step['days'] ?? 0 ) ) ),
				'subject'   => $subject,
				'preheader' => Leads::cut( trim( sanitize_text_field( (string) ( $step['preheader'] ?? '' ) ) ), 190 ),
				'body'      => $body,
			);
		}
		$errors = array();
		if ( $on && ! $clean ) {
			$on       = false;
			$errors[] = __( 'The sequence was left off: it needs at least one email with a subject and text.', 'autopotamus' );
		}
		update_option( self::OPTION, array( 'on' => $on ? 1 : 0, 'steps' => $clean ), false );
		Sender::schedule();
		return $errors;
	}

	/**
	 * Three ready emails to start from.
	 *
	 * @return array<int,array{days:int,subject:string,preheader:string,body:string}>
	 */
	public static function defaults(): array {
		return array(
			array( 'days' => 0, 'subject' => __( 'Welcome, {first_name}', 'autopotamus' ), 'preheader' => __( 'Thanks for signing up.', 'autopotamus' ), 'body' => '<p>' . __( 'Hi {first_name},', 'autopotamus' ) . '</p><p>' . __( 'Thanks for signing up. Here is what you can expect from us: useful, short emails, and nothing you did not ask for.', 'autopotamus' ) . '</p>' ),
			array( 'days' => 3, 'subject' => __( 'A tip to get started', 'autopotamus' ), 'preheader' => '', 'body' => '<p>' . __( 'Hi {first_name},', 'autopotamus' ) . '</p><p>' . __( 'Here is one thing our readers find helpful early on. (Replace this text with your best tip.)', 'autopotamus' ) . '</p>' ),
			array( 'days' => 7, 'subject' => __( 'How is it going?', 'autopotamus' ), 'preheader' => '', 'body' => '<p>' . __( 'Hi {first_name},', 'autopotamus' ) . '</p><p>' . __( 'Just checking in. Hit reply and tell us what you would like to read about next.', 'autopotamus' ) . '</p>' ),
		);
	}

	/**
	 * Put a new sign-up into the sequence. Only called for people who used the public form with the consent switch.
	 *
	 * @param int $lead_id Contact id.
	 */
	public static function enroll( int $lead_id ): void {
		global $wpdb;
		$set = self::get();
		$lead = Leads::get( $lead_id );
		if ( 1 !== $set['on'] || ! $set['steps'] || null === $lead || 'subscribed' !== $lead['sub_status'] ) {
			return;
		}
		$table = Db::table( 'welcome' );
		$now   = time();
		foreach ( $set['steps'] as $no => $step ) {
			$have = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE lead_id = %d AND step_no = %d', $table, $lead_id, $no ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			if ( 0 === $have ) {
				$wpdb->insert( $table, array( 'lead_id' => $lead_id, 'step_no' => $no, 'due_at' => gmdate( 'Y-m-d H:i:s', $now + (int) $step['days'] * DAY_IN_SECONDS ), 'status' => 'queued' ), array( '%d', '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			}
		}
		Sender::schedule();
	}

	/**
	 * True while the sequence is on and at least one email waits.
	 */
	public static function pending(): bool {
		global $wpdb;
		$set = get_option( self::OPTION, array() );
		if ( ! is_array( $set ) || empty( $set['on'] ) ) {
			return false;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Db::table( 'welcome' ), 'queued' ) ) > 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Send the emails that are due. Does nothing while the sequence is off or the sender details are incomplete.
	 *
	 * @param int $limit Most emails in this run.
	 * @return int Number handled.
	 */
	public static function process( int $limit ): int {
		global $wpdb;
		$set = self::get();
		if ( 1 !== $set['on'] || Mailer::missing() ) {
			return 0;
		}
		$table = Db::table( 'welcome' );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, lead_id, step_no FROM %i WHERE status = %s AND due_at <= %s ORDER BY due_at ASC LIMIT %d', $table, 'queued', gmdate( 'Y-m-d H:i:s' ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$began = time();
		$done  = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( time() - $began > Sender::TIME_CAP ) {
				break;
			}
			$lead = Leads::get( (int) $row['lead_id'] );
			$step = $set['steps'][ (int) $row['step_no'] ] ?? null;
			if ( null === $lead || null === $step || 'subscribed' !== $lead['sub_status'] ) {
				self::mark( (int) $row['id'], 'skipped', '' );
			} else {
				$res = Sender::send_one( $step, $lead );
				self::mark( (int) $row['id'], true === $res ? 'sent' : 'failed', true === $res ? '' : (string) $res );
				if ( true !== $res ) {
					Mailer::log_error( 'welcome ' . $lead['email'] . ': ' . (string) $res );
				}
			}
			++$done;
		}
		return $done;
	}

	/**
	 * Mark one row.
	 *
	 * @param int    $id     Row id.
	 * @param string $status New status.
	 * @param string $error  Error text.
	 */
	private static function mark( int $id, string $status, string $error ): void {
		global $wpdb;
		$wpdb->update( Db::table( 'welcome' ), array( 'status' => $status, 'error' => Leads::cut( $error, 190 ), 'sent_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Counts of rows by status.
	 *
	 * @return array<string,int>
	 */
	public static function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i GROUP BY status', Db::table( 'welcome' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array( 'queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0 );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}
}
