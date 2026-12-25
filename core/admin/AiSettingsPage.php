<?php
/**
 * AI Settings screens: Agent Module, Usage and Cost, Budget and Limits, and Settings. Providers and the overall monthly budget are on Agents.
 * Forms save through the Settings API (options.php). Usage and Cost only reads the Activity Log table.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Budget;
use Autopotamus\Core\Generator;
use Autopotamus\Core\ImageSources;
use Autopotamus\Core\Providers\Registry;
use Autopotamus\Core\Runs;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class AiSettingsPage {

	/**
	 * Agent Module.
	 */
	public static function modules(): void {
		settings_errors();
		$map = Settings::get( 'module_provider' );
		$map = is_array( $map ) ? $map : array();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Agent Module', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p class="ap-muted">' . esc_html__( 'Choose which provider a module uses. If that provider has no readable key, or its model and prices are not filled in, the default provider is used instead.', 'autopotamus' ) . '</p>';
		foreach ( Generator::modules() as $id => $module ) {
			$field = 'ap-modprov-' . $id;
			echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( (string) $module['title'] ) . '</label><br />';
			echo '<select id="' . esc_attr( $field ) . '" name="' . esc_attr( Settings::OPTION . '[module_provider][' . $id . ']' ) . '"><option value="">' . esc_html__( 'Use the default provider', 'autopotamus' ) . '</option>';
			foreach ( Registry::all() as $pid => $provider ) {
				echo '<option value="' . esc_attr( (string) $pid ) . '"' . selected( (string) ( $map[ $id ] ?? '' ), (string) $pid, false ) . '>' . esc_html( $provider->name() ) . '</option>';
			}
			echo '</select>';
			$using = Generator::provider_for( (string) $id );
			$name  = '' !== $using && Registry::get( $using ) ? Registry::get( $using )->name() : __( 'none yet', 'autopotamus' );
			/* translators: %s: provider name. */
			echo ' <span class="ap-muted">' . esc_html( sprintf( __( 'Uses now: %s', 'autopotamus' ), $name ) ) . '</span></p>';
		}
		echo '<p><label for="ap-image-source">' . esc_html__( 'Images', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-image-source" aria-describedby="ap-image-source-help" name="' . esc_attr( Settings::OPTION ) . '[image_source]"><option value="">' . esc_html__( 'None', 'autopotamus' ) . '</option>';
		foreach ( ImageSources::all() as $source_id => $source ) {
			echo '<option value="' . esc_attr( (string) $source_id ) . '"' . selected( Settings::get( 'image_source' ), $source_id, false ) . '>' . esc_html( (string) ( $source['name'] ?? $source_id ) ) . '</option>';
		}
		echo '</select> <span class="ap-muted" id="ap-image-source-help">' . esc_html__( 'Fetched only when you press Add image, or when automatic images are on.', 'autopotamus' ) . '</span></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Social Media and Leads will appear here when they are built. API keys are added on Agents.', 'autopotamus' ) . '</p>';
		echo '<div class="ap-formgrid ap-formgrid--switches">';
		Ui::toggle( Settings::OPTION . '[image_webp]', (bool) Settings::get( 'image_webp' ), __( 'Convert images to WebP', 'autopotamus' ), __( 'Smaller files. If this server cannot make WebP, the original file is kept.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[image_auto]', (bool) Settings::get( 'image_auto' ), __( 'Add an image when a draft is created', 'autopotamus' ), __( 'Each AI Writer run can override this. Needs an image source and its key.', 'autopotamus' ) );
		submit_button( '', 'primary', 'submit', false );
		echo '</div>';
		echo '</form>';
	}

	/**
	 * Usage and Cost.
	 */
	public static function usage(): void {
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only range choice.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$base = Menu::url( 'ai_usage' );
		echo '<p class="ap-filters">';
		foreach ( array( 7, 30, 90 ) as $range ) {
			/* translators: %d: number of days. */
			echo '<a href="' . esc_url( add_query_arg( 'days', $range, $base ) ) . '"' . ( $range === $days ? ' aria-current="true"' : '' ) . '>' . esc_html( sprintf( __( 'Last %d days', 'autopotamus' ), $range ) ) . '</a> ';
		}
		echo '</p>';
		$since = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		self::usage_table( __( 'By provider', 'autopotamus' ), __( 'Provider', 'autopotamus' ), Runs::usage_by_provider( $since ), 'provider' );
		self::usage_table( __( 'By action', 'autopotamus' ), __( 'Action', 'autopotamus' ), Runs::usage_by_ability( $since ), 'ability' );

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Latest AI calls', 'autopotamus' ), '', 'info', Menu::url( 'activity' ) );
		$recent = Runs::ai_recent( 20 );
		if ( ! $recent ) {
			echo '<p class="ap-muted">' . esc_html__( 'No AI calls yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Time (UTC)', 'autopotamus' ), __( 'Action', 'autopotamus' ), __( 'Provider', 'autopotamus' ), __( 'Tokens in', 'autopotamus' ), __( 'Tokens out', 'autopotamus' ), __( 'Cost (USD)', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $recent as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['created_at'] ) . '</td><td>' . esc_html( self::label( (string) $row['ability'] ) ) . '</td><td>' . esc_html( self::provider_name( (string) $row['provider'] ) ) . '</td>';
			echo '<td class="ap-num">' . esc_html( number_format_i18n( (int) $row['tokens_in'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['tokens_out'] ) ) . '</td><td class="ap-num">' . esc_html( Budget::format( (int) $row['cost_micro'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * One usage table.
	 *
	 * @param string                          $title Card title.
	 * @param string                          $first First column heading.
	 * @param array<int,array<string,string>> $rows  Rows from Runs.
	 * @param string                          $key   provider or ability.
	 */
	private static function usage_table( string $title, string $first, array $rows, string $key ): void {
		echo '<div class="ap-card">';
		Ui::card_head( $title );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No AI calls in this period.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( $first, __( 'Calls', 'autopotamus' ), __( 'Tokens in', 'autopotamus' ), __( 'Tokens out', 'autopotamus' ), __( 'Cost (USD)', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$name = 'provider' === $key ? self::provider_name( (string) $row['provider'] ) : self::label( (string) $row['ability'] );
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['calls'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['tokens_in'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) $row['tokens_out'] ) ) . '</td><td class="ap-num">' . esc_html( Budget::format( (int) $row['cost'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Budget and Limits.
	 */
	public static function budget(): void {
		settings_errors();
		$cap   = Budget::cap_micro();
		$spent = Budget::spent_micro();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Monthly budget', 'autopotamus' ), $cap > 0 ? ( $spent >= $cap ? __( 'Used up', 'autopotamus' ) : __( 'Active', 'autopotamus' ) ) : __( 'Not set', 'autopotamus' ), $cap > 0 ? ( $spent >= $cap ? 'bad' : 'ok' ) : 'warn', Menu::url( 'connections' ) );
		echo '<table class="ap-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Spent this month (USD)', 'autopotamus' ) . '</th><td class="ap-num">' . esc_html( Budget::format( $spent ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Monthly budget (USD)', 'autopotamus' ) . '</th><td class="ap-num">' . ( $cap > 0 ? esc_html( Budget::format( $cap ) ) : esc_html__( 'Not set, so AI does not run', 'autopotamus' ) ) . '</td></tr>';
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'The overall budget is set on Agents. Costs are estimates from the model prices set there.', 'autopotamus' ) . '</p></div>';

		$caps = Settings::get( 'module_budget' );
		$caps = is_array( $caps ) ? $caps : array();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Cap for each module', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p class="ap-muted">' . esc_html__( 'A module stops when its cost this month reaches its cap, even if the overall budget has room. Leave a field empty for no module cap.', 'autopotamus' ) . '</p>';
		foreach ( Generator::modules() as $id => $module ) {
			$field = 'ap-modcap-' . $id;
			echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( (string) $module['title'] ) . ' (USD)</label><br /><input type="number" min="0" step="any" class="small-text" id="' . esc_attr( $field ) . '" name="' . esc_attr( Settings::OPTION . '[module_budget][' . $id . ']' ) . '" value="' . esc_attr( (string) ( $caps[ $id ] ?? '' ) ) . '" />';
			/* translators: %s: dollars spent this month. */
			echo ' <span class="ap-muted">' . esc_html( sprintf( __( 'Spent this month: %s', 'autopotamus' ), Budget::format( Budget::module_spent_micro( (string) $id ) ) ) ) . '</span></p>';
		}
		submit_button();
		echo '</form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Limits for each user role and for visitors', 'autopotamus' ), __( 'Not built yet', 'autopotamus' ), 'info' );
		echo '<p>' . esc_html__( 'These apply to AI features that visitors or other users can start. Autopotamus has no such feature yet: every AI call today is started by an administrator.', 'autopotamus' ) . '</p></div>';
	}

	/**
	 * Settings.
	 */
	public static function settings(): void {
		settings_errors();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'AI settings', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-ai-timeout">' . esc_html__( 'Wait for a provider (seconds)', 'autopotamus' ) . '</label><br /><input type="number" min="10" max="180" step="1" class="small-text" id="ap-ai-timeout" name="' . esc_attr( Settings::OPTION . '[ai_timeout]' ) . '" value="' . esc_attr( (string) Settings::get( 'ai_timeout' ) ) . '" />';
		echo '<br /><span class="ap-muted">' . esc_html__( 'How long a writing request waits for the provider before it stops. Between 10 and 180. A long article may need more.', 'autopotamus' ) . '</span></p>';
		Ui::toggle( Settings::OPTION . '[provider_fallback]', (bool) Settings::get( 'provider_fallback' ), __( 'Try another provider if one fails', 'autopotamus' ), __( 'Off by default. When on and a request to the chosen provider fails, the same request is sent to your default provider, then to any other provider you saved a key for. Each one you connected may then receive your prompt, so switch it on only if you accept that. Nothing is sent to a provider without a saved key.', 'autopotamus' ) );
		submit_button();
		echo '</form>';

		echo '<div class="ap-card">';
		Ui::card_head( __( 'What each action sends to your provider', 'autopotamus' ) );
		echo '<table class="ap-table"><tbody>';
		foreach ( array(
			__( 'Suggest keywords', 'autopotamus' )  => __( 'Your niche, audience, main outcome, target country, language and the seed word.', 'autopotamus' ),
			__( 'AI Writer', 'autopotamus' )         => __( 'The keyword and its intent, your site profile (niche, country, language, audience, tone, reading level, words to avoid) and the outline.', 'autopotamus' ),
			__( 'Refresh a post', 'autopotamus' )    => __( 'The post title, its text, its keyword and your site profile.', 'autopotamus' ),
			__( 'Test connection', 'autopotamus' )   => __( 'Only your key, to check that it works.', 'autopotamus' ),
		) as $action => $sent ) {
			echo '<tr><th scope="row">' . esc_html( $action ) . '</th><td>' . esc_html( $sent ) . '</td></tr>';
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Only the provider you chose receives it, and only when a button is pressed or an approved request runs. Keys are stored encrypted and never shown again. Autopotamus uses API keys: the Get an API key link on Agents opens the provider\'s own page.', 'autopotamus' ) . '</p></div>';
	}

	/**
	 * Readable name of a provider id.
	 *
	 * @param string $id Provider id.
	 */
	public static function provider_name( string $id ): string {
		$provider = Registry::get( $id );
		return $provider ? $provider->name() : $id;
	}

	/**
	 * Readable name of an action id.
	 *
	 * @param string $ability Action id.
	 */
	private static function label( string $ability ): string {
		return ucfirst( str_replace( '_', ' ', $ability ) );
	}
}
