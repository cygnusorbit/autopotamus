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
		Writer::init();
		Refresh::init();
		Drafts::init();
		Images::init();
		Autopilot::init();
		Bulk::init();
		Adverts::init();
		AdSense::init();
		SearchConsole::init();
		WeeklyEmail::init();
		Rest::init();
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
			Admin\AdSensePage::init();
			Admin\ContentCalendarPage::init();
			Admin\SearchConsolePage::init();
			Admin\BulkPage::init();
			Admin\AutopilotPage::init();
			Admin\WeeklyReviewPage::init();
			Admin\ContentHealthPage::init();
			Admin\AppearancePage::init();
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
