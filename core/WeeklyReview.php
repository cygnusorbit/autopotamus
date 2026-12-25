<?php
/**
 * Weekly Review data: which runs count as changes made, and the last seven days. Reads the activity log only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class WeeklyReview {

	public const DAYS = 7;

	/**
	 * Abilities that only read, test or undo, so they are not listed as changes made. Filter autopotamus_review_skip_abilities.
	 *
	 * @return string[]
	 */
	public static function skipped(): array {
		$skip = apply_filters( 'autopotamus_review_skip_abilities', array( 'ping', 'generate_text', 'test_edit', 'test_edit_queued', 'undo_change', 'keyword_suggest' ) );
		return is_array( $skip ) ? array_map( 'strval', $skip ) : array();
	}

	/**
	 * Does a successful run count as a change made?
	 *
	 * @param string   $ability Ability id.
	 * @param string   $status  Run status.
	 * @param string[] $skip    Abilities to leave out.
	 */
	public static function is_change( string $ability, string $status, array $skip ): bool {
		return 'ok' === $status && '' !== $ability && ! in_array( $ability, $skip, true );
	}

	/**
	 * Runs from the last seven days that count as changes, newest first (up to $limit).
	 *
	 * @param int $limit Most rows to return.
	 * @param int $now   Unix time.
	 * @return array<int,array<string,string>>
	 */
	public static function changes( int $limit, int $now ): array {
		$since = gmdate( 'Y-m-d H:i:s', $now - self::DAYS * DAY_IN_SECONDS );
		$skip  = self::skipped();
		$out   = array();
		foreach ( Runs::ok_since( $since, 500 ) as $row ) {
			if ( self::is_change( (string) $row['ability'], (string) $row['status'], $skip ) ) {
				$out[] = $row;
			}
		}
		return array_slice( $out, 0, max( 1, $limit ) );
	}

	/**
	 * Totals for the last seven days.
	 *
	 * @param int $now Unix time.
	 * @return array{cost_micro:int,calls:int,changes:int,drafts:int,days:array}
	 */
	public static function week( int $now ): array {
		$days    = Dashboard::fill_days( Runs::daily( self::DAYS, $now ), self::DAYS, $now );
		$changes = self::changes( 500, $now );
		$drafts  = 0;
		foreach ( $changes as $row ) {
			if ( in_array( $row['ability'], array( 'generate_article', 'draft_save' ), true ) ) {
				++$drafts;
			}
		}
		return array(
			'cost_micro' => (int) array_sum( wp_list_pluck( $days, 'cost_micro' ) ),
			'calls'      => Runs::count_ai_since( gmdate( 'Y-m-d H:i:s', $now - self::DAYS * DAY_IN_SECONDS ) ),
			'changes'    => count( $changes ),
			'drafts'     => $drafts,
			'days'       => $days,
		);
	}
}
