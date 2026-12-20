<?php
/**
 * Sending (SMTP): sender details, the optional SMTP connection, a test email to yourself and the latest errors.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Mailer;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Sender;

defined( 'ABSPATH' ) || exit;

final class SendingPage {

	public const ACTION = 'autopotamus_mailer';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the settings, forget the password, or send a test email to the signed-in person.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'save' === $op ) {
			$raw      = array();
			foreach ( array( 'from_name', 'from_email', 'reply_to', 'company', 'address', 'unsub_text', 'batch_size', 'batch_minutes', 'smtp_on', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user' ) as $key ) {
				$raw[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			}
			$password = isset( $_POST['smtp_pass'] ) ? (string) wp_unslash( $_POST['smtp_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password must not be altered; it goes straight to encrypted storage.
			$errors   = Mailer::save( $raw, $password );
			Notices::flash( $errors ? 'error' : 'success', $errors ? implode( ' ', $errors ) : __( 'Settings saved.', 'autopotamus' ) );
		} elseif ( 'forget' === $op ) {
			Mailer::forget_password();
			Notices::flash( 'success', __( 'The SMTP password was removed.', 'autopotamus' ) );
		} elseif ( 'test' === $op ) {
			$user = wp_get_current_user();
			$set  = Mailer::get();
			if ( '' === $set['from_email'] || ! is_email( (string) $set['from_email'] ) ) {
				Notices::flash( 'error', __( 'Save a valid From email address first.', 'autopotamus' ) );
			} else {
				$res = Sender::send_one(
					array( 'subject' => __( 'Autopotamus test email', 'autopotamus' ), 'preheader' => '', 'body' => '<p>' . esc_html__( 'If you can read this, sending works. This email went only to you.', 'autopotamus' ) . '</p>' ),
					array( 'id' => 0, 'email' => (string) $user->user_email, 'name' => (string) $user->display_name )
				);
				if ( true === $res ) {
					/* translators: %s: email address. */
					Notices::flash( 'success', sprintf( __( 'A test email was handed to the mail system for %s.', 'autopotamus' ), (string) $user->user_email ) );
				} else {
					Mailer::log_error( 'test: ' . $res );
					/* translators: %s: error. */
					Notices::flash( 'error', sprintf( __( 'The test email failed: %s', 'autopotamus' ), $res ) );
				}
			}
		}
		wp_safe_redirect( Menu::url( 'leads_sending' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$s = Mailer::get();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Sender details', 'autopotamus' ), Mailer::missing() ? __( 'Incomplete', 'autopotamus' ) : __( 'Ready', 'autopotamus' ), Mailer::missing() ? 'warn' : 'ok' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		if ( Mailer::missing() ) {
			echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: %s: list. */ __( 'Before you can send, add: %s.', 'autopotamus' ), implode( ', ', Mailer::missing() ) ) ) . '</p>';
		}
		self::text( 'from_name', __( 'From name', 'autopotamus' ), (string) $s['from_name'], 80 );
		self::text( 'from_email', __( 'From email address', 'autopotamus' ), (string) $s['from_email'], 190, 'email' );
		self::text( 'reply_to', __( 'Reply-To address (optional)', 'autopotamus' ), (string) $s['reply_to'], 190, 'email' );
		self::text( 'company', __( 'Company or site name (shown in every email footer)', 'autopotamus' ), (string) $s['company'], 120 );
		self::text( 'address', __( 'Postal address (shown in every email footer)', 'autopotamus' ), (string) $s['address'], 200 );
		self::text( 'unsub_text', __( 'Line above the unsubscribe link', 'autopotamus' ), (string) $s['unsub_text'], 200 );
		self::text( 'batch_size', __( 'Emails per batch', 'autopotamus' ), (string) $s['batch_size'], 3, 'number' );
		self::text( 'batch_minutes', __( 'Minutes between batches', 'autopotamus' ), (string) $s['batch_minutes'], 2, 'number' );
		echo '<p class="ap-muted">' . esc_html__( 'Every email gets your company line and an unsubscribe link. They cannot be removed. There is no open or click tracking.', 'autopotamus' ) . '</p>';
		Ui::toggle( 'smtp_on', 1 === (int) $s['smtp_on'], __( 'Send through my own SMTP server', 'autopotamus' ), __( 'Off: campaign and test email use your site\'s normal WordPress mail (or the SMTP plugin you already run). On: they go through the server below.', 'autopotamus' ) );
		self::text( 'smtp_host', __( 'SMTP server', 'autopotamus' ), (string) $s['smtp_host'], 190 );
		self::text( 'smtp_port', __( 'Port', 'autopotamus' ), (string) $s['smtp_port'], 5, 'number' );
		echo '<p><label for="ap-m-smtp_secure">' . esc_html__( 'Encryption', 'autopotamus' ) . '</label><br /><select id="ap-m-smtp_secure" name="smtp_secure">';
		foreach ( array( 'tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => __( 'None', 'autopotamus' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $s['smtp_secure'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		self::text( 'smtp_user', __( 'User name (leave empty if the server needs none)', 'autopotamus' ), (string) $s['smtp_user'], 190 );
		$state = Secrets::status( Mailer::SECRET );
		echo '<p><label for="ap-m-smtp_pass">' . esc_html__( 'Password', 'autopotamus' ) . '</label><br /><input type="password" class="regular-text" id="ap-m-smtp_pass" name="smtp_pass" value="" autocomplete="new-password" /> <span class="ap-badge ap-badge--' . ( 'ok' === $state ? 'ok' : 'info' ) . '">' . esc_html( 'ok' === $state ? __( 'Saved, hidden', 'autopotamus' ) : ( 'unreadable' === $state ? __( 'Enter again', 'autopotamus' ) : __( 'Not set', 'autopotamus' ) ) ) . '</span></p>';
		echo '<p class="ap-muted">' . esc_html__( 'The password is stored encrypted and never shown again. Leave the box empty to keep the saved one.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save', 'autopotamus' ) . '</button> ';
		echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Send a test email to me', 'autopotamus' ) . '</button> ';
		if ( 'missing' !== $state ) {
			echo '<button type="submit" class="button" name="op" value="forget">' . esc_html__( 'Remove saved password', 'autopotamus' ) . '</button>';
		}
		echo '</p></form>';
		self::errors();
	}

	/**
	 * One labelled text input.
	 *
	 * @param string $key   Field name.
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @param int    $max   Max length.
	 * @param string $type  Input type.
	 */
	private static function text( string $key, string $label, string $value, int $max, string $type = 'text' ): void {
		echo '<p><label for="ap-m-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br /><input type="' . esc_attr( $type ) . '" class="regular-text" id="ap-m-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" maxlength="' . esc_attr( (string) $max ) . '" value="' . esc_attr( $value ) . '" /></p>';
	}

	/**
	 * The latest errors.
	 */
	private static function errors(): void {
		$errors = Mailer::errors();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Recent sending errors', 'autopotamus' ), number_format_i18n( count( $errors ) ), $errors ? 'warn' : 'ok' );
		if ( ! $errors ) {
			echo '<p class="ap-muted">' . esc_html__( 'No errors.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><tbody>';
		foreach ( $errors as $err ) {
			echo '<tr><td class="ap-nowrap">' . esc_html( get_date_from_gmt( (string) $err['at'] ) ) . '</td><td>' . esc_html( (string) $err['text'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
