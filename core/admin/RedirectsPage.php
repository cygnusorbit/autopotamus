<?php
/**
 * SEO Manager > Redirects: add and delete plain 301 redirects. Uses admin-post with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Redirects;

defined( 'ABSPATH' ) || exit;

final class RedirectsPage {

	public const ACTION = 'autopotamus_redirects';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add or delete a rule.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'add' === $op ) {
			$from   = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
			$to     = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
			$result = Redirects::add( $from, $to );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Redirect added.', 'autopotamus' ) );
			}
		} elseif ( 'delete' === $op ) {
			$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$gone = Redirects::remove( $id );
			Notices::flash( $gone ? 'success' : 'error', $gone ? __( 'Redirect deleted.', 'autopotamus' ) : __( 'That redirect was already gone.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'seo_redirects' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$rules = Redirects::all();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Add a redirect', 'autopotamus' ), '301', 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="add" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-redir-from">' . esc_html__( 'Old address (a path on your site)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="300" id="ap-redir-from" name="from" placeholder="/old-page" /></p>';
		echo '<p><label for="ap-redir-to">' . esc_html__( 'New address (a path or a full address)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="500" id="ap-redir-to" name="to" placeholder="/new-page" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'A permanent (301) redirect. A rule that would send a page to itself or back and forth is refused. Hit counts, patterns, a 404 monitor and automatic redirects when a post address changes are part of Pro.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add redirect', 'autopotamus' ) . '</button></p></form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Redirects', 'autopotamus' ), count( $rules ) . ' / ' . Redirects::MAX, 'info' );
		if ( ! $rules ) {
			echo '<p class="ap-muted">' . esc_html__( 'No redirects yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Old address', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'New address', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rules as $id => $rule ) {
			echo '<tr><td>' . esc_html( $rule['from'] ) . '</td><td>' . esc_html( $rule['to'] ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="delete" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
