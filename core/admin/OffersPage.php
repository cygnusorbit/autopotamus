<?php
/**
 * Offers screen: add, change, archive and restore offers. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Networks;
use Autopotamus\Core\Offers;

defined( 'ABSPATH' ) || exit;

final class OffersPage {

	public const ACTION   = 'autopotamus_offer';
	public const PER_PAGE = 25;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save, archive or restore one offer, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( 'archive' === $op || 'restore' === $op ) {
			if ( Offers::set_status( $id, 'archive' === $op ? 'archived' : 'active' ) ) {
				Notices::flash( 'success', 'archive' === $op ? __( 'Offer archived.', 'autopotamus' ) : __( 'Offer restored.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', __( 'That offer no longer exists.', 'autopotamus' ) );
			}
		} else {
			$saved = Offers::save(
				$id,
				array(
					'name'    => isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Offers::clean.
					'kind'    => isset( $_POST['kind'] ) ? wp_unslash( $_POST['kind'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the list in Offers::clean.
					'url'     => isset( $_POST['url'] ) ? wp_unslash( $_POST['url'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in Offers::clean_url.
					'network' => isset( $_POST['network'] ) ? wp_unslash( $_POST['network'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Offers::clean.
					'program' => isset( $_POST['program'] ) ? wp_unslash( $_POST['program'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Offers::clean.
					'note'    => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Offers::clean.
				)
			);
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Offer saved.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'rev_offers' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$edit = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row  = $edit > 0 ? Offers::get( $edit ) : null;
		$edit = $row ? $edit : 0;
		$row  = $row ? $row : array(
			'name'    => '',
			'kind'    => 'affiliate',
			'network' => 'amazon',
			'program' => '',
			'url'     => '',
			'note'    => '',
		);
		self::form( $edit, $row );

		$view = isset( $_GET['view'] ) && 'archived' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'archived' : 'active'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		Ui::sub_tabs(
			array(
				'active'   => array( __( 'Active', 'autopotamus' ), Menu::url( 'rev_offers' ) ),
				'archived' => array( __( 'Archived', 'autopotamus' ), add_query_arg( 'view', 'archived', Menu::url( 'rev_offers' ) ) ),
			),
			$view,
			static function () use ( $view ): void {
				self::table( $view );
			},
			__( 'Offer lists', 'autopotamus' )
		);
	}

	/**
	 * The add or change form.
	 *
	 * @param int   $edit Offer id being changed, or 0.
	 * @param array $row  Values to show.
	 */
	private static function form( int $edit, array $row ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $edit > 0 ? __( 'Change offer', 'autopotamus' ) : __( 'New offer', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="save" /><input type="hidden" name="id" value="' . esc_attr( (string) $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-offer-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="' . esc_attr( (string) Offers::NAME_MAX ) . '" id="ap-offer-name" name="name" value="' . esc_attr( (string) $row['name'] ) . '" /></p>';
		echo '<p><label for="ap-offer-kind">' . esc_html__( 'Type', 'autopotamus' ) . '</label><br /><select id="ap-offer-kind" name="kind">';
		foreach ( Offers::kinds() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( (string) $row['kind'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-offer-url">' . esc_html__( 'Link', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="' . esc_attr( (string) Offers::URL_MAX ) . '" id="ap-offer-url" name="url" value="' . esc_attr( (string) $row['url'] ) . '" /></p>';
		echo '<p><label for="ap-offer-network">' . esc_html__( 'Network (affiliate links only)', 'autopotamus' ) . '</label><br /><select id="ap-offer-network" name="network">';
		foreach ( Networks::catalog() as $id => $net ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (string) $row['network'], (string) $id, false ) . '>' . esc_html( $net['name'] ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-offer-program">' . esc_html__( 'Program name (Other network only)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="60" id="ap-offer-program" name="program" value="' . esc_attr( (string) $row['program'] ) . '" /></p>';
		echo '<p><label for="ap-offer-note">' . esc_html__( 'Note for yourself', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="255" id="ap-offer-note" name="note" value="' . esc_attr( (string) $row['note'] ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Offers are stored here only. Nothing shows on your public pages until Advert Manager is built, and no outside service is called.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save offer', 'autopotamus' ) . '</button>';
		if ( $edit > 0 ) {
			echo ' <a class="button" href="' . esc_url( Menu::url( 'rev_offers' ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';
	}

	/**
	 * The list of offers with a status.
	 *
	 * @param string $view active or archived.
	 */
	private static function table( string $view ): void {
		$total = Offers::total( $view );
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$rows  = Offers::page( $view, $page, self::PER_PAGE );
		echo '<div class="ap-card">';
		Ui::card_head( 'archived' === $view ? __( 'Archived offers', 'autopotamus' ) : __( 'Active offers', 'autopotamus' ), number_format_i18n( $total ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No offers here yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$kinds = Offers::kinds();
		$nets  = Networks::catalog();
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Name', 'autopotamus' ), __( 'Type', 'autopotamus' ), __( 'Network', 'autopotamus' ), __( 'Link', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$network = '' !== (string) $row['network'] ? ( '' !== (string) $row['program'] ? (string) $row['program'] : (string) ( $nets[ $row['network'] ]['name'] ?? $row['network'] ) ) : '';
			echo '<tr><td>' . esc_html( (string) $row['name'] ) . '</td><td>' . esc_html( (string) ( $kinds[ $row['kind'] ] ?? $row['kind'] ) ) . '</td><td>' . esc_html( $network ) . '</td><td>' . esc_html( wp_html_excerpt( (string) $row['url'], 60, '...' ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $row['id'], Menu::url( 'rev_offers' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $row['id'] ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="' . ( 'archived' === $view ? 'restore' : 'archive' ) . '">' . ( 'archived' === $view ? esc_html__( 'Restore', 'autopotamus' ) : esc_html__( 'Archive', 'autopotamus' ) ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', 'archived' === $view ? add_query_arg( 'view', 'archived', Menu::url( 'rev_offers' ) ) : Menu::url( 'rev_offers' ) ),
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
