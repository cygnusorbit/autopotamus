<?php
/**
 * Content Calendar screen: plan a date for a keyword, see the plans by month. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\ContentCalendar;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\TopicMap;

defined( 'ABSPATH' ) || exit;

final class ContentCalendarPage {

	public const ACTION = 'autopotamus_calendar';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Plan or remove, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['keyword_id'] ) ? absint( $_POST['keyword_id'] ) : 0;
		if ( 'plan' === $op ) {
			$result = ContentCalendar::plan( $id, isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '' );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Plan saved.', 'autopotamus' ) );
			}
		} elseif ( 'remove' === $op ) {
			$removed = ContentCalendar::remove( $id );
			Notices::flash( $removed ? 'success' : 'error', $removed ? __( 'Plan removed.', 'autopotamus' ) : __( 'That plan no longer exists.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'seo_calendar' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$keywords = Keywords::page( 'active', 1, TopicMap::MAX );
		if ( ! $keywords ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Content Calendar', 'autopotamus' ) );
			echo '<p class="ap-muted">' . esc_html__( 'Add keywords first. You plan a date for each keyword you want to write.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Open Keyword Research', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$want  = isset( $_GET['keyword_id'] ) ? absint( $_GET['keyword_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of the keyword to preselect.
		$today = wp_date( 'Y-m-d' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Plan a keyword', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="plan" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-cal-kw">' . esc_html__( 'Keyword', 'autopotamus' ) . '</label><br /><select id="ap-cal-kw" name="keyword_id">';
		foreach ( $keywords as $row ) {
			echo '<option value="' . esc_attr( $row['id'] ) . '"' . selected( $want, (int) $row['id'], false ) . '>' . esc_html( $row['keyword'] ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-cal-date">' . esc_html__( 'Publish date', 'autopotamus' ) . '</label><br /><input type="date" id="ap-cal-date" name="date" value="' . esc_attr( $today ) . '" min="' . esc_attr( $today ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Choosing a keyword that is already planned moves its date. Planning does not write or publish anything.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save plan', 'autopotamus' ) . '</button></p></form>';

		$plans = ContentCalendar::plans();
		$posts = TopicMap::posts();
		$rows  = array();
		foreach ( $plans as $kid => $date ) {
			$kw = Keywords::get( (int) $kid );
			if ( $kw && 'active' === $kw['status'] ) {
				$cover   = TopicMap::cover( $kw, $posts );
				$rows[]  = array( $kw, $date, $cover, ContentCalendar::state( $date, $cover, $today ) );
			}
		}
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Planned keywords', 'autopotamus' ), number_format_i18n( count( $rows ) ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing planned yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$labels = array(
			'idea'      => array( __( 'Idea', 'autopotamus' ), 'info' ),
			'draft'     => array( __( 'Draft', 'autopotamus' ), 'warn' ),
			'published' => array( __( 'Published', 'autopotamus' ), 'ok' ),
			'overdue'   => array( __( 'Overdue', 'autopotamus' ), 'bad' ),
		);
		$month = '';
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Date', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Keyword', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'State', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$m = wp_date( 'F Y', (int) strtotime( $r[1] . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
			if ( $m !== $month ) {
				$month = $m;
				echo '<tr><th scope="rowgroup" colspan="4">' . esc_html( $month ) . '</th></tr>';
			}
			$label = $labels[ $r[3] ];
			echo '<tr><td class="ap-nowrap">' . esc_html( $r[1] ) . '</td><td>' . esc_html( (string) $r[0]['keyword'] ) . '</td><td><span class="ap-badge ap-badge--' . esc_attr( $label[1] ) . '">' . esc_html( $label[0] ) . '</span>';
			if ( $r[2] ) {
				$link = get_edit_post_link( $r[2]['id'], 'raw' );
				echo ' ' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $r[2]['title'] ) . '</a>' : esc_html( $r[2]['title'] ) );
			}
			echo '</td><td>';
			if ( ! $r[2] ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'keyword_id', (int) $r[0]['id'], Menu::url( 'writer' ) ) ) . '">' . esc_html__( 'Write it', 'autopotamus' ) . '</a> ';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="keyword_id" value="' . esc_attr( (string) $r[0]['id'] ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="remove">' . esc_html__( 'Remove', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
