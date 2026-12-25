<?php
/**
 * Autopilot: once a day, queue one article request (Careful) or write the draft (Balanced). It publishes only when the owner switched that on and the draft meets the publishing conditions.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Autopilot {

	public const HOOK  = 'autopotamus_autopilot';
	public const STATE = 'autopotamus_autopilot_state';

	/**
	 * True only while Autopilot itself is making its daily call.
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * The draft Autopilot is publishing right now: array( post id, text hash as written ).
	 *
	 * @var array{0:int,1:string}|null
	 */
	private static $publishing = null;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'cron' ) );
		add_action( 'init', array( self::class, 'sync' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'resync' ) );
	}

	/**
	 * Unix time of the next run at a given hour in a time zone, always after $now.
	 *
	 * @param int           $now  Unix time.
	 * @param int           $hour Hour of day, 0 to 23.
	 * @param \DateTimeZone $tz   Site time zone.
	 */
	public static function next_run( int $now, int $hour, \DateTimeZone $tz ): int {
		$hour = max( 0, min( 23, $hour ) );
		$run  = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( $hour, 0, 0 );
		if ( $run->getTimestamp() <= $now ) {
			$run = $run->modify( '+1 day' )->setTime( $hour, 0, 0 );
		}
		return $run->getTimestamp();
	}

	/**
	 * First keyword (oldest first) that has no AI draft yet and no request waiting.
	 *
	 * @param array<int,array<string,string>> $keywords    Active keywords, oldest first.
	 * @param int[]                           $used_ids    Keyword ids that already have an AI draft (any state).
	 * @param int[]                           $pending_ids Keyword ids with a waiting request.
	 * @return array<string,string>|null
	 */
	public static function pick_keyword( array $keywords, array $used_ids, array $pending_ids ): ?array {
		foreach ( $keywords as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id > 0 && ! in_array( $id, $used_ids, true ) && ! in_array( $id, $pending_ids, true ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * The one exception to the queue rule: may this call skip the Approval Queue?
	 *
	 * @param string $id       Ability id.
	 * @param string $source   admin, rest, mcp or cron.
	 * @param bool   $running  Autopilot is making this call.
	 * @param bool   $balanced The Balanced switch is on.
	 */
	public static function direct_rule( string $id, string $source, bool $running, bool $balanced ): bool {
		return $running && $balanced && 'cron' === $source && 'generate_article' === $id;
	}

	/**
	 * May Autopilot publish now instead of waiting for a person?
	 *
	 * @param string $id       Ability id.
	 * @param string $source   admin, rest, mcp or cron.
	 * @param bool   $running  Autopilot is making this call.
	 * @param bool   $balanced The Balanced switch is on.
	 * @param bool   $publish  The publishing switch is on.
	 */
	public static function publish_rule( string $id, string $source, bool $running, bool $balanced, bool $publish ): bool {
		return $running && $balanced && $publish && 'cron' === $source && 'draft_publish' === $id;
	}

	/**
	 * Text hash of a draft while Autopilot is publishing it, otherwise null.
	 *
	 * @param int $post_id Post id.
	 */
	public static function publishing_hash( int $post_id ): ?string {
		return ( self::$publishing && self::$publishing[0] === $post_id ) ? self::$publishing[1] : null;
	}

	/**
	 * Same rule with the live state.
	 *
	 * @param string $id     Ability id.
	 * @param string $source Request source.
	 */
	public static function runs_directly( string $id, string $source ): bool {
		if ( self::direct_rule( $id, $source, self::$running, (bool) Settings::get( 'autopilot_balanced' ) ) ) {
			return true;
		}
		if ( self::publish_rule( $id, $source, self::$running, (bool) Settings::get( 'autopilot_balanced' ), (bool) Settings::get( 'autopilot_publish' ) ) ) {
			return true;
		}
		return self::$running && 'cron' === $source && 'approve_draft' === $id && true === apply_filters( 'autopotamus_autopilot_direct', false, $id, $source );
	}

	/**
	 * Schedule or clear the next run to match the settings.
	 */
	public static function sync(): void {
		if ( ! Settings::get( 'autopilot_on' ) ) {
			if ( wp_next_scheduled( self::HOOK ) ) {
				wp_clear_scheduled_hook( self::HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( self::next_run( time(), (int) Settings::get( 'autopilot_hour' ), wp_timezone() ), self::HOOK );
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
	 * The scheduled run: attempt once, then plan the next day.
	 */
	public static function cron(): void {
		self::run( false );
		wp_clear_scheduled_hook( self::HOOK );
		self::sync();
	}

	/**
	 * Last run: array( time, status, message ) or an empty array.
	 *
	 * @return array{time?:int,status?:string,message?:string}
	 */
	public static function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Requests made this week.
	 *
	 * @param int $now Unix time.
	 */
	public static function used_this_week( int $now ): int {
		return Runs::count_autopilot_since( gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS ) );
	}

	/**
	 * Run once and remember the outcome. Never throws.
	 *
	 * @param bool $manual True when a person pressed "Run once now" (skips the once-a-day guard only).
	 * @return array{status:string,message:string}
	 */
	public static function run( bool $manual ): array {
		$now    = time();
		$result = self::attempt( $manual, $now );
		update_option(
			self::STATE,
			array(
				'time'    => $now,
				'status'  => $result['status'],
				'message' => $result['message'],
			),
			false
		);
		return $result;
	}

	/**
	 * Build a result.
	 *
	 * @param string $status  queued, skipped or error.
	 * @param string $message Text for the screen.
	 * @return array{status:string,message:string}
	 */
	private static function result( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * The checks and the one request.
	 *
	 * @param bool $manual Pressed by a person.
	 * @param int  $now    Unix time.
	 * @return array{status:string,message:string}
	 */
	private static function attempt( bool $manual, int $now ): array {
		if ( ! Settings::get( 'autopilot_on' ) ) {
			return self::result( 'skipped', __( 'Autopilot is off.', 'autopotamus' ) );
		}
		if ( Settings::get( 'pause_ai' ) ) {
			return self::result( 'skipped', __( 'Skipped: "Pause all AI" is on.', 'autopotamus' ) );
		}
		$hold = apply_filters( 'autopotamus_autopilot_hold', '', $now, $manual );
		if ( is_string( $hold ) && '' !== $hold ) {
			return self::result( 'skipped', $hold );
		}
		$cap = Budget::cap_micro();
		if ( $cap < 1 || Budget::spent_micro() >= $cap ) {
			return self::result( 'skipped', __( 'Skipped: no monthly budget is set, or it is used up.', 'autopotamus' ) );
		}
		$state = self::state();
		if ( ! $manual && ! empty( $state['time'] ) && wp_date( 'Y-m-d', (int) $state['time'] ) === wp_date( 'Y-m-d', $now ) ) {
			return self::result( 'skipped', __( 'Skipped: Autopilot already tried today.', 'autopotamus' ) );
		}
		$limit = max( 1, (int) Settings::get( 'autopilot_weekly' ) );
		if ( self::used_this_week( $now ) >= $limit ) {
			/* translators: %d: weekly limit. */
			return self::result( 'skipped', sprintf( __( 'Skipped: the weekly limit of %d is reached.', 'autopotamus' ), $limit ) );
		}
		$user = get_userdata( (int) Settings::get( 'autopilot_user' ) );
		if ( ! $user || ! user_can( $user, Caps::required( 'admin' ) ) ) {
			return self::result( 'skipped', __( 'Skipped: the user who switched Autopilot on no longer has permission. Switch it off and on again.', 'autopotamus' ) );
		}
		list( $used, $pending ) = Writer::busy_ids();
		$keyword = self::pick_keyword( array_reverse( Keywords::page( 'active', 1, 200 ) ), $used, $pending );
		if ( ! $keyword ) {
			return self::result( 'skipped', __( 'Skipped: every active keyword already has a draft or a waiting request.', 'autopotamus' ) );
		}
		$previous = get_current_user_id();
		wp_set_current_user( $user->ID );
		self::$running = true;
		try {
			$reply = Abilities::run( 'generate_article', array( 'keyword_id' => (int) $keyword['id'] ), 'cron' );
			if ( ! is_wp_error( $reply ) && Settings::get( 'autopilot_balanced' ) && ! empty( $reply['post_id'] ) ) {
				$written = get_post( (int) $reply['post_id'] );
				$hash    = $written ? Versions::post_hash( $written ) : '';
				do_action( 'autopotamus_autopilot_drafted', (int) $reply['post_id'], $keyword );
				if ( Settings::get( 'autopilot_publish' ) ) {
					self::$publishing = array( (int) $reply['post_id'], $hash );
					$published        = Abilities::run( 'draft_publish', array( 'post_id' => (int) $reply['post_id'] ), 'cron' );
				}
			}
		} finally {
			self::$running    = false;
			self::$publishing = null;
			wp_set_current_user( $previous );
		}
		if ( is_wp_error( $reply ) ) {
			return self::result( 'error', $reply->get_error_message() );
		}
		if ( isset( $published ) ) {
			if ( is_wp_error( $published ) ) {
				/* translators: 1: keyword, 2: reason it was not published. */
				return self::result( 'queued', sprintf( __( 'Wrote a draft for "%1$s". Not published: %2$s', 'autopotamus' ), $keyword['keyword'], $published->get_error_message() ) );
			}
			return self::result( 'queued', (string) $published['summary'] );
		}
		if ( Settings::get( 'autopilot_balanced' ) ) {
			/* translators: %s: keyword. */
			return self::result( 'queued', sprintf( __( 'Wrote a draft for "%s". Review it in the Approval Queue, Drafts.', 'autopotamus' ), $keyword['keyword'] ) );
		}
		/* translators: %s: keyword. */
		return self::result( 'queued', sprintf( __( 'Queued an article request for "%s". Approve it in the Approval Queue to write the draft.', 'autopotamus' ), $keyword['keyword'] ) );
	}
}
