<?php
/**
 * SEO Adapters screen: which SEO plugins were found, and the switch for filling their fields in new AI drafts.
 * Saves through the Settings API (options.php), like the Settings screen.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\SeoAdapters;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class SeoAdaptersPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		echo '<div class="ap-card"><h2 class="ap-subtitle">' . esc_html__( 'SEO plugins found', 'autopotamus' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Plugin', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Status', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( SeoAdapters::adapters() as $adapter ) {
			if ( ! is_array( $adapter ) ) {
				continue;
			}
			$on = SeoAdapters::is_active( $adapter );
			echo '<tr><td>' . esc_html( (string) ( $adapter['name'] ?? '' ) ) . '</td><td>' . esc_html( $on ? __( 'Active', 'autopotamus' ) : __( 'Not found', 'autopotamus' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'All in One SEO is not supported yet: it keeps its fields in its own database table, not in post fields.', 'autopotamus' ) . '</p></div>';

		echo '<form method="post" action="options.php" class="ap-card">';
		settings_fields( Settings::GROUP );
		Ui::toggle(
			Settings::OPTION . '[seo_write]',
			(bool) Settings::get( 'seo_write' ),
			__( 'Fill the SEO plugin fields in new AI drafts', 'autopotamus' ),
			__( 'Sets the focus keyword and a meta description taken from the first paragraph. Fields that already have a value are never changed. Nothing is sent anywhere and no AI is used.', 'autopotamus' )
		);
		submit_button();
		echo '</form>';
	}
}
