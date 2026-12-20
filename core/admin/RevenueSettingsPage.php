<?php
/**
 * Revenue Settings: the default disclosure text used for networks without required wording. Saves through the Settings API (options.php).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Networks;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class RevenueSettingsPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Revenue settings', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-rev-disclosure">' . esc_html__( 'Default disclosure text', 'autopotamus' ) . '</label><br /><textarea id="ap-rev-disclosure" name="' . esc_attr( Settings::OPTION . '[rev_disclosure]' ) . '" rows="3" maxlength="' . esc_attr( (string) Networks::DISCLOSURE_MAX ) . '" class="large-text">' . esc_textarea( (string) Settings::get( 'rev_disclosure' ) ) . '</textarea></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Shown beside affiliate links from networks that have no required wording. Amazon Associates always uses its own required sentence. Leave it empty to go back to the standard text.', 'autopotamus' ) . '</p>';
		echo '<hr />';
		echo '<h3>' . esc_html__( 'Adverts', 'autopotamus' ) . '</h3>';
		Ui::toggle( Settings::OPTION . '[rev_adverts_on]', (bool) Settings::get( 'rev_adverts_on' ), __( 'Show adverts on my posts', 'autopotamus' ), __( 'Off by default. While it is off, nothing from Advert Manager appears on your public pages. Adverts show on single posts only.', 'autopotamus' ) );
		echo '<p><label for="ap-rev-max">' . esc_html__( 'Most adverts on one page', 'autopotamus' ) . '</label><br /><input type="number" min="1" max="10" step="1" class="small-text" id="ap-rev-max" name="' . esc_attr( Settings::OPTION . '[rev_max_per_page]' ) . '" value="' . esc_attr( (string) Settings::get( 'rev_max_per_page' ) ) . '" /></p>';
		Ui::toggle( Settings::OPTION . '[rev_track_on]', (bool) Settings::get( 'rev_track_on' ), __( 'Count views and clicks on adverts', 'autopotamus' ), __( 'Off by default. When on, a small script on pages that show an advert sends daily counts to this site only. No cookies, no IP addresses, no personal data and no outside service. The counts fill the Advert report.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[rev_engine_on]', (bool) Settings::get( 'rev_engine_on' ), __( 'Let the engine favour adverts that earn more per view', 'autopotamus' ), __( 'Off by default. Needs counting to be on. Inside each group the engine shows adverts with a higher click rate, and a higher value per click if you entered one, more often. Nothing is hidden: every advert keeps at least a quarter of its share.', 'autopotamus' ) );
		echo '<hr />';
		echo '<h3>' . esc_html__( 'AdSense', 'autopotamus' ) . '</h3>';
		Ui::toggle( Settings::OPTION . '[rev_adsense_on]', (bool) Settings::get( 'rev_adsense_on' ), __( 'Show AdSense units on my posts', 'autopotamus' ), __( 'Off by default. While it is off, no AdSense code is printed on your public pages. Units show on single posts only.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[rev_adsense_label]', (bool) Settings::get( 'rev_adsense_label' ), __( 'Show the label "Advertisement" above each unit', 'autopotamus' ), __( 'Google accepts labels such as "Advertisements". The ad code itself is never changed.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[rev_adsense_hide_editors]', (bool) Settings::get( 'rev_adsense_hide_editors' ), __( 'Hide AdSense from logged-in editors', 'autopotamus' ), __( 'On by default. Clicking your own ads is not allowed, so you and your team do not see the units while signed in.', 'autopotamus' ) );
		submit_button();
		echo '</form>';
	}
}
