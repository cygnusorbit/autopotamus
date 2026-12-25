<?php
/**
 * Plugin lifecycle. Each patch adds its own init line at the anchor below.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const VERSION_OPTION = 'autopotamus_version';

	/**
	 * Boot all parts. Order of the lines below is the order of patches.
	 */
	public static function boot(): void {
		Settings::init();
		Modules::init();
		Assets::init();
		Db::init();
		Runs::init();
		Versions::init();
		Approvals::init();
		Keywords::init();
		Earnings::init();
		Writer::init();
		AgentPublish::init();
		Refresh::init();
		Drafts::init();
		Images::init();
		if ( CoreModules::is_on( 'autopilot' ) ) {
			Autopilot::init();
		}
		Bulk::init();
		if ( CoreModules::is_on( 'revenue' ) ) {
			Adverts::init();
		}
		if ( CoreModules::is_on( 'revenue' ) ) {
			EarningsAdsense::init();
			AdSense::init();
		}
		if ( CoreModules::is_on( 'seo' ) ) {
			SearchConsole::init();
		}
		Privacy::init();
		Sender::init();
		if ( CoreModules::is_on( 'social' ) ) {
			Social::init();
		}
		if ( CoreModules::is_on( 'social' ) ) {
			SocialAi::init();
			SocialConnect::init();
		}
		EmailAi::init();
		if ( CoreModules::is_on( 'leads' ) ) {
			Leads::init();
		}
		if ( CoreModules::is_on( 'seo' ) ) {
			Redirects::init();
		}
		if ( CoreModules::is_on( 'leads' ) ) {
			LeadForm::init();
			ZapPopPop::init();
		}
		FormMatch::init();
		WeeklyEmail::init();
		Rest::init();
		Mcp::init();
		if ( is_admin() ) {
			Admin\Menu::init();
			Admin\ConnectionsPage::init();
			Admin\ActivityLogPage::init();
			Admin\ApprovalsPage::init();
			Admin\WizardPage::init();
			Admin\KeywordsPage::init();
			Admin\WriterPage::init();
			Admin\TemplatesPage::init();
			Admin\OffersPage::init();
			Admin\AdvertsPage::init();
			Admin\PlacementPage::init();
			Admin\EnginePage::init();
			Admin\AdSensePage::init();
			Admin\ContentCalendarPage::init();
			Admin\SearchConsolePage::init();
			Admin\LeadsView::init();
			Admin\TermsPage::init();
			Admin\FieldsPage::init();
			Admin\FormMatchPage::init();
			Admin\ImportPage::init();
			Admin\MailTemplatesPage::init();
			Admin\SendingPage::init();
			Admin\SocialAccountsPage::init();
			Admin\SocialPostsPage::init();
			Admin\SocialRepurposePage::init();
			Admin\ReportExportPage::init();
			Admin\SettingsIoPage::init();
			Admin\DebugLogPage::init();
			Admin\BrandVoicePage::init();
			Admin\RedirectsPage::init();
			Admin\ModulesPage::init();
			Admin\McpPage::init();
			Admin\ApiPage::init();
			Admin\EarningsPage::init();
			Admin\EarningsImportPage::init();
			Admin\EarningsAffigatoPage::init();
			Admin\EarningsAdsensePage::init();
			Admin\CompetitorPage::init();
			Admin\AffigatoPage::init();
			Admin\SocialSettingsPage::init();
			Admin\AutomationsPage::init();
			Admin\AiToolsPage::init();
			Admin\CampaignsPage::init();
			Admin\BulkPage::init();
			Admin\AutopilotPage::init();
			Admin\WeeklyReviewPage::init();
			Admin\ContentHealthPage::init();
			Admin\AppearancePage::init();
			Admin\SkinEditor::init();
		}
		// @ap-anchor:boot
		add_action( 'init', array( self::class, 'maybe_upgrade' ), 1 );
		do_action( 'autopotamus_loaded' );
	}

	/**
	 * Activation: remember the installed version.
	 */
	public static function activate(): void {
		update_option( self::VERSION_OPTION, AUTOPOTAMUS_VERSION, false );
	}

	/**
	 * Run once when the code version differs from the stored version. Versioned migrations hook in here.
	 */
	public static function maybe_upgrade(): void {
		$stored = get_option( self::VERSION_OPTION, '' );
		if ( AUTOPOTAMUS_VERSION === $stored ) {
			return;
		}
		update_option( self::VERSION_OPTION, AUTOPOTAMUS_VERSION, false );
		do_action( 'autopotamus_upgraded', is_string( $stored ) ? $stored : '', AUTOPOTAMUS_VERSION );
	}
}
