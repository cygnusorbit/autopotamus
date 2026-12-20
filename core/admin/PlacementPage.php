<?php
/**
 * Smart Placement screen: test two paragraph positions for one slot. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\AdvertStats;
use Autopotamus\Core\Adverts;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Placement;

defined( 'ABSPATH' ) || exit;

final class PlacementPage {

	public const ACTION = 'autopotamus_placement';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Start, stop or apply a test, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$slot = isset( $_POST['slot'] ) ? sanitize_key( wp_unslash( $_POST['slot'] ) ) : '';
		if ( 'start' === $op ) {
			$result = Placement::start( $slot, isset( $_POST['para_b'] ) ? absint( wp_unslash( $_POST['para_b'] ) ) : 0 );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Test started. Each post now shows one of the two positions.', 'autopotamus' ) );
			}
		} elseif ( 'stop' === $op ) {
			Placement::stop( $slot );
			Notices::flash( 'success', __( 'Test stopped. The slot is unchanged.', 'autopotamus' ) );
		} elseif ( 'apply' === $op ) {
			$result = Placement::apply( $slot );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', 'b' === $result ? __( 'Position B is now the slot\'s paragraph and the test has ended.', 'autopotamus' ) : __( 'Position A won. The slot keeps its paragraph and the test has ended.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'rev_placement' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$on    = AdvertStats::enabled();
		$slots = Adverts::slots();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Placement test', 'autopotamus' ), $on ? __( 'Counting is on', 'autopotamus' ) : __( 'Counting is off', 'autopotamus' ), $on ? 'ok' : 'warn', Menu::url( 'rev_settings' ) );
		echo '<p class="ap-muted">' . esc_html__( 'Compare two paragraph positions for one slot. Posts are split by post number, so a post always shows the same position and page caches stay correct. A winner needs at least 200 views in each position and a clear difference in click rate. Nothing changes until you press Use.', 'autopotamus' ) . '</p>';
		if ( ! $on ) {
			echo '<p class="ap-muted">' . esc_html__( 'Tests need the counts. Switch on adverts and "Count views and clicks on adverts" in Revenue Settings.', 'autopotamus' ) . '</p>';
		}
		echo '</div>';
		$tests = Placement::tests();
		foreach ( $tests as $id => $test ) {
			self::test_card( (string) $id, $test, $slots[ $id ] );
		}
		self::start_card( $slots, $tests );
		do_action( 'autopotamus_placement_page' );
	}

	/**
	 * One running test.
	 *
	 * @param string $id   Slot id.
	 * @param array  $test Test.
	 * @param array  $slot Slot.
	 */
	private static function test_card( string $id, array $test, array $slot ): void {
		$res    = Placement::result( $id );
		$states = array(
			'collecting' => array( __( 'Collecting', 'autopotamus' ), 'info' ),
			'no_clear'   => array( __( 'No clear difference', 'autopotamus' ), 'warn' ),
			'winner'     => array( __( 'Winner found', 'autopotamus' ), 'ok' ),
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( (string) $slot['name'], $states[ $res['status'] ][0], $states[ $res['status'] ][1] );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="slot" value="' . esc_attr( $id ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="ap-table"><thead><tr><th>' . esc_html__( 'Position', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Views', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Clicks', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Click rate', 'autopotamus' ) . '</th></tr></thead><tbody>';
		$rows = array(
			'a' => array(
				/* translators: %d: paragraph number. */
				sprintf( __( 'A: after paragraph %d', 'autopotamus' ), (int) $slot['para'] ),
				$res['a'],
			),
			'b' => array(
				/* translators: %d: paragraph number. */
				sprintf( __( 'B: after paragraph %d', 'autopotamus' ), (int) $test['para_b'] ),
				$res['b'],
			),
		);
		foreach ( $rows as $row ) {
			$views = (int) $row[1]['views'];
			$rate  = $views > 0 ? number_format_i18n( 100 * (int) $row[1]['clicks'] / $views, 1 ) . '%' : '-';
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $views ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row[1]['clicks'] ) ) . '</td><td class="ap-num">' . esc_html( $rate ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( 'winner' === $res['status'] ) {
			$win = 'b' === $res['winner'] ? (int) $test['para_b'] : (int) $slot['para'];
			/* translators: %d: paragraph number. */
			echo '<p>' . esc_html( sprintf( __( 'After paragraph %d gets clearly more clicks.', 'autopotamus' ), $win ) ) . '</p>';
		} elseif ( 'no_clear' === $res['status'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'Both positions have enough views and the difference is too small to trust. Keep the test running, or stop it and keep the slot as it is.', 'autopotamus' ) . '</p>';
		} else {
			/* translators: %s: smallest number of views. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Not enough data yet. Each position needs at least %s views.', 'autopotamus' ), number_format_i18n( Placement::MIN_VIEWS ) ) ) . '</p>';
		}
		echo '<p>';
		if ( 'winner' === $res['status'] ) {
			echo '<button type="submit" name="op" value="apply" class="button button-primary">' . esc_html__( 'Use the winner', 'autopotamus' ) . '</button> ';
		}
		echo '<button type="submit" name="op" value="stop" class="button">' . esc_html__( 'Stop test', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * Start a new test.
	 *
	 * @param array<string,array> $slots Slots.
	 * @param array<string,array> $tests Running tests.
	 */
	private static function start_card( array $slots, array $tests ): void {
		$free = array();
		$full = count( $tests ) >= Placement::max_tests();
		foreach ( $slots as $id => $slot ) {
			if ( ! $full && 'after_paragraph' === $slot['place'] && ! isset( $tests[ $id ] ) ) {
				$free[ (string) $id ] = $slot;
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'New test', 'autopotamus' ) );
		if ( $full ) {
			echo '<p class="ap-muted">' . esc_html__( 'A test is running. This site runs one test at a time, so stop or finish it before you start another.', 'autopotamus' ) . '</p></form>';
			return;
		}
		if ( ! $free ) {
			echo '<p class="ap-muted">' . esc_html__( 'You need a slot that shows after a paragraph, with no test running. Make one in Advert Manager.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'rev_adverts' ) ) . '">' . esc_html__( 'Open Advert Manager', 'autopotamus' ) . '</a></p></form>';
			return;
		}
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="start" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-pl-slot">' . esc_html__( 'Slot', 'autopotamus' ) . '</label><br /><select id="ap-pl-slot" name="slot">';
		foreach ( $free as $id => $slot ) {
			/* translators: 1: slot name, 2: paragraph number. */
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( sprintf( __( '%1$s (now after paragraph %2$d)', 'autopotamus' ), (string) $slot['name'], (int) $slot['para'] ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-pl-b">' . esc_html__( 'Position B: paragraph number (2 to 20)', 'autopotamus' ) . '</label><br /><input type="number" min="2" max="20" step="1" class="small-text" id="ap-pl-b" name="para_b" value="5" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Position A is the slot\'s own paragraph. Each post shows only one of the two, so a reader never sees both. One test per slot at a time.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Start test', 'autopotamus' ) . '</button></p></form>';
	}
}
