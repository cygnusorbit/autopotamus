<?php
/**
 * Settings > Data and Privacy: how long the Activity Log is kept, delete data on uninstall, what is stored, and the WordPress personal data tools.
 * Saves through the Settings API (options.php), like the other settings forms.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\DataTools;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class DataPrivacyPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Keep and delete', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-runs-days">' . esc_html__( 'Keep the Activity Log for this many days', 'autopotamus' ) . '</label><br /><input type="number" min="0" max="3650" step="1" class="small-text" id="ap-runs-days" name="' . esc_attr( Settings::OPTION . '[runs_retention_days]' ) . '" value="' . esc_attr( (string) Settings::get( 'runs_retention_days' ) ) . '" />';
		echo '<br /><span class="ap-muted">' . esc_html__( 'Older rows are removed once a day. 0 keeps everything. Saved versions for Undo are not affected.', 'autopotamus' ) . '</span></p>';
		Ui::toggle(
			Settings::OPTION . '[delete_data]',
			(bool) Settings::get( 'delete_data' ),
			__( 'Delete all Autopotamus data when the plugin is deleted', 'autopotamus' ),
			__( 'Off keeps your settings if you delete the plugin and install it again later.', 'autopotamus' )
		);
		submit_button();
		echo '</form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'What Autopotamus stores', 'autopotamus' ), '', 'info' );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Data', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Rows', 'autopotamus' ) . '</th></tr></thead><tbody>';
		$labels = DataTools::tables();
		foreach ( DataTools::counts() as $key => $count ) {
			echo '<tr><td>' . esc_html( $labels[ $key ] ) . '</td><td>' . ( null === $count ? '<span class="ap-muted">' . esc_html__( 'Not created yet', 'autopotamus' ) . '</span>' : esc_html( number_format_i18n( $count ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'Settings, provider keys (encrypted), connected accounts and plans are kept as WordPress options. Nothing is sent to Autopotamus; the plugin has no server of its own.', 'autopotamus' ) . '</p></div>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Personal data requests', 'autopotamus' ), '', 'info' );
		echo '<p>' . esc_html__( 'A person who asks for their data or asks you to erase it is handled with the WordPress tools. They find and remove a lead by email address.', 'autopotamus' ) . '</p>';
		echo '<p><a href="' . esc_url( admin_url( 'export-personal-data.php' ) ) . '">' . esc_html__( 'Export personal data', 'autopotamus' ) . '</a> &middot; <a href="' . esc_url( admin_url( 'erase-personal-data.php' ) ) . '">' . esc_html__( 'Erase personal data', 'autopotamus' ) . '</a></p></div>';
	}
}
