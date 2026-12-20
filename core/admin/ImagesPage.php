<?php
/**
 * Images screen (Content Generation): where article images come from and the settings for AI-generated images. Keys and the image source choice stay on Connections.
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
		Ui::card_head( __( 'Image source', 'autopotamus' ), isset( $sources[ $source_id ] ) ? ( $ready ? __( 'Ready', 'autopotamus' ) : __( 'Needs setup', 'autopotamus' ) ) : __( 'None', 'autopotamus' ), isset( $sources[ $source_id ] ) ? ( $ready ? 'ok' : 'warn' ) : 'info', Menu::url( 'connections' ) );
		echo '<table class="ap-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Source', 'autopotamus' ) . '</th><td>' . esc_html( isset( $sources[ $source_id ] ) ? (string) ( $sources[ $source_id ]['name'] ?? $source_id ) : __( 'None chosen', 'autopotamus' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Convert to WebP', 'autopotamus' ) . '</th><td>' . ( Settings::get( 'image_webp' ) ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Add an image when a draft is created', 'autopotamus' ) . '</th><td>' . ( Settings::get( 'image_auto' ) ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</td></tr>';
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Choose the source and the two switches on Connections. Pixabay images are licensed stock photos. AI-generated images are made for each draft.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'connections' ) ) . '">' . esc_html__( 'Open Connections', 'autopotamus' ) . '</a></p></div>';

		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'AI-generated images (OpenAI)', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-ai-image-model">' . esc_html__( 'Image model name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-ai-image-model" name="' . esc_attr( Settings::OPTION ) . '[ai_image_model]" value="' . esc_attr( (string) Settings::get( 'ai_image_model' ) ) . '" spellcheck="false" /></p>';
		echo '<p><label for="ap-ai-image-price">' . esc_html__( 'Price per image (USD)', 'autopotamus' ) . '</label><br /><input type="number" min="0" step="any" class="small-text" id="ap-ai-image-price" name="' . esc_attr( Settings::OPTION ) . '[ai_image_price]" value="' . esc_attr( (string) Settings::get( 'ai_image_price' ) ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Use a GPT image model from your OpenAI price page and enter its price for one landscape image. Pressing Add image on a draft sends your OpenAI key, this model name and a prompt built from the draft title to OpenAI, and the cost counts in your monthly budget and the Content Generation cap. It uses the OpenAI key saved on Connections.', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';

		$spent = \Autopotamus\Core\Runs::cost_since_ability( gmdate( 'Y-m-01 00:00:00' ), 'fetch_image' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Image spend this month (USD)', 'autopotamus' ), Budget::format( $spent ) );
		echo '<p class="ap-muted">' . esc_html__( 'Only AI-generated images cost anything. Pixabay images are free.', 'autopotamus' ) . '</p></div>';
	}
}
