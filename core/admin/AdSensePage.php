<?php
/**
 * AdSense screen: Units and Policy check. Forms post to admin-post.php with a nonce and the admin capability. Saving code also needs the unfiltered_html capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\AdSense;
use Autopotamus\Core\Adverts;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class AdSensePage {

	public const ACTION = 'autopotamus_adsense';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or delete a unit, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( 'unit_save' === $op ) {
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				wp_die( esc_html__( 'Only users who may post unfiltered HTML can save ad code.', 'autopotamus' ), '', array( 'response' => 403 ) );
			}
			$saved = AdSense::save_unit(
				$id,
				array(
					'name'  => isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in AdSense::save_unit.
					'place' => isset( $_POST['place'] ) ? wp_unslash( $_POST['place'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the list in AdSense::save_unit.
					'para'  => isset( $_POST['para'] ) ? absint( wp_unslash( $_POST['para'] ) ) : 3,
					'code'  => isset( $_POST['code'] ) ? wp_unslash( $_POST['code'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ad code is kept as pasted and accepted only when AdSense::check_code approves it.
					'on'    => isset( $_POST['on'] ) ? absint( wp_unslash( $_POST['on'] ) ) : 0,
				)
			);
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Unit saved.', 'autopotamus' ) );
			}
		} elseif ( 'unit_delete' === $op ) {
			if ( AdSense::delete_unit( $id ) ) {
				Notices::flash( 'success', __( 'Unit deleted.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', __( 'That unit no longer exists.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( add_query_arg( 'view', 'units', Menu::url( 'rev_adsense' ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$on = (bool) Settings::get( 'rev_adsense_on' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'AdSense on your public pages', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'warn', Menu::url( 'rev_settings' ) );
		echo '<p class="ap-muted">' . esc_html( $on ? __( 'Units that are switched on show on single posts. Turn this off in Revenue Settings to remove all AdSense code at once.', 'autopotamus' ) : __( 'No AdSense code is printed while this is off. Switch it on in Revenue Settings when your units are ready.', 'autopotamus' ) ) . '</p></div>';
		$view = isset( $_GET['view'] ) && 'check' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'check' : 'units'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		Ui::sub_tabs(
			array(
				'units' => array( __( 'Units', 'autopotamus' ), add_query_arg( 'view', 'units', Menu::url( 'rev_adsense' ) ) ),
				'check' => array( __( 'Policy check', 'autopotamus' ), add_query_arg( 'view', 'check', Menu::url( 'rev_adsense' ) ) ),
			),
			$view,
			static function () use ( $view ): void {
				'check' === $view ? self::check_view() : self::units_view();
			},
			__( 'AdSense views', 'autopotamus' )
		);
	}

	/**
	 * Units: form and list.
	 */
	private static function units_view(): void {
		$units = AdSense::units();
		$edit  = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$edit  = isset( $units[ $edit ] ) ? $edit : '';
		$row   = '' !== $edit ? $units[ $edit ] : array(
			'name'  => '',
			'place' => 'after_paragraph',
			'para'  => 3,
			'code'  => '',
			'on'    => 1,
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( '' !== $edit ? __( 'Change unit', 'autopotamus' ) : __( 'New unit', 'autopotamus' ) );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			echo '<p class="ap-muted">' . esc_html__( 'Only users who may post unfiltered HTML can save ad code. Ask a site administrator.', 'autopotamus' ) . '</p></form>';
			return;
		}
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="unit_save" /><input type="hidden" name="id" value="' . esc_attr( $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-unit-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="60" id="ap-unit-name" name="name" value="' . esc_attr( (string) $row['name'] ) . '" /></p>';
		echo '<p><label for="ap-unit-code">' . esc_html__( 'AdSense code', 'autopotamus' ) . '</label><br /><textarea id="ap-unit-code" name="code" rows="8" class="large-text code" spellcheck="false" maxlength="' . esc_attr( (string) AdSense::CODE_MAX ) . '">' . esc_textarea( (string) $row['code'] ) . '</textarea></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Paste the ad code exactly as AdSense gives it. Only Google addresses and the AdSense tags are accepted. Autopotamus never changes it.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-unit-place">' . esc_html__( 'Where it shows', 'autopotamus' ) . '</label><br /><select id="ap-unit-place" name="place">';
		foreach ( Adverts::places() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( (string) $row['place'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-unit-para">' . esc_html__( 'Paragraph number (for "After a paragraph")', 'autopotamus' ) . '</label><br /><input type="number" min="1" max="20" step="1" class="small-text" id="ap-unit-para" name="para" value="' . esc_attr( (string) $row['para'] ) . '" /></p>';
		Ui::toggle( 'on', (bool) $row['on'], __( 'Unit is switched on', 'autopotamus' ), __( 'A unit that is off is never printed.', 'autopotamus' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save unit', 'autopotamus' ) . '</button>';
		if ( '' !== $edit ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( 'view', 'units', Menu::url( 'rev_adsense' ) ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Units', 'autopotamus' ), number_format_i18n( count( $units ) ) );
		if ( ! $units ) {
			echo '<p class="ap-muted">' . esc_html__( 'No units yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Where', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Publisher', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'State', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $units as $id => $unit ) {
			$where = Adverts::places()[ $unit['place'] ];
			if ( 'after_paragraph' === $unit['place'] ) {
				/* translators: %d: paragraph number. */
				$where = sprintf( __( 'After paragraph %d', 'autopotamus' ), (int) $unit['para'] );
			} elseif ( 'shortcode' === $unit['place'] ) {
				$where = '[autopotamus_adsense unit="' . $id . '"]';
			}
			echo '<tr><td>' . esc_html( $unit['name'] ) . '</td><td>' . esc_html( $where ) . '</td><td>' . esc_html( AdSense::publisher_id( $unit['code'] ) ) . '</td><td>' . esc_html( $unit['on'] ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( array( 'view' => 'units', 'edit' => (string) $id ), Menu::url( 'rev_adsense' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="unit_delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Policy check: one row per rule.
	 */
	private static function check_view(): void {
		$words = array(
			'ok'   => __( 'OK', 'autopotamus' ),
			'warn' => __( 'Check', 'autopotamus' ),
			'info' => __( 'Note', 'autopotamus' ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Policy check', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'Based on Google\'s AdSense program policies and EU user consent policy, read on 20 December 2026. Policies change: read the current ones before you publish.', 'autopotamus' ) . '</p>';
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Rule', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'State', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'What it means', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( AdSense::checks() as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td><span class="ap-badge ap-badge--' . esc_attr( $row[1] ) . '">' . esc_html( $words[ $row[1] ] ) . '</span></td><td>' . esc_html( $row[2] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
