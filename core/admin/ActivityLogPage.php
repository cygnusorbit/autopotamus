<?php
/**
 * Activity Log: what ran, who started it, how it ended. Metadata only (see Runs).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Budget;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Runs;
use Autopotamus\Core\Versions;

defined( 'ABSPATH' ) || exit;

final class ActivityLogPage {

	public const ACTION   = 'autopotamus_run_test';
	public const ACTION_GENERATE = 'autopotamus_generate';
	public const ACTION_EDIT = 'autopotamus_test_edit';
	public const ACTION_UNDO = 'autopotamus_undo';
	private const PER_PAGE = 20;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION_GENERATE, array( self::class, 'handle_generate' ) );
		add_action( 'admin_post_' . self::ACTION_EDIT, array( self::class, 'handle_edit' ) );
		add_action( 'admin_post_' . self::ACTION_UNDO, array( self::class, 'handle_undo' ) );
	}

	/**
	 * Run the test ability through the registry (so it is permission-checked and logged), then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$result = Abilities::run( 'ping', array(), 'admin' );
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', (string) ( $result['summary'] ?? __( 'Done.', 'autopotamus' ) ) );
		}
		wp_safe_redirect( Menu::url( 'activity' ) );
		exit;
	}

	/**
	 * Send the typed prompt through the generate_text ability (permission, pause switch, budget and logging happen there), then come back.
	 */
	public static function handle_generate(): void {
		check_admin_referer( self::ACTION_GENERATE );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$prompt = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '';
		$result = Abilities::run( 'generate_text', array( 'prompt' => $prompt ), 'admin' );
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			/* translators: %s: the text the AI wrote. */
			Notices::flash( 'success', sprintf( __( 'Reply: %s', 'autopotamus' ), $result['text'] ) );
		}
		wp_safe_redirect( Menu::url( 'activity' ) );
		exit;
	}

	/**
	 * Change the scratch value through the test_edit ability, then come back.
	 */
	public static function handle_edit(): void {
		check_admin_referer( self::ACTION_EDIT );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$value  = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
		$result = Abilities::run( 'test_edit', array( 'value' => $value ), 'admin' );
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', (string) $result['summary'] );
		}
		wp_safe_redirect( Menu::url( 'activity' ) );
		exit;
	}

	/**
	 * Undo one change through the undo_change ability, then come back.
	 */
	public static function handle_undo(): void {
		check_admin_referer( self::ACTION_UNDO );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$result = Abilities::run( 'undo_change', array( 'version_id' => isset( $_POST['version_id'] ) ? absint( $_POST['version_id'] ) : 0 ), 'admin' );
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', (string) $result['summary'] );
		}
		$back = isset( $_POST['return'] ) && 'weekly_review' === sanitize_key( wp_unslash( $_POST['return'] ) ) ? 'weekly_review' : 'activity';
		wp_safe_redirect( Menu::url( $back ) );
		exit;
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		Notices::show();

		$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$total = Runs::total();
		$rows  = Runs::page( $page, self::PER_PAGE );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing has run yet.', 'autopotamus' ) . '</p>';
			self::test_forms();
			return;
		}
		$versions = Versions::by_runs( wp_list_pluck( $rows, 'id' ) );
		$labels = array(
			'ok'               => __( 'OK', 'autopotamus' ),
			'error'            => __( 'Error', 'autopotamus' ),
			'denied'           => __( 'Denied', 'autopotamus' ),
			'pending_approval' => __( 'Waiting for approval', 'autopotamus' ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Recent activity', 'autopotamus' ), number_format_i18n( $total ) );
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Time', 'autopotamus' ), __( 'Ability', 'autopotamus' ), __( 'Source', 'autopotamus' ), __( 'User', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Details', 'autopotamus' ), __( 'Undo', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$user    = (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;
			$details = '' !== $row['error'] ? $row['error'] : $row['summary'];
			echo '<tr><td class="ap-nowrap">' . esc_html( get_date_from_gmt( $row['created_at'], 'Y-m-d H:i' ) ) . '</td>';
			echo '<td>' . esc_html( $row['ability'] ) . '</td><td>' . esc_html( $row['source'] ) . '</td>';
			echo '<td>' . esc_html( $user ? $user->display_name : __( 'System', 'autopotamus' ) ) . '</td>';
			$looks = array(
				'ok'               => 'ap-badge--ok',
				'error'            => 'ap-badge--bad',
				'denied'           => 'ap-badge--bad',
				'pending_approval' => 'ap-badge--warn',
			);
			echo '<td class="ap-nowrap"><span class="ap-badge ' . esc_attr( $looks[ $row['status'] ] ?? 'ap-badge--info' ) . '">' . esc_html( $labels[ $row['status'] ] ?? $row['status'] ) . '</span></td>';
			echo '<td>' . esc_html( $details ) . '</td><td>';
			$version = $versions[ (int) $row['id'] ] ?? null;
			if ( $version && 'applied' === $version['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_UNDO ) . '" />';
				echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION_UNDO ) ) . '" />';
				echo '<input type="hidden" name="version_id" value="' . esc_attr( (string) $version['id'] ) . '" />';
				echo '<button type="submit" class="button">' . esc_html__( 'Undo', 'autopotamus' ) . '</button></form>';
			} elseif ( $version ) {
				echo esc_html__( 'Undone', 'autopotamus' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', Menu::url( 'activity' ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( $total / self::PER_PAGE ),
				'type'      => 'plain',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		if ( $links ) {
			echo '<p class="ap-pagination">' . wp_kses_post( $links ) . '</p>';
		}
		self::test_forms();
	}

	/**
	 * The test forms, shown under the log.
	 */
	private static function test_forms(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_GENERATE ) . '" />';
		wp_nonce_field( self::ACTION_GENERATE );
		echo '<p><label for="ap-prompt">' . esc_html__( 'Prompt', 'autopotamus' ) . '</label><br />';
		echo '<textarea id="ap-prompt" name="prompt" rows="3" maxlength="2000" class="large-text"></textarea></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Pressing the button sends this prompt and the model name to your default provider, once.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Generate test text', 'autopotamus' ) . '</button></p>';
		/* translators: 1: money spent this month, 2: monthly budget (USD). */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Recorded cost this month: $%1$s of $%2$s.', 'autopotamus' ), Budget::format( Budget::spent_micro() ), Budget::format( Budget::cap_micro() ) ) ) . '</p></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<button type="submit" class="button">' . esc_html__( 'Run a test ability', 'autopotamus' ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_EDIT ) . '" />';
		wp_nonce_field( self::ACTION_EDIT );
		echo '<p><label for="ap-scratch">' . esc_html__( 'Scratch value', 'autopotamus' ) . '</label><br />';
		echo '<input type="text" id="ap-scratch" name="value" class="regular-text" maxlength="200" /></p>';
		/* translators: %s: the current scratch value. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Current scratch value: %s', 'autopotamus' ), (string) get_option( 'autopotamus_scratch', '' ) ) ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Make a test change', 'autopotamus' ) . '</button></p></form>';
	}
}
