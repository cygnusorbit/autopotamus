<?php
/**
 * Settings > Debug Log: the latest problems with a level and a module filter. Shown only while WP_DEBUG is on.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Log;

defined( 'ABSPATH' ) || exit;

final class DebugLogPage {

	public const CLEAR = 'autopotamus_debug_clear';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::CLEAR, array( self::class, 'clear' ) );
	}

	/**
	 * Remove every entry.
	 */
	public static function clear(): void {
		check_admin_referer( self::CLEAR );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		Log::clear();
		Notices::flash( 'success', __( 'The log is empty.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'set_debug' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$all     = Log::all();
		$modules = array_values( array_unique( array_column( $all, 'module' ) ) );
		$level   = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$module  = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$level   = in_array( $level, Log::LEVELS, true ) ? $level : '';
		$module  = in_array( $module, $modules, true ) ? $module : '';
		$rows    = array_filter(
			$all,
			static function ( array $row ) use ( $level, $module ): bool {
				return ( '' === $level || $row['level'] === $level ) && ( '' === $module || $row['module'] === $module );
			}
		);

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Debug log', 'autopotamus' ), count( $all ) . ' / ' . Log::MAX, 'info' );
		echo '<form method="get" class="ap-filters"><input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'set_debug' ) ) . '" />';
		echo '<label for="ap-dbg-level" class="screen-reader-text">' . esc_html__( 'Level', 'autopotamus' ) . '</label><select id="ap-dbg-level" name="level"><option value="">' . esc_html__( 'All levels', 'autopotamus' ) . '</option>';
		foreach ( Log::LEVELS as $item ) {
			echo '<option value="' . esc_attr( $item ) . '"' . selected( $level, $item, false ) . '>' . esc_html( ucfirst( $item ) ) . '</option>';
		}
		echo '</select> <label for="ap-dbg-module" class="screen-reader-text">' . esc_html__( 'Module', 'autopotamus' ) . '</label><select id="ap-dbg-module" name="module"><option value="">' . esc_html__( 'All modules', 'autopotamus' ) . '</option>';
		foreach ( $modules as $item ) {
			echo '<option value="' . esc_attr( $item ) . '"' . selected( $module, $item, false ) . '>' . esc_html( $item ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Filter', 'autopotamus' ) . '</button></form>';
		if ( $rows ) {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Time (UTC)', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Level', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Module', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Message', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$variant = 'error' === $row['level'] ? 'bad' : ( 'warning' === $row['level'] ? 'warn' : 'info' );
				echo '<tr><td>' . esc_html( $row['at'] ) . '</td><td><span class="ap-badge ap-badge--' . esc_attr( $variant ) . '">' . esc_html( $row['level'] ) . '</span></td><td>' . esc_html( $row['module'] ) . '</td><td class="ap-logmsg">' . esc_html( $row['message'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing logged yet. Failed AI runs, email errors and failed social posts show up here.', 'autopotamus' ) . '</p>';
		}
		echo '<p class="ap-muted">' . esc_html__( 'This tab shows only while WP_DEBUG is on in wp-config.php, and nothing is written while it is off. Nothing leaves your site; long key-like strings are hidden.', 'autopotamus' ) . '</p>';
		if ( $all ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::CLEAR ) . '" />';
			wp_nonce_field( self::CLEAR );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Clear log', 'autopotamus' ) . '</button></p></form>';
		}
		echo '</div>';
	}
}
