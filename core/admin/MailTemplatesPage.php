<?php
/**
 * Email Templates: a library of ready and own templates. A template is copied into a new campaign with Use template.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Mail;

defined( 'ABSPATH' ) || exit;

final class MailTemplatesPage {

	public const ACTION = 'autopotamus_mail_template';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save, duplicate, use, delete or install defaults, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$back = Menu::url( 'leads_templates' );
		if ( 'save' === $op ) {
			$res = Mail::save(
				'template',
				$id,
				array(
					'name'      => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
					'category'  => isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : '',
					'subject'   => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
					'preheader' => '',
					'body'      => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
				)
			);
			if ( is_wp_error( $res ) ) {
				Notices::flash( 'error', $res->get_error_message() );
				$back = add_query_arg( $id > 0 ? 'edit' : 'add', $id > 0 ? (string) $id : '1', $back );
			} else {
				Notices::flash( 'success', __( 'Template saved.', 'autopotamus' ) );
			}
		} elseif ( 'duplicate' === $op ) {
			$res = Mail::duplicate( $id, 'template' );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Template copied.', 'autopotamus' ) );
		} elseif ( 'delete' === $op ) {
			$ok = Mail::delete( $id, 'template' );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Template deleted.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
		} elseif ( 'use' === $op ) {
			$res = Mail::duplicate( $id, 'campaign' );
			if ( is_wp_error( $res ) ) {
				Notices::flash( 'error', $res->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'A new draft campaign was made from the template.', 'autopotamus' ) );
				$back = add_query_arg( 'edit', (string) $res, Menu::url( 'leads_campaigns' ) );
			}
		} elseif ( 'defaults' === $op ) {
			$n = Mail::install_defaults();
			/* translators: %s: number of templates. */
			Notices::flash( 'success', sprintf( _n( '%s ready template added.', '%s ready templates added.', $n, 'autopotamus' ), number_format_i18n( $n ) ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$edit = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row  = $edit > 0 ? Mail::get( $edit, 'template' ) : null;
		if ( $row || isset( $_GET['add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
			self::form( $row );
			return;
		}
		$items = Mail::all( 'template' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Email templates', 'autopotamus' ), number_format_i18n( count( $items ) ) );
		echo '<div class="ap-btnrow"><a class="button button-primary" href="' . esc_url( add_query_arg( 'add', '1', Menu::url( 'leads_templates' ) ) ) . '">' . esc_html__( 'New template', 'autopotamus' ) . '</a> ';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<button type="submit" class="button" name="op" value="defaults">' . esc_html__( 'Install ready templates', 'autopotamus' ) . '</button></form></div>';
		if ( ! $items ) {
			echo '<p class="ap-muted">' . esc_html__( 'No templates yet. Install the six ready ones, or write your own.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Category', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Subject', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$id = (int) $item['id'];
			echo '<tr><td>' . esc_html( (string) $item['name'] ) . '</td><td>' . esc_html( (string) ( Mail::categories()[ $item['category'] ] ?? $item['category'] ) ) . '</td><td>' . esc_html( (string) $item['subject'] ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $id, Menu::url( 'leads_templates' ) ) ) . '">' . esc_html__( 'Edit', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button button-primary" name="op" value="use">' . esc_html__( 'Use template', 'autopotamus' ) . '</button> ';
			echo '<button type="submit" class="button" name="op" value="duplicate">' . esc_html__( 'Duplicate', 'autopotamus' ) . '</button> ';
			echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this template? Campaigns made from it stay.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The edit form.
	 *
	 * @param array|null $row Template row, or null for a new one.
	 */
	private static function form( ?array $row ): void {
		$id = $row ? (int) $row['id'] : 0;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $row ? (string) $row['name'] : __( 'New template', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-tpl-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-tpl-name" name="name" maxlength="' . esc_attr( (string) Mail::NAME_MAX ) . '" value="' . esc_attr( $row ? (string) $row['name'] : '' ) . '" required /></p>';
		echo '<p><label for="ap-tpl-cat">' . esc_html__( 'Category', 'autopotamus' ) . '</label><br /><select id="ap-tpl-cat" name="category">';
		foreach ( Mail::categories() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $row ? (string) $row['category'] : 'general', $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-tpl-subject">' . esc_html__( 'Subject', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" id="ap-tpl-subject" name="subject" maxlength="' . esc_attr( (string) Mail::SUBJECT_MAX ) . '" value="' . esc_attr( $row ? (string) $row['subject'] : '' ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Merge tags you can type: {name} {first_name} {email} {unsubscribe_url}. An unsubscribe link and your address are always added at the bottom when email is sent.', 'autopotamus' ) . '</p>';
		wp_editor( $row ? (string) $row['body'] : '', 'ap_tpl_body', array( 'textarea_name' => 'body', 'media_buttons' => false, 'textarea_rows' => 14 ) );
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save template', 'autopotamus' ) . '</button> <a class="button" href="' . esc_url( Menu::url( 'leads_templates' ) ) . '">' . esc_html__( 'Close', 'autopotamus' ) . '</a></p></form>';
	}
}
