<?php
/**
 * Page frame: a header bar (name, version, module), then the page. Inside a module the left column lists the module's screens with Analytics first.
 * The menu is WordPress's own submenu (see Menu). Output is escaped here; page callbacks escape their own.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Layout\Renderer;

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
			},
			(string) $slug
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
			},
			'analytics_' . $group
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
	/**
	 * The Documentation and Support links. Both default to the owner's site; the filter autopotamus_help_links changes the label => address list.
	 *
	 * @return array<string,string> Label => address (http or https only).
	 */
	private static function help_links(): array {
		$links = array(
			__( 'Documentation', 'autopotamus' ) => 'https://1hotdesigns.com/',
			__( 'Support', 'autopotamus' )       => 'https://1hotdesigns.com/',
		);
		$links = apply_filters( 'autopotamus_help_links', $links );
		return is_array( $links ) ? $links : array();
	}

	/**
	 * Print the header links; each opens in a new tab and nothing is loaded from them.
	 */
	public static function links(): void {
		$out = '';
		foreach ( self::help_links() as $label => $url ) {
			$url = esc_url( (string) $url, array( 'http', 'https' ) );
			if ( '' === $url ) {
				continue;
			}
			$out .= '<a class="ap-bar__link" href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $label ) . '</a>';
		}
		if ( '' !== $out ) {
			echo '<nav class="ap-bar__links" aria-label="' . esc_attr__( 'Help', 'autopotamus' ) . '">' . $out . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped above.
		}
	}

	private static function frame( string $group, string $current, string $bar_label, string $title, callable $body, string $screen = '' ): void {
		echo '<div class="wrap ap-wrap"><div class="ap-admin ap-shell" data-scheme="' . esc_attr( AppearancePage::scheme() ) . '" data-density="' . esc_attr( AppearancePage::density() ) . '"' . ' data-structure="' . esc_attr( \Autopotamus\Core\Skins\Packs::structure() ) . '"' . ( '' !== $group ? ' data-module="' . esc_attr( $group ) . '"' : '' ) . '>';
		FrameParts::register();
		// The parts are escaped by their blocks (FrameParts); the layout of the active skin only places them.
		echo Renderer::slot( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside each block.
			'frame',
			array(
				'group'     => $group,
				'current'   => $current,
				'bar_label' => $bar_label,
				'title'     => $title,
				'body'      => $body,
				'screen'    => $screen,
			)
		);
		echo '</div></div>';
	}
}
