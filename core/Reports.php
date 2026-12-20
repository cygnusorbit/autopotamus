<?php
/**
 * Report data and CSV text. Totals only: no email address, name or visitor detail is ever put in a report.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Reports {

	public const PERIODS = array( 7, 30, 90 );

	/**
	 * Reports that can be downloaded: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function catalog(): array {
		return array(
			'leads_by_day'        => __( 'Leads by day', 'autopotamus' ),
			'leads_by_article'    => __( 'Leads by article', 'autopotamus' ),
			'leads_by_keyword'    => __( 'Leads by keyword', 'autopotamus' ),
			'leads_by_source'     => __( 'Leads by source', 'autopotamus' ),
			'ai_usage'            => __( 'AI usage by action', 'autopotamus' ),
			'article_performance' => __( 'Article performance (Search Console)', 'autopotamus' ),
		);
	}

	/**
	 * A cell that a spreadsheet will not run as a formula: text that starts with = + - @ or a control character gets a leading apostrophe. Numbers pass through.
	 *
	 * @param mixed $value Cell value.
	 * @return int|float|string
	 */
	public static function cell( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		$text = (string) $value;
		if ( '' !== $text && in_array( $text[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/**
	 * CSV text for a header and rows.
	 *
	 * @param string[]                 $header Column names.
	 * @param array<int,array<mixed>> $rows   Rows.
	 */
	public static function csv( array $header, array $rows ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory buffer, no file.
		fputcsv( $handle, array_map( array( self::class, 'cell' ), $header ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- in-memory buffer.
		foreach ( $rows as $row ) {
			fputcsv( $handle, array_map( array( self::class, 'cell' ), $row ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- in-memory buffer.
		}
		rewind( $handle );
		$text = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory buffer.
		return $text;
	}

	/**
	 * Header and rows of one report, or null for an unknown report.
	 *
	 * @param string $id   Report id from catalog().
	 * @param int    $days 7, 30 or 90 (ignored by Article performance, which is always the latest 28 days).
	 * @return array{header:string[],rows:array<int,array<mixed>>}|null
	 */
	public static function build( string $id, int $days ): ?array {
		$days = in_array( $days, self::PERIODS, true ) ? $days : 30;
		$rows = array();
		switch ( $id ) {
			case 'leads_by_day':
				foreach ( Leads::daily( $days ) as $day => $count ) {
					$rows[] = array( (string) $day, (int) $count );
				}
				return array( 'header' => array( 'Day (UTC)', 'Leads' ), 'rows' => $rows );
			case 'leads_by_article':
				foreach ( Leads::top_posts( $days, 500 ) as $row ) {
					$title  = get_the_title( $row['post_id'] );
					$rows[] = array( '' !== $title ? wp_strip_all_tags( $title ) : '(deleted post)', (string) get_permalink( $row['post_id'] ), (int) $row['count'] );
				}
				return array( 'header' => array( 'Article', 'Address', 'Leads' ), 'rows' => $rows );
			case 'leads_by_keyword':
				foreach ( Leads::top_keywords( $days, 500 ) as $row ) {
					$rows[] = array( (string) $row['keyword'], (int) $row['count'] );
				}
				return array( 'header' => array( 'Keyword', 'Leads' ), 'rows' => $rows );
			case 'leads_by_source':
				foreach ( Leads::sources( $days, 500 ) as $row ) {
					$rows[] = array( '' !== $row['source'] ? $row['source'] : '(direct or untagged)', $row['medium'], (int) $row['count'] );
				}
				return array( 'header' => array( 'Source', 'Medium', 'Leads' ), 'rows' => $rows );
			case 'ai_usage':
				foreach ( Runs::usage_by_ability( Leads::since( $days ) ) as $row ) {
					$rows[] = array( (string) $row['ability'], (int) $row['calls'], (int) $row['tokens_in'], (int) $row['tokens_out'], Budget::format( (int) $row['cost'] ) );
				}
				return array( 'header' => array( 'Action', 'Calls', 'Tokens in', 'Tokens out', 'Cost (USD)' ), 'rows' => $rows );
			case 'article_performance':
				foreach ( SearchConsole::pages()['rows'] as $row ) {
					$rows[] = array( (string) $row['url'], (int) $row['clicks'], (int) $row['impr'], round( (float) $row['ctr'] * 100, 2 ), (float) $row['pos'], null === $row['prev_clicks'] ? '' : (int) $row['prev_clicks'], null === $row['prev_pos'] ? '' : (float) $row['prev_pos'] );
				}
				return array( 'header' => array( 'Page', 'Clicks', 'Impressions', 'CTR (%)', 'Position', 'Clicks before', 'Position before' ), 'rows' => $rows );
		}
		return null;
	}
}
