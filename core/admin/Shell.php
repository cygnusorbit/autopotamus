<?php
/**
 * Page frame: sidebar with collapsible groups, then the page. Output is escaped here; page callbacks escape their own.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;

defined( 'ABSPATH' ) || exit;

final class Shell {

	/**
	 * Render one page inside the frame.
	 *
	 * @param string $slug Page id.
	 */
	public static function render( string $slug ): void {
		$pages = Menu::pages();
		if ( ! isset( $pages[ $slug ] ) || ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap ap-wrap"><div class="ap-admin ap-shell" data-scheme="light">';
		echo '<button type="button" class="ap-drawer-toggle" data-ap-drawer aria-expanded="false" aria-controls="ap-side">' . esc_html__( 'Menu', 'autopotamus' ) . '</button>';
		self::render_sidebar( $slug, $pages );
		echo '<main class="ap-main" id="ap-main"><h1 class="ap-main__title">' . esc_html( $pages[ $slug ]['title'] ) . '</h1><hr class="wp-header-end" />';
		call_user_func( $pages[ $slug ]['cb'] );
		echo '</main></div></div>';
	}

	/**
	 * Sidebar: standalone pages first, then each group that has pages. Groups use <details open>, so they collapse without JavaScript.
	 *
	 * @param string $current Current page id.
	 * @param array  $pages   Visible pages.
	 */
	private static function render_sidebar( string $current, array $pages ): void {
		echo '<nav class="ap-side" id="ap-side" aria-label="' . esc_attr__( 'Autopotamus', 'autopotamus' ) . '">';
		$standalone = array();
		$grouped    = array();
		foreach ( $pages as $slug => $page ) {
			if ( '' === $page['group'] ) {
				$standalone[ $slug ] = $page;
			} else {
				$grouped[ $page['group'] ][ $slug ] = $page;
			}
		}
		if ( $standalone ) {
			echo '<ul class="ap-side__list">';
			foreach ( $standalone as $slug => $page ) {
				self::render_link( $slug, $page, $current );
			}
			echo '</ul>';
		}
		$closed = NavState::closed();
		foreach ( Menu::groups() as $group => $title ) {
			if ( empty( $grouped[ $group ] ) ) {
				continue;
			}
			// A group stays open while it holds the current page, so the page is never hidden.
			$open = isset( $grouped[ $group ][ $current ] ) || ! in_array( $group, $closed, true );
			echo '<details class="ap-side__group" data-ap-group="' . esc_attr( $group ) . '"' . ( $open ? ' open' : '' ) . '><summary class="ap-side__heading">' . esc_html( $title ) . '</summary><ul class="ap-side__list">';
			foreach ( $grouped[ $group ] as $slug => $page ) {
				self::render_link( $slug, $page, $current );
			}
			echo '</ul></details>';
		}
		echo '</nav>';
	}

	/**
	 * One sidebar link.
	 *
	 * @param string $slug    Page id.
	 * @param array  $page    Page definition.
	 * @param string $current Current page id.
	 */
	private static function render_link( string $slug, array $page, string $current ): void {
		$is_current = $slug === $current;
		echo '<li><a class="ap-side__link' . ( $is_current ? ' is-current' : '' ) . '" href="' . esc_url( Menu::url( $slug ) ) . '"' . ( $is_current ? ' aria-current="page"' : '' ) . '>' . esc_html( $page['title'] ) . '</a></li>';
	}

	/**
	 * Dashboard: see DashboardPage.
	 */
	public static function render_dashboard(): void {
		DashboardPage::render();
	}
}
