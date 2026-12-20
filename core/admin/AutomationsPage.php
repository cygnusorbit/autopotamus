<?php
/**
 * Automations: the welcome sequence (up to five emails, off by default).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Mailer;
use Autopotamus\Core\Welcome;

defined( 'ABSPATH' ) || exit;

final class AutomationsPage {

	public const ACTION = 'autopotamus_welcome';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the sequence, remove one email, or load the ready sequence.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$on    = isset( $_POST['on'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['on'] ) );
		$steps = array();
		$posted = isset( $_POST['step'] ) && is_array( $_POST['step'] ) ? wp_unslash( $_POST['step'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned in Welcome::save().
		foreach ( $posted as $step ) {
			if ( is_array( $step ) ) {
				$steps[] = array(
					'days'      => isset( $step['days'] ) ? (string) $step['days'] : '0',
					'subject'   => isset( $step['subject'] ) ? (string) $step['subject'] : '',
					'preheader' => isset( $step['preheader'] ) ? (string) $step['preheader'] : '',
					'body'      => isset( $step['body'] ) ? (string) $step['body'] : '',
				);
			}
		}
		if ( 'defaults' === $op ) {
			if ( Welcome::get()['steps'] ) {
				Notices::flash( 'error', __( 'You already have emails in the sequence. Remove them first to load the ready ones.', 'autopotamus' ) );
			} else {
				Welcome::save( $on, Welcome::defaults() );
				Notices::flash( 'success', __( 'The three ready emails were added. Read and change them before you switch the sequence on.', 'autopotamus' ) );
			}
		} else {
			if ( isset( $_POST['remove'] ) ) {
				unset( $steps[ absint( $_POST['remove'] ) ] );
			}
			$errors = Welcome::save( $on, array_values( $steps ) );
			Notices::flash( $errors ? 'error' : 'success', $errors ? implode( ' ', $errors ) : __( 'Saved.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'leads_automations' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$set   = Welcome::get();
		$steps = $set['steps'];
		if ( count( $steps ) < Welcome::MAX_STEPS ) {
			$steps[] = array( 'days' => $steps ? min( 60, (int) end( $steps )['days'] + 3 ) : 0, 'subject' => '', 'preheader' => '', 'body' => '' );
		}
		$miss = Mailer::missing();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Welcome sequence', 'autopotamus' ), 1 === $set['on'] ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), 1 === $set['on'] ? 'ok' : 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'A short series of emails for new people. Only people who sign up through your form with the consent switch are added, and only while this is on. Each email goes out only if the person is still subscribed.', 'autopotamus' ) . '</p>';
		if ( $miss ) {
			/* translators: %s: list of missing items. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Nothing can be sent yet. Add: %s.', 'autopotamus' ), implode( ', ', $miss ) ) ) . '</strong> <a href="' . esc_url( Menu::url( 'leads_sending' ) ) . '">' . esc_html__( 'Open Sending (SMTP)', 'autopotamus' ) . '</a></p>';
		}
		Ui::toggle( 'on', 1 === $set['on'], __( 'Send the welcome sequence to new sign-ups', 'autopotamus' ), __( 'Off by default. People already on your list are not added.', 'autopotamus' ) );
		foreach ( $steps as $no => $step ) {
			$n = (string) $no;
			echo '<fieldset class="ap-card"><legend>' . esc_html( sprintf( /* translators: %d: email number. */ __( 'Email %d', 'autopotamus' ), $no + 1 ) ) . '</legend>';
			echo '<p><label for="ap-w-days-' . esc_attr( $n ) . '">' . esc_html__( 'Days after sign-up (0 sends at once)', 'autopotamus' ) . '</label><br /><input type="number" min="0" max="60" id="ap-w-days-' . esc_attr( $n ) . '" name="step[' . esc_attr( $n ) . '][days]" value="' . esc_attr( (string) $step['days'] ) . '" /></p>';
			echo '<p><label for="ap-w-sub-' . esc_attr( $n ) . '">' . esc_html__( 'Subject', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="190" id="ap-w-sub-' . esc_attr( $n ) . '" name="step[' . esc_attr( $n ) . '][subject]" value="' . esc_attr( (string) $step['subject'] ) . '" /></p>';
			echo '<p><label for="ap-w-pre-' . esc_attr( $n ) . '">' . esc_html__( 'Preview text (optional)', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="190" id="ap-w-pre-' . esc_attr( $n ) . '" name="step[' . esc_attr( $n ) . '][preheader]" value="' . esc_attr( (string) $step['preheader'] ) . '" /></p>';
			echo '<p><label for="ap-w-body-' . esc_attr( $n ) . '">' . esc_html__( 'Text (simple HTML such as <p> is allowed; merge tags {name} {first_name} {email})', 'autopotamus' ) . '</label><br /><textarea class="large-text" rows="6" id="ap-w-body-' . esc_attr( $n ) . '" name="step[' . esc_attr( $n ) . '][body]">' . esc_textarea( (string) $step['body'] ) . '</textarea></p>';
			if ( '' !== (string) $step['subject'] ) {
				echo '<p><button type="submit" class="button" name="remove" value="' . esc_attr( $n ) . '">' . esc_html__( 'Remove this email', 'autopotamus' ) . '</button></p>';
			}
			echo '</fieldset>';
		}
		echo '<p class="ap-muted">' . esc_html__( 'The company line and an unsubscribe link are added to every email and cannot be removed. Emails with no subject or no text are not saved.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save', 'autopotamus' ) . '</button> ';
		if ( ! $set['steps'] ) {
			echo '<button type="submit" class="button" name="op" value="defaults">' . esc_html__( 'Add three ready emails', 'autopotamus' ) . '</button>';
		}
		echo '</p></form>';
		$c = Welcome::counts();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Progress', 'autopotamus' ), number_format_i18n( array_sum( $c ) ), 'info' );
		echo '<table class="ap-table"><tbody>';
		foreach ( array( 'sent' => __( 'Sent', 'autopotamus' ), 'queued' => __( 'Waiting', 'autopotamus' ), 'failed' => __( 'Failed', 'autopotamus' ), 'skipped' => __( 'Skipped (unsubscribed or removed meanwhile)', 'autopotamus' ) ) as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( $c[ $key ] ) ) . '</td></tr>';
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Reasons for failures are listed on Sending (SMTP). If you change an email later, people still waiting get the new text; if you remove one, their copy is skipped.', 'autopotamus' ) . '</p></div>';
	}
}
