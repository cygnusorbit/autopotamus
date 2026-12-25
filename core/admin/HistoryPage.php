<?php
/**
 * History screen: every AI Writer and Refresh run with its status, provider, tokens and cost. Read-only, from the Activity Log table.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Budget;
use Autopotamus\Core\Runs;

defined( 'ABSPATH' ) || exit;

final class HistoryPage {

	private const PER_PAGE = 30;

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$total = Runs::total_writing();
		$rows  = Runs::page_writing( $page, self::PER_PAGE );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Writing runs', 'autopotamus' ), number_format_i18n( $total ), 'info', Menu::url( 'activity' ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No writing runs yet. Write an article in AI Writer and it will appear here.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$status = array(
			'ok'               => __( 'Done', 'autopotamus' ),
			'error'            => __( 'Failed', 'autopotamus' ),
			'denied'           => __( 'Not allowed', 'autopotamus' ),
			'pending_approval' => __( 'Waiting for approval', 'autopotamus' ),
		);
		$kind   = array(
			'generate_article' => __( 'Article', 'autopotamus' ),
			'refresh_propose'  => __( 'Refresh', 'autopotamus' ),
			'draft_save'       => __( 'Agent article', 'autopotamus' ),
			'draft_publish'    => __( 'Agent publish', 'autopotamus' ),
		);
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Time (UTC)', 'autopotamus' ), __( 'Type', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'What happened', 'autopotamus' ), __( 'Provider', 'autopotamus' ), __( 'Tokens', 'autopotamus' ), __( 'Cost (USD)', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$text = '' !== (string) $row['error'] ? (string) $row['error'] : (string) $row['summary'];
			echo '<tr><td class="ap-nowrap">' . esc_html( (string) $row['created_at'] ) . '</td><td>' . esc_html( $kind[ $row['ability'] ] ?? (string) $row['ability'] ) . '</td><td>' . esc_html( $status[ $row['status'] ] ?? (string) $row['status'] ) . '</td><td>' . esc_html( $text ) . '</td>';
			echo '<td>' . ( '' !== (string) $row['provider'] ? esc_html( AiSettingsPage::provider_name( (string) $row['provider'] ) ) : '' ) . '</td>';
			echo '<td class="ap-num">' . esc_html( number_format_i18n( (int) $row['tokens_in'] + (int) $row['tokens_out'] ) ) . '</td><td class="ap-num">' . esc_html( Budget::format( (int) $row['cost_micro'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', Menu::url( 'content_history' ) ),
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
	}
}
