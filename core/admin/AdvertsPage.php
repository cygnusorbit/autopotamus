<?php
/**
 * Advert Manager screen: Slots and Groups. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Adverts;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Networks;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class AdvertsPage {

	public const ACTION = 'autopotamus_advert';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or delete a group or a slot, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$view = 0 === strpos( $op, 'group' ) ? 'groups' : 'slots';
		if ( 'group_save' === $op ) {
			$in    = isset( $_POST['in'] ) && is_array( $_POST['in'] ) ? array_map( 'absint', wp_unslash( $_POST['in'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is passed through absint.
			$w     = isset( $_POST['weight'] ) && is_array( $_POST['weight'] ) ? array_map( 'absint', wp_unslash( $_POST['weight'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is passed through absint.
			$items = array();
			foreach ( $in as $offer_id => $flag ) {
				if ( $flag && (int) $offer_id > 0 ) {
					$items[ (int) $offer_id ] = $w[ $offer_id ] ?? 10;
				}
			}
			$saved = Adverts::save_group( $id, isset( $_POST['name'] ) ? (string) wp_unslash( $_POST['name'] ) : '', $items ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Adverts::save_group.
			self::report( $saved, __( 'Group saved.', 'autopotamus' ) );
		} elseif ( 'group_delete' === $op ) {
			self::report( Adverts::delete_group( $id ), __( 'Group deleted.', 'autopotamus' ) );
		} elseif ( 'slot_save' === $op ) {
			$saved = Adverts::save_slot(
				$id,
				array(
					'name'  => isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Adverts::save_slot.
					'place' => isset( $_POST['place'] ) ? wp_unslash( $_POST['place'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the list in Adverts::save_slot.
					'para'  => isset( $_POST['para'] ) ? absint( wp_unslash( $_POST['para'] ) ) : 3,
					'group' => isset( $_POST['group'] ) ? wp_unslash( $_POST['group'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Adverts::save_slot.
					'on'    => isset( $_POST['on'] ) ? absint( wp_unslash( $_POST['on'] ) ) : 0,
				)
			);
			self::report( $saved, __( 'Slot saved.', 'autopotamus' ) );
		} elseif ( 'slot_delete' === $op ) {
			if ( Adverts::delete_slot( $id ) ) {
				Notices::flash( 'success', __( 'Slot deleted.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', __( 'That slot no longer exists.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( add_query_arg( 'view', $view, Menu::url( 'rev_adverts' ) ) );
		exit;
	}

	/**
	 * Flash the result of a save or delete.
	 *
	 * @param mixed  $result  Value or WP_Error.
	 * @param string $success Message on success.
	 */
	private static function report( $result, string $success ): void {
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', $success );
		}
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$on = (bool) Settings::get( 'rev_adverts_on' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Adverts on your public pages', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'warn', Menu::url( 'rev_settings' ) );
		echo '<p class="ap-muted">' . esc_html( $on ? __( 'Slots that are switched on show on single posts. Turn this off in Revenue Settings to hide every advert at once.', 'autopotamus' ) : __( 'Nothing shows on your public pages while this is off. Switch it on in Revenue Settings when your slots are ready.', 'autopotamus' ) ) . '</p></div>';
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'slots';
		$view = in_array( $view, array( 'groups', 'report' ), true ) ? $view : 'slots'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		Ui::sub_tabs(
			array(
				'slots'  => array( __( 'Slots', 'autopotamus' ), add_query_arg( 'view', 'slots', Menu::url( 'rev_adverts' ) ) ),
				'groups' => array( __( 'Groups', 'autopotamus' ), add_query_arg( 'view', 'groups', Menu::url( 'rev_adverts' ) ) ),
				'report' => array( __( 'Report', 'autopotamus' ), add_query_arg( 'view', 'report', Menu::url( 'rev_adverts' ) ) ),
			),
			$view,
			static function () use ( $view ): void {
				if ( 'report' === $view ) {
					self::report_view();
				} else {
					'groups' === $view ? self::groups_view() : self::slots_view();
				}
			},
			__( 'Advert Manager views', 'autopotamus' )
		);
		do_action( 'autopotamus_adverts_page' );
	}

	/**
	 * Report: views and clicks per slot and advert, last 30 days.
	 */
	private static function report_view(): void {
		$rows  = \Autopotamus\Core\AdvertStats::report( 30 );
		$slots = Adverts::slots();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Advert report', 'autopotamus' ), __( 'Last 30 days', 'autopotamus' ), 'info', Menu::url( 'rev_settings' ) );
		if ( ! \Autopotamus\Core\AdvertStats::enabled() ) {
			echo '<p class="ap-muted">' . esc_html__( 'Counting is off. Switch on "Count views and clicks on adverts" in Revenue Settings to fill this report. Earlier counts stay here.', 'autopotamus' ) . '</p>';
		}
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No counts yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th>' . esc_html__( 'Slot', 'autopotamus' ) . '</th><th>' . esc_html__( 'Advert', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Views', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Clicks', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Click rate', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$offer = Offers::get( (int) $row['offer_id'] );
			$views = (int) $row['views'];
			$rate  = $views > 0 ? number_format_i18n( 100 * (int) $row['clicks'] / $views, 1 ) . '%' : '-';
			echo '<tr><td>' . esc_html( \Autopotamus\Core\Placement::label( (string) $row['slot'], $slots ) ) . '</td><td>' . esc_html( $offer ? (string) $offer['name'] : '#' . (int) $row['offer_id'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $views ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['clicks'] ) ) . '</td><td class="ap-num">' . esc_html( $rate ) . '</td></tr>';
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'A view is counted when at least half of the advert has been on screen. Counts are approximate: some visitors block scripts, and some automated visits may still be counted.', 'autopotamus' ) . '</p></div>';
	}

	/**
	 * Slots: form and list.
	 */
	private static function slots_view(): void {
		$groups = Adverts::groups();
		$slots  = Adverts::slots();
		$edit   = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$edit   = isset( $slots[ $edit ] ) ? $edit : '';
		$row    = '' !== $edit ? $slots[ $edit ] : array(
			'name'  => '',
			'place' => 'after_paragraph',
			'para'  => 3,
			'group' => '',
			'on'    => 1,
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( '' !== $edit ? __( 'Change slot', 'autopotamus' ) : __( 'New slot', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="slot_save" /><input type="hidden" name="id" value="' . esc_attr( $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		if ( ! $groups ) {
			echo '<p class="ap-muted">' . esc_html__( 'Make a group first. A slot shows one offer from a group.', 'autopotamus' ) . ' <a href="' . esc_url( add_query_arg( 'view', 'groups', Menu::url( 'rev_adverts' ) ) ) . '">' . esc_html__( 'Open Groups', 'autopotamus' ) . '</a></p></form>';
			return;
		}
		echo '<p><label for="ap-slot-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="60" id="ap-slot-name" name="name" value="' . esc_attr( (string) $row['name'] ) . '" /></p>';
		echo '<p><label for="ap-slot-place">' . esc_html__( 'Where it shows', 'autopotamus' ) . '</label><br /><select id="ap-slot-place" name="place">';
		foreach ( Adverts::places() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( (string) $row['place'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-slot-para">' . esc_html__( 'Paragraph number (for "After a paragraph")', 'autopotamus' ) . '</label><br /><input type="number" min="1" max="20" step="1" class="small-text" id="ap-slot-para" name="para" value="' . esc_attr( (string) $row['para'] ) . '" /></p>';
		echo '<p><label for="ap-slot-group">' . esc_html__( 'Group', 'autopotamus' ) . '</label><br /><select id="ap-slot-group" name="group">';
		foreach ( $groups as $id => $group ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( (string) $row['group'], (string) $id, false ) . '>' . esc_html( $group['name'] ) . '</option>';
		}
		echo '</select></p>';
		Ui::toggle( 'on', (bool) $row['on'], __( 'Slot is switched on', 'autopotamus' ), __( 'A slot that is off never shows.', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'If a post has fewer paragraphs than the number you give, the slot does not show on that post. The offer shown changes every 6 hours and is the same for every visitor in that time.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save slot', 'autopotamus' ) . '</button>';
		if ( '' !== $edit ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( 'view', 'slots', Menu::url( 'rev_adverts' ) ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Slots', 'autopotamus' ), number_format_i18n( count( $slots ) ) );
		if ( ! $slots ) {
			echo '<p class="ap-muted">' . esc_html__( 'No slots yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Name', 'autopotamus' ), __( 'Where', 'autopotamus' ), __( 'Group', 'autopotamus' ), __( 'State', 'autopotamus' ), __( 'Shortcode', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$places = Adverts::places();
		foreach ( $slots as $id => $slot ) {
			$where = (string) ( $places[ $slot['place'] ] ?? $slot['place'] );
			if ( 'after_paragraph' === $slot['place'] ) {
				/* translators: 1: where, 2: paragraph number. */
				$where = sprintf( __( '%1$s %2$d', 'autopotamus' ), $where, (int) $slot['para'] );
			}
			echo '<tr><td>' . esc_html( $slot['name'] ) . '</td><td>' . esc_html( $where ) . '</td><td>' . esc_html( (string) ( $groups[ $slot['group'] ]['name'] ?? __( 'Group missing', 'autopotamus' ) ) ) . '</td><td>' . esc_html( $slot['on'] ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ) . '</td>';
			echo '<td><code>' . esc_html( '[autopotamus_advert slot="' . $id . '"]' ) . '</code></td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( array( 'view' => 'slots', 'edit' => (string) $id ), Menu::url( 'rev_adverts' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="slot_delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Groups: form and list.
	 */
	private static function groups_view(): void {
		$groups = Adverts::groups();
		$edit   = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$edit   = isset( $groups[ $edit ] ) ? $edit : '';
		$row    = '' !== $edit ? $groups[ $edit ] : array(
			'name'  => '',
			'items' => array(),
		);
		$offers = Offers::page( 'active', 1, 100 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( '' !== $edit ? __( 'Change group', 'autopotamus' ) : __( 'New group', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="group_save" /><input type="hidden" name="id" value="' . esc_attr( $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		if ( ! $offers ) {
			echo '<p class="ap-muted">' . esc_html__( 'Add an offer first. A group is a set of offers that take turns in a slot.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'rev_offers' ) ) . '">' . esc_html__( 'Open Offers', 'autopotamus' ) . '</a></p></form>';
			return;
		}
		echo '<p><label for="ap-group-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="60" id="ap-group-name" name="name" value="' . esc_attr( (string) $row['name'] ) . '" /></p>';
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Offer', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'In this group', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Weight (1 to 100)', 'autopotamus' ) . '</th></tr></thead><tbody>';
		$kinds = Offers::kinds();
		$on    = Networks::enabled();
		foreach ( $offers as $offer ) {
			$oid    = (int) $offer['id'];
			$weight = (int) ( $row['items'][ $oid ] ?? 10 );
			$note   = ( 'affiliate' === $offer['kind'] && ! in_array( $offer['network'], $on, true ) ) ? ' <span class="ap-muted">' . esc_html__( '(its network is switched off, so it will not show)', 'autopotamus' ) . '</span>' : '';
			echo '<tr><td>' . esc_html( (string) $offer['name'] ) . ' <span class="ap-muted">' . esc_html( (string) ( $kinds[ $offer['kind'] ] ?? $offer['kind'] ) ) . '</span>' . wp_kses_post( $note ) . '</td><td>';
			Ui::toggle( 'in[' . $oid . ']', isset( $row['items'][ $oid ] ), __( 'Include', 'autopotamus' ) );
			echo '</td><td><input type="number" min="1" max="100" step="1" class="small-text" name="weight[' . esc_attr( (string) $oid ) . ']" value="' . esc_attr( (string) $weight ) . '" aria-label="' . esc_attr__( 'Weight', 'autopotamus' ) . '" /></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'A higher weight shows that offer more often. Weights are shares, not percentages.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save group', 'autopotamus' ) . '</button>';
		if ( '' !== $edit ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( 'view', 'groups', Menu::url( 'rev_adverts' ) ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Groups', 'autopotamus' ), number_format_i18n( count( $groups ) ) );
		if ( ! $groups ) {
			echo '<p class="ap-muted">' . esc_html__( 'No groups yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Offers', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $groups as $id => $group ) {
			echo '<tr><td>' . esc_html( $group['name'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( count( $group['items'] ) ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( array( 'view' => 'groups', 'edit' => (string) $id ), Menu::url( 'rev_adverts' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="group_delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
