<?php
/**
 * Analytics: the first tab of each module, and the Reports tab of the Dashboard. Reads existing data only; nothing here writes or calls AI.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\AdSense;
use Autopotamus\Core\Adverts;
use Autopotamus\Core\Autopilot;
use Autopotamus\Core\Budget;
use Autopotamus\Core\ContentHealth;
use Autopotamus\Core\Dashboard;
use Autopotamus\Core\Drafts;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Networks;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Social;
use Autopotamus\Core\WeeklyReview;

defined( 'ABSPATH' ) || exit;

final class ModulePage {

	/**
	 * Render a module's Analytics tab.
	 *
	 * @param string $group Group id.
	 */
	public static function render( string $group ): void {
		if ( 'content' === $group ) {
			self::content();
		} elseif ( 'settings' === $group ) {
			DashboardPage::health();
		} elseif ( 'autopilot' === $group ) {
			self::autopilot();
		} elseif ( 'seo' === $group ) {
			self::seo();
		} elseif ( 'ai' === $group ) {
			self::ai();
		} elseif ( 'revenue' === $group ) {
			self::revenue();
		} elseif ( 'leads' === $group ) {
			self::leads();
		} elseif ( 'social' === $group ) {
			self::social();
		} else {
			self::links( $group );
		}
	}

	/**
	 * Reports (the Dashboard's second tab): the week in four numbers, Autopilot, recent activity and Needs you.
	 */
	public static function reports(): void {
		$now  = time();
		$week = WeeklyReview::week( $now );
		$data = Dashboard::snapshot();
		self::tiles(
			__( 'Weekly Review', 'autopotamus' ),
			array(
				array( __( 'AI cost, last 7 days (USD)', 'autopotamus' ), Budget::format( $week['cost_micro'] ) ),
				array( __( 'AI calls', 'autopotamus' ), number_format_i18n( $week['calls'] ) ),
				array( __( 'Changes made', 'autopotamus' ), number_format_i18n( $week['changes'] ) ),
				array( __( 'Drafts created', 'autopotamus' ), number_format_i18n( $week['drafts'] ) ),
			),
			Menu::url( 'weekly_review' )
		);
		echo '<div class="ap-split"><div class="ap-split__main">';
		self::autopilot_card( $now );
		DashboardPage::recent( $data['recent'] );
		echo '</div><div class="ap-split__side">';
		DashboardPage::needs_you( $data, true );
		echo '</div></div>';
	}

	/**
	 * Autopilot module Analytics: the Autopilot card, recent activity and Needs you.
	 */
	private static function autopilot(): void {
		$data = Dashboard::snapshot();
		echo '<div class="ap-split"><div class="ap-split__main">';
		self::autopilot_card( time() );
		DashboardPage::recent( $data['recent'] );
		echo '</div><div class="ap-split__side">';
		DashboardPage::needs_you( $data, true );
		echo '</div></div>';
	}

	/**
	 * The Autopilot status card (state and requests this week), shared by Reports and the Autopilot module.
	 *
	 * @param int $now Current time.
	 */
	private static function autopilot_card( int $now ): void {
		$on    = (bool) Settings::get( 'autopilot_on' );
		$limit = max( 1, (int) Settings::get( 'autopilot_weekly' ) );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Autopilot', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'info', Menu::url( 'autopilot' ) );
		echo '<table class="ap-table"><tbody><tr><th scope="row">' . esc_html__( 'Requests in the last 7 days', 'autopotamus' ) . '</th><td>';
		/* translators: 1: requests made, 2: weekly limit. */
		echo esc_html( sprintf( __( '%1$d of %2$d', 'autopotamus' ), Autopilot::used_this_week( $now ), $limit ) );
		echo '</td></tr></tbody></table></div>';
	}

	/**
	 * SEO Manager Analytics: keywords and flagged posts (the numbers that exist today).
	 */
	private static function seo(): void {
		$health = ContentHealth::summary( ContentHealth::rows() );
		self::tiles(
			'',
			array(
				array( __( 'Active keywords', 'autopotamus' ), number_format_i18n( Keywords::total( 'active' ) ) ),
				array( __( 'Archived keywords', 'autopotamus' ), number_format_i18n( Keywords::total( 'archived' ) ) ),
				array( __( 'Posts flagged', 'autopotamus' ), number_format_i18n( (int) $health['flagged'] ) ),
			)
		);
		echo '<div class="ap-split"><div class="ap-split__main"><div class="ap-card">';
		Ui::card_head( __( 'Newest keywords', 'autopotamus' ), '', 'info', Menu::url( 'seo_vault' ) );
		$recent = Keywords::query( 'active', '', '', 1, 5 );
		if ( $recent ) {
			$intents = Keywords::intents();
			echo '<table class="ap-table"><tbody>';
			foreach ( $recent as $row ) {
				echo '<tr><th scope="row">' . esc_html( $row['keyword'] ) . '</th><td>' . esc_html( $intents[ $row['intent'] ] ?? __( 'Not set', 'autopotamus' ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'No keywords yet.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Add keywords in Keyword Research', 'autopotamus' ) . '</a></p>';
		}
		echo '</div></div><div class="ap-split__side"><div class="ap-card">';
		Ui::card_head( __( 'Quick actions', 'autopotamus' ) );
		echo '<table class="ap-table"><tbody>';
		foreach ( array(
			'keywords'       => __( 'Research keywords', 'autopotamus' ),
			'seo_audit'      => __( 'Audit a post', 'autopotamus' ),
			'content_health' => __( 'Check content health', 'autopotamus' ),
		) as $slug => $label ) {
			echo '<tr><th scope="row"><a href="' . esc_url( Menu::url( $slug ) ) . '">' . esc_html( $label ) . '</a></th></tr>';
		}
		echo '</tbody></table></div></div></div>';
	}

	/**
	 * Revenue Manager Analytics: what the offer library holds today. Earnings need link tracking, which is not built yet, so none are shown.
	 */
	private static function revenue(): void {
		$sum = Offers::summary();
		self::tiles(
			'',
			array(
				array( __( 'Active offers', 'autopotamus' ), number_format_i18n( $sum['active'] ) ),
				array( __( 'Affiliate links', 'autopotamus' ), number_format_i18n( $sum['affiliate'] ) ),
				array( __( 'Own offers and lead magnets', 'autopotamus' ), number_format_i18n( $sum['own'] + $sum['lead_magnet'] ) ),
				array( __( 'Networks switched on', 'autopotamus' ), number_format_i18n( count( Networks::enabled() ) ) ),
				array( __( 'Slots switched on', 'autopotamus' ), number_format_i18n( count( array_filter( Adverts::slots(), static function ( array $slot ): bool { return ! empty( $slot['on'] ); } ) ) ) ),
				array( __( 'Adverts on your public pages', 'autopotamus' ), Settings::get( 'rev_adverts_on' ) ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ),
				array( __( 'AdSense on your public pages', 'autopotamus' ), Settings::get( 'rev_adsense_on' ) ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ) ),
				array( __( 'AdSense units switched on', 'autopotamus' ), number_format_i18n( count( array_filter( AdSense::units(), static function ( array $unit ): bool { return ! empty( $unit['on'] ); } ) ) ) ),
			)
		);
		echo '<div class="ap-split"><div class="ap-split__main"><div class="ap-card">';
		Ui::card_head( __( 'Earnings', 'autopotamus' ), __( 'Not enough data', 'autopotamus' ), 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'Earnings by source need link tracking and adverts on your pages. Those come with Advert Manager and the Monetization Engine, and nothing is guessed until then.', 'autopotamus' ) . '</p>';
		echo '</div></div><div class="ap-split__side"><div class="ap-card">';
		$adverts_url = add_query_arg( 'view', 'groups', Menu::url( 'rev_adverts' ) );
		$steps       = array(
			array( __( 'Add an offer', 'autopotamus' ), $sum['active'] > 0, Menu::url( 'rev_offers' ) ),
			array( __( 'Switch on a network', 'autopotamus' ), count( Networks::enabled() ) > 0, Menu::url( 'rev_networks' ) ),
			array( __( 'Make a group of offers', 'autopotamus' ), count( Adverts::groups() ) > 0, $adverts_url ),
			array( __( 'Make a slot and switch it on', 'autopotamus' ), count( array_filter( Adverts::slots(), static function ( array $slot ): bool { return ! empty( $slot['on'] ); } ) ) > 0, Menu::url( 'rev_adverts' ) ),
			array( __( 'Switch adverts on for your posts', 'autopotamus' ), (bool) Settings::get( 'rev_adverts_on' ), Menu::url( 'rev_settings' ) ),
			array( __( 'Add an AdSense unit (optional)', 'autopotamus' ), count( array_filter( AdSense::units(), static function ( array $unit ): bool { return ! empty( $unit['on'] ); } ) ) > 0, Menu::url( 'rev_adsense' ) ),
			array( __( 'Switch AdSense on for your posts (optional)', 'autopotamus' ), (bool) Settings::get( 'rev_adsense_on' ), Menu::url( 'rev_settings' ) ),
		);
		$done = count( array_filter( $steps, static function ( array $step ): bool { return $step[1]; } ) );
		/* translators: 1: steps done, 2: steps in all. */
		Ui::card_head( __( 'Setup progress', 'autopotamus' ), sprintf( __( '%1$d of %2$d done', 'autopotamus' ), $done, count( $steps ) ), $done === count( $steps ) ? 'ok' : 'info' );
		echo '<table class="ap-table"><tbody>';
		foreach ( $steps as $step ) {
			echo '<tr><th scope="row"><a href="' . esc_url( $step[2] ) . '">' . esc_html( $step[0] ) . '</a></th><td><span class="ap-badge ap-badge--' . ( $step[1] ? 'ok' : 'info' ) . '">' . esc_html( $step[1] ? __( 'Done', 'autopotamus' ) : __( 'To do', 'autopotamus' ) ) . '</span></td></tr>';
		}
		echo '</tbody></table></div></div></div>';
	}

	/**
	 * AI Settings Analytics: spend, budget, calls and the providers with their key state.
	 */
	private static function ai(): void {
		$week  = WeeklyReview::week( time() );
		$cap   = Budget::cap_micro();
		$spent = Budget::spent_micro();
		self::tiles(
			'',
			array(
				array( __( 'Spent this month (USD)', 'autopotamus' ), Budget::format( $spent ) ),
				array( __( 'Monthly budget (USD)', 'autopotamus' ), $cap > 0 ? Budget::format( $cap ) : __( 'Not set', 'autopotamus' ) ),
				array( __( 'AI calls, last 7 days', 'autopotamus' ), number_format_i18n( $week['calls'] ) ),
				array( __( 'AI cost, last 7 days (USD)', 'autopotamus' ), Budget::format( $week['cost_micro'] ) ),
			)
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Providers', 'autopotamus' ), '', 'info', Menu::url( 'connections' ) );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Provider', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Key', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Role', 'autopotamus' ) . '</th></tr></thead><tbody>';
		$default = (string) Settings::get( 'default_provider' );
		$states  = array(
			'ok'         => __( 'Saved', 'autopotamus' ),
			'missing'    => __( 'Not saved', 'autopotamus' ),
			'unreadable' => __( 'Needs attention', 'autopotamus' ),
		);
		foreach ( \Autopotamus\Core\Providers\Registry::all() as $id => $provider ) {
			$state = Secrets::status( ConnectionsPage::secret_id( (string) $id ) );
			echo '<tr><th scope="row">' . esc_html( $provider->name() ) . '</th><td>' . esc_html( $states[ $state ] ?? $state ) . '</td><td>' . ( (string) $id === $default ? esc_html__( 'Default', 'autopotamus' ) : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Content: keywords, drafts, the draft pipeline and Needs you.
	 */
	private static function content(): void {
		$data   = Dashboard::snapshot();
		$health = ContentHealth::summary( ContentHealth::rows() );
		$counts = Drafts::counts( Drafts::all() );
		self::tiles(
			'',
			array(
				array( __( 'Active keywords', 'autopotamus' ), number_format_i18n( Keywords::total( 'active' ) ) ),
				array( __( 'Drafts to review', 'autopotamus' ), number_format_i18n( (int) $data['review'] ) ),
				array( __( 'AI drafts', 'autopotamus' ), number_format_i18n( (int) $data['drafts'] ) ),
				array( __( 'Posts flagged', 'autopotamus' ), number_format_i18n( (int) $health['flagged'] ) ),
			)
		);
		echo '<div class="ap-split"><div class="ap-split__main"><div class="ap-card">';
		Ui::card_head( __( 'Approval Queue', 'autopotamus' ), '', 'info', Menu::url( 'approvals' ) );
		echo '<table class="ap-table"><tbody>';
		foreach ( Drafts::labels() as $state => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( (int) ( $counts[ $state ] ?? 0 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></div><div class="ap-split__side">';
		DashboardPage::needs_you( $data, true );
		echo '</div></div>';
	}

	/**
	 * Fallback for a module without its own Analytics (a group another add-on filled): a list of its screens.
	 *
	 * @param string $group Group id.
	 */
	private static function links( string $group ): void {
		$modules = Menu::modules();
		if ( ! isset( $modules[ $group ] ) ) {
			return;
		}
		echo '<div class="ap-card">';
		Ui::card_head( (string) $modules[ $group ]['title'] );
		echo '<table class="ap-table"><tbody>';
		foreach ( $modules[ $group ]['pages'] as $slug => $page ) {
			echo '<tr><th scope="row"><a href="' . esc_url( Menu::url( (string) $slug ) ) . '">' . esc_html( (string) $page['title'] ) . '</a></th></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * A card of number tiles (same markup as the Dashboard month card).
	 *
	 * @param string                         $title Card title; empty prints the tiles without a header.
	 * @param array<int,array{0:string,1:string}> $tiles Label and value pairs.
	 * @param string                         $url   Optional address for the title.
	 */
	private static function social(): void {
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of period.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$counts = Social::counts();
		if ( 0 === array_sum( $counts ) && ! Social::accounts() ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'No account yet', 'autopotamus' ), '', 'info' );
			echo '<p class="ap-muted">' . esc_html__( 'Connect a Facebook Page, an Instagram account or an X account first. Counts appear here once posts exist.', 'autopotamus' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Menu::url( 'social_accounts' ) ) . '">' . esc_html__( 'Connect an account', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		self::tiles(
			'',
			array(
				array( __( 'Waiting for approval', 'autopotamus' ), number_format_i18n( $counts['approval'] ) ),
				array( __( 'Scheduled', 'autopotamus' ), number_format_i18n( $counts['scheduled'] ) ),
				array( __( 'Drafts', 'autopotamus' ), number_format_i18n( $counts['draft'] ) ),
				array( __( 'Failed', 'autopotamus' ), number_format_i18n( $counts['failed'] ) ),
			)
		);
		$tabs = array();
		foreach ( array( 7, 30, 90 ) as $period ) {
			/* translators: %d: number of days. */
			$tabs[ (string) $period ] = array( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period ), add_query_arg( 'days', (string) $period, remove_query_arg( 'days' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			(string) $days,
			static function () use ( $days ): void {
				$stats = Social::stats( $days );
				echo '<div class="ap-card">';
				Ui::card_head( __( 'Posts by account', 'autopotamus' ), '', 'info' );
				if ( ! Social::accounts() ) {
					echo '<p class="ap-muted">' . esc_html__( 'No account is connected.', 'autopotamus' ) . '</p></div>';
				} else {
					echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Account', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Network', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Published', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Failed', 'autopotamus' ) . '</th></tr></thead><tbody>';
					foreach ( Social::accounts() as $acc ) {
						$row = $stats[ $acc['id'] ] ?? array( 'published' => 0, 'failed' => 0 );
						echo '<tr><td>' . esc_html( $acc['name'] ) . '</td><td>' . esc_html( Social::network_label( (string) $acc['network'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['published'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['failed'] ) ) . '</td></tr>';
					}
					echo '</tbody></table></div>';
				}
				$leads = Social::visitor_leads( $days );
				echo '<div class="ap-card">';
				Ui::card_head( __( 'Sign-ups from your social links', 'autopotamus' ), number_format_i18n( array_sum( $leads ) ), 'info' );
				if ( ! $leads ) {
					echo '<p class="ap-muted">' . esc_html__( 'No sign-up came through a tagged social link in this period. Link tags are added to posts that have a link while "Add link tags" is on in Settings.', 'autopotamus' ) . '</p></div>';
				} else {
					echo '<table class="ap-table"><tbody>';
					foreach ( $leads as $net => $count ) {
						echo '<tr><th scope="row">' . esc_html( Social::network_label( (string) $net ) ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
					}
					echo '</tbody></table></div>';
				}
				echo '<p class="ap-muted">' . esc_html__( 'Likes, reach and clicks on the networks are not read yet; Autopotamus counts only what it posted and the sign-ups it can see on your own site.', 'autopotamus' ) . '</p>';
			},
			__( 'Period', 'autopotamus' )
		);
	}

	/**
	 * Leads Analytics tab.
	 */
	private static function leads(): void {
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of period.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$counts = Leads::counts();
		$total  = array_sum( $counts );
		self::tiles(
			'',
			array(
				array( __( 'Leads in total', 'autopotamus' ), number_format_i18n( $total ) ),
				array( __( 'New, not yet contacted', 'autopotamus' ), number_format_i18n( (int) ( $counts['new'] ?? 0 ) ) ),
				array( __( 'Won', 'autopotamus' ), number_format_i18n( (int) ( $counts['won'] ?? 0 ) ) ),
				array( __( 'Lost', 'autopotamus' ), number_format_i18n( (int) ( $counts['lost'] ?? 0 ) ) ),
			)
		);
		if ( 0 === $total ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'No leads yet', 'autopotamus' ), '', 'info' );
			echo '<p class="ap-muted">' . esc_html__( 'Leads appear here once visitors use your sign-up form. Switch the form on in Lead Capture, or place it yourself with a shortcode.', 'autopotamus' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Menu::url( 'leads_capture' ) ) . '">' . esc_html__( 'Set up the form', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$tabs = array();
		foreach ( array( 7, 30, 90 ) as $period ) {
			/* translators: %d: number of days. */
			$tabs[ (string) $period ] = array( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period ), add_query_arg( 'days', (string) $period, remove_query_arg( 'days' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			(string) $days,
			static function () use ( $days ): void {
				self::lead_tables( $days );
			},
			__( 'Period', 'autopotamus' )
		);
	}

	/**
	 * The period tables of Leads Analytics: by day, top articles, top keywords.
	 *
	 * @param int $days 7, 30 or 90.
	 */
	public static function lead_tables( int $days ): void {
		$daily = Leads::daily( $days );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Leads by day', 'autopotamus' ), number_format_i18n( array_sum( $daily ) ), 'info' );
		if ( ! $daily ) {
			echo '<p class="ap-muted">' . esc_html__( 'No new leads in this period.', 'autopotamus' ) . '</p></div>';
		} else {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Day (UTC)', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Leads', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $daily as $day => $count ) {
				echo '<tr><td>' . esc_html( (string) $day ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '<div class="ap-split"><div class="ap-split__main"><div class="ap-card">';
		Ui::card_head( __( 'Top articles', 'autopotamus' ), '', 'info' );
		$posts = Leads::top_posts( $days, 5 );
		if ( ! $posts ) {
			echo '<p class="ap-muted">' . esc_html__( 'No lead came from an article in this period.', 'autopotamus' ) . '</p>';
		} else {
			echo '<table class="ap-table"><tbody>';
			foreach ( $posts as $row ) {
				$title = get_the_title( $row['post_id'] );
				$title = '' !== $title ? $title : __( '(deleted post)', 'autopotamus' );
				echo '<tr><td>' . esc_html( $title ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['count'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div><div class="ap-split__side"><div class="ap-card">';
		Ui::card_head( __( 'Top keywords', 'autopotamus' ), '', 'info' );
		$words = Leads::top_keywords( $days, 5 );
		if ( ! $words ) {
			echo '<p class="ap-muted">' . esc_html__( 'No lead carries a keyword in this period.', 'autopotamus' ) . '</p>';
		} else {
			echo '<table class="ap-table"><tbody>';
			foreach ( $words as $row ) {
				echo '<tr><td>' . esc_html( $row['keyword'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['count'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div></div></div>';
	}

	private static function tiles( string $title, array $tiles, string $url = '' ): void {
		echo '<div class="ap-card">';
		if ( '' !== $title ) {
			Ui::card_head( $title, '', 'info', $url );
		}
		echo '<div class="ap-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html( $tile[0] ) . '</span><span class="ap-stat__value">' . esc_html( (string) $tile[1] ) . '</span></div>';
		}
		echo '</div></div>';
	}
}
