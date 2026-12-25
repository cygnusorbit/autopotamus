<?php
/**
 * Images screen (Content Generation): where article images come from and the settings for AI-generated images. The image source is chosen on Agent Module; keys stay on Agents.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Budget;
use Autopotamus\Core\ImageSources;
use Autopotamus\Core\Images;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class ImagesPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		$sources   = ImageSources::all();
		$source_id = (string) Settings::get( 'image_source' );
		$ready     = Images::ready();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Image source', 'autopotamus' ), isset( $sources[ $source_id ] ) ? ( $ready ? __( 'Ready', 'autopotamus' ) : __( 'Needs setup', 'autopotamus' ) ) : __( 'None', 'autopotamus' ), isset( $sources[ $source_id ] ) ? ( $ready ? 'ok' : 'warn' ) : 'info', Menu::url( 'ai_modules' ) );
		echo '<table class="ap-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Source', 'autopotamus' ) . '</th><td>' . esc_html( isset( $sources[ $source_id ] ) ? (string) ( $sources[ $source_id ]['name'] ?? $source_id ) : __( 'None chosen', 'autopotamus' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Convert to WebP', 'autopotamus' ) . '</th><td>' . ( Settings::get( 'image_webp' ) ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Add an image when a draft is created', 'autopotamus' ) . '</th><td>' . ( Settings::get( 'image_auto' ) ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</td></tr>';
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Choose the source and the two switches on Agent Module. Pixabay images are licensed stock photos. AI-generated images are made for each draft.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'ai_modules' ) ) . '">' . esc_html__( 'Open Agent Module', 'autopotamus' ) . '</a></p></div>';

		$ai = Images::ai_config( $source_id );
		if ( 0 === strpos( $source_id, 'ai_' ) && isset( $sources[ $source_id ] ) ) {
			$key     = 'ai_gemini' === $source_id ? 'gemini_image' : 'ai_image';
			$default = \Autopotamus\Core\ModelDefaults::images()[ (string) $sources[ $source_id ]['uses_provider'] ] ?? array( 'model' => '', 'price' => '' );
			echo '<form method="post" action="options.php" class="ap-card">';
			Ui::card_head( (string) $sources[ $source_id ]['name'] );
			settings_fields( Settings::GROUP );
			echo '<p class="ap-muted">' . ( $ai ? esc_html( sprintf( /* translators: 1: model name, 2: price in USD. */ __( 'Uses %1$s. Estimated price per image: $%2$s. It counts in your monthly budget.', 'autopotamus' ), $ai['model'], $ai['price'] ) ) : esc_html__( 'Enter a price for your own model, or clear the model name.', 'autopotamus' ) ) . '</p>';
			echo '<details' . ( $ai ? '' : ' open' ) . '><summary>' . esc_html__( 'Advanced', 'autopotamus' ) . '</summary><div class="ap-fields">';
			echo '<p><label for="ap-image-model">' . esc_html__( 'Image model name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-image-model" name="' . esc_attr( Settings::OPTION . '[' . $key . '_model]' ) . '" value="' . esc_attr( (string) Settings::get( $key . '_model' ) ) . '" placeholder="' . esc_attr( $default['model'] ) . '" spellcheck="false" /></p>';
			echo '<p><label for="ap-image-price">' . esc_html__( 'Price per image (USD)', 'autopotamus' ) . '</label><br /><input type="number" min="0" step="any" class="small-text" id="ap-image-price" name="' . esc_attr( Settings::OPTION . '[' . $key . '_price]' ) . '" value="' . esc_attr( (string) Settings::get( $key . '_price' ) ) . '" placeholder="' . esc_attr( $default['price'] ) . '" /></p>';
			echo '</div></details>';
			submit_button();
			echo '</form>';
		}

		$spent = \Autopotamus\Core\Runs::cost_since_ability( gmdate( 'Y-m-01 00:00:00' ), 'fetch_image' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Image spend this month (USD)', 'autopotamus' ), Budget::format( $spent ) );
		echo '<p class="ap-muted">' . esc_html__( 'Only AI-generated images cost anything. Pixabay images are free.', 'autopotamus' ) . '</p></div>';
	}
}
