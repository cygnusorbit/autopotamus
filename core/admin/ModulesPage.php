<?php
/**
 * Settings > Modules: Toggle-Slide switches for the Core modules that can be turned off.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\CoreModules;

defined( 'ABSPATH' ) || exit;

final class ModulesPage {

	public const ACTION = 'autopotamus_modules';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the switches.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$posted = isset( $_POST['mod'] ) && is_array( $_POST['mod'] ) ? wp_unslash( $_POST['mod'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the value 1 of known ids is read below.
		$on     = array();
		foreach ( array_keys( CoreModules::switchable() ) as $id ) {
			if ( isset( $posted[ $id ] ) && '1' === (string) $posted[ $id ] ) {
				$on[] = $id;
			}
		}
		CoreModules::save( $on );
		Notices::flash( 'success', __( 'Modules saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'set_modules' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Modules', 'autopotamus' ), (string) ( count( CoreModules::switchable() ) - count( CoreModules::off() ) ) . ' / ' . count( CoreModules::switchable() ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Turn off a module you do not use. Its screens leave the menu and its public or scheduled work stops. Nothing is deleted, so turning it on again brings everything back. Dashboard, Content Generation, AI Settings and Settings are always on.', 'autopotamus' ) . '</p>';
		foreach ( CoreModules::switchable() as $id => $def ) {
			Ui::toggle( 'mod[' . $id . ']', CoreModules::is_on( $id ), $def['name'], $def['desc'] );
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save modules', 'autopotamus' ) . '</button></p></form>';
	}
}
