<?php
/**
 * Ranking Health: three lists made from the stored Search Console rows. Pure functions.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class RankHealth {

	public const STRIKE_MIN  = 8;
	public const STRIKE_MAX  = 20;
	public const STRIKE_IMPR = 10;
	public const CTR_POS     = 10;
	public const CTR_IMPR    = 100;
	public const CTR_LOW     = 0.02;
	public const SLIP        = 3;

	/**
	 * Places gained against the period before (positive is better), or null when there is no earlier figure.
	 *
	 * @param array $row Stored row.
	 */
	public static function change( array $row ): ?float {
		return isset( $row['prev'] ) && null !== $row['prev'] ? round( (float) $row['prev'] - (float) $row['pos'], 1 ) : null;
	}

	/**
	 * Keywords close to page one: position 8 to 20 with enough impressions, most impressions first.
	 *
	 * @param array<int,array> $rows Keyword id => row.
	 * @return int[]
	 */
	public static function striking( array $rows ): array {
		$ids = array_keys(
			array_filter(
				$rows,
				static function ( array $r ): bool {
					return $r['pos'] >= self::STRIKE_MIN && $r['pos'] <= self::STRIKE_MAX && $r['impr'] >= self::STRIKE_IMPR;
				}
			)
		);
		return self::by( $ids, $rows, 'impr' );
	}

	/**
	 * Page-one keywords that get few clicks: position 10 or better, enough impressions, CTR under the limit.
	 *
	 * @param array<int,array> $rows Keyword id => row.
	 * @return int[]
	 */
	public static function low_ctr( array $rows ): array {
		$ids = array_keys(
			array_filter(
				$rows,
				static function ( array $r ): bool {
					return $r['pos'] <= self::CTR_POS && $r['impr'] >= self::CTR_IMPR && $r['ctr'] < self::CTR_LOW;
				}
			)
		);
		return self::by( $ids, $rows, 'impr' );
	}

	/**
	 * Keywords that dropped: at least 3 places worse than the period before, the biggest drop first.
	 *
	 * @param array<int,array> $rows Keyword id => row.
	 * @return int[]
	 */
	public static function slipping( array $rows ): array {
		$ids = array_keys(
			array_filter(
				$rows,
				static function ( array $r ): bool {
					$c = self::change( $r );
					return null !== $c && $c <= -self::SLIP;
				}
			)
		);
		usort(
			$ids,
			static function ( int $a, int $b ) use ( $rows ): int {
				return array( self::change( $rows[ $a ] ), $a ) <=> array( self::change( $rows[ $b ] ), $b );
			}
		);
		return $ids;
	}

	/**
	 * Sort ids by one numeric column, largest first, then by id.
	 *
	 * @param int[]            $ids  Ids.
	 * @param array<int,array> $rows Rows.
	 * @param string           $col  Column.
	 * @return int[]
	 */
	private static function by( array $ids, array $rows, string $col ): array {
		usort(
			$ids,
			static function ( int $a, int $b ) use ( $rows, $col ): int {
				return array( $rows[ $b ][ $col ], $a ) <=> array( $rows[ $a ][ $col ], $b );
			}
		);
		return $ids;
	}
}
