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
			'article_perf'      => self::row( __( 'Article Performance', 'autopotamus' ), 'dashboard', 30, 6, __( 'Traffic and clicks for each article from Search Console, before and after a refresh.', 'autopotamus' ), 'reports' ),
			'revenue_report'    => self::row( __( 'Revenue Report', 'autopotamus' ), 'dashboard', 40, 5, __( 'Earnings by source and by article. It needs Revenue Manager.', 'autopotamus' ), 'reports' ),
			'lead_report'       => self::row( __( 'Lead Report', 'autopotamus' ), 'dashboard', 50, 7, __( 'Leads by article and keyword. It needs Leads.', 'autopotamus' ), 'reports' ),
			'report_export'     => self::row( __( 'Export', 'autopotamus' ), 'dashboard', 60, 9, __( 'CSV and PDF of any report, and a report sent by email on a schedule.', 'autopotamus' ), 'reports' ),
			// Content Generation.
			'brand_voice'       => self::row( __( 'Brand Voice', 'autopotamus' ), 'content', 60, 4, __( 'How your articles should sound. Today the site profile is part of the Setup Wizard.', 'autopotamus' ) ),
			'content_settings'  => self::row( __( 'Settings', 'autopotamus' ), 'content', 90, 4, __( 'Defaults for post type, status and category, and automatic SEO score, meta description and excerpt.', 'autopotamus' ) ),
			// Social Media.
			'social_accounts'   => self::row( __( 'Accounts', 'autopotamus' ), 'social', 10, 8, __( 'Connect Facebook, Instagram and X with your own developer app. LinkedIn follows later.', 'autopotamus' ) ),
			'social_posts'      => self::row( __( 'Posts', 'autopotamus' ), 'social', 20, 8, __( 'Every post with its status: Draft, Approval Pending, Scheduled, Publishing, Published or Failed.', 'autopotamus' ) ),
			'social_new'        => self::row( __( 'New Post', 'autopotamus' ), 'social', 30, 8, __( 'Write a post, add an image, choose a time and preview it. Nothing publishes without your click or approval.', 'autopotamus' ) ),
			'social_calendar'   => self::row( __( 'Calendar', 'autopotamus' ), 'social', 40, 8, __( 'A month view of scheduled posts.', 'autopotamus' ) ),
			'social_repurpose'  => self::row( __( 'Repurpose', 'autopotamus' ), 'social', 50, 8, __( 'Turn one of your articles into posts for each network.', 'autopotamus' ) ),
			'social_settings'   => self::row( __( 'Settings', 'autopotamus' ), 'social', 90, 8, __( 'Time zone, default hashtags, the approval switch and link tags.', 'autopotamus' ) ),
			// Revenue Manager.
			'rev_affigato'      => self::row( __( 'Affigato Offers', 'autopotamus' ), 'revenue', 30, 5, __( 'Offers read from Affigato. Links are never changed.', 'autopotamus' ) ),
			'rev_placement'     => self::row( __( 'Smart Placement', 'autopotamus' ), 'revenue', 60, 5, __( 'Tests of ad size and position with limits that protect the reader.', 'autopotamus' ) ),
			'rev_engine'        => self::row( __( 'Monetization Engine', 'autopotamus' ), 'revenue', 70, 5, __( 'Chooses which offer fills each slot by expected earnings per view.', 'autopotamus' ) ),
			// SEO Manager.
			'seo_competitor'    => self::row( __( 'Competitor Check', 'autopotamus' ), 'seo', 60, 6, __( 'Compare a keyword with the pages that already rank for it.', 'autopotamus' ) ),
			// Autopilot.
			'autopilot_ran'     => self::row( __( 'What ran', 'autopotamus' ), 'autopilot', 20, 9, __( 'Every Autopilot run with its result. The Activity Log lists all runs today.', 'autopotamus' ) ),
			'autopilot_settings' => self::row( __( 'Settings', 'autopotamus' ), 'autopilot', 90, 9, __( 'More Autopilot options. The switch, the weekly limit and the daily time are on Rules today.', 'autopotamus' ) ),
			// Leads.
			'leads_capture'     => self::row( __( 'Lead Capture', 'autopotamus' ), 'leads', 10, 7, __( 'Forms, consent wording and the popup that collects leads.', 'autopotamus' ) ),
			'leads_inbox'       => self::row( __( 'Lead Inbox', 'autopotamus' ), 'leads', 20, 7, __( 'Every lead with its source page, keyword and consent record.', 'autopotamus' ) ),
			'leads_contacts'    => self::row( __( 'Contacts', 'autopotamus' ), 'leads', 30, 7, __( 'Subscribers with status, search and filters.', 'autopotamus' ) ),
			'leads_lists'       => self::row( __( 'Lists', 'autopotamus' ), 'leads', 40, 7, __( 'Groups of contacts.', 'autopotamus' ) ),
			'leads_tags'        => self::row( __( 'Tags and Segments', 'autopotamus' ), 'leads', 50, 7, __( 'Tags and saved segments.', 'autopotamus' ) ),
			'leads_fields'      => self::row( __( 'Custom Fields', 'autopotamus' ), 'leads', 60, 7, __( 'Extra fields on every contact.', 'autopotamus' ) ),
			'leads_campaigns'   => self::row( __( 'Campaigns', 'autopotamus' ), 'leads', 70, 7, __( 'Email campaigns. Nothing sends without your click and a count of who receives it.', 'autopotamus' ) ),
			'leads_templates'   => self::row( __( 'Templates', 'autopotamus' ), 'leads', 80, 7, __( 'Ready email templates.', 'autopotamus' ) ),
			'leads_automations' => self::row( __( 'Automations', 'autopotamus' ), 'leads', 85, 7, __( 'A welcome email sequence.', 'autopotamus' ) ),
			'leads_ai'          => self::row( __( 'AI Tools', 'autopotamus' ), 'leads', 88, 7, __( 'Email writing help, subject lines and a spam check.', 'autopotamus' ) ),
			'leads_import'      => self::row( __( 'Import and Export', 'autopotamus' ), 'leads', 90, 7, __( 'Bring contacts in from CSV, WordPress users or WooCommerce, and take your data out as CSV.', 'autopotamus' ) ),
			'leads_sending'     => self::row( __( 'Sending (SMTP)', 'autopotamus' ), 'leads', 92, 7, __( 'How email is sent from this site, with a test and the latest errors.', 'autopotamus' ) ),
			'leads_settings'    => self::row( __( 'Settings', 'autopotamus' ), 'leads', 99, 7, __( 'From name and address, company details, unsubscribe text and consent options.', 'autopotamus' ) ),
			// AI Settings.
			// Settings.
			'set_performance'   => self::row( __( 'Performance', 'autopotamus' ), 'settings', 8, 9, __( 'Switch modules on or off and keep the plugin light: front-end scripts, database cleanup and scheduled jobs.', 'autopotamus' ) ),
			'set_images'        => self::row( __( 'Images and Stock Photos', 'autopotamus' ), 'settings', 10, 9, __( 'Stock photo keys and the default source.', 'autopotamus' ) ),
			'set_languages'     => self::row( __( 'Languages', 'autopotamus' ), 'settings', 12, 9, __( 'Languages for writing and for the admin.', 'autopotamus' ) ),
			'set_mcp'           => self::row( __( 'MCP and Abilities', 'autopotamus' ), 'settings', 14, 9, __( 'What other tools may ask this plugin to do.', 'autopotamus' ) ),
			'set_api'           => self::row( __( 'API and Webhooks', 'autopotamus' ), 'settings', 16, 9, __( 'An API key and webhooks for other tools.', 'autopotamus' ) ),
			'set_debug'         => self::row( __( 'Debug Log', 'autopotamus' ), 'settings', 22, 9, __( 'A log you can filter by level and module, shown only while WP_DEBUG is on.', 'autopotamus' ) ),
			'set_io'            => self::row( __( 'Import and Export', 'autopotamus' ), 'settings', 24, 9, __( 'Move settings between sites. Keys and passwords are never included.', 'autopotamus' ) ),
			'set_privacy'       => self::row( __( 'Data and Privacy', 'autopotamus' ), 'settings', 26, 9, __( 'How long data is kept, what happens on uninstall, and WordPress personal data export and erase.', 'autopotamus' ) ),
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
