<?php
/**
 * Foundation settings page. Saves through the Settings API (options.php): nonce, capability and sanitizing are handled
 * by settings_fields(), the option_page_capability filter and Settings::sanitize().
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	/**
	 * Render the form.
	 */
	public static function render(): void {
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		settings_fields( Settings::GROUP );
		Ui::toggle(
			Settings::OPTION . '[delete_data]',
			(bool) Settings::get( 'delete_data' ),
			__( 'Delete all Autopotamus data when the plugin is deleted', 'autopotamus' ),
			__( 'Off keeps your settings if you delete the plugin and install it again later.', 'autopotamus' )
		);
		Ui::toggle(
			Settings::OPTION . '[pause_ai]',
			(bool) Settings::get( 'pause_ai' ),
			__( 'Pause all AI', 'autopotamus' ),
			__( 'While on, abilities that use AI do not run.', 'autopotamus' )
		);
		echo '<p><label for="ap-keyword-limit">' . esc_html__( 'Keyword limit', 'autopotamus' ) . '</label><br /><input type="number" min="1" step="1" class="small-text" id="ap-keyword-limit" name="' . esc_attr( Settings::OPTION . '[keyword_limit]' ) . '" value="' . esc_attr( (string) Settings::get( 'keyword_limit' ) ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Most active keywords. Leave empty for no limit.', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';
	}
}
