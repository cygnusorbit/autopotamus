<?php
/**
 * SEO Settings: the keyword limit and the audit's smallest word count, plus a read-out of the Site Profile that the SEO screens use.
 * Saves through the Settings API (options.php), like the other settings forms.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\SiteProfile;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class SeoSettingsPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'SEO settings', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-keyword-limit">' . esc_html__( 'Keyword limit', 'autopotamus' ) . '</label><br /><input type="number" min="1" step="1" class="small-text" id="ap-keyword-limit" name="' . esc_attr( Settings::OPTION . '[keyword_limit]' ) . '" value="' . esc_attr( (string) Settings::get( 'keyword_limit' ) ) . '" />';
		echo '<br /><span class="ap-muted">' . esc_html__( 'Most active keywords. Leave empty for no limit.', 'autopotamus' ) . '</span></p>';
		echo '<p><label for="ap-audit-min">' . esc_html__( 'Smallest word count in the On-Page Audit', 'autopotamus' ) . '</label><br /><input type="number" min="1" max="5000" step="1" class="small-text" id="ap-audit-min" name="' . esc_attr( Settings::OPTION . '[audit_min_words]' ) . '" value="' . esc_attr( (string) Settings::get( 'audit_min_words' ) ) . '" />';
		echo '<br /><span class="ap-muted">' . esc_html__( 'A post with fewer words is marked Improve, and with fewer than half of them, Fix.', 'autopotamus' ) . '</span></p>';
		submit_button();
		echo '</form>';

		$facts = SiteProfile::facts( array( 'niche', 'country', 'language', 'audience' ) );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Site profile used by SEO', 'autopotamus' ), '', 'info', Menu::url( 'wizard' ) );
		if ( $facts ) {
			echo '<table class="ap-table"><tbody>';
			foreach ( $facts as $fact ) {
				$parts = explode( ': ', $fact, 2 );
				echo '<tr><th scope="row">' . esc_html( $parts[0] ) . '</th><td>' . esc_html( $parts[1] ?? '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing entered yet.', 'autopotamus' ) . '</p>';
		}
		echo '<p><a href="' . esc_url( Menu::url( 'wizard' ) ) . '">' . esc_html__( 'Change these in the Setup Wizard', 'autopotamus' ) . '</a></p></div>';
		SearchConsolePage::card();
	}
}
