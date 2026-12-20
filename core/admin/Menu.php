<?php
/**
 * Admin menu registry. Pages register through the autopotamus_admin_pages filter:
 *   slug => array( title, cb (callable), group (overview|content|revenue|leads|seo|settings, or '' for standalone),
 *                  order (int, default 50), module (optional module id: page shows only while that module is on) ).
 * The Dashboard is the only top-level WordPress menu entry. Other pages open from the Autopotamus sidebar.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Modules;

defined( 'ABSPATH' ) || exit;

final class Menu {

	public const TOP_SLUG = 'autopotamus';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_admin_pages', array( self::class, 'core_pages' ) );
		add_action( 'admin_menu', array( self::class, 'register' ) );
	}

	/**
	 * Sidebar groups, in order (plan 4K).
	 *
	 * @return array<string,string> Group id => title.
	 */
	public static function groups(): array {
		$groups = array(
			'overview' => __( 'Overview', 'autopotamus' ),
			'content'  => __( 'Content', 'autopotamus' ),
			'revenue'  => __( 'Revenue', 'autopotamus' ),
			'leads'    => __( 'Leads', 'autopotamus' ),
			'seo'      => __( 'SEO (Pro)', 'autopotamus' ),
			'settings' => __( 'Settings', 'autopotamus' ),
		);
		$custom = apply_filters( 'autopotamus_admin_groups', $groups );
		return is_array( $custom ) ? $custom : $groups;
	}

	/**
	 * Foundation pages.
	 *
	 * @param array $pages Registered pages.
	 */
	public static function core_pages( $pages ): array {
		$pages          = is_array( $pages ) ? $pages : array();
		$pages['dashboard'] = array(
			'title' => __( 'Dashboard', 'autopotamus' ),
			'cb'    => array( Shell::class, 'render_dashboard' ),
			'group' => '',
			'order' => 1,
		);
		$pages['wizard'] = array(
			'title' => __( 'Setup Wizard', 'autopotamus' ),
			'cb'    => array( WizardPage::class, 'render' ),
			'group' => 'settings',
			'order' => 5,
		);
		$pages['settings'] = array(
			'title' => __( 'Settings', 'autopotamus' ),
			'cb'    => array( SettingsPage::class, 'render' ),
			'group' => 'settings',
			'order' => 10,
		);
		$pages['status'] = array(
			'title' => __( 'Status', 'autopotamus' ),
			'cb'    => array( StatusPage::class, 'render' ),
			'group' => 'settings',
			'order' => 20,
		);
		$pages['connections'] = array(
			'title' => __( 'Connections', 'autopotamus' ),
			'cb'    => array( ConnectionsPage::class, 'render' ),
			'group' => 'settings',
			'order' => 15,
		);
		$pages['seo_adapters'] = array(
			'title' => __( 'SEO Adapters', 'autopotamus' ),
			'cb'    => array( SeoAdaptersPage::class, 'render' ),
			'group' => 'settings',
			'order' => 17,
		);
		$pages['keywords'] = array(
			'title' => __( 'Keywords and Topics', 'autopotamus' ),
			'cb'    => array( KeywordsPage::class, 'render' ),
			'group' => 'content',
			'order' => 10,
		);
		$pages['writer'] = array(
			'title' => __( 'AI Writer', 'autopotamus' ),
			'cb'    => array( WriterPage::class, 'render' ),
			'group' => 'content',
			'order' => 15,
		);
		$pages['content_health'] = array(
			'title' => __( 'Content Health', 'autopotamus' ),
			'cb'    => array( ContentHealthPage::class, 'render' ),
			'group' => 'content',
			'order' => 25,
		);
		$pages['approvals'] = array(
			'title' => __( 'Approval Queue', 'autopotamus' ),
			'cb'    => array( ApprovalsPage::class, 'render' ),
			'group' => 'content',
			'order' => 20,
		);
		$pages['weekly_review'] = array(
			'title' => __( 'Weekly Review', 'autopotamus' ),
			'cb'    => array( WeeklyReviewPage::class, 'render' ),
			'group' => 'overview',
			'order' => 5,
		);
		$pages['autopilot'] = array(
			'title' => __( 'Autopilot', 'autopotamus' ),
			'cb'    => array( AutopilotPage::class, 'render' ),
			'group' => 'overview',
			'order' => 7,
		);
		$pages['activity'] = array(
			'title' => __( 'Activity Log', 'autopotamus' ),
			'cb'    => array( ActivityLogPage::class, 'render' ),
			'group' => 'overview',
			'order' => 10,
		);
		return $pages;
	}

	/**
	 * Valid, visible pages sorted by order. A page tied to a module is dropped while that module is off.
	 *
	 * @return array<string,array>
	 */
	public static function pages(): array {
		$raw   = apply_filters( 'autopotamus_admin_pages', array() );
		$pages = array();
		foreach ( is_array( $raw ) ? $raw : array() as $slug => $page ) {
			if ( ! is_string( $slug ) || ! preg_match( '/^[a-z][a-z0-9_]{1,30}$/', $slug ) || ! is_array( $page ) ) {
				continue;
			}
			if ( empty( $page['title'] ) || ! is_string( $page['title'] ) || empty( $page['cb'] ) || ! is_callable( $page['cb'] ) ) {
				continue;
			}
			if ( ! empty( $page['module'] ) && ! Modules::is_enabled( (string) $page['module'] ) ) {
				continue;
			}
			$page['group'] = isset( $page['group'] ) && is_string( $page['group'] ) ? $page['group'] : '';
			$page['order'] = isset( $page['order'] ) ? (int) $page['order'] : 50;
			$pages[ $slug ] = $page;
		}
		uasort(
			$pages,
			static function ( array $a, array $b ): int {
				return $a['order'] <=> $b['order'];
			}
		);
		return $pages;
	}

	/**
	 * WordPress page slug for a page id.
	 *
	 * @param string $slug Page id.
	 */
	public static function page_slug( string $slug ): string {
		return 'dashboard' === $slug ? self::TOP_SLUG : self::TOP_SLUG . '-' . $slug;
	}

	/**
	 * Admin URL of a page.
	 *
	 * @param string $slug Page id.
	 */
	public static function url( string $slug = 'dashboard' ): string {
		return admin_url( 'admin.php?page=' . self::page_slug( $slug ) );
	}

	/**
	 * Register the top-level entry and the pages. Pages other than the Dashboard are registered under options.php:
	 * WordPress still allows admin.php?page=... for them, but lists nothing twice (same approach as KeyLion).
	 */
	public static function register(): void {
		$cap = Caps::required( 'admin' );
		foreach ( self::pages() as $slug => $page ) {
			$callback = static function () use ( $slug ): void {
				Shell::render( $slug );
			};
			if ( 'dashboard' === $slug ) {
				add_menu_page( 'Autopotamus', 'Autopotamus', $cap, self::TOP_SLUG, $callback, 'dashicons-chart-area', 58 );
			} else {
				add_submenu_page( 'options.php', $page['title'], $page['title'], $cap, self::page_slug( $slug ), $callback );
			}
		}
	}
}
