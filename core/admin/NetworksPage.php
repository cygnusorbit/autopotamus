<?php
/**
 * Affiliate Networks screen: which networks the owner uses, the disclosure each needs and the rules to check. Saves through the Settings API.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Networks;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class NetworksPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		settings_errors();
		$on     = Networks::enabled();
		$counts = Offers::count_by_network();
		echo '<form method="post" action="options.php">';
		settings_fields( Settings::GROUP );
		foreach ( Networks::catalog() as $id => $net ) {
			$is_on = in_array( (string) $id, $on, true );
			echo '<div class="ap-card">';
			Ui::card_head( $net['name'], $is_on ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $is_on ? 'ok' : 'info' );
			Ui::toggle( Settings::OPTION . '[rev_networks][' . $id . ']', $is_on, __( 'I use this network on this site', 'autopotamus' ), __( 'Switch it on when you have joined the program. It only marks the network as in use for now.', 'autopotamus' ) );
			echo '<table class="ap-table"><tbody>';
			echo '<tr><th scope="row">' . esc_html__( 'Disclosure shown with its links', 'autopotamus' ) . '</th><td>' . esc_html( Networks::disclosure( (string) $id ) ) . ( $net['fixed'] ? ' <span class="ap-muted">' . esc_html__( '(required wording, cannot be changed)', 'autopotamus' ) . '</span>' : ' <span class="ap-muted">' . esc_html__( '(change it in Settings)', 'autopotamus' ) . '</span>' ) . '</td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Active offers', 'autopotamus' ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( (int) ( $counts[ (string) $id ] ?? 0 ) ) ) . '</td></tr>';
			echo '</tbody></table>';
			echo '<p class="ap-muted">' . esc_html( $net['rules'] ) . '</p>';
			if ( '' !== $net['rules_url'] ) {
				echo '<p><a href="' . esc_url( $net['rules_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Read the program agreement', 'autopotamus' ) . '</a></p>';
			}
			echo '</div>';
		}
		echo '<p class="ap-muted">' . esc_html__( 'The disclosure is shown beside adverts and links from a network once Advert Manager is built. Nothing is shown on your public pages today.', 'autopotamus' ) . '</p>';
		submit_button();
		echo '</form>';
	}
}
