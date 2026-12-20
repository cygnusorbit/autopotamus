<?php
/**
 * Social Media Calendar: one month of posts, listed by day. Read only; each post links to the screen where it is reviewed or edited.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Leads;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class SocialCalendarPage {

	/**
	 * Where a post is worked on.
	 *
	 * @param array $row Post row.
	 */
	private static function url( array $row ): string {
		if ( 'draft' === $row['status'] ) {
			return add_query_arg( 'edit', (string) $row['id'], Menu::url( 'social_new' ) );
		}
		if ( 'approval' === $row['status'] ) {
			return add_query_arg( 'confirm', (string) $row['id'], Menu::url( 'social_posts' ) );
		}
		return add_query_arg( 'status', (string) $row['status'], Menu::url( 'social_posts' ) );
	}

	/**
	 * Render.
	 */
	public static function render(): void {
		$tz   = wp_timezone();
		$utc  = new \DateTimeZone( 'UTC' );
		$m    = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of month.
		$date = preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $m ) ? date_create_immutable( $m . '-01 00:00:00', $tz ) : false;
		$first = false !== $date ? $date : new \DateTimeImmutable( 'first day of this month 00:00:00', $tz );
		$prev  = $first->modify( '-1 month' );
		$next  = $first->modify( '+1 month' );
		$rows  = Social::month_posts( $first->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $next->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
		$base  = Menu::url( 'social_calendar' );
		echo '<nav class="ap-filters" aria-label="' . esc_attr__( 'Month', 'autopotamus' ) . '"><a href="' . esc_url( add_query_arg( 'm', $prev->format( 'Y-m' ), $base ) ) . '">' . esc_html__( 'Previous month', 'autopotamus' ) . '</a> <a href="' . esc_url( $base ) . '">' . esc_html__( 'This month', 'autopotamus' ) . '</a> <a href="' . esc_url( add_query_arg( 'm', $next->format( 'Y-m' ), $base ) ) . '">' . esc_html__( 'Next month', 'autopotamus' ) . '</a></nav>';
		$by_day = array();
		$count  = array_fill_keys( array_keys( Social::statuses() ), 0 );
		foreach ( $rows as $row ) {
			$when = 'published' === $row['status'] ? (string) $row['published_at'] : (string) $row['scheduled_at'];
			$by_day[ get_date_from_gmt( $when, 'Y-m-d' ) ][] = array( 'row' => $row, 'time' => get_date_from_gmt( $when, 'H:i' ) );
			if ( isset( $count[ $row['status'] ] ) ) {
				++$count[ $row['status'] ];
			}
		}
		$accounts = Social::accounts();
		echo '<div class="ap-card">';
		Ui::card_head( wp_date( 'F Y', $first->getTimestamp(), $tz ), number_format_i18n( count( $rows ) ), 'info' );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No post is planned or published in this month.', 'autopotamus' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Menu::url( 'social_new' ) ) . '">' . esc_html__( 'New post', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$parts = array();
		foreach ( $count as $status => $n ) {
			if ( $n > 0 ) {
				$parts[] = Social::statuses()[ $status ] . ': ' . number_format_i18n( $n );
			}
		}
		/* translators: %s: time zone. */
		echo '<p class="ap-muted">' . esc_html( implode( ' · ', $parts ) . ' · ' . sprintf( __( 'Times are site time (%s).', 'autopotamus' ), wp_timezone_string() ) ) . '</p>';
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Day', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Posts', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $by_day as $day => $items ) {
			$stamp = ( new \DateTimeImmutable( $day . ' 12:00:00', $tz ) )->getTimestamp();
			echo '<tr><th scope="row" class="ap-nowrap">' . esc_html( wp_date( 'D j M', $stamp, $tz ) ) . '</th><td>';
			foreach ( $items as $item ) {
				$row     = $item['row'];
				$variant = 'published' === $row['status'] ? 'ok' : ( 'failed' === $row['status'] ? 'bad' : ( 'draft' === $row['status'] ? 'info' : 'warn' ) );
				$acc     = $accounts[ $row['account_id'] ] ?? null;
				$label   = null !== $acc ? Social::network_label( (string) $acc['network'] ) . ' · ' . $acc['name'] : '-';
				echo '<p><span class="ap-nowrap">' . esc_html( $item['time'] ) . '</span> <span class="ap-badge ap-badge--' . esc_attr( $variant ) . '">' . esc_html( Social::statuses()[ $row['status'] ] ) . '</span> ' . esc_html( $label ) . '<br /><a href="' . esc_url( self::url( $row ) ) . '">' . esc_html( Leads::cut( (string) $row['content'], 70 ) ) . '</a></p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
