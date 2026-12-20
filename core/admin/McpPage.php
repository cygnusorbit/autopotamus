<?php
/**
 * Settings > MCP and Abilities: what AI agents may ask this plugin to do. Toggle-Slide switch per action, all off by default.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Mcp;

defined( 'ABSPATH' ) || exit;

final class McpPage {

	public const ACTION = 'autopotamus_mcp';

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
		$posted = isset( $_POST['ab'] ) && is_array( $_POST['ab'] ) ? wp_unslash( $_POST['ab'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the value 1 of known ids is read below.
		$on     = array();
		foreach ( array_keys( Abilities::all() ) as $id ) {
			if ( isset( $posted[ $id ] ) && '1' === (string) $posted[ $id ] ) {
				$on[] = $id;
			}
		}
		Mcp::save( $on );
		Notices::flash( 'success', __( 'Saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'set_mcp' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$status = Mcp::status();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Connection', 'autopotamus' ), $status['api'] && $status['adapter'] ? __( 'Ready', 'autopotamus' ) : __( 'Not ready', 'autopotamus' ), $status['api'] && $status['adapter'] ? 'ok' : 'info' );
		if ( ! $status['api'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'This site does not have the WordPress Abilities API. Update WordPress to version 6.9 or newer to let AI agents use Autopotamus.', 'autopotamus' ) . '</p>';
		} elseif ( ! $status['adapter'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'Agents connect through the free WordPress MCP Adapter plugin. It is not active on this site. Autopotamus does not install it for you.', 'autopotamus' ) . '</p>';
		} else {
			/* translators: %s: web address. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'The MCP Adapter is active. Its address is %s. An agent signs in as a WordPress user with an application password and can only do what that user may do.', 'autopotamus' ), $status['endpoint'] ) ) . '</p>';
		}
		echo '</div>';

		$defs    = Abilities::all();
		$exposed = Mcp::exposed();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'What agents may ask for', 'autopotamus' ), (string) count( $exposed ) . ' / ' . count( $defs ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Everything is off until you switch it on. Medium and high risk requests from an agent wait in the Approval Queue until you approve them. Every request is written to the Activity Log.', 'autopotamus' ) . '</p>';
		foreach ( $defs as $id => $def ) {
			$parts = array();
			/* translators: %s: risk level (low, medium or high). */
			$parts[] = sprintf( __( 'Risk: %s', 'autopotamus' ), $def['risk'] );
			if ( $def['ai'] ) {
				$parts[] = __( 'Uses your AI provider', 'autopotamus' );
			}
			Ui::toggle( 'ab[' . $id . ']', in_array( $id, $exposed, true ), $def['label'], implode( '. ', $parts ) );
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus' ) . '</button></p></form>';
	}
}
