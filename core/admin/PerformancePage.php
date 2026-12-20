<?php
/**
 * Settings > Performance: read-only facts about what Autopotamus adds to the public site, its scheduled jobs and its database size.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\DataTools;
use Autopotamus\Core\Perf;

defined( 'ABSPATH' ) || exit;

final class PerformancePage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$counts = array_filter( DataTools::counts(), static fn( $n ) => null !== $n );
		echo '<div class="ap-stats">';
		echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html__( 'Script files on the public site', 'autopotamus' ) . '</span><span class="ap-stat__value">0</span></div>';
		echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html__( 'Database size', 'autopotamus' ) . '</span><span class="ap-stat__value">' . esc_html( size_format( Perf::db_bytes(), 1 ) ) . '</span></div>';
		echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html__( 'Tables in use', 'autopotamus' ) . '</span><span class="ap-stat__value">' . esc_html( number_format_i18n( count( $counts ) ) ) . '</span></div>';
		echo '</div>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'On the public site', 'autopotamus' ), '', 'info' );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Loads on', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'State', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( Perf::front_end() as $row ) {
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td><span class="ap-badge ap-badge--' . ( $row[2] ? 'ok' : 'info' ) . '">' . ( $row[2] ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</span></td></tr>';
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Each feature adds a few lines of style, printed on the page that shows it. No script file and no style file is requested, and a page with none of these features gets nothing from Autopotamus.', 'autopotamus' ) . '</p></div>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Scheduled jobs', 'autopotamus' ), '', 'info' );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Job', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'When', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Next run', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( Perf::jobs() as $job ) {
			$next = null === $job[2]
				? '<span class="ap-muted">' . esc_html__( 'Not scheduled', 'autopotamus' ) . '</span>'
				: esc_html( wp_date( 'Y-m-d H:i', $job[2] ) );
			echo '<tr><td>' . esc_html( $job[0] ) . '</td><td>' . esc_html( $job[1] ) . '</td><td>' . $next . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $next is escaped above.
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'A job is scheduled only while the feature that needs it is on. Times are in the site time zone. WordPress runs jobs when the site gets a visit, or from a server cron (see Status).', 'autopotamus' ) . '</p></div>';
	}
}
