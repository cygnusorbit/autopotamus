<?php
/**
 * Reports > Article Performance: clicks, impressions and position for each page, from the owner's own Search Console. Read-only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\SearchConsole;

defined( 'ABSPATH' ) || exit;

final class ArticlePerformancePage {

	private const SHOWN = 50;

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( RankTrackerPage::gate() ) {
			return;
		}
		$data = SearchConsole::pages();
		if ( ! $data['updated'] ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'No page data yet', 'autopotamus' ), '', 'warn', Menu::url( 'seo_settings' ) );
			echo '<p class="ap-muted">' . esc_html__( 'Page figures are stored with the next fetch. Press Fetch now on SEO Settings.', 'autopotamus' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( Menu::url( 'seo_settings' ) ) . '">' . esc_html__( 'Open SEO Settings', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$rows = array_slice( $data['rows'], 0, self::SHOWN );
		echo '<div class="ap-card">';
		/* translators: %d: pages shown. */
		Ui::card_head( __( 'Article Performance', 'autopotamus' ), sprintf( __( '%d pages', 'autopotamus' ), count( $rows ) ), $rows ? 'ok' : 'warn' );
		/* translators: %s: date and time. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Your own Search Console figures for the last 28 days, compared with the 28 days before. The busiest pages by impressions. Updated %s.', 'autopotamus' ), wp_date( 'Y-m-d H:i', $data['updated'] ) ) ) . '</p>';
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'Google returned no pages for this period.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Clicks', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Change', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Impressions', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'CTR', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Position', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$id    = (int) url_to_postid( (string) $row['url'] );
			$title = $id > 0 ? wp_strip_all_tags( get_the_title( $id ) ) : '';
			$path  = (string) wp_parse_url( (string) $row['url'], PHP_URL_PATH );
			$label = '' !== $title ? $title : ( '' !== $path ? $path : (string) $row['url'] );
			echo '<tr><td><a href="' . esc_url( (string) $row['url'] ) . '">' . esc_html( $label ) . '</a></td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['clicks'] ) ) . '</td><td>' . self::change( $row ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['impr'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (float) $row['ctr'] * 100, 1 ) ) . '%</td><td class="ap-num">' . esc_html( number_format_i18n( (float) $row['pos'], 1 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- change() escapes.
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Change in clicks against the 28 days before, as a badge.
	 *
	 * @param array $row Stored row.
	 */
	private static function change( array $row ): string {
		if ( null === $row['prev_clicks'] ) {
			return '<span class="ap-badge ap-badge--info">' . esc_html__( 'New', 'autopotamus' ) . '</span>';
		}
		$diff = (int) $row['clicks'] - (int) $row['prev_clicks'];
		if ( 0 === $diff ) {
			return '<span class="ap-muted">' . esc_html__( 'No change', 'autopotamus' ) . '</span>';
		}
		$text = ( $diff > 0 ? '+' : '' ) . number_format_i18n( $diff );
		return '<span class="ap-badge ' . ( $diff > 0 ? 'ap-badge--ok' : 'ap-badge--bad' ) . '">' . esc_html( $text ) . '</span>';
	}
}
