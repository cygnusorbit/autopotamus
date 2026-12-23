<?php
/**
 * Bulk and Schedule: a queue of keywords with planned times. An hourly check files one article request per due item in the Approval Queue
 * (source "bulk"); it never writes, publishes or spends anything itself. Stored in one option.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Bulk {

	public const HOOK      = 'autopotamus_bulk_tick';
	public const OPTION    = 'autopotamus_bulk';
	public const MAX_ITEMS = 50;
	public const PER_TICK  = 5;
	public const MAX_DAILY = 10;

	/**
	 * Most items in the queue. Core allows MAX_ITEMS; an add-on can raise it with the filter autopotamus_bulk_max_items.
	 */
	public static function max_items(): int {
		return max( 1, (int) apply_filters( 'autopotamus_bulk_max_items', self::MAX_ITEMS ) );
	}

	/**
	 * Most items per day. Core allows MAX_DAILY; filter autopotamus_bulk_max_daily.
	 */
	public static function max_daily(): int {
		return max( 1, (int) apply_filters( 'autopotamus_bulk_max_daily', self::MAX_DAILY ) );
	}

	/**
	 * Most requests filed in one hourly check. Core allows PER_TICK; filter autopotamus_bulk_per_tick.
	 */
	public static function per_tick(): int {
		return max( 1, (int) apply_filters( 'autopotamus_bulk_per_tick', self::PER_TICK ) );
	}

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'tick' ) );
		add_action( 'init', array( self::class, 'sync' ) );
	}

	/**
	 * Stored state: the user who planned the batch and the items.
	 *
	 * @return array{user:int,items:array<int,array<string,mixed>>}
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$items  = array();
		foreach ( is_array( $stored ) && isset( $stored['items'] ) && is_array( $stored['items'] ) ? $stored['items'] : array() as $item ) {
			if ( is_array( $item ) && isset( $item['kw'], $item['at'], $item['status'] ) ) {
				$items[] = array(
					'kw'     => absint( $item['kw'] ),
					'tpl'    => sanitize_key( (string) ( $item['tpl'] ?? '' ) ),
					'at'     => absint( $item['at'] ),
					'status' => in_array( $item['status'], array( 'queued', 'requested', 'skipped', 'error' ), true ) ? (string) $item['status'] : 'error',
					'msg'    => substr( sanitize_text_field( (string) ( $item['msg'] ?? '' ) ), 0, 200 ),
				);
			}
		}
		return array(
			'user'  => is_array( $stored ) ? absint( $stored['user'] ?? 0 ) : 0,
			'items' => $items,
		);
	}

	/**
	 * Save the state.
	 *
	 * @param array $state From state().
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Plan items. Pure: one slot per keyword, $per_day slots share each day.
	 *
	 * @param int[]  $keyword_ids Keyword ids, in order.
	 * @param string $template    Template id or an empty string.
	 * @param int    $start       Unix time of the first slot.
	 * @param int    $per_day     Items per day, 1 to MAX_DAILY.
	 * @return array<int,array<string,mixed>>
	 */
	public static function plan( array $keyword_ids, string $template, int $start, int $per_day ): array {
		$per_day = max( 1, min( self::max_daily(), $per_day ) );
		$ids     = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $keyword_ids ) ) ) ), 0, self::max_items() );
		$items   = array();
		foreach ( $ids as $i => $id ) {
			$items[] = array(
				'kw'     => $id,
				'tpl'    => $template,
				'at'     => $start + (int) floor( $i / $per_day ) * DAY_IN_SECONDS,
				'status' => 'queued',
				'msg'    => '',
			);
		}
		return $items;
	}

	/**
	 * Add planned items to the queue, keeping the room limit and skipping keywords already queued.
	 *
	 * @param array<int,array<string,mixed>> $items Items from plan().
	 * @param int                            $user  User who planned them.
	 * @return int Number added.
	 */
	public static function add( array $items, int $user ): int {
		$state  = self::state();
		$queued = array();
		foreach ( $state['items'] as $item ) {
			if ( 'queued' === $item['status'] ) {
				$queued[] = $item['kw'];
			}
		}
		$added = 0;
		foreach ( $items as $item ) {
			if ( count( $queued ) >= self::max_items() || in_array( $item['kw'], $queued, true ) ) {
				continue;
			}
			$state['items'][] = $item;
			$queued[]         = $item['kw'];
			++$added;
		}
		$state['user'] = $user;
		self::save( $state );
		self::sync();
		return $added;
	}

	/**
	 * Take a waiting item off the queue.
	 *
	 * @param int $keyword_id Keyword id.
	 */
	public static function cancel( int $keyword_id ): bool {
		$state = self::state();
		foreach ( $state['items'] as $i => $item ) {
			if ( 'queued' === $item['status'] && $item['kw'] === $keyword_id ) {
				unset( $state['items'][ $i ] );
				$state['items'] = array_values( $state['items'] );
				self::save( $state );
				self::sync();
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove every item that is no longer waiting.
	 */
	public static function clear_finished(): void {
		$state          = self::state();
		$state['items'] = array_values(
			array_filter(
				$state['items'],
				static function ( $item ) {
					return 'queued' === $item['status'];
				}
			)
		);
		self::save( $state );
	}

	/**
	 * Number of waiting items.
	 */
	public static function waiting(): int {
		$n = 0;
		foreach ( self::state()['items'] as $item ) {
			if ( 'queued' === $item['status'] ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Keep the hourly check scheduled only while something is waiting.
	 */
	public static function sync(): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( self::waiting() > 0 ) {
			if ( ! $next ) {
				wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
			}
		} elseif ( $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * The hourly check: file requests for due items. Waiting items stay waiting while AI is paused, the budget is not set or used up, or the planner lost permission.
	 */
	public static function tick(): void {
		if ( Settings::get( 'pause_ai' ) ) {
			return;
		}
		$cap = Budget::cap_micro();
		if ( $cap < 1 || Budget::spent_micro() >= $cap ) {
			return;
		}
		$state = self::state();
		$user  = get_userdata( $state['user'] );
		if ( ! $user || ! user_can( $user, Caps::required( 'admin' ) ) ) {
			return;
		}
		$now      = time();
		$done     = 0;
		$per_tick = self::per_tick();
		list( $used, $pending ) = Writer::busy_ids();
		$previous = get_current_user_id();
		wp_set_current_user( $user->ID );
		try {
			foreach ( $state['items'] as $i => $item ) {
				if ( $done >= $per_tick ) {
					break;
				}
				if ( 'queued' !== $item['status'] || $item['at'] > $now ) {
					continue;
				}
				++$done;
				$kw = Keywords::get( $item['kw'] );
				if ( ! $kw || 'active' !== $kw['status'] ) {
					$state['items'][ $i ]['status'] = 'skipped';
					$state['items'][ $i ]['msg']    = __( 'The keyword is gone or archived.', 'autopotamus' );
					continue;
				}
				if ( in_array( $item['kw'], $used, true ) || in_array( $item['kw'], $pending, true ) ) {
					$state['items'][ $i ]['status'] = 'skipped';
					$state['items'][ $i ]['msg']    = __( 'The keyword already has a draft or a waiting request.', 'autopotamus' );
					continue;
				}
				$input = array( 'keyword_id' => $item['kw'] );
				if ( '' !== $item['tpl'] ) {
					$input['template_id'] = $item['tpl'];
				}
				$reply = Abilities::run( 'generate_article', $input, 'bulk' );
				if ( is_wp_error( $reply ) ) {
					$state['items'][ $i ]['status'] = 'error';
					$state['items'][ $i ]['msg']    = $reply->get_error_message();
					continue;
				}
				$pending[]                       = $item['kw'];
				$state['items'][ $i ]['status'] = 'requested';
				$state['items'][ $i ]['msg']    = __( 'Request filed in the Approval Queue.', 'autopotamus' );
			}
		} finally {
			wp_set_current_user( $previous );
		}
		self::save( $state );
		self::sync();
	}
}
