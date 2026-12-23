<?php
/**
 * Card on Revenue Manager > Earnings: add the earnings of the Affigato program on this site.
 * One button posts to admin-post.php with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Earnings;
use Autopotamus\Core\EarningsAffigato;

defined( 'ABSPATH' ) || exit;

final class EarningsAffigatoPage {

	public const ACTION = 'autopotamus_earning_affigato';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add the waiting referrals.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		if ( ! EarningsAffigato::available() ) {
			Notices::flash( 'error', __( 'Affigato is not active on this site, so there is nothing to add.', 'autopotamus' ) );
		} else {
			$r       = EarningsAffigato::sync();
			/* translators: %d: referrals added to the earnings. */
			$message = sprintf( _n( 'Added %d Affigato referral to your earnings.', 'Added %d Affigato referrals to your earnings.', $r['added'], 'autopotamus' ), $r['added'] );
			if ( $r['no_currency'] > 0 ) {
				/* translators: %d: referrals skipped. */
				$message .= ' ' . sprintf( _n( '%d referral has no currency in Affigato and was skipped.', '%d referrals have no currency in Affigato and were skipped.', $r['no_currency'], 'autopotamus' ), $r['no_currency'] );
			}
			if ( $r['failed'] > 0 ) {
				/* translators: %d: referrals that could not be added. */
				$message .= ' ' . sprintf( _n( '%d referral could not be added.', '%d referrals could not be added.', $r['failed'], 'autopotamus' ), $r['failed'] );
			}
			Notices::flash( $r['failed'] > 0 ? 'error' : 'success', $message );
		}
		wp_safe_redirect( Menu::url( 'rev_earnings' ) );
		exit;
	}

	/**
	 * Render the card.
	 */
	public static function render(): void {
		echo '<div class="ap-card">';
		if ( ! EarningsAffigato::available() ) {
			Ui::card_head( __( 'Earnings from Affigato', 'autopotamus' ), __( 'Not active', 'autopotamus' ), 'warn' );
			echo '<p class="ap-muted">' . esc_html__( 'The Affigato plugin is not active on this site. When it is, the sales it tracked for your own products can be added here with one button.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$p = EarningsAffigato::preview();
		Ui::card_head( __( 'Earnings from Affigato', 'autopotamus' ), $p['count'] > 0 ? number_format_i18n( $p['count'] ) : __( 'Up to date', 'autopotamus' ), $p['count'] > 0 ? 'info' : 'ok' );
		echo '<p class="ap-muted">' . esc_html__( 'Adds each approved or paid referral of your Affigato program as one earning: the sale amount minus the commission you owe the affiliate. Waiting, rejected and refunded referrals are skipped. A referral is added once; if it changes later, change its row here by hand. Nothing is sent outside this site.', 'autopotamus' ) . '</p>';
		if ( $p['count'] > 0 ) {
			echo '<ul class="ap-list">';
			foreach ( $p['totals'] as $currency => $minor ) {
				echo '<li><strong>' . esc_html( Earnings::format( (int) $minor, (string) $currency ) ) . '</strong></li>';
			}
			echo '</ul>';
			if ( $p['more'] ) {
				echo '<p class="ap-muted">' . esc_html__( 'There are more than this. Press the button again afterwards to add the next ones.', 'autopotamus' ) . '</p>';
			}
		}
		if ( $p['no_currency'] > 0 ) {
			/* translators: %d: referrals without a currency. */
			echo '<p class="ap-muted">' . esc_html( sprintf( _n( '%d referral has no currency in Affigato and cannot be added.', '%d referrals have no currency in Affigato and cannot be added.', $p['no_currency'], 'autopotamus' ), $p['no_currency'] ) ) . '</p>';
		}
		if ( $p['count'] > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add them to my earnings', 'autopotamus' ) . '</button></p></form>';
		}
		echo '</div>';
	}
}
