<?php
/**
 * Dashboard screen (5A): what needs you, setup and health, this month, AI cost per day, recent activity.
 * Reads existing data only. Every value is escaped where it is printed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Budget;
use Autopotamus\Core\Dashboard;
use Autopotamus\Core\Images;
use Autopotamus\Core\Providers\Registry;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\SeoAdapters;
use Autopotamus\Core\Settings;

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
		if ( ! WizardPage::is_done() ) {
			echo '<div class="ap-card ap-banner"><div class="ap-banner__text"><h2 class="ap-banner__title">' . esc_html__( 'Finish setup to start writing', 'autopotamus' ) . '</h2><p class="ap-muted">' . esc_html__( 'AI does not run until you choose a provider and set a monthly budget.', 'autopotamus' ) . '</p></div><a class="button button-primary" href="' . esc_url( Menu::url( 'wizard' ) ) . '">' . esc_html__( 'Open the Setup Wizard', 'autopotamus' ) . '</a></div>';
		}
		$data = Dashboard::snapshot();
		self::month( $data );
		echo '<div class="ap-split"><div class="ap-split__main">';
		self::chart( $data['days'] );
		echo '</div><div class="ap-split__side">';
		self::needs_you( $data, true );
		echo '</div></div>';
		self::health();
		self::recent( $data['recent'] );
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
		$bars   = Dashboard::bars( $values, self::PLOT_W, self::PLOT_H, 6, $axis );
		$last   = count( $days ) - 1;
		/* translators: 1: number of days, 2: total cost in USD. */
		$summary = sprintf( __( 'AI cost per day for the last %1$d days. Total: %2$s USD.', 'autopotamus' ), Dashboard::DAYS, Budget::format( $total ) );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'AI cost per day', 'autopotamus' ), __( 'Last 14 days', 'autopotamus' ) );
		if ( $total < 1 ) {
			echo '<p class="ap-muted">' . esc_html__( 'No AI cost recorded in the last 14 days.', 'autopotamus' ) . '</p></div>';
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
			if ( 0 === ( $last - $i ) % 2 ) {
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
	public static function health(): void {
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
		$health      = \Autopotamus\Core\ContentHealth::summary( \Autopotamus\Core\ContentHealth::rows() );
		$rows        = array(
			array( __( 'AI provider', 'autopotamus' ), $provider ? $provider->name() . ( $key_ok ? '' : ' (' . __( 'no key saved', 'autopotamus' ) . ')' ) : __( 'None chosen', 'autopotamus' ), (bool) ( $provider && $key_ok ), 'connections' ),
			array( __( 'Monthly budget (USD)', 'autopotamus' ), $cap > 0 ? Budget::format( $cap ) : __( 'Not set, so AI does not run', 'autopotamus' ), $cap > 0, 'connections' ),
			array( __( 'Pause all AI', 'autopotamus' ), Settings::get( 'pause_ai' ) ? __( 'On, AI is paused', 'autopotamus' ) : __( 'Off', 'autopotamus' ), ! Settings::get( 'pause_ai' ), 'settings' ),
			array( __( 'Image source', 'autopotamus' ), isset( $sources[ $source_id ] ) ? (string) ( $sources[ $source_id ]['name'] ?? $source_id ) . ( Images::ready() ? '' : ' (' . __( 'no key saved', 'autopotamus' ) . ')' ) : __( 'None', 'autopotamus' ), null, 'connections' ),
			array( __( 'SEO plugin fields', 'autopotamus' ), $seo ? implode( ', ', array_map( 'strval', $seo ) ) : __( 'No supported SEO plugin found', 'autopotamus' ), null, 'seo_adapters' ),
			/* translators: 1: flagged posts, 2: posts checked. */
			array( __( 'Content Health', 'autopotamus' ), sprintf( __( '%1$d of %2$d published posts flagged', 'autopotamus' ), $health['flagged'], $health['total'] ), 0 === $health['flagged'], 'content_health' ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Setup and health', 'autopotamus' ) );
		echo '<table class="ap-table"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( (string) $row[1] );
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
