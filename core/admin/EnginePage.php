<?php
/**
 * Monetization Engine screen: your own value of one click per kind of advert, and how the engine would weigh each advert now. Switch is in Revenue Settings.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\AdvertStats;
use Autopotamus\Core\Adverts;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Engine;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class EnginePage {

	public const ACTION = 'autopotamus_engine';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save the values, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$in = isset( $_POST['val'] ) && is_array( $_POST['val'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['val'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is passed through sanitize_text_field and checked as a number in Engine::save_values.
		Engine::save_values( $in );
		Notices::flash( 'success', __( 'Values saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'rev_engine' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$on    = Engine::enabled();
		$set   = (bool) Settings::get( 'rev_engine_on' );
		$count = AdvertStats::enabled();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Monetization Engine', 'autopotamus' ), $on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $on ? 'ok' : 'warn', Menu::url( 'rev_settings' ) );
		if ( $on ) {
			echo '<p class="ap-muted">' . esc_html__( 'Inside each group, adverts that earn more per view are shown more often. Every advert keeps at least a quarter of its normal share, so nothing is hidden and every advert keeps collecting data. An advert with fewer than 50 views stays at its normal share while it learns.', 'autopotamus' ) . '</p>';
		} elseif ( $set && ! $count ) {
			echo '<p class="ap-muted">' . esc_html__( 'The engine is switched on but counting is off, so it has nothing to learn from. Switch on adverts and "Count views and clicks on adverts" in Revenue Settings.', 'autopotamus' ) . '</p>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'Off. Switch on "Let the engine favour adverts that earn more per view" in Revenue Settings. It needs the counts, so counting must be on too. While it is off, groups use the weights you set.', 'autopotamus' ) . '</p>';
		}
		echo '</div>';
		self::values_card();
		self::weights_card();
	}

	/**
	 * The value of one click per kind of advert.
	 */
	private static function values_card(): void {
		$values = Engine::values();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Value of one click', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'What a click on this kind of advert is worth to you, in your own currency. These are your own estimates: nothing is read from a network. Leave a field empty to count that kind as 1, which ranks by click rate alone.', 'autopotamus' ) . '</p>';
		foreach ( Engine::keys() as $key => $label ) {
			echo '<p><label for="ap-eng-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br /><input type="number" min="0" max="' . esc_attr( (string) Engine::MAX_VALUE ) . '" step="0.01" class="small-text" id="ap-eng-' . esc_attr( $key ) . '" name="val[' . esc_attr( $key ) . ']" value="' . esc_attr( isset( $values[ $key ] ) ? (string) $values[ $key ] : '' ) . '" /></p>';
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save values', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * How each advert in each group is weighed now (last 30 days, updated hourly).
	 */
	private static function weights_card(): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'How adverts are weighed', 'autopotamus' ), __( 'Last 30 days', 'autopotamus' ), 'info' );
		$groups = Adverts::groups();
		if ( ! $groups ) {
			echo '<p class="ap-muted">' . esc_html__( 'No groups yet. Make a group in Advert Manager.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th>' . esc_html__( 'Group', 'autopotamus' ) . '</th><th>' . esc_html__( 'Advert', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Views', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Clicks', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Click rate', 'autopotamus' ) . '</th><th class="ap-num">' . esc_html__( 'Share change', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $groups as $group ) {
			$offers = array();
			foreach ( array_keys( $group['items'] ) as $offer_id ) {
				$offer = Offers::get( (int) $offer_id );
				if ( $offer ) {
					$offers[ (int) $offer_id ] = $offer;
				}
			}
			foreach ( Engine::factors( $offers, true ) as $offer_id => $row ) {
				$rate  = $row['views'] > 0 ? number_format_i18n( 100 * $row['clicks'] / $row['views'], 1 ) . '%' : '-';
				$share = $row['learning'] ? __( 'Learning', 'autopotamus' ) : '×' . number_format_i18n( $row['factor'], 2 );
				echo '<tr><td>' . esc_html( (string) $group['name'] ) . '</td><td>' . esc_html( (string) $offers[ $offer_id ]['name'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['views'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['clicks'] ) ) . '</td><td class="ap-num">' . esc_html( $rate ) . '</td><td class="ap-num">' . esc_html( $share ) . '</td></tr>';
			}
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Share change is how much more or less often the advert shows than the weight you set (1.00 means no change). Each group compares only its own adverts. Your public pages use counts that are refreshed once an hour or when you open this screen.', 'autopotamus' ) . '</p></div>';
	}
}
