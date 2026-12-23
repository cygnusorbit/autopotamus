<?php
/**
 * Earnings CSV import: read a report file from any network, let the owner match its columns, then add rows to the earnings ledger.
 * The file is read from the PHP upload temp file and is never kept. The read rows wait one hour in a per-user transient so the owner can match columns.
 * A row that was imported before is skipped, so the same file can be imported twice safely.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class EarningsImport {

	public const MAX_BYTES = 2097152;
	public const MAX_ROWS  = 5000;
	public const FIELDS    = array( 'date', 'amount', 'currency', 'article', 'id', 'note' );

	/**
	 * Name of the per-user transient.
	 */
	private static function key(): string {
		return 'autopotamus_earn_import_' . get_current_user_id();
	}

	/**
	 * Read a CSV file into a table of cells. The separator (comma, semicolon or tab) is taken from the first line.
	 *
	 * @param string $path PHP upload temp file.
	 * @return array<int,array<int,string>>|\WP_Error
	 */
	public static function read( string $path ) {
		$text = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the PHP upload temp file, not a URL.
		if ( false === $text || '' === trim( $text ) ) {
			return new \WP_Error( 'autopotamus_earning_import', __( 'The file is empty or cannot be read.', 'autopotamus' ) );
		}
		return self::parse( $text );
	}

	/**
	 * Parse CSV text into rows of cells. Empty lines are dropped. Quoted cells may hold line breaks.
	 *
	 * @param string $text CSV text.
	 * @return array<int,array<int,string>>|\WP_Error
	 */
	public static function parse( string $text ) {
		$text  = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$first = (string) strtok( $text, "\r\n" );
		$sep   = ',';
		foreach ( array( ';', "\t" ) as $try ) {
			if ( substr_count( $first, $try ) > substr_count( $first, $sep ) ) {
				$sep = $try;
			}
		}
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory buffer, no file.
		fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory buffer.
		rewind( $handle );
		$table = array();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv -- in-memory buffer.
		while ( false !== ( $cells = fgetcsv( $handle, 0, $sep, '"', '' ) ) ) {
			if ( ! is_array( $cells ) || ( 1 === count( $cells ) && ( null === $cells[0] || '' === trim( (string) $cells[0] ) ) ) ) {
				continue;
			}
			$table[] = array_map( static function ( $cell ): string {
				return trim( (string) $cell );
			}, $cells );
			if ( count( $table ) > self::MAX_ROWS + 1 ) {
				break;
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory buffer.
		if ( count( $table ) < 2 ) {
			return new \WP_Error( 'autopotamus_earning_import', __( 'The file needs a header line and at least one row.', 'autopotamus' ) );
		}
		if ( count( $table ) > self::MAX_ROWS + 1 ) {
			/* translators: %s: number of rows. */
			return new \WP_Error( 'autopotamus_earning_import', sprintf( __( 'The file has more than %s rows. Split it into smaller files.', 'autopotamus' ), number_format_i18n( self::MAX_ROWS ) ) );
		}
		return $table;
	}

	/**
	 * Keep a read table for the match step.
	 *
	 * @param array $table Rows of cells.
	 */
	public static function stage( array $table ): void {
		set_transient( self::key(), $table, HOUR_IN_SECONDS );
	}

	/**
	 * The kept table, or null when none is waiting or it expired.
	 *
	 * @return array<int,array<int,string>>|null
	 */
	public static function staged(): ?array {
		$data = get_transient( self::key() );
		return is_array( $data ) && count( $data ) >= 2 ? $data : null;
	}

	/**
	 * Forget the kept table.
	 */
	public static function clear(): void {
		delete_transient( self::key() );
	}

	/**
	 * Guess which column holds each field from the header names. Returns field => column number, or -1.
	 *
	 * @param array<int,string> $head Header cells.
	 * @return array<string,int>
	 */
	public static function guess( array $head ): array {
		$patterns = array(
			'amount'   => array( 'estimated earnings', 'earnings', 'revenue', 'commission', 'payout', 'amount', 'total' ),
			'date'     => array( 'date', 'day', 'period', 'month', 'time' ),
			'currency' => array( 'currency' ),
			'article'  => array( 'url', 'page', 'article', 'post', 'path', 'link' ),
			'id'       => array( 'transaction', 'order', 'reference', 'id' ),
			'note'     => array( 'note', 'description', 'product', 'item', 'name', 'memo' ),
		);
		$out  = array();
		$used = array();
		foreach ( $patterns as $field => $words ) {
			$out[ $field ] = -1;
			foreach ( $words as $word ) {
				foreach ( $head as $i => $label ) {
					if ( ! in_array( $i, $used, true ) && false !== strpos( strtolower( $label ), $word ) ) {
						$out[ $field ] = (int) $i;
						$used[]        = $i;
						break 2;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * What the header row says about the file: an AdSense report and the currency written in the amount header.
	 * Only used to preselect choices on the match screen; the owner can change both.
	 *
	 * @param array<int,string> $head Header cells.
	 * @return array{source:string,currency:string}
	 */
	public static function detect( array $head ): array {
		$out   = array( 'source' => '', 'currency' => '' );
		$guess = self::guess( $head );
		foreach ( $head as $label ) {
			if ( false !== strpos( strtolower( (string) $label ), 'estimated earnings' ) ) {
				$out['source'] = 'adsense';
				break;
			}
		}
		$amount = $guess['amount'] >= 0 && isset( $head[ $guess['amount'] ] ) ? (string) $head[ $guess['amount'] ] : '';
		if ( 1 === preg_match( '/\(([A-Za-z]{3})\)/', $amount, $m ) ) {
			$out['currency'] = strtoupper( $m[1] );
		}
		return $out;
	}

	/**
	 * Date formats the owner can choose.
	 *
	 * @return array<string,string>
	 */
	public static function date_formats(): array {
		return array(
			'auto' => __( 'Detect (year-month-day, or a written date like 22 Dec 2026)', 'autopotamus' ),
			'dmy'  => __( 'Day/month/year, for example 22/12/2026', 'autopotamus' ),
			'mdy'  => __( 'Month/day/year, for example 12/22/2026', 'autopotamus' ),
			'ymd'  => __( 'Year/month/day, for example 2026/12/22', 'autopotamus' ),
		);
	}

	/**
	 * Turn a typed date into Y-m-d, or an empty string.
	 *
	 * @param string $raw    Cell text.
	 * @param string $format Key of date_formats().
	 */
	public static function parse_date( string $raw, string $format ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$formats = array(
			'dmy' => array( 'd/m/Y', 'd-m-Y', 'd.m.Y' ),
			'mdy' => array( 'm/d/Y', 'm-d-Y' ),
			'ymd' => array( 'Y/m/d' ),
			'auto' => array( 'Y-m-d', 'Y/m/d', 'd M Y', 'j M Y', 'M j, Y', 'M d, Y', 'F j, Y', 'j F Y', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s' ),
		);
		foreach ( $formats[ $format ] ?? $formats['auto'] as $try ) {
			$dt = \DateTime::createFromFormat( '!' . $try, $raw, new \DateTimeZone( 'UTC' ) );
			$er = \DateTime::getLastErrors();
			if ( $dt && ( ! is_array( $er ) || ( 0 === $er['warning_count'] && 0 === $er['error_count'] ) ) ) {
				return $dt->format( 'Y-m-d' );
			}
		}
		if ( 'auto' === $format && 1 === preg_match( '/^(\d{4}-\d{2}-\d{2})[ T]/', $raw, $m ) ) {
			return self::parse_date( $m[1], 'auto' );
		}
		return '';
	}

	/**
	 * Post id for a cell that holds a post number or an address on this site, or 0.
	 *
	 * @param string $cell Cell text.
	 */
	private static function post_from( string $cell ): int {
		$cell = trim( $cell );
		if ( '' === $cell ) {
			return 0;
		}
		if ( ctype_digit( $cell ) ) {
			return get_post( (int) $cell ) ? (int) $cell : 0;
		}
		if ( 0 === strpos( $cell, '/' ) ) {
			$cell = home_url( $cell );
		}
		return (int) url_to_postid( esc_url_raw( $cell ) );
	}

	/**
	 * Add the staged rows to the ledger.
	 *
	 * @param array  $table      Rows of cells (header included when has_header is true).
	 * @param bool   $has_header Whether the first row is a header.
	 * @param array  $map        field => column number (-1 for none).
	 * @param string $source     Source id for every row.
	 * @param string $currency   Currency for rows without a currency column.
	 * @param string $format     Date format key.
	 * @return array{added:int,skipped:int,failed:int,errors:string[]}
	 */
	public static function run( array $table, bool $has_header, array $map, string $source, string $currency, string $format ): array {
		$out = array( 'added' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => array() );
		if ( $has_header ) {
			array_shift( $table );
		}
		$seen = array();
		foreach ( array_values( $table ) as $n => $cells ) {
			$line = $n + ( $has_header ? 2 : 1 );
			$get  = static function ( string $field ) use ( $map, $cells ): string {
				$i = $map[ $field ] ?? -1;
				return $i >= 0 && isset( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
			};
			$date = self::parse_date( $get( 'date' ), $format );
			if ( '' === $date ) {
				self::fail( $out, $line, __( 'the date could not be read. Choose the date format that matches the file.', 'autopotamus' ) );
				continue;
			}
			$in   = array(
				'earned_on' => $date,
				'source'    => $source,
				'amount'    => $get( 'amount' ),
				'currency'  => '' !== $get( 'currency' ) ? $get( 'currency' ) : $currency,
				'post_id'   => self::post_from( $get( 'article' ) ),
				'note'      => $get( 'note' ),
			);
			$hash = sha1( implode( '|', array( $source, $date, $get( 'amount' ), $in['currency'], $get( 'id' ), $get( 'note' ), $get( 'article' ) ) ) );
			$seen[ $hash ] = ( $seen[ $hash ] ?? 0 ) + 1;
			$res  = Earnings::add( $in, 'csv', $hash . '-' . $seen[ $hash ] );
			if ( is_wp_error( $res ) ) {
				if ( 'autopotamus_earning_dup' === $res->get_error_code() ) {
					++$out['skipped'];
				} else {
					self::fail( $out, $line, lcfirst( $res->get_error_message() ) );
				}
				continue;
			}
			++$out['added'];
		}
		return $out;
	}

	/**
	 * Count a failed row and keep the first few reasons.
	 *
	 * @param array  $out    Result being built.
	 * @param int    $line   Line number in the file.
	 * @param string $reason Why it failed.
	 */
	private static function fail( array &$out, int $line, string $reason ): void {
		++$out['failed'];
		if ( count( $out['errors'] ) < 5 ) {
			/* translators: 1: line number, 2: reason. */
			$out['errors'][] = sprintf( __( 'Line %1$d: %2$s', 'autopotamus' ), $line, $reason );
		}
	}
}
