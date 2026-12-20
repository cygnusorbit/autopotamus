<?php
/**
 * Templates screen: add, change and delete saved writing instructions. Forms post to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Templates;

defined( 'ABSPATH' ) || exit;

final class TemplatesPage {

	public const ACTION = 'autopotamus_template';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or delete one template, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( 'delete' === $op ) {
			if ( Templates::delete( $id ) ) {
				Notices::flash( 'success', __( 'Template deleted.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', __( 'That template no longer exists.', 'autopotamus' ) );
			}
		} else {
			$saved = Templates::save(
				$id,
				isset( $_POST['name'] ) ? (string) wp_unslash( $_POST['name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Templates::save.
				isset( $_POST['text'] ) ? (string) wp_unslash( $_POST['text'] ) : '' // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Templates::save.
			);
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Template saved.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'content_templates' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$all  = Templates::all();
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row  = '' !== $edit && isset( $all[ $edit ] ) ? $all[ $edit ] : array(
			'name' => '',
			'text' => '',
		);
		$edit = isset( $all[ $edit ] ) ? $edit : '';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( '' !== $edit ? __( 'Change template', 'autopotamus' ) : __( 'New template', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="save" /><input type="hidden" name="id" value="' . esc_attr( $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-tpl-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="' . esc_attr( (string) Templates::NAME_MAX ) . '" id="ap-tpl-name" name="name" value="' . esc_attr( $row['name'] ) . '" /></p>';
		echo '<p><label for="ap-tpl-text">' . esc_html__( 'Extra instructions', 'autopotamus' ) . '</label><br /><textarea id="ap-tpl-text" name="text" rows="5" maxlength="' . esc_attr( (string) Templates::TEXT_MAX ) . '" class="large-text">' . esc_textarea( $row['text'] ) . '</textarea></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Example: "Write as a step-by-step guide. End with a short checklist." The text is added to the prompts that AI Writer sends to your provider when you pick this template.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save template', 'autopotamus' ) . '</button>';
		if ( '' !== $edit ) {
			echo ' <a class="button" href="' . esc_url( Menu::url( 'content_templates' ) ) . '">' . esc_html__( 'Cancel', 'autopotamus' ) . '</a>';
		}
		echo '</p></form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Saved templates', 'autopotamus' ), number_format_i18n( count( $all ) ) );
		if ( ! $all ) {
			echo '<p class="ap-muted">' . esc_html__( 'No templates yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Name', 'autopotamus' ), __( 'Instructions', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $all as $id => $tpl ) {
			echo '<tr><td>' . esc_html( $tpl['name'] ) . '</td><td>' . esc_html( wp_trim_words( $tpl['text'], 18 ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $id, Menu::url( 'content_templates' ) ) ) . '">' . esc_html__( 'Change', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
