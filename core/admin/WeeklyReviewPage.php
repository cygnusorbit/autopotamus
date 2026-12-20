<?php
/**
 * Weekly Review screen (5B): the last seven days in three parts, Needs you, Fixing now and Already fixed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Autopilot;
use Autopotamus\Core\Budget;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Dashboard;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Versions;
use Autopotamus\Core\WeeklyEmail;
use Autopotamus\Core\WeeklyReview;

defined( 'ABSPATH' ) || exit;

final class WeeklyReviewPage {

	public const ACTION_TEST = 'autopotamus_weekly_email_test';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_TEST, array( self::class, 'handle_test' ) );
	}

	/**
	 * Send a test email now, then come back with the result.
	 */
	public static function handle_test(): void {
		check_admin_referer( self::ACTION_TEST );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$result = WeeklyEmail::send( time(), true );
		Notices::flash( 'sent' === $result['status'] ? 'success' : 'error', $result['message'] );
		wp_safe_redirect( Menu::url( 'weekly_review' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		Notices::show();
		$now  = time();
		$week = WeeklyReview::week( $now );
		$tiles = array(
			array( __( 'AI cost, last 7 days (USD)', 'autopotamus' ), Budget::format( $week['cost_micro'] ) ),
			array( __( 'AI calls', 'autopotamus' ), number_format_i18n( $week['calls'] ) ),
			array( __( 'Changes made', 'autopotamus' ), number_format_i18n( $week['changes'] ) ),
			array( __( 'Drafts created', 'autopotamus' ), number_format_i18n( $week['drafts'] ) ),
		);
		echo '<p class="ap-muted">' . esc_html__( 'The last 7 days. Nothing here is published for you: AI drafts stay drafts until you publish them.', 'autopotamus' ) . '</p>';
		echo '<div class="ap-card"><div class="ap-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html( $tile[0] ) . '</span><span class="ap-stat__value">' . esc_html( (string) $tile[1] ) . '</span></div>';
		}
		echo '</div></div>';

		DashboardPage::needs_you( Dashboard::snapshot(), true );

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Fixing now', 'autopotamus' ) );
		if ( Settings::get( 'autopilot_on' ) ) {
			$next = wp_next_scheduled( Autopilot::HOOK );
			/* translators: 1: next run time, 2: requests this week, 3: weekly limit. */
			echo '<p>' . esc_html( sprintf( __( 'Autopilot is on. Next run: %1$s. Requests in the last 7 days: %2$d of %3$d.', 'autopotamus' ), $next ? wp_date( 'Y-m-d H:i', (int) $next ) : __( 'not scheduled', 'autopotamus' ), Autopilot::used_this_week( $now ), max( 1, (int) Settings::get( 'autopilot_weekly' ) ) ) ) . ' <a href="' . esc_url( Menu::url( 'autopilot' ) ) . '">' . esc_html__( 'Open Autopilot', 'autopotamus' ) . '</a></p></div>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing is running. Autopilot is off, so everything runs when you press a button.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'autopilot' ) ) . '">' . esc_html__( 'Open Autopilot', 'autopotamus' ) . '</a></p></div>';
		}

		self::email_card();

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Already fixed', 'autopotamus' ) );
		$rows = WeeklyReview::changes( 20, $now );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No changes in the last 7 days.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$versions = Versions::by_runs( wp_list_pluck( $rows, 'id' ) );
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Time', 'autopotamus' ), __( 'What changed', 'autopotamus' ), __( 'Undo', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td class="ap-nowrap">' . esc_html( get_date_from_gmt( (string) $row['created_at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( (string) $row['summary'] ) . '</td><td>';
			$version = $versions[ (int) $row['id'] ] ?? null;
			if ( $version && 'applied' === $version['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="' . esc_attr( ActivityLogPage::ACTION_UNDO ) . '" />';
				echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( ActivityLogPage::ACTION_UNDO ) ) . '" />';
				echo '<input type="hidden" name="return" value="weekly_review" />';
				echo '<input type="hidden" name="version_id" value="' . esc_attr( (string) $version['id'] ) . '" />';
				echo '<button type="submit" class="button">' . esc_html__( 'Undo', 'autopotamus' ) . '</button></form>';
			} elseif ( $version ) {
				echo esc_html__( 'Undone', 'autopotamus' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><a href="' . esc_url( Menu::url( 'activity' ) ) . '">' . esc_html__( 'Open the Activity Log', 'autopotamus' ) . '</a></p></div>';
	}

	/**
	 * The Weekly email card: settings form, status, preview and test button.
	 */
	private static function email_card(): void {
		global $wp_locale;
		$name  = Settings::OPTION;
		$on    = (bool) Settings::get( 'weekly_email_on' );
		$next  = wp_next_scheduled( WeeklyEmail::HOOK );
		$state = WeeklyEmail::state();
		$to    = WeeklyEmail::recipient();

		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Weekly email', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'info' );
		settings_fields( Settings::GROUP );
		Ui::toggle( $name . '[weekly_email_on]', $on, __( 'Email the Weekly Review', 'autopotamus' ), __( 'Off by default. Sends a plain-text copy of this screen once a week through this site\'s own WordPress mail. Nothing is sent to any other service, and a week with nothing to report is skipped.', 'autopotamus' ) );
		echo '<p><label for="ap-weekly-email-to">' . esc_html__( 'Send to', 'autopotamus' ) . '</label><br />';
		echo '<input type="email" class="regular-text" id="ap-weekly-email-to" name="' . esc_attr( $name ) . '[weekly_email_to]" value="' . esc_attr( (string) Settings::get( 'weekly_email_to' ) ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '" /><br />';
		echo '<span class="ap-muted">' . esc_html__( 'Leave blank to use the site admin email.', 'autopotamus' ) . '</span></p>';
		echo '<p><label for="ap-weekly-email-day">' . esc_html__( 'Day', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-weekly-email-day" name="' . esc_attr( $name ) . '[weekly_email_day]">';
		for ( $d = 1; $d <= 7; $d++ ) {
			echo '<option value="' . esc_attr( (string) $d ) . '"' . selected( (int) Settings::get( 'weekly_email_day' ), $d, false ) . '>' . esc_html( $wp_locale->get_weekday( $d % 7 ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-weekly-email-hour">' . esc_html__( 'Time (site time zone)', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-weekly-email-hour" name="' . esc_attr( $name ) . '[weekly_email_hour]">';
		for ( $h = 0; $h < 24; $h++ ) {
			echo '<option value="' . esc_attr( (string) $h ) . '"' . selected( (int) Settings::get( 'weekly_email_hour' ), $h, false ) . '>' . esc_html( sprintf( '%02d:00', $h ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-muted">' . esc_html__( 'WordPress starts scheduled work only when the site gets a visit, so a quiet site can send late. Whether the email arrives depends on your host\'s mail setup.', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';

		$last = __( 'Never', 'autopotamus' );
		if ( ! empty( $state['time'] ) ) {
			$last = wp_date( 'Y-m-d H:i', (int) $state['time'] ) . ( ! empty( $state['test'] ) ? ' (' . __( 'test', 'autopotamus' ) . ')' : '' ) . ': ' . (string) ( $state['message'] ?? '' );
		}
		$rows = array(
			array( __( 'Status', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ),
			array( __( 'Sends to', 'autopotamus' ), '' !== $to ? $to : __( 'No valid address', 'autopotamus' ) ),
			array( __( 'Next email', 'autopotamus' ), ( $on && $next ) ? wp_date( 'Y-m-d H:i', (int) $next ) : __( 'Not scheduled', 'autopotamus' ) ),
			array( __( 'Last email', 'autopotamus' ), $last ),
		);
		echo '<div class="ap-card"><table class="ap-table"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( (string) $row[1] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		$mail = WeeklyEmail::compose( time() );
		echo '<details class="ap-details"><summary>' . esc_html__( 'Preview email', 'autopotamus' ) . '</summary>';
		echo '<p class="ap-muted">' . esc_html( $mail['subject'] ) . '</p>';
		echo '<pre class="ap-preview">' . esc_html( $mail['body'] ) . '</pre></details>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_TEST ) . '" />';
		wp_nonce_field( self::ACTION_TEST );
		echo '<p class="ap-muted">' . esc_html__( 'Sends this email to the address above now, even in a week with nothing to report.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Send a test email', 'autopotamus' ) . '</button></p></form></div>';
	}
}
