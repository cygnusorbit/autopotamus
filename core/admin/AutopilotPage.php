<?php
/**
 * Autopilot screen: switch, weekly limit, hour, status, and a "Run once now" button.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\AgentPublish;
use Autopotamus\Core\Autopilot;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class AutopilotPage {

	public const ACTION = 'autopotamus_autopilot_run';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Run once now, then come back with the result.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$result = Autopilot::run( true );
		Notices::flash( 'queued' === $result['status'] ? 'success' : 'error', $result['message'] );
		wp_safe_redirect( Menu::url( 'autopilot' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		Notices::show();
		$on    = (bool) Settings::get( 'autopilot_on' );
		$bal   = (bool) Settings::get( 'autopilot_balanced' );
		$pub   = (bool) Settings::get( 'autopilot_publish' );
		$limit = max( 1, (int) Settings::get( 'autopilot_weekly' ) );
		$next  = wp_next_scheduled( Autopilot::HOOK );
		$state = Autopilot::state();
		$rows  = array(
			array( __( 'Level', 'autopotamus' ), $bal ? ( $pub ? __( 'Balanced and publishing: Autopilot writes the draft and publishes it when it meets your conditions. Otherwise it stays a draft.', 'autopotamus' ) : __( 'Balanced: Autopilot writes the draft itself and spends AI budget without asking first. Drafts stay drafts until you publish them.', 'autopotamus' ) ) : __( 'Careful: Autopilot adds a request to the Approval Queue. Nothing is written or charged until you approve it.', 'autopotamus' ) ),
			array( __( 'Status', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ),
			array( __( 'Next run', 'autopotamus' ), ( $on && $next ) ? wp_date( 'Y-m-d H:i', (int) $next ) : __( 'Not scheduled', 'autopotamus' ) ),
			/* translators: 1: requests so far, 2: weekly limit. */
			array( __( 'Requests in the last 7 days', 'autopotamus' ), sprintf( __( '%1$d of %2$d', 'autopotamus' ), Autopilot::used_this_week( time() ), $limit ) ),
			array( __( 'Last run', 'autopotamus' ), ! empty( $state['time'] ) ? wp_date( 'Y-m-d H:i', (int) $state['time'] ) . ': ' . (string) ( $state['message'] ?? '' ) : __( 'Never', 'autopotamus' ) ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Status', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'info' );
		echo '<table class="ap-table"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( (string) $row[1] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Settings', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		Ui::toggle( Settings::OPTION . '[autopilot_on]', $on, __( 'Switch Autopilot on', 'autopotamus' ), __( 'Off by default. It uses the account that switches it on, and that account must keep administrator rights.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[autopilot_balanced]', $bal, __( 'Balanced: write drafts without asking first', 'autopotamus' ), __( 'Off by default (Careful). When on, the daily run writes the draft and spends AI budget straight away. It publishes only if you also switch on the setting below. Unattended AI content can fall under Google\'s spam policy on scaled content, so review every draft.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[autopilot_publish]', $pub, __( 'Publish drafts that meet your conditions', 'autopotamus' ), __( 'Off by default. Needs Balanced. The article goes live before anyone reads it, only when it meets every condition below. The Content Score does not check facts.', 'autopotamus' ) );
		$rules = AgentPublish::settings();
		$yes   = __( 'Yes', 'autopotamus' );
		$no    = __( 'No', 'autopotamus' );
		/* translators: 1: weekly limit, 2: lowest score, 3, 4 and 5: Yes or No. */
		$text = sprintf( __( 'Conditions: at most %1$d published in 7 days, Content Score %2$d or higher, a keyword from your list: %3$s, no similar post: %4$s, within your word range: %5$s.', 'autopotamus' ), $rules['weekly'], $rules['min_score'], $rules['need_keyword'] ? $yes : $no, $rules['block_similar'] ? $yes : $no, $rules['need_length'] ? $yes : $no );
		echo '<p class="ap-muted">' . esc_html( $text ) . ' <a href="' . esc_url( Menu::url( 'set_mcp' ) ) . '">' . esc_html__( 'Change conditions', 'autopotamus' ) . '</a></p>';
		echo '<p><label for="ap-autopilot-weekly">' . esc_html__( 'Most requests per week', 'autopotamus' ) . '</label><br />';
		echo '<input type="number" min="1" max="50" class="small-text" id="ap-autopilot-weekly" name="' . esc_attr( Settings::OPTION ) . '[autopilot_weekly]" value="' . esc_attr( (string) $limit ) . '" /></p>';
		echo '<p><label for="ap-autopilot-hour">' . esc_html__( 'Daily run time (site time zone)', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-autopilot-hour" name="' . esc_attr( Settings::OPTION ) . '[autopilot_hour]">';
		for ( $h = 0; $h < 24; $h++ ) {
			echo '<option value="' . esc_attr( (string) $h ) . '"' . selected( (int) Settings::get( 'autopilot_hour' ), $h, false ) . '>' . esc_html( sprintf( '%02d:00', $h ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Autopilot runs at most once a day. It stops for the day if something fails, and it skips a day when "Pause all AI" is on or the monthly budget is missing or used up. WordPress starts scheduled work only when the site gets a visit, so a quiet site can run late. Unattended AI content can fall under Google\'s spam policy on scaled content.', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Run once now', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Runs the same checks now and, if they pass, adds one request to the Approval Queue. It does not skip the weekly limit.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Run once now', 'autopotamus' ) . '</button></p></form>';
		do_action( 'autopotamus_autopilot_page' );
	}
}
