<?php
/**
 * AI Tools: an Email check (plain rules, no AI) and Write with AI (a draft saved as a Template, never sent).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Caps;
use Autopotamus\Core\EmailAi;
use Autopotamus\Core\Mail;
use Autopotamus\Core\MailCheck;

defined( 'ABSPATH' ) || exit;

final class AiToolsPage {

	public const ACTION = 'autopotamus_ai_tools';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Where the last check is kept for this person.
	 */
	private static function key(): string {
		return 'autopotamus_mailcheck_' . get_current_user_id();
	}

	/**
	 * Run the check or write a draft, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$text = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in handle(); each caller cleans the value.
		};
		if ( 'check' === $op ) {
			$from    = absint( $text( 'from' ) );
			$item    = $from > 0 ? Mail::get( $from ) : null;
			$subject = null !== $item ? (string) $item['subject'] : sanitize_text_field( $text( 'subject' ) );
			$body    = null !== $item ? (string) $item['body'] : wp_kses_post( $text( 'body' ) );
			set_transient( self::key(), array( 'subject' => $subject, 'body' => $body, 'findings' => MailCheck::check( $subject, $body ) ), 10 * MINUTE_IN_SECONDS );
		} elseif ( 'draft' === $op ) {
			$result = Abilities::run(
				'email_draft',
				array(
					'topic' => sanitize_text_field( $text( 'topic' ) ),
					'goal'  => sanitize_key( $text( 'goal' ) ),
					'tone'  => sanitize_key( $text( 'tone' ) ),
				),
				'admin'
			);
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', (string) ( $result['summary'] ?? __( 'Saved as a Template.', 'autopotamus' ) ) );
			}
		}
		wp_safe_redirect( Menu::url( 'leads_ai' ) );
		exit;
	}

	/**
	 * Render both tools.
	 */
	public static function render(): void {
		Notices::show();
		$last = get_transient( self::key() );
		$last = is_array( $last ) ? $last : array();
		$opts = EmailAi::options();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Email check', 'autopotamus' ), __( 'No AI', 'autopotamus' ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Plain rules that look for what sends email to the spam folder. Nothing leaves your site.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-ai-from">' . esc_html__( 'Check a saved template or campaign', 'autopotamus' ) . '</label><br /><select id="ap-ai-from" name="from"><option value="0">' . esc_html__( 'Or paste text below', 'autopotamus' ) . '</option>';
		foreach ( array( 'template' => __( 'Template', 'autopotamus' ), 'campaign' => __( 'Campaign', 'autopotamus' ) ) as $kind => $label ) {
			foreach ( Mail::all( $kind ) as $item ) {
				echo '<option value="' . esc_attr( (string) $item['id'] ) . '">' . esc_html( $label . ': ' . $item['name'] ) . '</option>';
			}
		}
		echo '</select></p>';
		echo '<p><label for="ap-ai-subject">' . esc_html__( 'Subject', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="190" id="ap-ai-subject" name="subject" value="' . esc_attr( (string) ( $last['subject'] ?? '' ) ) . '" /></p>';
		echo '<p><label for="ap-ai-body">' . esc_html__( 'Text', 'autopotamus' ) . '</label><br /><textarea class="large-text" rows="6" id="ap-ai-body" name="body">' . esc_textarea( (string) ( $last['body'] ?? '' ) ) . '</textarea></p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="check">' . esc_html__( 'Check this email', 'autopotamus' ) . '</button></p>';
		if ( ! empty( $last['findings'] ) ) {
			echo '<table class="ap-table"><tbody>';
			foreach ( $last['findings'] as $f ) {
				$label = 'ok' === $f['level'] ? __( 'Good', 'autopotamus' ) : ( 'warn' === $f['level'] ? __( 'Check', 'autopotamus' ) : __( 'Fix', 'autopotamus' ) );
				echo '<tr><td class="ap-nowrap"><span class="ap-badge ap-badge--' . esc_attr( $f['level'] ) . '">' . esc_html( $label ) . '</span></td><td>' . esc_html( $f['text'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Write with AI', 'autopotamus' ), __( 'Uses your AI provider', 'autopotamus' ), 'warn' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Your own AI provider writes a draft that is saved as a Template. It is never sent. Only the topic below and your site description from the Setup Wizard go to the provider, never your contacts. The cost counts toward your budget.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-ai-topic">' . esc_html__( 'What is the email about?', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="200" id="ap-ai-topic" name="topic" value="" /></p>';
		foreach ( array( 'goal' => __( 'Kind of email', 'autopotamus' ), 'tone' => __( 'Tone', 'autopotamus' ) ) as $key => $label ) {
			echo '<p><label for="ap-ai-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br /><select id="ap-ai-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
			foreach ( $opts[ $key ] as $value => $name ) {
				echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $name ) . '</option>';
			}
			echo '</select></p>';
		}
		echo '<p><button type="submit" class="button button-primary" name="op" value="draft">' . esc_html__( 'Write a draft', 'autopotamus' ) . '</button> <a class="button" href="' . esc_url( Menu::url( 'leads_templates' ) ) . '">' . esc_html__( 'Open Templates', 'autopotamus' ) . '</a></p></form>';
	}
}
