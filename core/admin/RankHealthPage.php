<?php
/**
 * Ranking Health screen: Striking distance, Low CTR and Slipping lists, from the stored Search Console rows. Read-only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Keywords;
use Autopotamus\Core\RankHealth;
use Autopotamus\Core\SearchConsole;
use Autopotamus\Core\TopicMap;

defined( 'ABSPATH' ) || exit;

final class RankHealthPage {

	/**
	 * Card shown when Search Console is not switched on, or nothing has been fetched yet. Returns true when the screen should stop.
	 */
	private static function gate(): bool {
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
		$data = SearchConsole::rankings();
		$kw   = array();
		foreach ( Keywords::page( 'active', 1, 500 ) as $row ) {
			$kw[ (int) $row['id'] ] = $row;
		}
		$data['rows'] = array_intersect_key( $data['rows'], $kw );
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'striking'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$lists = array(
			'striking' => RankHealth::striking( $data['rows'] ),
			'ctr'      => RankHealth::low_ctr( $data['rows'] ),
			'slipping' => RankHealth::slipping( $data['rows'] ),
		);
		$view  = isset( $lists[ $view ] ) ? $view : 'striking';
		$label = array(
			'striking' => __( 'Striking distance', 'autopotamus' ),
			'ctr'      => __( 'Low CTR', 'autopotamus' ),
			'slipping' => __( 'Slipping', 'autopotamus' ),
		);
		$tabs  = array();
		foreach ( $label as $id => $text ) {
			$tabs[ $id ] = array( sprintf( '%1$s (%2$d)', $text, count( $lists[ $id ] ) ), add_query_arg( 'view', $id, Menu::url( 'seo_ranking' ) ) );
		}
		$help = array(
			/* translators: 1: smallest position, 2: largest position, 3: smallest impressions. */
			'striking' => sprintf( __( 'Keywords at positions %1$d to %2$d with at least %3$d impressions. A better page or a stronger title can move them onto page one.', 'autopotamus' ), RankHealth::STRIKE_MIN, RankHealth::STRIKE_MAX, RankHealth::STRIKE_IMPR ),
			/* translators: 1: position, 2: impressions, 3: percent. */
			'ctr'      => sprintf( __( 'Keywords at position %1$d or better with at least %2$d impressions and a CTR under %3$s%%. The title or description may not match what people search for.', 'autopotamus' ), RankHealth::CTR_POS, RankHealth::CTR_IMPR, number_format_i18n( RankHealth::CTR_LOW * 100, 0 ) ),
			/* translators: %d: places. */
			'slipping' => sprintf( __( 'Keywords that fell %d or more places against the 28 days before. Check the page and refresh it if it is out of date.', 'autopotamus' ), RankHealth::SLIP ),
		);
		Ui::sub_tabs(
			$tabs,
			$view,
			static function () use ( $view, $lists, $label, $help, $kw, $data ): void {
				self::table( $label[ $view ], $help[ $view ], $lists[ $view ], $kw, $data['rows'] );
			},
			__( 'Ranking Health views', 'autopotamus' )
		);
	}

	/**
	 * One list.
	 *
	 * @param string           $title Title.
	 * @param string           $help  What the list means.
	 * @param int[]            $ids   Keyword ids.
	 * @param array<int,array> $kw    Keyword rows by id.
	 * @param array<int,array> $rows  Stored rows by id.
	 */
	private static function table( string $title, string $help, array $ids, array $kw, array $rows ): void {
		echo '<div class="ap-card">';
		Ui::card_head( $title, number_format_i18n( count( $ids ) ), $ids ? 'warn' : 'ok' );
		echo '<p class="ap-muted">' . esc_html( $help ) . '</p>';
		if ( ! $ids ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing here right now.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$posts = TopicMap::posts();
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Position', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Change', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Impressions', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'CTR', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Post', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $ids as $id ) {
			if ( ! isset( $kw[ $id ] ) ) {
				continue;
			}
			$r      = $rows[ $id ];
			$c      = RankHealth::change( $r );
			$cover  = TopicMap::cover( $kw[ $id ], $posts );
			$link   = $cover ? get_edit_post_link( $cover['id'], 'raw' ) : '';
			$action = $cover ? ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $cover['title'] ) . '</a>' : esc_html( $cover['title'] ) ) : '<a class="button" href="' . esc_url( add_query_arg( 'keyword_id', $id, Menu::url( 'writer' ) ) ) . '">' . esc_html__( 'Write it', 'autopotamus' ) . '</a>';
			echo '<tr><td>' . esc_html( (string) $kw[ $id ]['keyword'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td><td class="ap-num">' . ( null === $c ? '&ndash;' : esc_html( ( $c > 0 ? '+' : '' ) . number_format_i18n( $c, 1 ) ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['impr'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $r['ctr'] * 100, 1 ) ) . '%</td><td>' . $action . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $action is built from escaped parts.
		}
		echo '</tbody></table></div>';
	}
}
