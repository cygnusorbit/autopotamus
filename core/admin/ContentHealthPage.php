<?php
/**
 * Content Health screen: tiles, a filter, the two limits, and a table of published posts with flags. Read-only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Caps;
use Autopotamus\Core\ContentHealth;
use Autopotamus\Core\Refresh;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class ContentHealthPage {

	public const ACTION = 'autopotamus_health_refresh';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Prepare a refresh proposal for one post, then come back with the result. The post itself is not changed.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer() above.
		$result  = Abilities::run( 'refresh_propose', array( 'post_id' => $post_id ), 'admin' );
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', (string) ( $result['summary'] ?? '' ) );
		}
		wp_safe_redirect( Menu::url( 'content_health' ) );
		exit;
	}

	/**
	 * Flag names for the screen.
	 *
	 * @return array<string,string>
	 */
	private static function labels(): array {
		return array(
			'low'   => __( 'Low score', 'autopotamus' ),
			'stale' => __( 'Stale', 'autopotamus' ),
			'thin'  => __( 'Thin', 'autopotamus' ),
		);
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		Notices::show();
		$labels = self::labels();
		$filter = isset( $_GET['flag'] ) ? sanitize_key( wp_unslash( $_GET['flag'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$filter = isset( $labels[ $filter ] ) ? $filter : '';
		$rows   = ContentHealth::rows();
		$sum    = ContentHealth::summary( $rows );
		$limits = ContentHealth::limits();

		echo '<p class="ap-muted">' . esc_html__( 'Scores published posts with the same rule-based Content Score used on drafts. It is an estimate, not a ranking guarantee. Scoring uses no AI or outside service and changes nothing. Only the Refresh button uses AI, and it never changes the live post. "Stale" counts age only; checking real ranking drops needs Search Console, which is not connected.', 'autopotamus' ) . '</p>';

		$tiles = array(
			array( __( 'Posts checked', 'autopotamus' ), $sum['total'] ),
			array( __( 'Flagged', 'autopotamus' ), $sum['flagged'] ),
			array( $labels['low'], $sum['low'] ),
			array( $labels['stale'], $sum['stale'] ),
			array( $labels['thin'], $sum['thin'] ),
		);
		echo '<div class="ap-card"><div class="ap-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html( $tile[0] ) . '</span><span class="ap-stat__value">' . esc_html( number_format_i18n( (int) $tile[1] ) ) . '</span></div>';
		}
		echo '</div></div>';

		echo '<p class="ap-filters">';
		foreach ( array( '' => __( 'All', 'autopotamus' ) ) + $labels as $key => $label ) {
			$url = '' === $key ? Menu::url( 'content_health' ) : add_query_arg( 'flag', $key, Menu::url( 'content_health' ) );
			echo '<a href="' . esc_url( $url ) . '"' . ( (string) $key === $filter ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</p>';

		$shown = array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $filter ): bool {
					return '' === $filter ? true : in_array( $filter, $row['flags'], true );
				}
			)
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Published posts', 'autopotamus' ), number_format_i18n( count( $shown ) ) );
		if ( ! $shown ) {
			echo '<p class="ap-muted">' . esc_html( $rows ? __( 'No post has this flag.', 'autopotamus' ) : __( 'No published posts yet.', 'autopotamus' ) ) . '</p></div>';
		} else {
			echo '<table class="ap-table"><thead><tr>';
			foreach ( array( __( 'Post', 'autopotamus' ), __( 'Keyword', 'autopotamus' ), __( 'Score', 'autopotamus' ), __( 'Last updated', 'autopotamus' ), __( 'Flags', 'autopotamus' ), __( 'What to improve', 'autopotamus' ), __( 'Refresh', 'autopotamus' ) ) as $head ) {
				echo '<th scope="col">' . esc_html( $head ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $shown as $row ) {
				$edit  = get_edit_post_link( (int) $row['id'], 'raw' );
				$title = '' === $row['title'] ? __( '(no title)', 'autopotamus' ) : $row['title'];
				echo '<tr><td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</td>';
				echo '<td>' . esc_html( '' === $row['keyword'] ? __( 'None found', 'autopotamus' ) : $row['keyword'] ) . '</td>';
				if ( null === $row['score'] ) {
					echo '<td>' . esc_html__( 'Not rated', 'autopotamus' ) . '</td>';
				} else {
					$class = in_array( 'low', $row['flags'], true ) ? 'ap-badge--bad' : 'ap-badge--ok';
					echo '<td><span class="ap-badge ' . esc_attr( $class ) . '">' . esc_html( (string) $row['score'] ) . '</span></td>';
				}
				echo '<td>' . esc_html( wp_date( 'Y-m-d', (int) $row['modified'] ) ) . '</td>';
				echo '<td>';
				foreach ( $row['flags'] as $flag ) {
					echo '<span class="ap-badge ' . esc_attr( 'low' === $flag ? 'ap-badge--bad' : 'ap-badge--warn' ) . '">' . esc_html( $labels[ $flag ] ?? $flag ) . '</span> ';
				}
				echo esc_html( $row['flags'] ? '' : '-' ) . '</td>';
				echo '<td>' . esc_html( $row['fixes'] ? implode( '; ', $row['fixes'] ) : '-' ) . '</td>';
				echo '<td>';
				if ( 'ready' === $row['proposal'] ) {
					echo '<a href="' . esc_url( add_query_arg( 'view', 'refreshes', Menu::url( 'approvals' ) ) ) . '">' . esc_html__( 'Proposal saved: review it', 'autopotamus' ) . '</a><br />';
				} elseif ( 'outdated' === $row['proposal'] ) {
					echo esc_html__( 'Saved proposal is out of date: the post changed.', 'autopotamus' ) . '<br />';
				}
				if ( ! empty( $row['lost'] ) ) {
					/* translators: %s: list such as "3 links, 2 images". */
					echo '<span class="ap-muted">' . esc_html( sprintf( __( 'A refresh would remove: %s.', 'autopotamus' ), Refresh::loss_text( $row['lost'] ) ) ) . '</span><br />';
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
				echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $row['id'] ) . '" />';
				echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
				echo '<button type="submit" class="button">' . esc_html( 'none' === $row['proposal'] ? __( 'Refresh', 'autopotamus' ) : __( 'Refresh again', 'autopotamus' ) ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
			echo '<p class="ap-muted">' . esc_html__( 'Refresh asks your AI provider to rewrite the post and saves the result as a proposal. It uses AI budget. The live post is not changed. A refresh keeps headings, paragraphs, lists, bold, italic, quotes, links and images. Items it cannot keep, such as tables, embeds and code blocks, are listed under the button, and Apply asks you to confirm.', 'autopotamus' ) . '</p></div>';
		}

		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Limits', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<div class="ap-limit-fields"><p class="ap-limit-field"><label for="ap-health-low">' . esc_html__( 'Flag a post as Low score when its score is under', 'autopotamus' ) . '</label>';
		echo '<input type="number" min="1" max="100" class="small-text" id="ap-health-low" name="' . esc_attr( Settings::OPTION ) . '[health_low_score]" value="' . esc_attr( (string) $limits['low_score'] ) . '" /></p>';
		echo '<p class="ap-limit-field"><label for="ap-health-stale">' . esc_html__( 'Flag a post as Stale when it was not updated for this many months', 'autopotamus' ) . '</label>';
		echo '<input type="number" min="1" max="120" class="small-text" id="ap-health-stale" name="' . esc_attr( Settings::OPTION ) . '[health_stale_months]" value="' . esc_attr( (string) $limits['stale_months'] ) . '" /></p></div>';
		echo '<p class="ap-muted">' . esc_html__( 'Thin uses the minimum words in your Site Profile (Setup Wizard, Content rules).', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';
	}
}
