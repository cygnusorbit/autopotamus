<?php
/**
 * Content Generation > Settings: how a new AI draft is made. Always a draft and always a post; these choices add a category and an excerpt and fill the SEO plugin fields.
 * Saves through the Settings API (options.php), like the other settings forms.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class ContentSettingsPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'New AI drafts', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-content-category">' . esc_html__( 'Category for new drafts', 'autopotamus' ) . '</label><br />';
		echo wp_dropdown_categories( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by WordPress.
			array(
				'echo'             => 0,
				'hide_empty'       => 0,
				'name'             => Settings::OPTION . '[content_category]',
				'id'               => 'ap-content-category',
				'selected'         => (int) Settings::get( 'content_category' ),
				'show_option_none' => __( 'WordPress default category', 'autopotamus' ),
				'option_none_value' => '0',
				'orderby'          => 'name',
			)
		);
		echo '</p>';
		Ui::toggle(
			Settings::OPTION . '[content_excerpt]',
			(bool) Settings::get( 'content_excerpt' ),
			__( 'Write an excerpt for each new draft', 'autopotamus' ),
			__( 'The first 30 words of the article, made without AI. You can edit it in the post editor.', 'autopotamus' )
		);
		Ui::toggle(
			Settings::OPTION . '[seo_write]',
			(bool) Settings::get( 'seo_write' ),
			__( 'Fill the focus keyword and meta description of your SEO plugin', 'autopotamus' ),
			__( 'Works with Yoast SEO, Rank Math and SEOPress. Values you already entered are kept.', 'autopotamus' )
		);
		submit_button();
		echo '</form>';
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Fixed on purpose', 'autopotamus' ), '', 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'A new AI article is always saved as a draft and always a post, so there is no setting for the post type or the status. You publish it yourself, unless you let your agent publish its own drafts (Settings, MCP and Abilities).', 'autopotamus' ) . '</p></div>';
	}
}
