<?php
/**
 * Content Generation > Brand Voice: tone, reading level and words to avoid, the same answers as the Setup Wizard's voice step,
 * with the exact lines the AI receives. Saves through admin-post with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Layout\Screens;
use Autopotamus\Core\SiteProfile;

defined( 'ABSPATH' ) || exit;

final class BrandVoicePage {

	public const ACTION = 'autopotamus_brand_voice';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Save the voice answers.
	 */
	public static function save(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$input = isset( $_POST['profile'] ) && is_array( $_POST['profile'] ) ? wp_unslash( $_POST['profile'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised by field type inside SiteProfile::save_step; nonce checked above.
		$saved = SiteProfile::save_step( 'voice', $input );
		if ( is_wp_error( $saved ) ) {
			Notices::flash( 'error', $saved->get_error_message() );
		} else {
			Notices::flash( 'success', __( 'Brand voice saved.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'brand_voice' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Screens::render(
			'brand_voice',
			array(
				'notices' => array( Notices::class, 'show' ),
				'form'    => array( self::class, 'block_form' ),
				'facts'   => array( self::class, 'block_facts' ),
			)
		);
	}

	/**
	 * Block: the voice form.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_form( array $props = array(), array $ctx = array() ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card" data-ap-live="ap-brand-facts">';
		Ui::card_head( __( 'How your articles should sound', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'The AI writes every article in this voice. Click a suggestion or type your own. Leave a field empty to let the AI choose.', 'autopotamus' ) . '</p>';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		WizardPage::profile_fields( 'voice' );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save brand voice', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * Block: the lines the AI receives.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_facts( array $props = array(), array $ctx = array() ): void {
		$fixed = SiteProfile::facts( array( 'language' ) );
		$lines = SiteProfile::facts( array( 'tone', 'reading_level', 'avoid_words' ) );
		$any   = $fixed || $lines;
		echo '<div class="ap-card">';
		Ui::card_head( __( 'What the AI receives', 'autopotamus' ), '', 'info' );
		echo '<ul id="ap-brand-facts"' . ( $any ? '' : ' hidden' ) . '>';
		foreach ( $fixed as $line ) {
			echo '<li data-ap-static="1">' . esc_html( $line ) . '</li>';
		}
		foreach ( $lines as $line ) {
			echo '<li class="ap-live-line">' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
		echo '<p class="ap-muted" data-ap-empty-for="ap-brand-facts"' . ( $any ? ' hidden' : '' ) . '>' . esc_html__( 'Nothing entered yet, so the AI writes in a neutral voice.', 'autopotamus' ) . '</p>';
		echo '<p class="ap-muted">' . esc_html__( 'This list changes as you type. Nothing is saved until you press Save brand voice. These lines are sent to your own AI provider with each article request, together with the other Site Profile facts. One brand voice per site; several voices come with Pro.', 'autopotamus' ) . '</p></div>';
	}
}
