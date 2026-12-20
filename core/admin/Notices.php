<?php
/**
 * One-time messages after an action: flash() before redirecting, show() on the next page view of the same user.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

defined( 'ABSPATH' ) || exit;

final class Notices {

	/**
	 * Remember a message for this user's next page view.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 */
	public static function flash( string $type, string $text ): void {
		set_transient( 'autopotamus_notice_' . get_current_user_id(), array( $type, $text ), 60 );
	}

	/**
	 * Print and clear the remembered message.
	 */
	public static function show(): void {
		$key    = 'autopotamus_notice_' . get_current_user_id();
		$stored = get_transient( $key );
		if ( is_array( $stored ) && 2 === count( $stored ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-' . ( 'success' === $stored[0] ? 'success' : 'error' ) . '"><p>' . esc_html( (string) $stored[1] ) . '</p></div>';
		}
	}
}
