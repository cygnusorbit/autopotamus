<?php
/**
 * Page frame: a header bar (name, version, module), then the page. Inside a module the left column lists the module's screens with Analytics first.
 * The menu is WordPress's own submenu (see Menu). Output is escaped here; page callbacks escape their own.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;

defined( 'ABSPATH' ) || exit;

final class Shell {

	/**
	 * Render one screen inside the frame.
	 *
	 * @param string $slug Page id.
	 */
	public static function render( string $slug ): void {
		$pages = Menu::pages();
		if ( ! isset( $pages[ $slug ] ) || ! Caps::can( 'admin' ) ) {
			self::deny();
		}
		$page   = $pages[ $slug ];
		$group  = Menu::group_of( $slug );
		$groups = Menu::groups();
		$pills = Menu::pills( $slug );
		self::frame(
			$group,
			Menu::tab_of( $slug ),
			'' !== $group ? (string) $groups[ $group ] : (string) $page['title'],
			(string) $page['title'],
			static function () use ( $page, $pills, $slug ): void {
				if ( $pills ) {
					Ui::sub_tabs(
						$pills,
						$slug,
						static function () use ( $page ): void {
							call_user_func( $page['cb'] );
						}
					);
					return;
				}
				call_user_func( $page['cb'] );
			}
		);
	}

	/**
	 * Render a module's Analytics tab.
	 *
	 * @param string $group Group id.
	 */
	public static function render_module( string $group ): void {
		$modules = Menu::modules();
		if ( ! isset( $modules[ $group ] ) || ! Caps::can( 'admin' ) ) {
			self::deny();
		}
		$title = (string) $modules[ $group ]['title'];
		self::frame(
			$group,
			'_home',
			$title,
			$title,
			static function () use ( $group ): void {
				ModulePage::render( $group );
			}
		);
	}

	/**
	 * Dashboard: see DashboardPage.
	 */
	public static function render_dashboard(): void {
		DashboardPage::render();
	}

	/**
	 * Stop with a permission error.
	 */
	private static function deny(): void {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'autopotamus' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Print the frame around a body.
	 *
	 * @param string   $group     Module (group id), empty outside a module.
	 * @param string   $current   Open tab id in the left column.
	 * @param string   $bar_label Text after the version in the header bar.
	 * @param string   $title     Main heading.
	 * @param callable $body      Prints the screen.
	 */
	private static function frame( string $group, string $current, string $bar_label, string $title, callable $body ): void {
		echo '<div class="wrap ap-wrap"><div class="ap-admin ap-shell" data-scheme="' . esc_attr( AppearancePage::scheme() ) . '"' . ( '' !== $group ? ' data-module="' . esc_attr( $group ) . '"' : '' ) . '>';
		echo '<header class="ap-bar"><span class="ap-bar__logo" aria-hidden="true"></span><span class="ap-bar__name">' . esc_html__( 'Autopotamus', 'autopotamus' ) . '</span>';
		echo '<span class="ap-bar__version">' . esc_html( AUTOPOTAMUS_VERSION ) . '</span><span class="ap-bar__sep" aria-hidden="true">/</span>';
		echo '<span class="ap-bar__screen">' . esc_html( $bar_label ) . '</span></header>';
		echo '<main class="ap-page" id="ap-main">';
		$inner = static function () use ( $title, $body ): void {
			echo '<h1 class="ap-main__title">' . esc_html( $title ) . '</h1><hr class="wp-header-end" />';
			call_user_func( $body );
		};
		if ( '' === $group ) {
			$inner();
		} else {
			Ui::with_tabs( Menu::module_tabs( $group ), $current, $inner, $bar_label );
		}
		echo '</main></div></div>';
	}
}
