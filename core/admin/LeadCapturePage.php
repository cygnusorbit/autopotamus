<?php
/**
 * Lead Capture: the sign-up form settings, the shortcode, a preview and the spam protection in plain words. Saves through the Settings API (options.php).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\LeadForm;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class LeadCapturePage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Sign-up form', 'autopotamus' ), Settings::get( 'leads_form_on' ) ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), Settings::get( 'leads_form_on' ) ? 'ok' : 'info' );
		settings_fields( Settings::GROUP );
		Ui::toggle( Settings::OPTION . '[leads_form_on]', (bool) Settings::get( 'leads_form_on' ), __( 'Show the sign-up form at the end of my posts', 'autopotamus' ), __( 'Off by default. While it is off, no form is added to your pages (the shortcode below still works wherever you place it).', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[leads_ask_name]', (bool) Settings::get( 'leads_ask_name' ), __( 'Also ask for a name', 'autopotamus' ), __( 'The email address is always asked. The name is optional for the visitor.', 'autopotamus' ) );
		self::text( 'leads_heading', __( 'Heading', 'autopotamus' ), 120 );
		self::text( 'leads_button', __( 'Button text', 'autopotamus' ), 40 );
		self::text( 'leads_thanks', __( 'Message after signing up', 'autopotamus' ), 200 );
		echo '<p><label for="ap-leads-consent">' . esc_html__( 'Consent wording', 'autopotamus' ) . '</label><br /><textarea id="ap-leads-consent" name="' . esc_attr( Settings::OPTION . '[leads_consent_text]' ) . '" rows="3" maxlength="300" class="large-text">' . esc_textarea( (string) Settings::get( 'leads_consent_text' ) ) . '</textarea></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Shown next to a switch that starts off. The visitor must turn it on to sign up. The exact words and the time are saved with each lead.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-leads-privacy">' . esc_html__( 'Privacy policy page (link)', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="500" id="ap-leads-privacy" name="' . esc_attr( Settings::OPTION . '[leads_privacy_url]' ) . '" value="' . esc_attr( (string) Settings::get( 'leads_privacy_url' ) ) . '" /></p>';
		submit_button();
		echo '</form>';

		echo '<div class="ap-split"><div class="ap-split__main"><div class="ap-card">';
		Ui::card_head( __( 'Preview', 'autopotamus' ), '', 'info' );
		echo LeadForm::form( array( 'preview' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped inside LeadForm::form.
		echo '<p class="ap-muted">' . esc_html__( 'The button is off here. Your theme gives the form its look on your site.', 'autopotamus' ) . '</p>';
		echo '</div></div><div class="ap-split__side"><div class="ap-card">';
		Ui::card_head( __( 'Place it yourself', 'autopotamus' ), '', 'info' );
		echo '<p>' . esc_html__( 'Put this shortcode in any post or page:', 'autopotamus' ) . '</p><p><code>[autopotamus_optin]</code></p>';
		echo '<p class="ap-muted">' . esc_html__( 'To link the lead to one of your offers, add its number: [autopotamus_optin offer="12"]. The offer numbers are in Offers.', 'autopotamus' ) . '</p>';
		echo '</div><div class="ap-card">';
		Ui::card_head( __( 'Spam protection', 'autopotamus' ), '', 'info' );
		echo '<ul class="ul-disc"><li>' . esc_html__( 'A hidden field that people never see. Bots fill it in and are dropped without a message.', 'autopotamus' ) . '</li>';
		echo '<li>' . esc_html__( 'A signed time stamp. A form sent in less than 3 seconds is refused.', 'autopotamus' ) . '</li>';
		echo '<li>' . esc_html__( 'A limit of 10 tries per visitor per hour.', 'autopotamus' ) . '</li></ul>';
		echo '<p class="ap-muted">' . esc_html__( 'The form carries no nonce, because a nonce breaks on pages kept by a cache plugin. Visitor addresses are used only to count tries and are not saved.', 'autopotamus' ) . '</p>';
		echo '</div></div></div>';
	}

	/**
	 * One single-line text setting.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param int    $max   Longest length.
	 */
	private static function text( string $key, string $label, int $max ): void {
		$id = 'ap-' . str_replace( '_', '-', $key );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br /><input type="text" class="regular-text" maxlength="' . esc_attr( (string) $max ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( Settings::OPTION . '[' . $key . ']' ) . '" value="' . esc_attr( (string) Settings::get( $key ) ) . '" /></p>';
	}
}
