<?php
/**
 * Dashboard screen (5A): what needs you, setup and health, this month, AI cost per day, recent activity.
 * Reads existing data only. Every value is escaped where it is printed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Autopilot;
use Autopotamus\Core\Budget;
use Autopotamus\Core\ContentHealth;
use Autopotamus\Core\Dashboard;
use Autopotamus\Core\Images;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\Layout\Screens;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Mailer;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Providers\Registry;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Runs;
use Autopotamus\Core\SearchConsole;
use Autopotamus\Core\SeoAdapters;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class DashboardPage {

	private const CHART_W  = 520;
	private const CHART_H  = 212;
	private const PLOT_L   = 60;
	private const PLOT_T   = 12;
	private const PLOT_W   = 448;
	private const PLOT_H   = 170;

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Screens::render(
			'dashboard',
			array(
				'banner'  => array( self::class, 'block_banner' ),
				'modules' => array( self::class, 'block_modules' ),
				'head'    => array( self::class, 'block_head' ),
				'kpis'    => array( self::class, 'block_kpis' ),
				'split'   => array( self::class, 'block_split' ),
				'chart'   => array( self::class, 'block_chart' ),
				'needs'   => array( self::class, 'block_needs' ),
				'month'   => array( self::class, 'block_month' ),
			),
			array(),
			array( 'banner', 'modules', 'head', 'kpis', 'split', 'month' )
		);
	}

	/**
	 * The numbers every block of this screen reads, taken once per request.
	 */
	private static function state(): array {
		static $state = null;
		if ( null === $state ) {
			$days  = Dashboard::range();
			$state = array(
				'days'   => $days,
				'data'   => Dashboard::snapshot( $days ),
				'health' => ContentHealth::summary( ContentHealth::rows() ),
			);
		}
		return $state;
	}

	/**
	 * Block: the setup banner.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_banner( array $props = array(), array $ctx = array() ): void {
		if ( ! WizardPage::is_done() ) {
			echo '<div class="ap-card ap-banner"><div class="ap-banner__text"><h2 class="ap-banner__title">' . esc_html__( 'Finish setup to start writing', 'autopotamus' ) . '</h2><p class="ap-muted">' . esc_html__( 'AI does not run until you choose a provider and set a monthly budget.', 'autopotamus' ) . '</p></div><a class="button button-primary" href="' . esc_url( Menu::url( 'wizard' ) ) . '">' . esc_html__( 'Open the Setup Wizard', 'autopotamus' ) . '</a></div>';
		}
	}

	/**
	 * Block: one card for each module.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_modules( array $props = array(), array $ctx = array() ): void {
		$s = self::state();
		self::modules( $s['days'], $s['data'], $s['health'] );
	}

	/**
	 * Block: period switch and status chips.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_head( array $props = array(), array $ctx = array() ): void {
		self::head( self::state()['days'] );
	}

	/**
	 * Block: the number tiles.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_kpis( array $props = array(), array $ctx = array() ): void {
		$s = self::state();
		self::kpis( $s['days'], $s['data'], $s['health'] );
	}

	/**
	 * Block: the AI cost chart and Needs you side by side (the classic pair).
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_split( array $props = array(), array $ctx = array() ): void {
		echo '<div class="ap-split"><div class="ap-split__main">';
		self::block_chart();
		echo '</div><div class="ap-split__side">';
		self::block_needs();
		echo '</div></div>';
	}

	/**
	 * Block: the AI cost chart alone.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_chart( array $props = array(), array $ctx = array() ): void {
		self::chart( self::state()['data']['days'] );
	}

	/**
	 * Block: Needs you alone.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_needs( array $props = array(), array $ctx = array() ): void {
		self::needs_you( self::state()['data'], true );
	}

	/**
	 * Block: this month.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_month( array $props = array(), array $ctx = array() ): void {
		self::month( self::state()['data'] );
	}

	/**
	 * The row above the cards: the 7, 30 or 90 day switch and three status chips.
	 *
	 * @param int $days Period.
	 */
	private static function head( int $days ): void {
		$ready = 0;
		foreach ( Registry::all() as $id => $provider ) {
			$ready += 'ok' === Secrets::status( ConnectionsPage::secret_id( (string) $id ) ) ? 1 : 0;
		}
		$mail_ok = ! Mailer::missing();
		$gsc_on  = (bool) SearchConsole::state()['on'];
		$chips   = array(
			/* translators: %d: number of AI providers with a saved key. */
			array( sprintf( __( 'AI providers: %d', 'autopotamus' ), $ready ), $ready > 0, 'connections' ),
			array( $mail_ok ? __( 'Email sending: ready', 'autopotamus' ) : __( 'Email sending: needs setup', 'autopotamus' ), $mail_ok, 'leads_sending' ),
			array( $gsc_on ? __( 'Search Console: connected', 'autopotamus' ) : __( 'Search Console: off', 'autopotamus' ), $gsc_on, 'seo_settings' ),
		);
		echo '<div class="ap-dash-bar"><p class="ap-filters">';
		foreach ( Dashboard::RANGES as $period ) {
			/* translators: %d: number of days. */
			$label = sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period );
			echo '<a href="' . esc_url( add_query_arg( 'range', (string) $period, remove_query_arg( 'range' ) ) ) . '"' . ( $period === $days ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</p><p class="ap-dash-chips">';
		foreach ( $chips as $chip ) {
			echo '<a class="ap-badge ' . ( $chip[1] ? 'ap-badge--ok' : 'ap-badge--warn' ) . '" href="' . esc_url( Menu::url( $chip[2] ) ) . '">' . esc_html( $chip[0] ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Six number tiles for the chosen period. Each one opens its module.
	 *
	 * @param int   $days   Period.
	 * @param array $data   Snapshot.
	 * @param array $health Content Health summary.
	 */
	private static function kpis( int $days, array $data, array $health ): void {
		$since   = Leads::since( $days );
		$social  = 0;
		foreach ( Social::stats( $days ) as $row ) {
			$social += (int) $row['published'];
		}
		$tiles = array(
			array( __( 'Posts published', 'autopotamus' ), number_format_i18n( Dashboard::published_posts( $days ) ), admin_url( 'edit.php' ) ),
			array( __( 'Keywords tracked', 'autopotamus' ), number_format_i18n( Keywords::total( 'active' ) ), Menu::url( 'seo_vault' ) ),
			/* translators: 1: flagged posts, 2: posts checked. */
			array( __( 'Posts flagged', 'autopotamus' ), sprintf( __( '%1$d of %2$d', 'autopotamus' ), (int) $health['flagged'], (int) $health['total'] ), Menu::url( 'content_health' ) ),
			array( __( 'New leads', 'autopotamus' ), number_format_i18n( array_sum( Leads::daily( $days ) ) ), Menu::url( 'leads_inbox' ) ),
			array( __( 'Social posts published', 'autopotamus' ), number_format_i18n( $social ), add_query_arg( 'status', 'published', Menu::url( 'social_posts' ) ) ),
			array( __( 'AI cost (USD)', 'autopotamus' ), Budget::format( Runs::cost_since( $since ) ), Menu::url( 'ai_usage' ) ),
		);
		echo '<div class="ap-card">';
		/* translators: %d: number of days. */
		Ui::card_head( sprintf( _n( 'Last %d day', 'Last %d days', $days, 'autopotamus' ), $days ) );
		echo '<div class="ap-stats">';
		foreach ( $tiles as $tile ) {
			echo '<a class="ap-stat ap-stat--link" href="' . esc_url( (string) $tile[2] ) . '"><span class="ap-stat__label">' . esc_html( $tile[0] ) . '</span><span class="ap-stat__value">' . esc_html( (string) $tile[1] ) . '</span></a>';
		}
		echo '</div></div>';
	}

	/**
	 * One card for each module in the menu: a line of real numbers and a link.
	 *
	 * @param int   $days   Period.
	 * @param array $data   Snapshot.
	 * @param array $health Content Health summary.
	 */
	private static function modules( int $days, array $data, array $health ): void {
		echo '<div class="ap-modules">';
		foreach ( Menu::modules() as $group => $module ) {
			if ( 'dashboard' === $group ) {
				continue;
			}
			echo '<div class="ap-card" data-module="' . esc_attr( (string) $group ) . '">';
			Ui::card_head( (string) $module['title'], '', 'info', Menu::module_url( (string) $group ) );
			echo '<p class="ap-muted">' . esc_html( self::module_line( (string) $group, $days, $data, $health ) ) . '</p>';
			echo '<p><a href="' . esc_url( Menu::module_url( (string) $group ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a></p></div>';
		}
		echo '</div>';
	}

	/**
	 * The line on a module card. Numbers only, read from what exists; an unbuilt or empty module says so.
	 *
	 * @param string $group  Module id.
	 * @param int    $days   Period.
	 * @param array  $data   Snapshot.
	 * @param array  $health Content Health summary.
	 */
	public static function module_line( string $group, int $days, array $data, array $health ): string {
		switch ( $group ) {
			case 'content':
				/* translators: 1: AI drafts, 2: drafts to review. */
				return (int) $data['drafts'] > 0 ? sprintf( __( 'AI drafts: %1$d. To review: %2$d.', 'autopotamus' ), (int) $data['drafts'], (int) $data['review'] ) : __( 'No AI drafts yet.', 'autopotamus' );
			case 'social':
				if ( ! Social::accounts() ) {
					return __( 'No account connected.', 'autopotamus' );
				}
				$counts = Social::counts();
				/* translators: 1: accounts, 2: posts waiting for approval, 3: failed posts. */
				return sprintf( __( 'Accounts: %1$d. Waiting for approval: %2$d. Failed: %3$d.', 'autopotamus' ), count( Social::accounts() ), (int) $counts['approval'], (int) $counts['failed'] );
			case 'revenue':
				$sum   = Offers::summary();
				$slots = count( array_filter( \Autopotamus\Core\Adverts::slots(), static function ( array $slot ): bool { return ! empty( $slot['on'] ); } ) );
				/* translators: 1: active offers, 2: advert slots switched on. */
				$text   = sprintf( __( 'Active offers: %1$d. Advert slots on: %2$d.', 'autopotamus' ), (int) $sum['active'], $slots );
				$earned = \Autopotamus\Core\Earnings::totals( 30 );
				if ( $earned ) {
					$parts = array();
					foreach ( array_slice( $earned, 0, 2, true ) as $currency => $total ) {
						$parts[] = \Autopotamus\Core\Earnings::format( $total['amount'], $currency );
					}
					/* translators: %s: amounts earned in the last 30 days. */
					$text .= ' ' . sprintf( __( 'Earned in 30 days: %s.', 'autopotamus' ), implode( ', ', $parts ) );
				}
				return $text;
			case 'seo':
				/* translators: 1: keywords tracked, 2: posts flagged, 3: posts checked. */
				return sprintf( __( 'Keywords: %1$d. Posts flagged: %2$d of %3$d.', 'autopotamus' ), Keywords::total( 'active' ), (int) $health['flagged'], (int) $health['total'] );
			case 'autopilot':
				/* translators: %d: requests made in the last 7 days. */
				return Settings::get( 'autopilot_on' ) ? sprintf( __( 'On. Requests in the last 7 days: %d.', 'autopotamus' ), Autopilot::used_this_week( time() ) ) : __( 'Off.', 'autopotamus' );
			case 'leads':
				/* translators: 1: new leads, 2: number of days. */
				return sprintf( __( 'New leads: %1$d in the last %2$d days.', 'autopotamus' ), array_sum( Leads::daily( $days ) ), $days );
			case 'ai':
				$cap = Budget::cap_micro();
				/* translators: 1: spent this month in USD, 2: monthly budget in USD. */
				return $cap > 0 ? sprintf( __( 'This month: %1$s of %2$s USD.', 'autopotamus' ), Budget::format( (int) $data['spent'] ), Budget::format( $cap ) ) : __( 'No monthly budget set, so AI does not run.', 'autopotamus' );
			case 'settings':
				return WizardPage::is_done() ? __( 'Setup finished.', 'autopotamus' ) : __( 'Setup not finished.', 'autopotamus' );
		}
		return '';
	}

	/**
	 * Needs you panel.
	 *
	 * @param array $data      Snapshot.
	 * @param bool  $card_head True to use the card header (Dashboard); false keeps the plain heading above the card.
	 */
	public static function needs_you( array $data, bool $card_head = false ): void {
		self::print_needs( self::needs_items( $data ), $card_head );
	}

	/**
	 * The Needs you rows: label, count and link. Shared by the screens and the Weekly email.
	 *
	 * @param array $data Snapshot.
	 * @return array<int,array{0:string,1:int,2:string}>
	 */
	public static function needs_items( array $data ): array {
		$drafts = Menu::url( 'approvals' );
		$items  = array(
			array( __( 'Requests waiting for a decision', 'autopotamus' ), (int) $data['requests'], $drafts ),
			array( __( 'Drafts to review', 'autopotamus' ), (int) $data['review'], add_query_arg( array( 'view' => 'drafts', 'status' => 'review' ), $drafts ) ),
			array( __( 'Drafts edited since approval', 'autopotamus' ), (int) $data['edited'], add_query_arg( array( 'view' => 'drafts', 'status' => 'edited' ), $drafts ) ),
			array( __( 'Refresh proposals waiting for review', 'autopotamus' ), (int) ( $data['refreshes'] ?? 0 ), add_query_arg( 'view', 'refreshes', $drafts ) ),
			array( __( 'Social posts that failed', 'autopotamus' ), (int) ( $data['social_failed'] ?? 0 ), add_query_arg( 'status', 'failed', Menu::url( 'social_posts' ) ) ),
			array( __( 'Email problems in the last 7 days', 'autopotamus' ), (int) ( $data['mail_errors'] ?? 0 ), Menu::url( 'leads_sending' ) ),
		);
		return $items;
	}

	/**
	 * Print the Needs you card.
	 *
	 * @param array<int,array{0:string,1:int,2:string}> $items     Rows from needs_items().
	 * @param bool                                      $card_head True to use the card header.
	 */
	private static function print_needs( array $items, bool $card_head = false ): void {
		$any = false;
		foreach ( $items as $item ) {
			$any = $any || $item[1] > 0;
		}
		if ( $card_head ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Needs you', 'autopotamus' ), $any ? '' : __( 'Clear', 'autopotamus' ), 'ok' );
		} else {
			echo '<h2 class="ap-subtitle">' . esc_html__( 'Needs you', 'autopotamus' ) . '</h2><div class="ap-card">';
		}
		$any = false;
		echo '<table class="ap-table"><tbody>';
		foreach ( $items as $item ) {
			if ( $item[1] < 1 ) {
				continue;
			}
			$any = true;
			echo '<tr><th scope="row">' . esc_html( $item[0] ) . '</th><td><a href="' . esc_url( $item[2] ) . '">' . esc_html( number_format_i18n( $item[1] ) ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		if ( ! $any ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing needs you right now.', 'autopotamus' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * This month tiles.
	 *
	 * @param array $data Snapshot.
	 */
	private static function month( array $data ): void {
		$percent = $data['percent'];
		$tiles   = array(
			array( __( 'AI cost this month (USD)', 'autopotamus' ), Budget::format( (int) $data['spent'] ) ),
			array( __( 'Budget used', 'autopotamus' ), null === $percent ? __( 'No budget set', 'autopotamus' ) : number_format_i18n( $percent ) . '%' ),
			array( __( 'AI calls this month', 'autopotamus' ), number_format_i18n( (int) $data['ai_calls'] ) ),
			array( __( 'AI drafts', 'autopotamus' ), number_format_i18n( (int) $data['drafts'] ) ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'This month', 'autopotamus' ) );
		echo '<div class="ap-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="ap-stat"><span class="ap-stat__label">' . esc_html( $tile[0] ) . '</span><span class="ap-stat__value">' . esc_html( (string) $tile[1] ) . '</span></div>';
		}
		echo '</div><p class="ap-muted">' . esc_html__( 'Costs are estimates from the prices you entered on Connections. Drafts counts AI drafts that were not rejected.', 'autopotamus' ) . '</p></div>';
	}

	/**
	 * AI cost per day, as SVG bars with a text summary.
	 *
	 * @param array $days Rows from Dashboard::fill_days().
	 */
	private static function chart( array $days ): void {
		$values = wp_list_pluck( $days, 'cost_micro' );
		$total  = (int) array_sum( $values );
		$ticks  = Dashboard::ticks( (int) max( $values ) );
		$axis   = (int) end( $ticks );
		$count  = count( $days );
		$bars   = Dashboard::bars( $values, self::PLOT_W, self::PLOT_H, Dashboard::chart_gap( $count ), $axis );
		$last   = $count - 1;
		/* translators: 1: number of days, 2: total cost in USD. */
		$summary = sprintf( __( 'AI cost per day for the last %1$d days. Total: %2$s USD.', 'autopotamus' ), $count, Budget::format( $total ) );
		echo '<div class="ap-card">';
		/* translators: %d: number of days. */
		$badge = sprintf( _n( 'Last %d day', 'Last %d days', $count, 'autopotamus' ), $count );
		Ui::card_head( __( 'AI cost per day', 'autopotamus' ), $badge );
		if ( $total < 1 ) {
			/* translators: %d: number of days. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'No AI cost recorded in the last %d days.', 'autopotamus' ), $count ) ) . '</p></div>';
			return;
		}
		echo '<svg class="ap-chart" viewBox="0 0 ' . esc_attr( (string) self::CHART_W ) . ' ' . esc_attr( (string) self::CHART_H ) . '" role="img" aria-label="' . esc_attr( $summary ) . '"><g aria-hidden="true">';
		foreach ( $ticks as $tick ) {
			$y = self::PLOT_T + self::PLOT_H - (int) round( $tick / $axis * self::PLOT_H );
			echo '<line class="ap-chart__grid" x1="' . esc_attr( (string) self::PLOT_L ) . '" x2="' . esc_attr( (string) ( self::PLOT_L + self::PLOT_W ) ) . '" y1="' . esc_attr( (string) $y ) . '" y2="' . esc_attr( (string) $y ) . '" />';
			echo '<text class="ap-chart__label" x="' . esc_attr( (string) ( self::PLOT_L - 8 ) ) . '" y="' . esc_attr( (string) ( $y + 4 ) ) . '" text-anchor="end">' . esc_html( Budget::format( $tick ) ) . '</text>';
		}
		echo '</g><g transform="translate(' . esc_attr( (string) self::PLOT_L ) . ' ' . esc_attr( (string) self::PLOT_T ) . ')">';
		foreach ( $bars as $i => $bar ) {
			/* translators: 1: date, 2: cost in USD. */
			$label = sprintf( __( '%1$s: %2$s USD', 'autopotamus' ), $days[ $i ]['date'], Budget::format( (int) $days[ $i ]['cost_micro'] ) );
			echo '<rect class="ap-chart__bar" rx="3" x="' . esc_attr( (string) $bar['x'] ) . '" y="' . esc_attr( (string) $bar['y'] ) . '" width="' . esc_attr( (string) $bar['w'] ) . '" height="' . esc_attr( (string) $bar['h'] ) . '"><title>' . esc_html( $label ) . '</title></rect>';
			if ( 0 === ( $last - $i ) % Dashboard::label_step( $count ) ) {
				echo '<text class="ap-chart__label" aria-hidden="true" x="' . esc_attr( (string) ( $bar['x'] + (int) floor( $bar['w'] / 2 ) ) ) . '" y="' . esc_attr( (string) ( self::PLOT_H + 20 ) ) . '" text-anchor="middle">' . esc_html( substr( (string) $days[ $i ]['date'], 5 ) ) . '</text>';
			}
		}
		echo '</g></svg>';
		echo '<p class="ap-chart__legend"><span class="ap-chart__swatch" aria-hidden="true"></span>' . esc_html__( 'AI cost per day (USD)', 'autopotamus' ) . '</p>';
		echo '<p class="ap-muted">' . esc_html( $summary ) . '</p></div>';
	}

	/**
	 * Setup and health rows.
	 */
	public static function health( ?array $health = null ): void {
		$provider_id = (string) Settings::get( 'default_provider' );
		$providers   = Registry::all();
		$provider    = isset( $providers[ $provider_id ] ) ? $providers[ $provider_id ] : null;
		$key_ok      = $provider && 'ok' === Secrets::status( ConnectionsPage::secret_id( $provider_id ) );
		$cap         = Budget::cap_micro();
		$sources     = \Autopotamus\Core\ImageSources::all();
		$source_id   = (string) Settings::get( 'image_source' );
		$seo         = array();
		foreach ( SeoAdapters::active() as $adapter_id => $adapter ) {
			$seo[] = (string) ( $adapter['name'] ?? $adapter_id );
		}
		$health      = $health ?? ContentHealth::summary( ContentHealth::rows() );
		$rows        = array(
			array( __( 'AI provider', 'autopotamus' ), $provider ? $provider->name() . ( $key_ok ? '' : ' (' . __( 'no key saved', 'autopotamus' ) . ')' ) : __( 'None chosen', 'autopotamus' ), (bool) ( $provider && $key_ok ), 'connections', __( 'The AI service that writes for you. It needs a saved key.', 'autopotamus' ) ),
			array( __( 'Monthly budget (USD)', 'autopotamus' ), $cap > 0 ? Budget::format( $cap ) : __( 'Not set, so AI does not run', 'autopotamus' ), $cap > 0, 'connections', __( 'The most AI may cost each month. Until you set it, no AI request runs.', 'autopotamus' ) ),
			array( __( 'Pause all AI', 'autopotamus' ), Settings::get( 'pause_ai' ) ? __( 'On, AI is paused', 'autopotamus' ) : __( 'Off', 'autopotamus' ), ! Settings::get( 'pause_ai' ), 'settings', __( 'A master switch. While it is on, nothing uses AI.', 'autopotamus' ) ),
			array( __( 'Image source', 'autopotamus' ), isset( $sources[ $source_id ] ) ? (string) ( $sources[ $source_id ]['name'] ?? $source_id ) . ( Images::ready() ? '' : ' (' . __( 'no key saved', 'autopotamus' ) . ')' ) : __( 'None', 'autopotamus' ), null, 'connections', __( 'Where article pictures come from.', 'autopotamus' ) ),
			array( __( 'SEO plugin fields', 'autopotamus' ), $seo ? implode( ', ', array_map( 'strval', $seo ) ) : __( 'No supported SEO plugin found', 'autopotamus' ), null, 'seo_adapters', __( 'The SEO plugin that Autopotamus writes titles and descriptions into.', 'autopotamus' ) ),
			/* translators: 1: flagged posts, 2: posts checked. */
			array( __( 'Content Health', 'autopotamus' ), sprintf( __( '%1$d of %2$d published posts flagged', 'autopotamus' ), $health['flagged'], $health['total'] ), 0 === $health['flagged'], 'content_health', __( 'Published posts that may need a refresh.', 'autopotamus' ) ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Setup and health', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'A quick check that Autopotamus is ready to work. Each row says what it checks. Open takes you to the screen where you change it.', 'autopotamus' ) . '</p>';
		echo '<table class="ap-table"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . ( ! empty( $row[4] ) ? '<span class="ap-rowhelp">' . esc_html( (string) $row[4] ) . '</span>' : '' ) . '</th><td>' . esc_html( (string) $row[1] );
			if ( null !== $row[2] ) {
				echo ' <span class="ap-badge ' . ( $row[2] ? 'ap-badge--ok' : 'ap-badge--bad' ) . '">' . ( $row[2] ? esc_html__( 'OK', 'autopotamus' ) : esc_html__( 'Needs attention', 'autopotamus' ) ) . '</span>';
			}
			echo ' <a href="' . esc_url( Menu::url( $row[3] ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Last runs.
	 *
	 * @param array $rows Rows from Runs::page().
	 */
	public static function recent( array $rows ): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Recent activity', 'autopotamus' ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No activity yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Time', 'autopotamus' ), __( 'Action', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Summary', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( get_date_from_gmt( (string) $row['created_at'], 'Y-m-d H:i' ) ) . '</td><td>' . esc_html( (string) $row['ability'] ) . '</td><td>' . esc_html( (string) $row['status'] ) . '</td><td>' . esc_html( (string) $row['summary'] ) . '</td></tr>';
		}
		echo '</tbody></table><p><a href="' . esc_url( Menu::url( 'activity' ) ) . '">' . esc_html__( 'Open the Activity Log', 'autopotamus' ) . '</a></p></div>';
	}
}
