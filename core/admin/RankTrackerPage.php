<?php
/**
 * Rank Tracker screen: position, change, clicks, impressions and CTR for each active keyword, from the stored Search Console rows. Read-only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Keywords;
use Autopotamus\Core\RankHealth;
use Autopotamus\Core\SearchConsole;

defined( 'ABSPATH' ) || exit;

final class RankTrackerPage {

	/**
	 * Card shown when Search Console is not switched on, or nothing has been fetched yet. Returns true when the screen should stop.
	 */
	public static function gate(): bool {
		$st   = SearchConsole::state();
		$data = SearchConsole::rankings();
		if ( $st['on'] && $data['updated'] ) {
			return false;
		}
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Search Console', 'autopotamus' ), $st['on'] ? __( 'Waiting for data', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $st['on'] ? 'warn' : 'info', Menu::url( 'seo_settings' ) );
		echo '<p class="ap-muted">' . esc_html( $st['on'] ? __( 'Search Console is on but nothing has been fetched yet. Press Fetch now on SEO Settings.', 'autopotamus' ) : __( 'Connect your own Search Console on SEO Settings to see your positions here. It is off until you switch it on.', 'autopotamus' ) ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( Menu::url( 'seo_settings' ) ) . '">' . esc_html__( 'Open SEO Settings', 'autopotamus' ) . '</a></p></div>';
		return true;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( self::gate() ) {
			return;
		}
		$data     = SearchConsole::rankings();
		$keywords = Keywords::page( 'active', 1, 500 );
		$with     = array();
		$without  = array();
		foreach ( $keywords as $kw ) {
			if ( isset( $data['rows'][ (int) $kw['id'] ] ) ) {
				$with[] = $kw;
			} else {
				$without[] = $kw;
			}
		}
		usort(
			$with,
			static function ( array $a, array $b ) use ( $data ): int {
				return array( $data['rows'][ (int) $b['id'] ]['impr'], (int) $a['id'] ) <=> array( $data['rows'][ (int) $a['id'] ]['impr'], (int) $b['id'] );
			}
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Rank Tracker', 'autopotamus' ), sprintf( /* translators: 1: keywords with data, 2: active keywords. */ __( '%1$d of %2$d have data', 'autopotamus' ), count( $with ), count( $keywords ) ), $with ? 'ok' : 'warn' );
		echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: %s: date and time. */ __( 'Your own Search Console figures for the last 28 days, compared with the 28 days before. Updated %s. Positions are averages and arrive about three days late.', 'autopotamus' ), wp_date( 'Y-m-d H:i', $data['updated'] ) ) ) . '</p>';
		if ( ! $keywords ) {
			echo '<p class="ap-muted">' . esc_html__( 'No active keywords yet.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Add keywords in Keyword Research', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Position', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Change', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Clicks', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Impressions', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'CTR', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $with as $kw ) {
			$r = $data['rows'][ (int) $kw['id'] ];
			echo '<tr><td>' . esc_html( (string) $kw['keyword'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td><td>' . self::change_badge( $r ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['clicks'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['impr'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['ctr'] * 100, 1 ) ) . '%</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- change_badge() escapes.
		}
		foreach ( $without as $kw ) {
			echo '<tr><td>' . esc_html( (string) $kw['keyword'] ) . '</td><td colspan="5" class="ap-muted">' . esc_html__( 'No data yet. Google shows a keyword only after it got impressions for these exact words.', 'autopotamus' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Change against the period before, as a badge.
	 *
	 * @param array $row Stored row.
	 */
	private static function change_badge( array $row ): string {
		$c = RankHealth::change( $row );
		if ( null === $c ) {
			return '<span class="ap-badge ap-badge--info">' . esc_html__( 'New', 'autopotamus' ) . '</span>';
		}
		if ( 0.0 === $c ) {
			return '<span class="ap-muted">' . esc_html__( 'No change', 'autopotamus' ) . '</span>';
		}
		$text = sprintf( /* translators: %s: number of places. */ $c > 0 ? __( 'Up %s', 'autopotamus' ) : __( 'Down %s', 'autopotamus' ), number_format_i18n( abs( $c ), 1 ) );
		return '<span class="ap-badge ap-badge--' . ( $c > 0 ? 'ok' : 'bad' ) . '">' . esc_html( $text ) . '</span>';
	}
}
