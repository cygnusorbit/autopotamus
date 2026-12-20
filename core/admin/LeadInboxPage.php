<?php
/**
 * Lead Inbox: every lead with its source, a status and notes. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Offers;

defined( 'ABSPATH' ) || exit;

final class LeadInboxPage {

	public const ACTION   = 'autopotamus_lead';
	public const PER_PAGE = 25;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the status and notes of one lead, or delete it, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( 'delete' === $op ) {
			if ( Leads::delete( $id ) ) {
				Notices::flash( 'success', __( 'Lead deleted.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', __( 'That lead no longer exists.', 'autopotamus' ) );
			}
			wp_safe_redirect( Menu::url( 'leads_inbox' ) );
			exit;
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$notes  = isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Leads::save.
		if ( Leads::save( $id, $status, (string) $notes ) ) {
			Notices::flash( 'success', __( 'Lead saved.', 'autopotamus' ) );
		} else {
			Notices::flash( 'error', __( 'The lead could not be saved. Check that it still exists.', 'autopotamus' ) );
		}
		wp_safe_redirect( add_query_arg( 'lead', (string) $id, Menu::url( 'leads_inbox' ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$id  = isset( $_GET['lead'] ) ? absint( wp_unslash( $_GET['lead'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row = $id > 0 ? Leads::get( $id ) : null;
		if ( $row ) {
			self::detail( $row );
		}
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = isset( Leads::statuses()[ $status ] ) ? $status : '';
		$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$counts = Leads::counts();
		/* translators: %s: number of leads. */
		$tabs = array( '' => array( sprintf( __( 'All (%s)', 'autopotamus' ), number_format_i18n( array_sum( $counts ) ) ), Menu::url( 'leads_inbox' ) ) );
		foreach ( Leads::statuses() as $key => $label ) {
			/* translators: 1: status, 2: number of leads. */
			$tabs[ $key ] = array( sprintf( __( '%1$s (%2$s)', 'autopotamus' ), $label, number_format_i18n( (int) ( $counts[ $key ] ?? 0 ) ) ), add_query_arg( 'status', $key, Menu::url( 'leads_inbox' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			$status,
			static function () use ( $status, $q ): void {
				self::search( $status, $q );
				self::table( $status, $q );
			},
			__( 'Lead statuses', 'autopotamus' )
		);
	}

	/**
	 * The search box (a GET form, so the address can be shared).
	 *
	 * @param string $status Chosen status.
	 * @param string $q      Search text.
	 */
	private static function search( string $status, string $q ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'leads_inbox' ) ) . '" />';
		if ( '' !== $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '" />';
		}
		echo '<p><label for="ap-lead-q">' . esc_html__( 'Search by email or name', 'autopotamus' ) . '</label><br /><input type="search" class="regular-text" id="ap-lead-q" name="q" value="' . esc_attr( $q ) . '" /> <button type="submit" class="button">' . esc_html__( 'Search', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * The list of leads.
	 *
	 * @param string $status Chosen status.
	 * @param string $q      Search text.
	 */
	private static function table( string $status, string $q ): void {
		$filters = array( 'status' => $status, 'q' => $q );
		$total   = Leads::total( $filters );
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$rows    = Leads::page( $filters, $page, self::PER_PAGE );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Leads', 'autopotamus' ), number_format_i18n( $total ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No leads here yet. Switch the sign-up form on in Lead Capture.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Lead', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Article', 'autopotamus' ), __( 'Keyword', 'autopotamus' ), __( 'Campaign', 'autopotamus' ), __( 'Device', 'autopotamus' ), __( 'Added', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$lead_url = add_query_arg( 'lead', (string) $row['id'], Menu::url( 'leads_inbox' ) );
			echo '<tr><td>' . esc_html( (string) $row['email'] ) . ( '' !== (string) $row['name'] ? '<br /><span class="ap-muted">' . esc_html( (string) $row['name'] ) . '</span>' : '' ) . '</td>';
			echo '<td>' . self::badge( (string) $row['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge().
			echo '<td>' . self::article( (int) $row['post_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside article().
			echo '<td>' . esc_html( (string) $row['keyword'] ) . '</td><td>' . esc_html( self::campaign( $row ) ) . '</td><td>' . esc_html( (string) $row['device'] ) . '</td>';
			echo '<td class="ap-nowrap">' . esc_html( self::when( (string) $row['created_at'] ) ) . '</td>';
			echo '<td><a class="button" href="' . esc_url( $lead_url ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
		$base  = add_query_arg( array_filter( array( 'status' => $status, 'q' => $q ) ), Menu::url( 'leads_inbox' ) );
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', $base ),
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

	/**
	 * The detail card of one lead: facts, status, notes and delete.
	 *
	 * @param array $row Lead row.
	 */
	private static function detail( array $row ): void {
		$offer = (int) $row['offer_id'] > 0 ? Offers::get( (int) $row['offer_id'] ) : null;
		echo '<div class="ap-card">';
		Ui::card_head( (string) $row['email'], (string) ( Leads::statuses()[ $row['status'] ] ?? $row['status'] ), 'info' );
		$facts = array(
			__( 'Name', 'autopotamus' )                      => (string) $row['name'],
			__( 'Added (your time)', 'autopotamus' )         => self::when( (string) $row['created_at'] ),
			__( 'Device', 'autopotamus' )                    => (string) $row['device'],
			__( 'Keyword', 'autopotamus' )                   => (string) $row['keyword'],
			__( 'Campaign', 'autopotamus' )                  => self::campaign( $row ),
			__( 'Offer', 'autopotamus' )                     => $offer ? (string) $offer['name'] : '',
			__( 'Consent wording', 'autopotamus' )           => (string) $row['consent_text'],
			__( 'Consent given (your time)', 'autopotamus' ) => self::when( (string) $row['consent_at'] ),
		);
		echo '<table class="ap-table"><tbody>';
		foreach ( $facts as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . ( '' !== $value ? esc_html( $value ) : '<span class="ap-muted">-</span>' ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Article', 'autopotamus' ) . '</th><td>' . self::article( (int) $row['post_id'] ) . '</td></tr></tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside article().
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-lead-status">' . esc_html__( 'Status', 'autopotamus' ) . '</label><br /><select id="ap-lead-status" name="status">';
		foreach ( Leads::statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $row['status'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-lead-notes">' . esc_html__( 'Notes for yourself', 'autopotamus' ) . '</label><br /><textarea id="ap-lead-notes" name="notes" rows="4" maxlength="' . esc_attr( (string) Leads::NOTES_MAX ) . '" class="large-text">' . esc_textarea( (string) $row['notes'] ) . '</textarea></p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save lead', 'autopotamus' ) . '</button> ';
		echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this lead for good? This cannot be undone.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete lead', 'autopotamus' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( Menu::url( 'leads_inbox' ) ) . '">' . esc_html__( 'Close', 'autopotamus' ) . '</a></p></form></div>';
	}

	/**
	 * A status badge.
	 *
	 * @param string $status Status key.
	 */
	private static function badge( string $status ): string {
		$variant = array( 'new' => 'info', 'contacted' => 'warn', 'qualified' => 'warn', 'won' => 'ok', 'lost' => 'bad' );
		return '<span class="ap-badge ap-badge--' . esc_attr( $variant[ $status ] ?? 'info' ) . '">' . esc_html( (string) ( Leads::statuses()[ $status ] ?? $status ) ) . '</span>';
	}

	/**
	 * The source article as a link, or a dash.
	 *
	 * @param int $post_id Post id.
	 */
	private static function article( int $post_id ): string {
		if ( $post_id <= 0 ) {
			return '<span class="ap-muted">-</span>';
		}
		if ( null === get_post( $post_id ) ) {
			return '<span class="ap-muted">' . esc_html__( '(deleted post)', 'autopotamus' ) . '</span>';
		}
		$title = get_the_title( $post_id );
		$title = '' !== $title ? $title : __( '(no title)', 'autopotamus' );
		$link  = get_edit_post_link( $post_id, 'raw' );
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	/**
	 * The campaign tags joined with a slash.
	 *
	 * @param array $row Lead row.
	 */
	private static function campaign( array $row ): string {
		return implode( ' / ', array_filter( array( (string) $row['utm_source'], (string) $row['utm_medium'], (string) $row['utm_campaign'] ) ) );
	}

	/**
	 * A stored UTC time shown in the site's time zone.
	 *
	 * @param string $utc Stored date-time.
	 */
	private static function when( string $utc ): string {
		$time = '' !== $utc ? strtotime( $utc . ' UTC' ) : false;
		return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}
}
