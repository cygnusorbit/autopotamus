<?php
/**
 * The send queue and the unsubscribe page. A campaign is sent only after the owner confirmed the exact count; people are checked again at each send.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Sender {

	public const HOOK     = 'autopotamus_mail_tick';
	public const NEXT     = 'autopotamus_mail_next';
	public const LOCK     = 'autopotamus_mail_lock';
	public const TIME_CAP = 20;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::HOOK, array( self::class, 'tick' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'template_redirect', array( self::class, 'unsubscribe_page' ) );
	}

	/**
	 * A one-minute schedule for the send queue.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules                       = is_array( $schedules ) ? $schedules : array();
		$schedules['autopotamus_minute'] = array( 'interval' => 60, 'display' => __( 'Every minute (Autopotamus send queue)', 'autopotamus' ) );
		return $schedules;
	}

	/**
	 * Run the minute check only while a campaign is sending.
	 */
	public static function schedule(): void {
		$next    = wp_next_scheduled( self::HOOK );
		$sending = count( Mail::all( 'campaign', 'sending' ) ) > 0 || Welcome::pending();
		if ( $sending && ! $next ) {
			wp_schedule_event( time() + 30, 'autopotamus_minute', self::HOOK );
		} elseif ( ! $sending && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Signed unsubscribe address for a contact.
	 *
	 * @param array $lead Contact row.
	 */
	public static function unsubscribe_url( array $lead ): string {
		return add_query_arg( 'autopotamus_unsub', (int) $lead['id'] . '.' . self::token( (int) $lead['id'], (string) $lead['email'] ), home_url( '/' ) );
	}

	/**
	 * The signature that goes with a contact.
	 *
	 * @param int    $id    Contact id.
	 * @param string $email Contact email.
	 */
	public static function token( int $id, string $email ): string {
		return substr( hash_hmac( 'sha256', 'unsub|' . $id . '|' . $email, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Check a "id.token" value and return the contact, or null.
	 *
	 * @param string $value Value from the address.
	 */
	public static function contact_from_token( string $value ): ?array {
		if ( ! preg_match( '/^(\d{1,18})\.([a-f0-9]{32})$/', $value, $m ) ) {
			return null;
		}
		$lead = Leads::get( (int) $m[1] );
		return ( null !== $lead && hash_equals( self::token( (int) $lead['id'], (string) $lead['email'] ), $m[2] ) ) ? $lead : null;
	}

	/**
	 * The unsubscribe page. A visit only shows a button (mail scanners open links); the button, or the mail program's one-click request, unsubscribes.
	 */
	public static function unsubscribe_page(): void {
		if ( ! isset( $_GET['autopotamus_unsub'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed value is the proof; a nonce cannot reach a mail reader.
			return;
		}
		$value = sanitize_text_field( wp_unslash( $_GET['autopotamus_unsub'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lead  = self::contact_from_token( $value );
		$post  = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$text  = (string) Mailer::get()['unsub_text'];
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( null === $lead ) {
			self::page( __( 'This link is not valid', 'autopotamus' ), '<p>' . esc_html__( 'The unsubscribe link is damaged or too old. Please use the link in your latest email.', 'autopotamus' ) . '</p>' );
		}
		if ( $post ) {
			Leads::set_sub_status( (int) $lead['id'], 'unsubscribed' );
			self::page( __( 'You are unsubscribed', 'autopotamus' ), '<p>' . esc_html__( 'You will not get more emails from us.', 'autopotamus' ) . '</p>' );
		}
		if ( 'unsubscribed' === $lead['sub_status'] ) {
			self::page( __( 'You are unsubscribed', 'autopotamus' ), '<p>' . esc_html__( 'You will not get more emails from us.', 'autopotamus' ) . '</p>' );
		}
		$form = '<p>' . esc_html( $text ) . '</p><form method="post" action="' . esc_url( add_query_arg( 'autopotamus_unsub', $value, home_url( '/' ) ) ) . '"><p><button type="submit">' . esc_html__( 'Unsubscribe', 'autopotamus' ) . '</button></p></form>';
		self::page( __( 'Unsubscribe', 'autopotamus' ), $form );
	}

	/**
	 * Print a small stand-alone page and stop.
	 *
	 * @param string $title Title.
	 * @param string $html  Already escaped body.
	 */
	private static function page( string $title, string $html ): void {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1" /><meta name="robots" content="noindex" /><title>' . esc_html( $title ) . '</title></head><body style="font-family:sans-serif;max-width:480px;margin:10vh auto;padding:0 16px;"><h1>' . esc_html( $title ) . '</h1>' . $html . '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped by the caller.
		exit;
	}

	/**
	 * Start sending a Ready campaign: files one queued row for every subscribed person in the audience now. Returns the number or a WP_Error.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int|\WP_Error
	 */
	public static function start( int $campaign_id ) {
		global $wpdb;
		$row = Mail::get( $campaign_id, 'campaign' );
		if ( null === $row || 'ready' !== $row['status'] ) {
			return new \WP_Error( 'state', __( 'Only a Ready campaign can be sent.', 'autopotamus' ) );
		}
		$missing = Mailer::missing();
		if ( $missing ) {
			/* translators: %s: list of missing items. */
			return new \WP_Error( 'settings', sprintf( __( 'Before sending, add: %s.', 'autopotamus' ), implode( ', ', $missing ) ) );
		}
		$filters = Mail::audience_filters( (string) $row['audience'] );
		$page    = 1;
		$count   = 0;
		do {
			$leads = Leads::page( $filters, $page, 500 );
			foreach ( $leads as $lead ) {
				$ok = $wpdb->insert( Db::table( 'sends' ), array( 'campaign_id' => $campaign_id, 'lead_id' => (int) $lead['id'], 'status' => 'queued' ), array( '%d', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
				$count += $ok ? 1 : 0;
			}
			++$page;
		} while ( 500 === count( $leads ) );
		if ( 0 === $count ) {
			return new \WP_Error( 'nobody', __( 'Nobody is subscribed in this audience.', 'autopotamus' ) );
		}
		Mail::force_status( $campaign_id, 'sending' );
		update_option( self::NEXT, 0, false );
		self::schedule();
		return $count;
	}

	/**
	 * Pause, resume or cancel. Cancel marks everything still queued as skipped.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $op          pause, resume or cancel.
	 */
	public static function control( int $campaign_id, string $op ): bool {
		global $wpdb;
		$row = Mail::get( $campaign_id, 'campaign' );
		if ( null === $row ) {
			return false;
		}
		$state = (string) $row['status'];
		if ( 'pause' === $op && 'sending' === $state ) {
			Mail::force_status( $campaign_id, 'paused' );
		} elseif ( 'resume' === $op && 'paused' === $state ) {
			Mail::force_status( $campaign_id, 'sending' );
			self::schedule();
		} elseif ( 'cancel' === $op && in_array( $state, array( 'sending', 'paused' ), true ) ) {
			$wpdb->update( Db::table( 'sends' ), array( 'status' => 'skipped' ), array( 'campaign_id' => $campaign_id, 'status' => 'queued' ), array( '%s' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			Mail::force_status( $campaign_id, 'cancelled' );
			self::schedule();
		} else {
			return false;
		}
		return true;
	}

	/**
	 * Counts of a campaign's send rows by status.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,int>
	 */
	public static function counts( int $campaign_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i WHERE campaign_id = %d GROUP BY status', Db::table( 'sends' ), $campaign_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array( 'queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0 );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * The queue worker: one batch for the oldest sending campaign, then a gap.
	 */
	public static function tick(): void {
		global $wpdb;
		if ( get_transient( self::LOCK ) || time() < (int) get_option( self::NEXT, 0 ) ) {
			return;
		}
		$campaigns = Mail::all( 'campaign', 'sending' );
		set_transient( self::LOCK, 1, 60 );
		Welcome::process( (int) Mailer::get()['batch_size'] );
		if ( ! $campaigns ) {
			delete_transient( self::LOCK );
			self::schedule();
			return;
		}
		$campaign = end( $campaigns );
		$cid      = (int) $campaign['id'];
		$set      = Mailer::get();
		$ids      = $wpdb->get_results( $wpdb->prepare( 'SELECT id, lead_id FROM %i WHERE campaign_id = %d AND status = %s ORDER BY id ASC LIMIT %d', Db::table( 'sends' ), $cid, 'queued', (int) $set['batch_size'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$began    = time();
		foreach ( is_array( $ids ) ? $ids : array() as $item ) {
			if ( time() - $began > self::TIME_CAP ) {
				break;
			}
			$lead = Leads::get( (int) $item['lead_id'] );
			if ( null === $lead || 'subscribed' !== $lead['sub_status'] ) {
				self::mark( (int) $item['id'], 'skipped', '' );
				continue;
			}
			$res = self::send_one( $campaign, $lead );
			self::mark( (int) $item['id'], true === $res ? 'sent' : 'failed', true === $res ? '' : (string) $res );
			if ( true !== $res ) {
				Mailer::log_error( $lead['email'] . ': ' . (string) $res );
			}
		}
		$left = self::counts( $cid )['queued'];
		if ( 0 === $left ) {
			Mail::force_status( $cid, 'sent' );
			self::schedule();
		} else {
			update_option( self::NEXT, time() + (int) $set['batch_minutes'] * MINUTE_IN_SECONDS, false );
		}
		delete_transient( self::LOCK );
	}

	/**
	 * Mark one send row.
	 *
	 * @param int    $id     Row id.
	 * @param string $status New status.
	 * @param string $error  Error text.
	 */
	private static function mark( int $id, string $status, string $error ): void {
		global $wpdb;
		$wpdb->update( Db::table( 'sends' ), array( 'status' => $status, 'error' => Leads::cut( $error, 190 ), 'sent_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Build the full email for a contact: merged subject and body, then the footer that cannot be removed.
	 *
	 * @param array $campaign Campaign (or template-like) row: subject, preheader, body.
	 * @param array $lead     Contact row (email, name, id).
	 * @return array{subject:string,html:string,unsub:string}
	 */
	public static function build( array $campaign, array $lead ): array {
		$set   = Mailer::get();
		$unsub = self::unsubscribe_url( $lead );
		$pre   = '' !== (string) $campaign['preheader'] ? '<div style="display:none;max-height:0;overflow:hidden;">' . esc_html( Mail::merge( (string) $campaign['preheader'], $lead, $unsub, false ) ) . '</div>' : '';
		$foot  = '<hr /><p style="color:#666;font-size:12px;">' . esc_html( (string) $set['unsub_text'] ) . '<br />' . esc_html( (string) $set['company'] ) . ', ' . esc_html( (string) $set['address'] ) . '<br /><a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'autopotamus' ) . '</a></p>';
		return array(
			'subject' => Mail::merge( (string) $campaign['subject'], $lead, $unsub, false ),
			'html'    => '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;">' . $pre . wp_kses_post( Mail::merge( (string) $campaign['body'], $lead, $unsub ) ) . $foot . '</div>',
			'unsub'   => $unsub,
		);
	}

	/**
	 * Send one email. Returns true, or the error text.
	 *
	 * @param array $campaign Campaign row.
	 * @param array $lead     Contact row.
	 * @return true|string
	 */
	public static function send_one( array $campaign, array $lead ) {
		$set     = Mailer::get();
		$mail    = self::build( $campaign, $lead );
		$from    = '' !== trim( (string) $set['from_name'] ) ? str_replace( array( '"', "\r", "\n" ), '', (string) $set['from_name'] ) . ' <' . $set['from_email'] . '>' : (string) $set['from_email'];
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $from,
			'List-Unsubscribe: <' . $mail['unsub'] . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);
		if ( '' !== (string) $set['reply_to'] ) {
			$headers[] = 'Reply-To: ' . $set['reply_to'];
		}
		$error = '';
		$catch = static function ( $err ) use ( &$error ): void {
			$error = is_wp_error( $err ) ? $err->get_error_message() : 'unknown error';
		};
		add_action( 'wp_mail_failed', $catch );
		add_action( 'phpmailer_init', array( Mailer::class, 'apply_smtp' ) );
		$ok = wp_mail( (string) $lead['email'], $mail['subject'], $mail['html'], $headers );
		remove_action( 'phpmailer_init', array( Mailer::class, 'apply_smtp' ) );
		remove_action( 'wp_mail_failed', $catch );
		return $ok ? true : ( '' !== $error ? $error : __( 'The mail system refused the message.', 'autopotamus' ) );
	}
}
