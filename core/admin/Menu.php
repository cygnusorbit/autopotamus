<?php
/**
 * Admin menu registry. Pages register through the autopotamus_admin_pages filter:
 *   slug => array( title, cb (callable), group (dashboard|content|social|revenue|seo|autopilot|leads|ai|settings, or '' for standalone),
 *                  order (int, default 50), parent (optional page id: the page is a section of that page, shown as a pill, not as a tab),
 *                  module (optional module id: page shows only while that module is on) ).
 * Each group is a module: one row in the WordPress menu. Its pages are hidden rows reached from the module's left column (see modules()).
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
		add_action( 'admin_enqueue_scripts', array( self::class, 'menu_icon_style' ) );
		add_filter( 'submenu_file', array( self::class, 'submenu_file' ) );
	}

	/**
	 * Sidebar groups, in order (the approved nine modules; plan 4K and the structure proposal).
	 *
	 * @return array<string,string> Group id => title.
	 */
	public static function groups(): array {
		$groups = array(
			'dashboard' => __( 'Dashboard', 'autopotamus' ),
			'content'   => __( 'Content Generation', 'autopotamus' ),
			'social'    => __( 'Social Media', 'autopotamus' ),
			'revenue'   => __( 'Revenue Manager', 'autopotamus' ),
			'seo'       => __( 'SEO Manager', 'autopotamus' ),
			'autopilot' => __( 'Autopilot', 'autopotamus' ),
			'leads'     => __( 'Leads', 'autopotamus' ),
			'ai'        => __( 'AI Settings', 'autopotamus' ),
			'settings'  => __( 'Settings', 'autopotamus' ),
		);
		$custom = apply_filters( 'autopotamus_admin_groups', $groups );
		return is_array( $custom ) ? $custom : $groups;
	}

	/**
	 * Foundation pages, and the screens that are planned but not built yet (see PlaceholderPage).
	 *
	 * @param array $pages Registered pages.
	 */
	public static function core_pages( $pages ): array {
		$pages = is_array( $pages ) ? $pages : array();
		// Built screens: id => array( title, callback, module, order, parent screen ).
		$built = array(
			'dashboard'      => array( __( 'Dashboard', 'autopotamus' ), array( Shell::class, 'render_dashboard' ), 'dashboard', 1, '' ),
			'reports'        => array( __( 'Reports', 'autopotamus' ), array( ModulePage::class, 'reports' ), 'dashboard', 10, '' ),
			'weekly_review'  => array( __( 'Weekly Review', 'autopotamus' ), array( WeeklyReviewPage::class, 'render' ), 'dashboard', 20, 'reports' ),
			'activity'       => array( __( 'Activity Log', 'autopotamus' ), array( ActivityLogPage::class, 'render' ), 'dashboard', 25, 'reports' ),
			'article_perf'   => array( __( 'Article Performance', 'autopotamus' ), array( ArticlePerformancePage::class, 'render' ), 'dashboard', 30, 'reports' ),
			'revenue_report' => array( __( 'Revenue Report', 'autopotamus' ), array( RevenueReportPage::class, 'render' ), 'dashboard', 40, 'reports' ),
			'lead_report'    => array( __( 'Lead Report', 'autopotamus' ), array( LeadReportPage::class, 'render' ), 'dashboard', 50, 'reports' ),
			'report_export'  => array( __( 'Export', 'autopotamus' ), array( ReportExportPage::class, 'render' ), 'dashboard', 60, 'reports' ),
			'writer'         => array( __( 'AI Writer', 'autopotamus' ), array( WriterPage::class, 'render' ), 'content', 10, '' ),
			'approvals'      => array( __( 'Approval Queue', 'autopotamus' ), array( ApprovalsPage::class, 'render' ), 'content', 20, '' ),
			'content_bulk' => array( __( 'Bulk and Schedule', 'autopotamus' ), array( BulkPage::class, 'render' ), 'content', 30, '' ),
			'content_templates' => array( __( 'Templates', 'autopotamus' ), array( TemplatesPage::class, 'render' ), 'content', 40, '' ),
			'content_images' => array( __( 'Images', 'autopotamus' ), array( ImagesPage::class, 'render' ), 'content', 70, '' ),
			'content_history' => array( __( 'History', 'autopotamus' ), array( HistoryPage::class, 'render' ), 'content', 50, '' ),
			'keywords'       => array( __( 'Keyword Research', 'autopotamus' ), array( KeywordsPage::class, 'render' ), 'seo', 10, '' ),
			'seo_vault'      => array( __( 'Keyword Vault', 'autopotamus' ), array( KeywordVaultPage::class, 'render' ), 'seo', 15, '' ),
			'seo_audit'      => array( __( 'On-Page Audit', 'autopotamus' ), array( OnPageAuditPage::class, 'render' ), 'seo', 30, '' ),
			'content_health' => array( __( 'Content Health', 'autopotamus' ), array( ContentHealthPage::class, 'render' ), 'seo', 40, '' ),
			'seo_adapters'   => array( __( 'SEO Adapters', 'autopotamus' ), array( SeoAdaptersPage::class, 'render' ), 'seo', 88, '' ),
			'autopilot'      => array( __( 'Rules', 'autopotamus' ), array( AutopilotPage::class, 'render' ), 'autopilot', 10, '' ),
			'connections'    => array( __( 'Connections', 'autopotamus' ), array( ConnectionsPage::class, 'render' ), 'ai', 10, '' ),
			'ai_modules'     => array( __( 'Provider for each Module', 'autopotamus' ), array( AiSettingsPage::class, 'modules' ), 'ai', 20, '' ),
			'ai_usage'       => array( __( 'Usage and Cost', 'autopotamus' ), array( AiSettingsPage::class, 'usage' ), 'ai', 30, '' ),
			'ai_budget'      => array( __( 'Budget and Limits', 'autopotamus' ), array( AiSettingsPage::class, 'budget' ), 'ai', 40, '' ),
			'ai_settings'    => array( __( 'Settings', 'autopotamus' ), array( AiSettingsPage::class, 'settings' ), 'ai', 90, '' ),
			'wizard'         => array( __( 'Setup Wizard', 'autopotamus' ), array( WizardPage::class, 'render' ), 'settings', 5, '' ),
			'appearance'     => array( __( 'Appearance', 'autopotamus' ), array( AppearancePage::class, 'render' ), 'settings', 18, '' ),
			'status'         => array( __( 'Status', 'autopotamus' ), array( StatusPage::class, 'render' ), 'settings', 20, '' ),
			'set_mcp'        => array( __( 'MCP and Abilities', 'autopotamus' ), array( McpPage::class, 'render' ), 'settings', 14, '' ),
			'set_api'        => array( __( 'API and Webhooks', 'autopotamus' ), array( ApiPage::class, 'render' ), 'settings', 16, '' ),
			'set_modules'    => array( __( 'Modules', 'autopotamus' ), array( ModulesPage::class, 'render' ), 'settings', 6, '' ),
			'set_performance' => array( __( 'Performance', 'autopotamus' ), array( PerformancePage::class, 'render' ), 'settings', 8, '' ),
			'set_languages'  => array( __( 'Languages', 'autopotamus' ), array( LanguagesPage::class, 'render' ), 'settings', 12, '' ),
			'set_io'         => array( __( 'Import and Export', 'autopotamus' ), array( SettingsIoPage::class, 'render' ), 'settings', 24, '' ),
			'set_privacy'    => array( __( 'Data and Privacy', 'autopotamus' ), array( DataPrivacyPage::class, 'render' ), 'settings', 26, '' ),
			'settings'       => array( __( 'Settings', 'autopotamus' ), array( SettingsPage::class, 'render' ), 'settings', 90, '' ),
			'seo_topic_map'  => array( __( 'Topic Map', 'autopotamus' ), array( TopicMapPage::class, 'render' ), 'seo', 20, '' ),
			'seo_ranking'    => array( __( 'Ranking Health', 'autopotamus' ), array( RankHealthPage::class, 'render' ), 'seo', 50, '' ),
			'seo_rank_tracker' => array( __( 'Rank Tracker', 'autopotamus' ), array( RankTrackerPage::class, 'render' ), 'seo', 85, '' ),
			'seo_calendar'   => array( __( 'Content Calendar', 'autopotamus' ), array( ContentCalendarPage::class, 'render' ), 'seo', 70, '' ),
			'seo_competitor' => array( __( 'Competitor Check', 'autopotamus' ), array( CompetitorPage::class, 'render' ), 'seo', 60, '' ),
			'seo_redirects'  => array( __( 'Redirects', 'autopotamus' ), array( RedirectsPage::class, 'render' ), 'seo', 75, '' ),
			'seo_links'      => array( __( 'Link Building', 'autopotamus' ), array( LinkBuildingPage::class, 'render' ), 'seo', 80, '' ),
			'seo_settings'   => array( __( 'Settings', 'autopotamus' ), array( SeoSettingsPage::class, 'render' ), 'seo', 90, '' ),
			'brand_voice'    => array( __( 'Brand Voice', 'autopotamus' ), array( BrandVoicePage::class, 'render' ), 'content', 60, '' ),
			'content_settings' => array( __( 'Settings', 'autopotamus' ), array( ContentSettingsPage::class, 'render' ), 'content', 90, '' ),
			'leads_contacts' => array( __( 'Contacts', 'autopotamus' ), array( ContactsPage::class, 'render' ), 'leads', 30, '' ),
			'leads_lists'    => array( __( 'Lists', 'autopotamus' ), array( TermsPage::class, 'lists' ), 'leads', 40, '' ),
			'leads_tags'     => array( __( 'Tags and Segments', 'autopotamus' ), array( TermsPage::class, 'tags' ), 'leads', 50, '' ),
			'leads_fields'   => array( __( 'Custom Fields', 'autopotamus' ), array( FieldsPage::class, 'render' ), 'leads', 60, '' ),
			'leads_import'   => array( __( 'Import and Export', 'autopotamus' ), array( ImportPage::class, 'render' ), 'leads', 90, '' ),
			'leads_campaigns' => array( __( 'Campaigns', 'autopotamus' ), array( CampaignsPage::class, 'render' ), 'leads', 70, '' ),
			'leads_templates' => array( __( 'Templates', 'autopotamus' ), array( MailTemplatesPage::class, 'render' ), 'leads', 80, '' ),
			'leads_automations' => array( __( 'Automations', 'autopotamus' ), array( AutomationsPage::class, 'render' ), 'leads', 85, '' ),
			'leads_ai'       => array( __( 'AI Tools', 'autopotamus' ), array( AiToolsPage::class, 'render' ), 'leads', 88, '' ),
			'social_accounts' => array( __( 'Accounts', 'autopotamus' ), array( SocialAccountsPage::class, 'render' ), 'social', 10, '' ),
			'social_posts'   => array( __( 'Posts', 'autopotamus' ), array( SocialPostsPage::class, 'render_list' ), 'social', 20, '' ),
			'social_new'     => array( __( 'New Post', 'autopotamus' ), array( SocialPostsPage::class, 'render_edit' ), 'social', 30, '' ),
			'social_calendar' => array( __( 'Calendar', 'autopotamus' ), array( SocialCalendarPage::class, 'render' ), 'social', 40, '' ),
			'social_repurpose' => array( __( 'Repurpose', 'autopotamus' ), array( SocialRepurposePage::class, 'render' ), 'social', 50, '' ),
			'social_settings' => array( __( 'Settings', 'autopotamus' ), array( SocialSettingsPage::class, 'render' ), 'social', 90, '' ),
			'leads_sending'  => array( __( 'Sending (SMTP)', 'autopotamus' ), array( SendingPage::class, 'render' ), 'leads', 92, '' ),
			'leads_capture'  => array( __( 'Lead Capture', 'autopotamus' ), array( LeadCapturePage::class, 'render' ), 'leads', 10, '' ),
			'leads_inbox'    => array( __( 'Lead Inbox', 'autopotamus' ), array( LeadInboxPage::class, 'render' ), 'leads', 20, '' ),
			'leads_settings' => array( __( 'Settings', 'autopotamus' ), array( LeadSettingsPage::class, 'render' ), 'leads', 99, '' ),
			'rev_offers'     => array( __( 'Offers', 'autopotamus' ), array( OffersPage::class, 'render' ), 'revenue', 10, '' ),
			'rev_networks'   => array( __( 'Affiliate Networks', 'autopotamus' ), array( NetworksPage::class, 'render' ), 'revenue', 20, '' ),
			'rev_affigato'   => array( __( 'Affigato Offers', 'autopotamus' ), array( AffigatoPage::class, 'render' ), 'revenue', 30, '' ),
			'rev_adverts'    => array( __( 'Advert Manager', 'autopotamus' ), array( AdvertsPage::class, 'render' ), 'revenue', 40, '' ),
			'rev_adsense'    => array( __( 'AdSense', 'autopotamus' ), array( AdSensePage::class, 'render' ), 'revenue', 50, '' ),
			'rev_placement'  => array( __( 'Smart Placement', 'autopotamus' ), array( PlacementPage::class, 'render' ), 'revenue', 60, '' ),
			'rev_engine'     => array( __( 'Monetization Engine', 'autopotamus' ), array( EnginePage::class, 'render' ), 'revenue', 70, '' ),
			'rev_earnings'   => array( __( 'Earnings', 'autopotamus' ), array( EarningsPage::class, 'render' ), 'revenue', 80, '' ),
			'rev_settings'   => array( __( 'Settings', 'autopotamus' ), array( RevenueSettingsPage::class, 'render' ), 'revenue', 90, '' ),
		);
		if ( \Autopotamus\Core\Log::enabled() ) {
			$built['set_debug'] = array( __( 'Debug Log', 'autopotamus' ), array( DebugLogPage::class, 'render' ), 'settings', 22, '' );
		}
		foreach ( $built as $slug => $row ) {
			$pages[ $slug ] = array(
				'title'  => $row[0],
				'cb'     => $row[1],
				'group'  => $row[2],
				'order'  => $row[3],
				'parent' => $row[4],
			);
		}
		foreach ( PlaceholderPage::specs() as $slug => $spec ) {
			$pages[ $slug ] = array(
				'title'  => $spec['title'],
				'cb'     => static function () use ( $slug ): void {
					PlaceholderPage::render( $slug );
				},
				'group'  => $spec['group'],
				'order'  => $spec['order'],
				'parent' => $spec['parent'],
			);
		}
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
			if ( isset( $page['group'] ) && is_string( $page['group'] ) && ! \Autopotamus\Core\CoreModules::is_on( $page['group'] ) ) {
				continue;
			}
			$page['group'] = isset( $page['group'] ) && is_string( $page['group'] ) ? $page['group'] : '';
			$page['order'] = isset( $page['order'] ) ? (int) $page['order'] : 50;
			$page['parent'] = isset( $page['parent'] ) && is_string( $page['parent'] ) ? $page['parent'] : '';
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
	 * Modules: every group that has a visible page, in group order. One module is one row in the WordPress menu; on each of its screens the
	 * left column lists its pages with Analytics first (plan 4K groups).
	 *
	 * @return array<string,array{title:string,pages:array<string,array>}>
	 */
	public static function modules(): array {
		$titles = self::groups();
		$found  = array();
		foreach ( self::pages() as $slug => $page ) {
			if ( 'dashboard' === $slug || ! isset( $titles[ $page['group'] ] ) ) {
				continue;
			}
			$found[ $page['group'] ][ $slug ] = $page;
		}
		$out = array();
		foreach ( $titles as $group => $title ) {
			if ( isset( $found[ $group ] ) ) {
				$out[ $group ] = array(
					'title' => $title,
					'pages' => $found[ $group ],
				);
			}
		}
		return $out;
	}

	/**
	 * Module (group id) a page belongs to; empty for the Dashboard and for pages outside the known groups.
	 *
	 * @param string $slug Page id.
	 */
	public static function group_of( string $slug ): string {
		$pages = self::pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			return '';
		}
		$titles = self::groups();
		return isset( $titles[ $pages[ $slug ]['group'] ] ) ? $pages[ $slug ]['group'] : '';
	}

	/**
	 * WordPress page slug of a module's first tab (Analytics; for the Dashboard module, the Dashboard itself).
	 *
	 * @param string $group Group id.
	 */
	public static function module_slug( string $group ): string {
		return 'dashboard' === $group ? self::TOP_SLUG : self::TOP_SLUG . '-m-' . $group;
	}

	/**
	 * Admin URL of a module's Analytics tab.
	 *
	 * @param string $group Group id.
	 */
	public static function module_url( string $group ): string {
		return admin_url( 'admin.php?page=' . self::module_slug( $group ) );
	}

	/**
	 * The left column of a module: Analytics first (the Dashboard first for the Dashboard module), then its screens. Sections of a screen are pills, not tabs.
	 *
	 * @param string $group Group id.
	 * @return array<string,array{0:string,1:string}> Tab id => array( label, url ). The Analytics id is _home.
	 */
	public static function module_tabs( string $group ): array {
		$modules = self::modules();
		$home    = 'dashboard' === $group ? __( 'Dashboard', 'autopotamus' ) : __( 'Overview', 'autopotamus' );
		$tabs    = array( '_home' => array( $home, self::module_url( $group ) ) );
		if ( isset( $modules[ $group ] ) ) {
			foreach ( $modules[ $group ]['pages'] as $slug => $page ) {
				if ( '' === $page['parent'] ) {
					$tabs[ $slug ] = array( (string) $page['title'], self::url( $slug ) );
				}
			}
		}
		return $tabs;
	}

	/**
	 * Section labels of a module's left column: label => screen ids, in display order. The home tab stays above the first label; a screen that is
	 * not listed goes under More. A module with no entry has no labels. Filter autopotamus_menu_sections lets an add-on place its screens.
	 *
	 * @param string $group Group id.
	 * @return array<string,array<int,string>>
	 */
	public static function sections( string $group ): array {
		$all = array(
			'content'  => array(
				__( 'Create', 'autopotamus' ) => array( 'writer', 'content_bulk', 'content_templates', 'approvals', 'content_history' ),
				__( 'Setup', 'autopotamus' )  => array( 'brand_voice', 'content_images', 'content_settings' ),
			),
			'social'   => array(
				__( 'Publish', 'autopotamus' ) => array( 'social_posts', 'social_new', 'social_calendar', 'social_repurpose' ),
				__( 'Setup', 'autopotamus' )   => array( 'social_accounts', 'social_settings' ),
			),
			'revenue'  => array(
				__( 'Offers', 'autopotamus' )  => array( 'rev_offers', 'rev_networks', 'rev_affigato' ),
				__( 'Adverts', 'autopotamus' ) => array( 'rev_adverts', 'rev_adsense', 'rev_placement', 'rev_engine' ),
				__( 'Earnings', 'autopotamus' ) => array( 'rev_earnings' ),
				__( 'Setup', 'autopotamus' )   => array( 'rev_settings' ),
			),
			'seo'      => array(
				__( 'Research', 'autopotamus' ) => array( 'keywords', 'seo_vault', 'seo_topic_map', 'seo_competitor' ),
				__( 'Improve', 'autopotamus' )  => array( 'seo_audit', 'content_health', 'seo_links', 'seo_calendar', 'seo_redirects' ),
				__( 'Track', 'autopotamus' )    => array( 'seo_ranking', 'seo_rank_tracker' ),
				__( 'Setup', 'autopotamus' )    => array( 'seo_adapters', 'seo_settings' ),
			),
			'leads'    => array(
				__( 'Capture', 'autopotamus' ) => array( 'leads_capture', 'leads_inbox' ),
				__( 'People', 'autopotamus' )  => array( 'leads_contacts', 'leads_lists', 'leads_tags', 'leads_fields', 'leads_import' ),
				__( 'Email', 'autopotamus' )   => array( 'leads_campaigns', 'leads_templates', 'leads_automations', 'leads_ai', 'leads_sending' ),
				__( 'Setup', 'autopotamus' )   => array( 'leads_settings' ),
			),
			'ai'       => array(
				__( 'Connect', 'autopotamus' ) => array( 'connections', 'ai_modules' ),
				__( 'Spend', 'autopotamus' )   => array( 'ai_usage', 'ai_budget' ),
				__( 'Setup', 'autopotamus' )   => array( 'ai_settings' ),
			),
			'settings' => array(
				__( 'Site', 'autopotamus' )     => array( 'wizard', 'set_modules', 'set_performance', 'set_languages', 'appearance', 'set_pro' ),
				__( 'Connect', 'autopotamus' )  => array( 'set_mcp', 'set_api' ),
				__( 'Maintain', 'autopotamus' ) => array( 'status', 'set_debug', 'set_io', 'set_privacy', 'settings' ),
			),
		);
		$all = apply_filters( 'autopotamus_menu_sections', $all );
		return isset( $all[ $group ] ) && is_array( $all[ $group ] ) ? $all[ $group ] : array();
	}

	/**
	 * Views of one screen that show as sub-items in the left column (view key => label; the empty key is the screen's first view).
	 * Filter autopotamus_menu_views.
	 *
	 * @param string $slug Page id.
	 * @return array<string,string>
	 */
	public static function views( string $slug ): array {
		$all = array(
			'approvals' => array(
				''          => __( 'Requests', 'autopotamus' ),
				'drafts'    => __( 'Drafts', 'autopotamus' ),
				'refreshes' => __( 'Refresh proposals', 'autopotamus' ),
			),
		);
		$all = apply_filters( 'autopotamus_menu_views', $all );
		return isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? $all[ $slug ] : array();
	}

	/**
	 * Size the WordPress menu icon like the other icons (WordPress draws an image icon larger).
	 */
	public static function menu_icon_style(): void {
		wp_add_inline_style( 'admin-menu', '#adminmenu .toplevel_page_' . self::TOP_SLUG . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0;box-sizing:content-box;object-fit:contain;}' );
	}

	/**
	 * Icon of each screen in the left column: screen id => WordPress Dashicons name (without the dashicons- prefix). A screen not listed gets a marker.
	 * Filter autopotamus_menu_icons.
	 *
	 * @return array<string,string>
	 */
	public static function icons(): array {
		$icons = array(
			'reports' => 'media-document', 'writer' => 'edit', 'content_bulk' => 'schedule', 'content_templates' => 'layout', 'approvals' => 'yes-alt',
			'content_history' => 'backup', 'brand_voice' => 'megaphone', 'content_images' => 'format-image', 'content_settings' => 'admin-generic',
			'social_posts' => 'share', 'social_new' => 'plus-alt', 'social_calendar' => 'calendar-alt', 'social_repurpose' => 'controls-repeat',
			'social_accounts' => 'groups', 'social_settings' => 'admin-generic',
			'rev_offers' => 'tag', 'rev_networks' => 'networking', 'rev_affigato' => 'money-alt', 'rev_adverts' => 'megaphone', 'rev_adsense' => 'money-alt',
			'rev_placement' => 'location', 'rev_engine' => 'performance', 'rev_earnings' => 'chart-bar', 'rev_settings' => 'admin-generic',
			'keywords' => 'search', 'seo_vault' => 'archive', 'seo_topic_map' => 'category', 'seo_competitor' => 'visibility', 'seo_audit' => 'clipboard',
			'content_health' => 'heart', 'seo_links' => 'admin-links', 'seo_calendar' => 'calendar-alt', 'seo_redirects' => 'randomize', 'seo_ranking' => 'chart-line',
			'seo_rank_tracker' => 'chart-area', 'seo_adapters' => 'admin-plugins', 'seo_settings' => 'admin-generic',
			'autopilot' => 'update', 'autopilot_ran' => 'list-view', 'autopilot_settings' => 'admin-generic',
			'leads_capture' => 'forms', 'leads_inbox' => 'email', 'leads_contacts' => 'id', 'leads_lists' => 'list-view', 'leads_tags' => 'tag',
			'leads_fields' => 'editor-table', 'leads_import' => 'database-import', 'leads_campaigns' => 'email-alt', 'leads_templates' => 'layout',
			'leads_automations' => 'update', 'leads_ai' => 'lightbulb', 'leads_sending' => 'email-alt2', 'leads_settings' => 'admin-generic',
			'connections' => 'admin-network', 'ai_modules' => 'screenoptions', 'ai_usage' => 'chart-pie', 'ai_budget' => 'money-alt', 'ai_settings' => 'admin-generic',
			'wizard' => 'welcome-learn-more', 'set_modules' => 'screenoptions', 'set_performance' => 'performance', 'set_languages' => 'translation',
			'appearance' => 'admin-appearance', 'set_mcp' => 'rest-api', 'set_api' => 'rest-api', 'status' => 'heart', 'set_debug' => 'warning',
			'set_io' => 'database-export', 'set_privacy' => 'shield', 'set_pro' => 'awards', 'settings' => 'admin-generic',
		);
		$custom = apply_filters( 'autopotamus_menu_icons', $icons );
		return is_array( $custom ) ? $custom : $icons;
	}

	/**
	 * The left column with sections: section label => items. Each item is array( label, url, current (this tab is open), children ); a child is
	 * array( label, url, current ). Children are the screen's sections (pages that name it as parent) and its views. The home tab comes first with no label.
	 *
	 * @param string $group Group id.
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public static function column( string $group ): array {
		$tabs     = self::module_tabs( $group );
		$icons    = self::icons();
		$pages    = self::pages();
		$open     = self::current_screen_id();
		$tab_open = '' !== $open ? self::tab_of( $open ) : '_home';
		$view     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu highlight.
		$sections = self::sections( $group );
		$label_of = array();
		foreach ( $sections as $label => $ids ) {
			foreach ( $ids as $id ) {
				$label_of[ $id ] = (string) $label;
			}
		}
		$buckets = array( '' => array() );
		foreach ( array_keys( $sections ) as $label ) {
			$buckets[ (string) $label ] = array();
		}
		$more = array();
		foreach ( $tabs as $id => $tab ) {
			$id       = (string) $id;
			$is_open  = $id === $tab_open;
			$children = array();
			foreach ( $pages as $child_id => $child ) {
				if ( $id === $child['parent'] ) {
					$children[] = array( (string) $child['title'], self::url( (string) $child_id ), (string) $child_id === $open );
				}
			}
			$views = self::views( $id );
			if ( array() !== $views ) {
				$view_keys = array_map( 'strval', array_keys( $views ) );
				$view_now  = in_array( $view, $view_keys, true ) ? $view : '';
				foreach ( $views as $key => $view_label ) {
					$key        = (string) $key;
					$children[] = array( (string) $view_label, '' === $key ? $tab[1] : add_query_arg( 'view', $key, $tab[1] ), $is_open && $key === $view_now );
				}
			}
			$item = array(
				'id'       => $id,
				'icon'     => '_home' === $id ? ( 'dashboard' === $group ? 'dashboard' : 'chart-bar' ) : ( $icons[ $id ] ?? 'marker' ),
				'label'    => $tab[0],
				'url'      => $tab[1],
				'current'  => $is_open,
				'children' => $children,
			);
			if ( '_home' === $id || array() === $sections ) {
				$buckets[''][] = $item;
			} elseif ( isset( $label_of[ $id ] ) ) {
				$buckets[ $label_of[ $id ] ][] = $item;
			} else {
				$more[] = $item;
			}
		}
		if ( array() !== $more ) {
			$buckets[ __( 'More', 'autopotamus' ) ] = $more;
		}
		return array_filter( $buckets );
	}

	/**
	 * The left-column tab that is open on a screen: the Dashboard is the home tab, and a section of another screen opens that screen's tab.
	 *
	 * @param string $slug Page id.
	 */
	public static function tab_of( string $slug ): string {
		if ( 'dashboard' === $slug ) {
			return '_home';
		}
		$pages = self::pages();
		return isset( $pages[ $slug ] ) && '' !== $pages[ $slug ]['parent'] ? $pages[ $slug ]['parent'] : $slug;
	}

	/**
	 * Pills for a screen that has sections (or is one): the parent first, then its sections. Empty when the screen has none.
	 *
	 * @param string $slug Page id.
	 * @return array<string,array{0:string,1:string}> Page id => array( label, url ).
	 */
	public static function pills( string $slug ): array {
		$pages = self::pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			return array();
		}
		$parent = '' !== $pages[ $slug ]['parent'] ? $pages[ $slug ]['parent'] : $slug;
		if ( ! isset( $pages[ $parent ] ) ) {
			return array();
		}
		$pills = array( $parent => array( __( 'Summary', 'autopotamus' ), self::url( $parent ) ) );
		foreach ( $pages as $id => $page ) {
			if ( $parent === $page['parent'] ) {
				$pills[ $id ] = array( (string) $page['title'], self::url( (string) $id ) );
			}
		}
		return count( $pills ) > 1 ? $pills : array();
	}

	/**
	 * Page id of the open Autopotamus screen that belongs to a module, or an empty string.
	 */
	private static function current_screen_id(): string {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only menu highlight.
			return '';
		}
		$page   = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefix = self::TOP_SLUG . '-';
		if ( 0 !== strpos( $page, $prefix ) ) {
			return '';
		}
		$id = substr( $page, strlen( $prefix ) );
		return '' !== self::group_of( $id ) ? $id : '';
	}

	/**
	 * Highlight the module row while one of its hidden screens is showing.
	 *
	 * @param mixed $file Submenu file WordPress chose.
	 * @return mixed
	 */
	public static function submenu_file( $file ) {
		$id = self::current_screen_id();
		return '' !== $id ? self::module_slug( self::group_of( $id ) ) : $file;
	}

	/**
	 * Register the top-level entry, the Dashboard, one row per module and, every module screen as a row hidden by CSS (same addresses as before).
	 * A page outside the known groups stays a visible row.
	 */
	public static function register(): void {
		$cap   = Caps::required( 'admin' );
		$pages = self::pages();
		if ( ! isset( $pages['dashboard'] ) ) {
			return;
		}
		$render = static function ( string $slug ): callable {
			return static function () use ( $slug ): void {
				Shell::render( $slug );
			};
		};
		add_menu_page( 'Autopotamus', 'Autopotamus', $cap, self::TOP_SLUG, $render( 'dashboard' ), AUTOPOTAMUS_URL . 'assets/img/autopotamus-icon-white.svg', 58 );
		add_submenu_page( self::TOP_SLUG, $pages['dashboard']['title'], $pages['dashboard']['title'], $cap, self::TOP_SLUG, '' );
		$titles = self::groups();
		foreach ( $pages as $slug => $page ) {
			if ( 'dashboard' !== $slug && ! isset( $titles[ $page['group'] ] ) ) {
				add_submenu_page( self::TOP_SLUG, $page['title'], $page['title'], $cap, self::page_slug( $slug ), $render( $slug ) );
			}
		}
		$hidden = array();
		foreach ( self::modules() as $group => $module ) {
			if ( 'dashboard' !== $group ) { // The Dashboard row is registered above; its other screens stay hidden rows.
				add_submenu_page(
					self::TOP_SLUG,
					$module['title'],
					$module['title'],
					$cap,
					self::module_slug( $group ),
					static function () use ( $group ): void {
						Shell::render_module( $group );
					}
				);
			}
			foreach ( $module['pages'] as $slug => $page ) {
				add_submenu_page( self::TOP_SLUG, $page['title'], $page['title'], $cap, self::page_slug( $slug ), $render( $slug ) );
				$hidden[] = self::page_slug( $slug );
			}
		}
		self::hide_rows( $hidden );
	}

	/**
	 * Give the module screens' submenu rows a class that assets/css/admin-menu.css hides. The rows stay registered so WordPress keeps this menu open.
	 *
	 * @param string[] $slugs WordPress page slugs.
	 */
	private static function hide_rows( array $slugs ): void {
		global $submenu;
		if ( ! isset( $submenu[ self::TOP_SLUG ] ) || ! is_array( $submenu[ self::TOP_SLUG ] ) ) {
			return;
		}
		foreach ( $submenu[ self::TOP_SLUG ] as $i => $item ) {
			if ( in_array( $item[2], $slugs, true ) ) {
				$submenu[ self::TOP_SLUG ][ $i ][4] = 'ap-menu-hidden'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the documented way to give a submenu row a CSS class.
			}
		}
	}
}
