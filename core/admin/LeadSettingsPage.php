<?php
/**
 * Leads Settings: how long leads are kept, and where the legal duties lie. Saves through the Settings API (options.php).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class LeadSettingsPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Keeping leads', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-leads-retention">' . esc_html__( 'Delete leads older than this many days', 'autopotamus' ) . '</label><br /><input type="number" min="0" max="3650" step="1" class="small-text" id="ap-leads-retention" name="' . esc_attr( Settings::OPTION . '[leads_retention_days]' ) . '" value="' . esc_attr( (string) Settings::get( 'leads_retention_days' ) ) . '" />';
		echo '<br /><span class="ap-muted">' . esc_html__( '0 keeps every lead until you delete it. When you set a number, leads older than that are deleted once a day. This cannot be undone.', 'autopotamus' ) . '</span></p>';
		submit_button();
		echo '</form>';
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Your duties', 'autopotamus' ), '', 'info' );
		echo '<p>' . esc_html__( 'Autopotamus saves what visitors type into your own site and nowhere else. You decide the wording, you keep the privacy notice, and you follow the email and privacy laws that apply to you and your visitors (for example GDPR, PDPA and CAN-SPAM). Deleting a lead in Lead Inbox removes the whole record.', 'autopotamus' ) . '</p>';
		echo '</div>';
	}
}
