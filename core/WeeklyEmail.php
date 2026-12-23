<?php
/**
 * Weekly email (5C-3): an optional plain-text copy of the Weekly Review, sent once a week through this site's own wp_mail. Off by default.
 * It reads only data that is already on this site and calls no outside service.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class WeeklyEmail {

	public const HOOK  = 'autopotamus_weekly_email';
	public const STATE = 'autopotamus_weekly_email_state';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'cron' ) );
		add_action( 'init', array( self::class, 'sync' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'resync' ) );
	}

	/**
	 * Unix time of the next send on a weekday (1 Monday to 7 Sunday) at an hour in a time zone, always after $now.
	 *
	 * @param int           $now     Unix time.
	 * @param int           $weekday ISO weekday, 1 to 7.
	 * @param int           $hour    Hour of day, 0 to 23.
	 * @param \DateTimeZone $tz      Site time zone.
	 */
	public static function next_send( int $now, int $weekday, int $hour, \DateTimeZone $tz ): int {
		$weekday = max( 1, min( 7, $weekday ) );
		$hour    = max( 0, min( 23, $hour ) );
		$run     = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( $hour, 0, 0 );
		$ahead   = $weekday - (int) $run->format( 'N' );
		if ( $ahead < 0 ) {
			$ahead += 7;
		}
		$run = $run->modify( '+' . $ahead . ' days' )->setTime( $hour, 0, 0 );
		if ( $run->getTimestamp() <= $now ) {
			$run = $run->modify( '+7 days' )->setTime( $hour, 0, 0 );
		}
		return $run->getTimestamp();
	}

	/**
	 * Nothing to report: no changes made and nothing under Needs you.
	 *
	 * @param int                               $changes Changes made in the last 7 days.
	 * @param array<int,array{0:string,1:int,2:string}> $needs   Needs you rows.
	 */
	public static function is_quiet( int $changes, array $needs ): bool {
		if ( $changes > 0 ) {
			return false;
		}
		foreach ( $needs as $item ) {
			if ( (int) $item[1] > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The email text. Plain text only.
	 *
	 * @param array $a site, from, to, cost, calls, changes, drafts, needs, rows, url.
	 */
	public static function body( array $a ): string {
		$lines = array();
		/* translators: %s: site name. */
		$lines[] = sprintf( __( 'Weekly Review for %s', 'autopotamus' ), (string) $a['site'] );
		/* translators: 1: first day, 2: last day. */
		$lines[] = sprintf( __( 'The last 7 days (%1$s to %2$s). Nothing was published for you: AI drafts stay drafts until you publish them.', 'autopotamus' ), (string) $a['from'], (string) $a['to'] );
		$lines[] = '';
		/* translators: %s: amount. */
		$lines[] = sprintf( __( 'AI cost, last 7 days (USD): %s', 'autopotamus' ), (string) $a['cost'] );
		/* translators: %d: number. */
		$lines[] = sprintf( __( 'AI calls: %d', 'autopotamus' ), (int) $a['calls'] );
		/* translators: %d: number. */
		$lines[] = sprintf( __( 'Changes made: %d', 'autopotamus' ), (int) $a['changes'] );
		/* translators: %d: number. */
		$lines[] = sprintf( __( 'Drafts created: %d', 'autopotamus' ), (int) $a['drafts'] );
		$lines[] = '';
		$lines[] = __( 'Needs you', 'autopotamus' );
		$any     = false;
		foreach ( (array) $a['needs'] as $item ) {
			if ( (int) $item[1] < 1 ) {
				continue;
			}
			$any     = true;
			$lines[] = '- ' . $item[0] . ': ' . (int) $item[1];
			$lines[] = '  ' . $item[2];
		}
		if ( ! $any ) {
			$lines[] = __( 'Nothing needs you right now.', 'autopotamus' );
		}
		$lines[] = '';
		$lines[] = __( 'Changes made', 'autopotamus' );
		if ( ! empty( $a['rows'] ) ) {
			foreach ( $a['rows'] as $row ) {
				$lines[] = '- ' . $row[0] . '  ' . $row[1];
			}
		} else {
			$lines[] = __( 'No changes in the last 7 days.', 'autopotamus' );
		}
		$lines[] = '';
		$lines[] = __( 'Open the Weekly Review:', 'autopotamus' ) . ' ' . (string) $a['url'];
		$lines[] = '';
		$lines[] = __( 'You get this email because the weekly email is switched on in Autopotamus, on the Weekly Review screen. Switch it off there to stop it.', 'autopotamus' );
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build the email from the live data.
	 *
	 * @param int $now Unix time.
	 * @return array{subject:string,body:string,quiet:bool}
	 */
	public static function compose( int $now ): array {
		$week  = WeeklyReview::week( $now );
		$needs = Admin\DashboardPage::needs_items( Dashboard::snapshot() );
		$rows  = array();
		foreach ( WeeklyReview::changes( 10, $now ) as $row ) {
			$summary = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $row['summary'] ) ) );
			$rows[]  = array( get_date_from_gmt( (string) $row['created_at'], 'Y-m-d H:i' ), mb_substr( $summary, 0, 160 ) );
		}
		$site = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) ) );
		$body = self::body(
			array(
				'site'    => $site,
				'from'    => wp_date( 'Y-m-d', $now - WeeklyReview::DAYS * DAY_IN_SECONDS ),
				'to'      => wp_date( 'Y-m-d', $now ),
				'cost'    => Budget::format( (int) $week['cost_micro'] ),
				'calls'   => (int) $week['calls'],
				'changes' => (int) $week['changes'],
				'drafts'  => (int) $week['drafts'],
				'needs'   => $needs,
				'rows'    => $rows,
				'url'     => Admin\Menu::url( 'weekly_review' ),
			)
		);
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Weekly Review for %s', 'autopotamus' ), $site );
		return array(
			'subject' => $subject,
			'body'    => $body,
			'quiet'   => self::is_quiet( (int) $week['changes'], $needs ),
		);
	}

	/**
	 * Who gets the email: the address the owner entered, else the site admin email.
	 */
	public static function recipient(): string {
		$to = (string) Settings::get( 'weekly_email_to' );
		if ( '' === $to || ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}
		return is_email( $to ) ? $to : '';
	}

	/**
	 * Send now. A scheduled send is skipped when there is nothing to report; a test send is always sent.
	 *
	 * @param int  $now  Unix time.
	 * @param bool $test This is a test send.
	 * @return array{status:string,message:string}
	 */
	public static function send( int $now, bool $test ): array {
		$to = self::recipient();
		if ( '' === $to ) {
			return self::finish( $now, $test, 'error', __( 'There is no valid email address. Enter one, or set the site admin email in WordPress Settings.', 'autopotamus' ) );
		}
		$mail = self::compose( $now );
		if ( ! $test && $mail['quiet'] ) {
			return self::finish( $now, $test, 'skipped', __( 'Nothing to report this week, so no email was sent.', 'autopotamus' ) );
		}
		$subject = $test ? '[' . __( 'Test', 'autopotamus' ) . '] ' . $mail['subject'] : $mail['subject'];
		if ( wp_mail( $to, $subject, $mail['body'] ) ) {
			/* translators: %s: email address. */
			return self::finish( $now, $test, 'sent', sprintf( __( 'Sent to %s.', 'autopotamus' ), $to ) );
		}
		return self::finish( $now, $test, 'error', __( 'WordPress could not send the email. Check that this site can send mail.', 'autopotamus' ) );
	}

	/**
	 * Remember how the last send ended.
	 *
	 * @param int    $now     Unix time.
	 * @param bool   $test    Test send.
	 * @param string $status  sent, skipped or error.
	 * @param string $message Plain message.
	 * @return array{status:string,message:string}
	 */
	private static function finish( int $now, bool $test, string $status, string $message ): array {
		update_option(
			self::STATE,
			array(
				'time'    => $now,
				'test'    => $test ? 1 : 0,
				'status'  => $status,
				'message' => $message,
			),
			false
		);
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Last send: time, test, status, message, or an empty array.
	 *
	 * @return array{time?:int,test?:int,status?:string,message?:string}
	 */
	public static function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Schedule or clear the next send to match the settings.
	 */
	public static function sync(): void {
		if ( ! Settings::get( 'weekly_email_on' ) ) {
			if ( wp_next_scheduled( self::HOOK ) ) {
				wp_clear_scheduled_hook( self::HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( self::next_send( time(), (int) Settings::get( 'weekly_email_day' ), (int) Settings::get( 'weekly_email_hour' ), wp_timezone() ), self::HOOK );
		}
	}

	/**
	 * Settings were saved: drop the old schedule and make a new one.
	 */
	public static function resync(): void {
		wp_clear_scheduled_hook( self::HOOK );
		self::sync();
	}

	/**
	 * The scheduled send: attempt once, then plan the next week.
	 */
	public static function cron(): void {
		if ( Settings::get( 'weekly_email_on' ) ) {
			$hold = apply_filters( 'autopotamus_weekly_email_hold', '', time() );
			if ( is_string( $hold ) && '' !== $hold ) {
				self::finish( time(), false, 'skipped', $hold );
			} else {
				self::send( time(), false );
			}
		}
		wp_clear_scheduled_hook( self::HOOK );
		self::sync();
	}
}
