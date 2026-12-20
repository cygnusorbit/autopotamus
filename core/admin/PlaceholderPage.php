<?php
/**
 * Screens that are planned but not built yet. Each one says so plainly and names the build step that brings it (full structure proposal, build order).
 * Nothing here saves, sends or calls an outside service. A row leaves this list when its real screen is built.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

defined( 'ABSPATH' ) || exit;

final class PlaceholderPage {

	/**
	 * Build step for a module whose Analytics tab is not built yet.
	 *
	 * @param string $group Group id.
	 */
	private static function analytics_step( string $group ): int {
		$steps = array(
			'social'  => 8,
			'revenue' => 5,
			'leads'   => 7,
		);
		return $steps[ $group ] ?? 9;
	}

	/**
	 * One row of the table below.
	 *
	 * @param string $title  Tab name.
	 * @param string $group  Module (group id).
	 * @param int    $order  Position in the left column.
	 * @param int    $step   Build step (structure proposal, build order).
	 * @param string $text   What the screen will hold.
	 * @param string $parent Parent screen id when this is a section of another screen.
	 * @return array<string,mixed>
	 */
	private static function row( string $title, string $group, int $order, int $step, string $text, string $parent = '' ): array {
		return array(
			'title'  => $title,
			'group'  => $group,
			'order'  => $order,
			'step'   => $step,
			'text'   => $text,
			'parent' => $parent,
		);
	}

	/**
	 * Every screen that is planned but not built.
	 *
	 * @return array<string,array<string,mixed>> Page id => row.
	 */
	public static function specs(): array {
		return array(
			// Dashboard > Reports sections.
			'revenue_report'    => self::row( __( 'Revenue Report', 'autopotamus' ), 'dashboard', 40, 5, __( 'Earnings by source and by article. It waits for a source of earnings data; nothing is guessed until then.', 'autopotamus' ), 'reports' ),
			// Content Generation.
			// Social Media.
			// Revenue Manager.
			// SEO Manager.
			// Autopilot.
			'autopilot_ran'     => self::row( __( 'What ran', 'autopotamus' ), 'autopilot', 20, 9, __( 'Every Autopilot run with its result. The Activity Log lists all runs today.', 'autopotamus' ) ),
			'autopilot_settings' => self::row( __( 'Settings', 'autopotamus' ), 'autopilot', 90, 9, __( 'More Autopilot options. The switch, the weekly limit and the daily time are on Rules today.', 'autopotamus' ) ),
			// Leads.
			// AI Settings.
			// Settings.
			'set_api'           => self::row( __( 'API and Webhooks', 'autopotamus' ), 'settings', 16, 9, __( 'An API key and webhooks for other tools.', 'autopotamus' ) ),
		);
	}

	/**
	 * Render one screen.
	 *
	 * @param string $slug Page id.
	 */
	public static function render( string $slug ): void {
		$specs = self::specs();
		if ( ! isset( $specs[ $slug ] ) ) {
			return;
		}
		self::card( (string) $specs[ $slug ]['title'], (string) $specs[ $slug ]['text'], (int) $specs[ $slug ]['step'] );
	}

	/**
	 * Analytics tab of a module that has no numbers to show yet.
	 *
	 * @param string $group Group id.
	 */
	public static function analytics( string $group ): void {
		$titles = Menu::groups();
		$title  = isset( $titles[ $group ] ) ? (string) $titles[ $group ] : '';
		/* translators: %s: module name. */
		$text = sprintf( __( 'Counts and charts for %s appear here once the module is built.', 'autopotamus' ), $title );
		self::card( __( 'Analytics', 'autopotamus' ), $text, self::analytics_step( $group ) );
	}

	/**
	 * The card every unbuilt screen prints.
	 *
	 * @param string $title Card title.
	 * @param string $text  What the screen will hold.
	 * @param int    $step  Build step.
	 */
	private static function card( string $title, string $text, int $step ): void {
		echo '<div class="ap-card">';
		Ui::card_head( $title, __( 'Not built yet', 'autopotamus' ), 'info' );
		echo '<p>' . esc_html( $text ) . '</p>';
		/* translators: %d: build step number. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Planned for build step %d. Nothing here saves or sends anything yet.', 'autopotamus' ), $step ) ) . '</p>';
		echo '</div>';
	}
}
