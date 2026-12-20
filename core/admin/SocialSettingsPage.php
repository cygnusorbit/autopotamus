<?php
/**
 * Social Media Settings: default hashtags, the approval switch and link tags.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class SocialSettingsPage {

	public const ACTION = 'autopotamus_social_settings';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$on = static function ( string $key ): bool {
			return isset( $_POST[ $key ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle().
		};
		$tags = isset( $_POST['hashtags'] ) ? sanitize_text_field( wp_unslash( $_POST['hashtags'] ) ) : '';
		Social::save_settings( $tags, $on( 'auto_hashtags' ), $on( 'approval' ), $on( 'utm' ) );
		Notices::flash( 'success', __( 'Settings saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'social_settings' ) );
		exit;
	}

	/**
	 * Render.
	 */
	public static function render(): void {
		Notices::show();
		$s = Social::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Social Media settings', 'autopotamus' ), '', 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: %s: time zone. */ __( 'Times use your site time zone: %s. Change it in WordPress, Settings, General.', 'autopotamus' ), wp_timezone_string() ) ) . '</p>';
		echo '<p><label for="ap-soc-tags">' . esc_html__( 'Default hashtags', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="300" id="ap-soc-tags" name="hashtags" value="' . esc_attr( $s['hashtags'] ) . '" /></p>';
		Ui::toggle( 'auto_hashtags', 1 === $s['auto_hashtags'], __( 'Add the default hashtags to every new post', 'autopotamus' ), __( 'You can still change them in each post.', 'autopotamus' ) );
		Ui::toggle( 'approval', 1 === $s['approval'], __( 'Approval workflow', 'autopotamus' ), __( 'On: a post waits as Approval Pending until you approve it on a confirm page. Off: you schedule it yourself on the same confirm page. Either way nothing is sent without that click.', 'autopotamus' ) );
		Ui::toggle( 'utm', 1 === $s['utm'], __( 'Add link tags to links', 'autopotamus' ), __( 'Adds utm_source, utm_medium and utm_campaign so you can see visits from your posts in your analytics.', 'autopotamus' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus' ) . '</button></p></form>';
	}
}
