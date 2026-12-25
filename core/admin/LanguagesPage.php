<?php
/**
 * Settings > Languages: the writing language, the site and admin languages, and whether the plugin's own text is translated.
 * Read-only; the writing language is changed in the Setup Wizard and the others in WordPress.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\SiteProfile;

defined( 'ABSPATH' ) || exit;

final class LanguagesPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$writing = '';
		foreach ( SiteProfile::facts( array( 'language' ) ) as $fact ) {
			$parts   = explode( ': ', $fact, 2 );
			$writing = $parts[1] ?? '';
		}
		$site  = (string) get_locale();
		$user  = (string) get_user_locale();
		$loaded = is_textdomain_loaded( 'autopotamus' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Languages', 'autopotamus' ), '', 'info' );
		echo '<table class="ap-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Writing language for articles and emails', 'autopotamus' ) . '</th><td>' . ( '' !== $writing ? esc_html( $writing ) : '<span class="ap-muted">' . esc_html__( 'Not set. The AI uses the language of your site.', 'autopotamus' ) . '</span>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both branches escaped.
		echo '<tr><th scope="row">' . esc_html__( 'Site language', 'autopotamus' ) . '</th><td>' . esc_html( $site ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Your admin language', 'autopotamus' ) . '</th><td>' . esc_html( $user ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Autopotamus text translated', 'autopotamus' ) . '</th><td><span class="ap-badge ap-badge--' . ( $loaded ? 'ok' : 'info' ) . '">' . ( $loaded ? esc_html__( 'Yes', 'autopotamus' ) : esc_html__( 'English only', 'autopotamus' ) ) . '</span></td></tr>';
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'Thai comes with the plugin and is still being completed. Other languages come from translate.wordpress.org through WordPress language updates. Articles are written in the writing language above.', 'autopotamus' ) . '</p>';
		echo '<p><a href="' . esc_url( Menu::url( 'wizard' ) ) . '">' . esc_html__( 'Change the writing language in the Setup Wizard', 'autopotamus' ) . '</a> &middot; <a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Site language (WordPress Settings)', 'autopotamus' ) . '</a> &middot; <a href="' . esc_url( admin_url( 'profile.php' ) ) . '">' . esc_html__( 'Your language (Profile)', 'autopotamus' ) . '</a></p></div>';
	}
}
