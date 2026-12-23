<?php
/**
 * Bulk and Schedule screen: plan a batch of article requests and see the queue. Requests only reach the Approval Queue; the owner approves them there.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Bulk;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\Templates;
use Autopotamus\Core\Writer;

defined( 'ABSPATH' ) || exit;

final class BulkPage {

	public const ACTION = 'autopotamus_bulk';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Plan, cancel or clear, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'cancel' === $op ) {
			$removed = Bulk::cancel( isset( $_POST['kw_id'] ) ? absint( $_POST['kw_id'] ) : 0 );
			Notices::flash( $removed ? 'success' : 'error', $removed ? __( 'Taken off the queue.', 'autopotamus' ) : __( 'That item is no longer waiting.', 'autopotamus' ) );
		} elseif ( 'clear' === $op ) {
			Bulk::clear_finished();
			Notices::flash( 'success', __( 'Finished items cleared.', 'autopotamus' ) );
		} else {
			self::plan_from_post();
		}
		wp_safe_redirect( Menu::url( 'content_bulk' ) );
		exit;
	}

	/**
	 * Read the planning form (nonce already checked in handle()) and add the items.
	 */
	private static function plan_from_post(): void {
		$chosen = array();
		if ( isset( $_POST['kw'] ) && is_array( $_POST['kw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
			foreach ( wp_unslash( $_POST['kw'] ) as $id => $on ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in handle(); only keys and a literal "1" are used.
				if ( '1' === (string) $on ) {
					$chosen[] = absint( $id );
				}
			}
		}
		if ( ! $chosen ) {
			Notices::flash( 'error', __( 'Switch on at least one keyword.', 'autopotamus' ) );
			return;
		}
		$template = isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
		if ( '' !== $template && ! Templates::get( $template ) ) {
			Notices::flash( 'error', __( 'That template no longer exists.', 'autopotamus' ) );
			return;
		}
		$when  = isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
		$start = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $when, wp_timezone() );
		if ( ! $start ) {
			Notices::flash( 'error', __( 'Choose a start date and time.', 'autopotamus' ) );
			return;
		}
		$at    = max( time(), $start->getTimestamp() );
		$added = Bulk::add( Bulk::plan( $chosen, $template, $at, isset( $_POST['per_day'] ) ? absint( $_POST['per_day'] ) : 1 ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability are checked in guard() before this runs.
		/* translators: %d: number of keywords. */
		Notices::flash( $added > 0 ? 'success' : 'error', $added > 0 ? sprintf( _n( 'Planned %d keyword.', 'Planned %d keywords.', $added, 'autopotamus' ), $added ) : __( 'Nothing was added: those keywords are already waiting, or the queue is full.', 'autopotamus' ) );
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$state  = Bulk::state();
		$queued = array();
		foreach ( $state['items'] as $item ) {
			if ( 'queued' === $item['status'] ) {
				$queued[] = $item['kw'];
			}
		}
		list( $used, $pending ) = Writer::busy_ids();
		$free = array();
		foreach ( Keywords::page( 'active', 1, 200 ) as $row ) {
			$id = (int) $row['id'];
			if ( ! in_array( $id, $used, true ) && ! in_array( $id, $pending, true ) && ! in_array( $id, $queued, true ) ) {
				$free[] = $row;
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Plan a batch', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="plan" />';
		wp_nonce_field( self::ACTION );
		if ( ! $free ) {
			echo '<p class="ap-muted">' . esc_html__( 'Every active keyword already has a draft, a waiting request or a place in the queue.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Add keywords in Keyword Research', 'autopotamus' ) . '</a></p></form>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'Switch on the keywords to write about. Only keywords without a draft are listed.', 'autopotamus' ) . '</p>';
			foreach ( array_slice( $free, 0, Bulk::max_items() ) as $row ) {
				Ui::toggle( 'kw[' . (int) $row['id'] . ']', false, $row['keyword'] );
			}
			$templates = Templates::all();
			if ( $templates ) {
				echo '<p><label for="ap-bulk-template">' . esc_html__( 'Template', 'autopotamus' ) . '</label><br /><select id="ap-bulk-template" name="template_id"><option value="">' . esc_html__( 'No template', 'autopotamus' ) . '</option>';
				foreach ( $templates as $tid => $tpl ) {
					echo '<option value="' . esc_attr( (string) $tid ) . '">' . esc_html( $tpl['name'] ) . '</option>';
				}
				echo '</select></p>';
			}
			echo '<p><label for="ap-bulk-start">' . esc_html__( 'Start (site time)', 'autopotamus' ) . '</label><br /><input type="datetime-local" id="ap-bulk-start" name="start" value="' . esc_attr( wp_date( 'Y-m-d\TH:i', time() + HOUR_IN_SECONDS ) ) . '" required="required" /></p>';
			echo '<p><label for="ap-bulk-perday">' . esc_html__( 'Requests per day', 'autopotamus' ) . '</label><br /><input type="number" id="ap-bulk-perday" name="per_day" class="small-text" min="1" max="' . esc_attr( (string) Bulk::max_daily() ) . '" step="1" value="1" /></p>';
			echo '<p class="ap-muted">' . esc_html__( 'Nothing is written when a time comes. Each due keyword becomes a request in the Approval Queue, and you approve it there. Approving sends the outline and article prompts to your provider. The check runs once an hour and waits while "Pause all AI" is on or the monthly budget is not set or used up.', 'autopotamus' ) . '</p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add to queue', 'autopotamus' ) . '</button></p></form>';
		}

		echo '<div class="ap-card">';
		$next = wp_next_scheduled( Bulk::HOOK );
		Ui::card_head( __( 'Queue', 'autopotamus' ), number_format_i18n( Bulk::waiting() ) . ' ' . __( 'waiting', 'autopotamus' ) );
		if ( ! $state['items'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing planned yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		if ( $next ) {
			/* translators: %s: date and time. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Next check: %s', 'autopotamus' ), wp_date( 'Y-m-d H:i', $next ) ) ) . '</p>';
		}
		$labels = array(
			'queued'    => __( 'Waiting', 'autopotamus' ),
			'requested' => __( 'Request filed', 'autopotamus' ),
			'skipped'   => __( 'Skipped', 'autopotamus' ),
			'error'     => __( 'Failed', 'autopotamus' ),
		);
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Keyword', 'autopotamus' ), __( 'Planned for', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Note', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $state['items'] as $item ) {
			$kw = Keywords::get( $item['kw'] );
			echo '<tr><td>' . esc_html( $kw ? $kw['keyword'] : '#' . $item['kw'] ) . '</td><td class="ap-nowrap">' . esc_html( wp_date( 'Y-m-d H:i', $item['at'] ) ) . '</td><td>' . esc_html( $labels[ $item['status'] ] ?? $item['status'] ) . '</td><td>' . esc_html( $item['msg'] ) . '</td><td>';
			if ( 'queued' === $item['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="kw_id" value="' . esc_attr( (string) $item['kw'] ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="cancel">' . esc_html__( 'Cancel', 'autopotamus' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><button type="submit" class="button" name="op" value="clear">' . esc_html__( 'Clear finished items', 'autopotamus' ) . '</button></p></form></div>';
	}
}
