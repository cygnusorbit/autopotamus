<?php
/**
 * Revenue Manager > Earnings: type in money you earned and see the ledger every other source also writes to.
 * Forms post to admin-post.php with a nonce and the admin capability. Deleting a row asks for a second click.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Adverts;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Earnings;

defined( 'ABSPATH' ) || exit;

final class EarningsPage {

	public const ACTION   = 'autopotamus_earning';
	public const PER_PAGE = 25;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or delete one row, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( 'delete' === $op ) {
			$gone = Earnings::delete( $id );
			Notices::flash( $gone ? 'success' : 'error', $gone ? __( 'Earning deleted.', 'autopotamus' ) : __( 'That earning was already gone.', 'autopotamus' ) );
		} else {
			$in    = array(
				'earned_on' => isset( $_POST['earned_on'] ) ? wp_unslash( $_POST['earned_on'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in Earnings::clean.
				'source'    => isset( $_POST['source'] ) ? wp_unslash( $_POST['source'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the list in Earnings::clean.
				'amount'    => isset( $_POST['amount'] ) ? wp_unslash( $_POST['amount'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed in Earnings::parse_amount.
				'currency'  => isset( $_POST['currency'] ) ? wp_unslash( $_POST['currency'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in Earnings::clean.
				'post_id'   => isset( $_POST['post_id'] ) ? wp_unslash( $_POST['post_id'] ) : 0, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in Earnings::clean.
				'slot'      => isset( $_POST['slot'] ) ? wp_unslash( $_POST['slot'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the slots in Earnings::clean.
				'note'      => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Earnings::clean.
			);
			$saved = $id > 0 ? Earnings::update( $id, $in ) : Earnings::add( $in, 'manual' );
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Earning saved.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'rev_earnings' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$confirm = isset( $_GET['confirm'] ) ? absint( wp_unslash( $_GET['confirm'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row     = $confirm > 0 ? Earnings::get( $confirm ) : null;
		if ( $row ) {
			self::confirm( $row );
		}
		$edit = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row  = $edit > 0 ? Earnings::get( $edit ) : null;
		$edit = $row ? $edit : 0;
		if ( ! $row ) {
			$latest = Earnings::page( 1, 1 );
			$row    = array(
				'earned_on'    => gmdate( 'Y-m-d' ),
				'source'       => 'adsense',
				'amount_minor' => 0,
				'currency'     => $latest ? (string) $latest[0]['currency'] : 'USD',
				'post_id'      => 0,
				'slot'         => '',
				'note'         => '',
			);
		}
		self::form( $edit, $row );
		EarningsImportPage::render();
		EarningsAffigatoPage::render();
		EarningsAdsensePage::render();
		self::table();
	}

	/**
	 * The question before a row is deleted.
	 *
	 * @param array $row Row to delete.
	 */
	private static function confirm( array $row ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Delete this earning?', 'autopotamus' ), '', 'warn' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="delete" /><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '" />';
		wp_nonce_field( self::ACTION );
		/* translators: 1: date, 2: source, 3: amount. */
		echo '<p>' . esc_html( sprintf( __( '%1$s, %2$s, %3$s. This removes the row for good and cannot be undone.', 'autopotamus' ), (string) $row['earned_on'], Earnings::source_label( (string) $row['source'] ), Earnings::format( (int) $row['amount_minor'], (string) $row['currency'] ) ) ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Delete earning', 'autopotamus' ) . '</button> <a class="button" href="' . esc_url( Menu::url( 'rev_earnings' ) ) . '">' . esc_html__( 'Keep it', 'autopotamus' ) . '</a></p></form>';
	}

	/**
	 * The add or change form.
	 *
	 * @param int   $edit Row id being changed, or 0.
	 * @param array $row  Values to show.
	 */
	private static function form( int $edit, array $row ): void {
		$amount = (int) $row['amount_minor'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $edit > 0 ? __( 'Change earning', 'autopotamus' ) : __( 'Add an earning', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="save" /><input type="hidden" name="id" value="' . esc_attr( (string) $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-earn-date">' . esc_html__( 'Date earned', 'autopotamus' ) . '</label><br /><input type="date" id="ap-earn-date" name="earned_on" value="' . esc_attr( (string) $row['earned_on'] ) . '" /></p>';
		echo '<p><label for="ap-earn-source">' . esc_html__( 'Where it came from', 'autopotamus' ) . '</label><br /><select id="ap-earn-source" name="source">';
		foreach ( Earnings::sources() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( (string) $row['source'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-pair"><label for="ap-earn-amount">' . esc_html__( 'Amount', 'autopotamus' ) . '</label><br /><input type="text" inputmode="decimal" id="ap-earn-amount" name="amount" size="12" value="' . esc_attr( $edit > 0 ? ( $amount < 0 ? '-' : '' ) . number_format( abs( $amount ) / 100, 2, '.', '' ) : '' ) . '" /> ';
		echo '<label class="screen-reader-text" for="ap-earn-currency">' . esc_html__( 'Currency', 'autopotamus' ) . '</label><input type="text" id="ap-earn-currency" name="currency" size="4" maxlength="3" value="' . esc_attr( (string) $row['currency'] ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Type 12.50 for twelve and a half. Use a minus sign for a refund. The currency is three letters, for example USD or EUR. Currencies are never mixed or converted.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-earn-post">' . esc_html__( 'Article (optional)', 'autopotamus' ) . '</label><br /><select id="ap-earn-post" name="post_id"><option value="0">' . esc_html__( 'Not tied to one article', 'autopotamus' ) . '</option>';
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 200,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);
		$ids   = array();
		foreach ( $posts as $post ) {
			$ids[] = (int) $post->ID;
			echo '<option value="' . esc_attr( (string) $post->ID ) . '"' . selected( (int) $row['post_id'], (int) $post->ID, false ) . '>' . esc_html( wp_html_excerpt( wp_strip_all_tags( get_the_title( $post ) ), 80, '...' ) ) . '</option>';
		}
		if ( (int) $row['post_id'] > 0 && ! in_array( (int) $row['post_id'], $ids, true ) ) {
			echo '<option value="' . esc_attr( (string) $row['post_id'] ) . '" selected="selected">' . esc_html( wp_html_excerpt( wp_strip_all_tags( get_the_title( (int) $row['post_id'] ) ), 80, '...' ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-earn-slot">' . esc_html__( 'Advert slot (optional)', 'autopotamus' ) . '</label><br /><select id="ap-earn-slot" name="slot"><option value="">' . esc_html__( 'Not tied to one slot', 'autopotamus' ) . '</option>';
		foreach ( Adverts::slots() as $id => $slot ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (string) $row['slot'], (string) $id, false ) . '>' . esc_html( (string) $slot['name'] ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-earn-note">' . esc_html__( 'Note for yourself', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="' . esc_attr( (string) Earnings::NOTE_MAX ) . '" id="ap-earn-note" name="note" value="' . esc_attr( (string) $row['note'] ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Earnings are stored on this site only. Nothing is sent anywhere. Other sources (a CSV file, AdSense, Affigato) add rows to this same list.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save earning', 'autopotamus' ) . '</button>';
		if ( $edit > 0 ) {
			echo ' <a class="button" href="' . esc_url( Menu::url( 'rev_earnings' ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';
	}

	/**
	 * The ledger, newest date first.
	 */
	private static function table(): void {
		$total = Earnings::count();
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$rows  = Earnings::page( $page, self::PER_PAGE );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Earnings ledger', 'autopotamus' ), number_format_i18n( $total ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No earnings yet. Add the first one above.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$slots = Adverts::slots();
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Date', 'autopotamus' ), __( 'Source', 'autopotamus' ), __( 'Amount', 'autopotamus' ), __( 'Article', 'autopotamus' ), __( 'Slot', 'autopotamus' ), __( 'Note', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $i => $head ) {
			echo '<th scope="col"' . ( 2 === $i ? ' class="ap-num"' : '' ) . '>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$post_id = (int) $row['post_id'];
			$title   = $post_id > 0 ? wp_strip_all_tags( get_the_title( $post_id ) ) : '';
			echo '<tr><td>' . esc_html( (string) $row['earned_on'] ) . '</td><td>' . esc_html( Earnings::source_label( (string) $row['source'] ) ) . '</td><td class="ap-num">' . esc_html( Earnings::format( (int) $row['amount_minor'], (string) $row['currency'] ) ) . '</td>';
			echo '<td>' . esc_html( $post_id > 0 ? ( '' !== $title ? wp_html_excerpt( $title, 40, '...' ) : __( '(deleted post)', 'autopotamus' ) ) : '' ) . '</td>';
			echo '<td>' . esc_html( '' !== (string) $row['slot'] ? (string) ( $slots[ $row['slot'] ]['name'] ?? $row['slot'] ) : '' ) . '</td><td>' . esc_html( wp_html_excerpt( (string) $row['note'], 40, '...' ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $row['id'], Menu::url( 'rev_earnings' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'confirm', (string) $row['id'], Menu::url( 'rev_earnings' ) ) ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', Menu::url( 'rev_earnings' ) ),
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
