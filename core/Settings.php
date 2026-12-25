<?php
/**
 * Plugin settings: one option, sanitized on save.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'autopotamus_settings';
	public const GROUP  = 'autopotamus';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_filter(
			'option_page_capability_' . self::GROUP,
			static function (): string {
				return Caps::required( 'admin' );
			}
		);
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Default values.
	 */
	public static function defaults(): array {
		return array(
			'delete_data'      => 0,
			'runs_retention_days' => 90,
			'default_provider' => '',
			'provider_fallback' => 0,
			'pause_ai'         => 0,
			'monthly_budget'   => '',
			'keyword_limit'    => '',
			'seo_write'        => 1,
			'content_category' => 0,
			'content_excerpt'  => 0,
			'skin'             => 'mint',
			'image_source'     => '',
			'image_webp'       => 1,
			'image_auto'       => 0,
			'autopilot_on'     => 0,
			'autopilot_weekly' => 3,
			'autopilot_hour'   => 3,
			'autopilot_user'   => 0,
			'autopilot_balanced' => 0,
			'autopilot_publish' => 0,
			'weekly_email_on'  => 0,
			'weekly_email_to'  => '',
			'weekly_email_day' => 1,
			'weekly_email_hour' => 8,
			'health_stale_months' => 12,
			'health_low_score' => 60,
			'audit_min_words'  => 300,
			'module_provider'  => array(),
			'ai_image_model'   => '',
			'ai_image_price'   => '',
			'gemini_image_model' => '',
			'gemini_image_price' => '',
			'module_budget'    => array(),
			'ai_timeout'       => 60,
			'provider_cfg'     => array(),
			'rev_disclosure'   => Networks::default_disclosure(),
			'rev_networks'     => array(),
			'rev_adverts_on'   => 0,
			'rev_max_per_page' => 3,
			'rev_track_on'     => 0,
			'rev_engine_on'    => 0,
			'rev_adsense_on'   => 0,
			'rev_adsense_label' => 1,
			'rev_adsense_hide_editors' => 1,
			'leads_form_on'    => 0,
			'leads_ask_name'   => 0,
			'leads_heading'    => __( 'Get new articles by email', 'autopotamus' ),
			'leads_button'     => __( 'Subscribe', 'autopotamus' ),
			'leads_thanks'     => __( 'Thanks! You are on the list.', 'autopotamus' ),
			'leads_consent_text' => __( 'I agree to receive emails from this site. I can unsubscribe at any time.', 'autopotamus' ),
			'leads_privacy_url' => '',
			'leads_retention_days' => 0,
		);
	}

	/**
	 * Read all settings (merged with defaults) or one key.
	 *
	 * @param string|null $key Setting name.
	 * @return mixed
	 */
	public static function get( ?string $key = null ) {
		$stored = get_option( self::OPTION, array() );
		$all    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		if ( null === $key ) {
			return $all;
		}
		return $all[ $key ] ?? null;
	}

	/**
	 * What the owner typed for one provider (empty strings when left automatic).
	 *
	 * @param string $provider_id Provider id.
	 * @return array{model:string,price_in:string,price_out:string}
	 */
	public static function provider_saved( string $provider_id ): array {
		$all = self::get( 'provider_cfg' );
		$one = is_array( $all ) && isset( $all[ $provider_id ] ) && is_array( $all[ $provider_id ] ) ? $all[ $provider_id ] : array();
		return array(
			'model'     => (string) ( $one['model'] ?? '' ),
			'price_in'  => (string) ( $one['price_in'] ?? '' ),
			'price_out' => (string) ( $one['price_out'] ?? '' ),
		);
	}

	/**
	 * Model name and prices in use for one provider: the owner's own values, else the defaults in ModelDefaults.
	 * A price stays empty for a model that is not in the list.
	 *
	 * @param string $provider_id Provider id.
	 * @return array{model:string,price_in:string,price_out:string}
	 */
	public static function provider_cfg( string $provider_id ): array {
		$cfg      = self::provider_saved( $provider_id );
		$defaults = ModelDefaults::all()[ $provider_id ] ?? array();
		if ( '' === $cfg['model'] ) {
			$cfg['model'] = (string) ( $defaults['default'] ?? '' );
		}
		$listed = $defaults['models'][ $cfg['model'] ] ?? array();
		if ( '' === $cfg['price_in'] ) {
			$cfg['price_in'] = (string) ( $listed[0] ?? '' );
		}
		if ( '' === $cfg['price_out'] ) {
			$cfg['price_out'] = (string) ( $listed[1] ?? '' );
		}
		return $cfg;
	}

	/**
	 * A non-negative number kept as a string, or an empty string when the value is not a number in range.
	 *
	 * @param mixed $value Submitted value.
	 * @param float $max   Largest accepted value.
	 */
	private static function number( $value, float $max ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 || (float) $value > $max ) {
			return '';
		}
		return (string) round( (float) $value, 6 );
	}

	/**
	 * Sanitize the whole option. Unknown keys are dropped.
	 *
	 * @param mixed $raw Submitted value.
	 */
	public static function sanitize( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = self::defaults();

		$old = self::get();

		// A key missing from the submitted form keeps its stored value, so one form never resets another form's setting.
		$out['delete_data'] = array_key_exists( 'delete_data', $raw ) ? ( empty( $raw['delete_data'] ) ? 0 : 1 ) : (int) $old['delete_data'];

		$out['runs_retention_days'] = array_key_exists( 'runs_retention_days', $raw ) ? min( 3650, absint( $raw['runs_retention_days'] ) ) : (int) $old['runs_retention_days'];

		$out['pause_ai'] = array_key_exists( 'pause_ai', $raw ) ? ( empty( $raw['pause_ai'] ) ? 0 : 1 ) : (int) $old['pause_ai'];

		$out['seo_write'] = array_key_exists( 'seo_write', $raw ) ? ( empty( $raw['seo_write'] ) ? 0 : 1 ) : (int) $old['seo_write'];

		$out['content_excerpt'] = array_key_exists( 'content_excerpt', $raw ) ? ( empty( $raw['content_excerpt'] ) ? 0 : 1 ) : (int) $old['content_excerpt'];
		$category               = array_key_exists( 'content_category', $raw ) ? absint( $raw['content_category'] ) : (int) $old['content_category'];
		if ( $category > 0 && ! ( get_term( $category, 'category' ) instanceof \WP_Term ) ) {
			add_settings_error( self::OPTION, 'autopotamus_content_category', __( 'That category does not exist, so the old choice was kept.', 'autopotamus' ) );
			$category = (int) $old['content_category'];
		}
		$out['content_category'] = $category;

		// Skin: a registered pack id; anything else, or a pack that is gone, falls back to the default.
		$skin        = array_key_exists( 'skin', $raw ) ? sanitize_key( (string) $raw['skin'] ) : (string) $old['skin'];
		$out['skin'] = ( '' !== $skin && null !== \Autopotamus\Core\Skins\Packs::get( $skin ) ) ? $skin : \Autopotamus\Core\Skins\Packs::DEFAULT;

		$source               = array_key_exists( 'image_source', $raw ) ? sanitize_key( (string) $raw['image_source'] ) : (string) $old['image_source'];
		$out['image_source'] = ( '' !== $source && isset( ImageSources::all()[ $source ] ) ) ? $source : '';

		$out['image_webp'] = array_key_exists( 'image_webp', $raw ) ? ( empty( $raw['image_webp'] ) ? 0 : 1 ) : (int) $old['image_webp'];
		$out['image_auto'] = array_key_exists( 'image_auto', $raw ) ? ( empty( $raw['image_auto'] ) ? 0 : 1 ) : (int) $old['image_auto'];

		$out['autopilot_on'] = array_key_exists( 'autopilot_on', $raw ) ? ( empty( $raw['autopilot_on'] ) ? 0 : 1 ) : (int) $old['autopilot_on'];
		$weekly                = array_key_exists( 'autopilot_weekly', $raw ) ? absint( $raw['autopilot_weekly'] ) : 0;
		$out['autopilot_weekly'] = $weekly > 0 ? min( 50, $weekly ) : (int) $old['autopilot_weekly'];
		$out['autopilot_hour']   = array_key_exists( 'autopilot_hour', $raw ) ? min( 23, absint( $raw['autopilot_hour'] ) ) : (int) $old['autopilot_hour'];
		$out['autopilot_balanced'] = array_key_exists( 'autopilot_balanced', $raw ) ? ( empty( $raw['autopilot_balanced'] ) ? 0 : 1 ) : (int) $old['autopilot_balanced'];
		$out['autopilot_publish']  = array_key_exists( 'autopilot_publish', $raw ) ? ( empty( $raw['autopilot_publish'] ) ? 0 : 1 ) : (int) $old['autopilot_publish'];
		$out['weekly_email_on'] = array_key_exists( 'weekly_email_on', $raw ) ? ( empty( $raw['weekly_email_on'] ) ? 0 : 1 ) : (int) $old['weekly_email_on'];
		$out['weekly_email_to'] = (string) $old['weekly_email_to'];
		if ( array_key_exists( 'weekly_email_to', $raw ) ) {
			$typed = trim( (string) $raw['weekly_email_to'] );
			$to    = sanitize_email( $typed );
			if ( '' === $typed || is_email( $to ) ) {
				$out['weekly_email_to'] = $to;
			} else {
				add_settings_error( self::OPTION, 'autopotamus_weekly_email_to', __( 'That is not a valid email address, so the old one was kept.', 'autopotamus' ) );
			}
		}
		$day                      = array_key_exists( 'weekly_email_day', $raw ) ? absint( $raw['weekly_email_day'] ) : 0;
		$out['weekly_email_day']  = ( $day >= 1 && $day <= 7 ) ? $day : (int) $old['weekly_email_day'];
		$out['weekly_email_hour'] = array_key_exists( 'weekly_email_hour', $raw ) ? min( 23, absint( $raw['weekly_email_hour'] ) ) : (int) $old['weekly_email_hour'];
		$months = array_key_exists( 'health_stale_months', $raw ) ? absint( $raw['health_stale_months'] ) : 0;
		$out['health_stale_months'] = $months > 0 ? min( 120, $months ) : (int) $old['health_stale_months'];
		$low = array_key_exists( 'health_low_score', $raw ) ? absint( $raw['health_low_score'] ) : 0;
		$out['health_low_score'] = $low > 0 ? min( 100, $low ) : (int) $old['health_low_score'];
		$audit_words = array_key_exists( 'audit_min_words', $raw ) ? absint( $raw['audit_min_words'] ) : 0;
		$out['audit_min_words'] = $audit_words > 0 ? min( 5000, $audit_words ) : (int) $old['audit_min_words'];
		$image_model = array_key_exists( 'ai_image_model', $raw ) ? trim( (string) $raw['ai_image_model'] ) : (string) $old['ai_image_model'];
		$out['ai_image_model'] = preg_match( '/^[A-Za-z0-9._-]{1,80}$/', $image_model ) ? $image_model : '';
		$out['ai_image_price'] = array_key_exists( 'ai_image_price', $raw ) ? self::number( $raw['ai_image_price'], 1000 ) : (string) $old['ai_image_price'];
		$gemini_model = array_key_exists( 'gemini_image_model', $raw ) ? trim( (string) $raw['gemini_image_model'] ) : (string) $old['gemini_image_model'];
		$out['gemini_image_model'] = preg_match( '/^[A-Za-z0-9._-]{1,80}$/', $gemini_model ) ? $gemini_model : '';
		$out['gemini_image_price'] = array_key_exists( 'gemini_image_price', $raw ) ? self::number( $raw['gemini_image_price'], 1000 ) : (string) $old['gemini_image_price'];
		$out['provider_fallback'] = array_key_exists( 'provider_fallback', $raw ) ? ( empty( $raw['provider_fallback'] ) ? 0 : 1 ) : (int) $old['provider_fallback'];
		$timeout = array_key_exists( 'ai_timeout', $raw ) ? absint( $raw['ai_timeout'] ) : 0;
		$out['ai_timeout'] = $timeout > 0 ? max( 10, min( 180, $timeout ) ) : (int) $old['ai_timeout'];
		// Provider and monthly cap per module. A module missing from the submitted form keeps its stored value.
		$module_ids       = array_keys( Generator::modules() );
		$providers_known  = \Autopotamus\Core\Providers\Registry::all();
		$out['module_provider'] = array();
		$out['module_budget']   = array();
		foreach ( $module_ids as $module_id ) {
			$pick = isset( $old['module_provider'][ $module_id ] ) ? (string) $old['module_provider'][ $module_id ] : '';
			if ( isset( $raw['module_provider'] ) && is_array( $raw['module_provider'] ) && array_key_exists( $module_id, $raw['module_provider'] ) ) {
				$pick = sanitize_key( (string) $raw['module_provider'][ $module_id ] );
			}
			if ( '' !== $pick && isset( $providers_known[ $pick ] ) ) {
				$out['module_provider'][ $module_id ] = $pick;
			}
			$cap = isset( $old['module_budget'][ $module_id ] ) ? (string) $old['module_budget'][ $module_id ] : '';
			if ( isset( $raw['module_budget'] ) && is_array( $raw['module_budget'] ) && array_key_exists( $module_id, $raw['module_budget'] ) ) {
				$cap = self::number( $raw['module_budget'][ $module_id ], 1000000 );
			}
			if ( '' !== $cap && (float) $cap > 0 ) {
				$out['module_budget'][ $module_id ] = $cap;
			}
		}
		// The run acts as the person who switched it on; switching it off forgets the person.
		if ( $out['autopilot_on'] ) {
			$out['autopilot_user'] = ( $old['autopilot_on'] && (int) $old['autopilot_user'] > 0 ) ? (int) $old['autopilot_user'] : get_current_user_id();
		} else {
			$out['autopilot_user'] = 0;
		}

		$out['monthly_budget'] = array_key_exists( 'monthly_budget', $raw ) ? self::number( $raw['monthly_budget'], 1000000 ) : (string) $old['monthly_budget'];

		// Leads: a key missing from the submitted form keeps its stored value.
		foreach ( array( 'leads_form_on', 'leads_ask_name' ) as $lead_flag ) {
			$out[ $lead_flag ] = array_key_exists( $lead_flag, $raw ) ? ( empty( $raw[ $lead_flag ] ) ? 0 : 1 ) : (int) $old[ $lead_flag ];
		}
		$lead_defaults = self::defaults();
		foreach ( array( 'leads_heading' => 120, 'leads_button' => 40, 'leads_thanks' => 200, 'leads_consent_text' => 300 ) as $lead_key => $lead_max ) {
			$typed = array_key_exists( $lead_key, $raw ) ? trim( sanitize_text_field( (string) $raw[ $lead_key ] ) ) : (string) $old[ $lead_key ];
			$typed = function_exists( 'mb_substr' ) ? mb_substr( $typed, 0, $lead_max ) : substr( $typed, 0, $lead_max );
			$out[ $lead_key ] = '' !== $typed ? $typed : $lead_defaults[ $lead_key ];
		}
		$privacy = array_key_exists( 'leads_privacy_url', $raw ) ? trim( (string) $raw['leads_privacy_url'] ) : (string) $old['leads_privacy_url'];
		if ( '' !== $privacy ) {
			$clean_privacy = esc_url_raw( $privacy, array( 'http', 'https' ) );
			if ( '' === $clean_privacy || strlen( $clean_privacy ) > 500 ) {
				add_settings_error( self::OPTION, 'autopotamus_leads_privacy_url', __( 'That privacy page address is not valid, so the old one was kept.', 'autopotamus' ) );
				$clean_privacy = (string) $old['leads_privacy_url'];
			}
			$privacy = $clean_privacy;
		}
		$out['leads_privacy_url'] = $privacy;
		$out['leads_retention_days'] = array_key_exists( 'leads_retention_days', $raw ) ? min( 3650, absint( $raw['leads_retention_days'] ) ) : (int) $old['leads_retention_days'];

		// Most active keywords (empty or 0 means no limit).
		$limit                = array_key_exists( 'keyword_limit', $raw ) ? self::number( $raw['keyword_limit'], 100000 ) : (string) $old['keyword_limit'];
		$out['keyword_limit'] = '' !== $limit && (int) $limit > 0 ? (string) (int) $limit : '';

		// Model name and prices (USD per 1M tokens) per provider. A provider missing from the submitted form keeps its stored values.
		$known = \Autopotamus\Core\Providers\Registry::all();
		$cfg   = is_array( $old['provider_cfg'] ) ? $old['provider_cfg'] : array();
		foreach ( array_keys( $known ) as $pid ) {
			if ( ! isset( $raw['provider_cfg'][ $pid ] ) || ! is_array( $raw['provider_cfg'][ $pid ] ) ) {
				continue;
			}
			$in         = $raw['provider_cfg'][ $pid ];
			$cfg[ $pid ] = array(
				'model'     => substr( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', (string) ( $in['model'] ?? '' ) ), 0, 80 ),
				'price_in'  => self::number( $in['price_in'] ?? '', 100000 ),
				'price_out' => self::number( $in['price_out'] ?? '', 100000 ),
			);
		}
		$out['provider_cfg'] = array_intersect_key( $cfg, $known );

		// Revenue Manager: the default disclosure text, and which networks the owner uses. A key missing from the submitted form keeps its stored value.
		$disclosure = array_key_exists( 'rev_disclosure', $raw ) ? trim( mb_substr( sanitize_textarea_field( (string) $raw['rev_disclosure'] ), 0, Networks::DISCLOSURE_MAX ) ) : (string) $old['rev_disclosure'];
		$out['rev_disclosure'] = '' !== $disclosure ? $disclosure : Networks::default_disclosure();
		$nets_known = Networks::catalog();
		$nets_on    = is_array( $old['rev_networks'] ) ? $old['rev_networks'] : array();
		foreach ( array_keys( $nets_known ) as $net_id ) {
			if ( isset( $raw['rev_networks'] ) && is_array( $raw['rev_networks'] ) && array_key_exists( $net_id, $raw['rev_networks'] ) ) {
				$nets_on[ $net_id ] = empty( $raw['rev_networks'][ $net_id ] ) ? 0 : 1;
			}
		}
		$out['rev_networks'] = array_map( 'intval', array_intersect_key( $nets_on, $nets_known ) );
		$out['rev_adverts_on'] = array_key_exists( 'rev_adverts_on', $raw ) ? ( empty( $raw['rev_adverts_on'] ) ? 0 : 1 ) : (int) $old['rev_adverts_on'];
		$max_adverts = array_key_exists( 'rev_max_per_page', $raw ) ? absint( $raw['rev_max_per_page'] ) : 0;
		$out['rev_max_per_page'] = $max_adverts > 0 ? min( 10, $max_adverts ) : (int) $old['rev_max_per_page'];
		$out['rev_track_on']     = array_key_exists( 'rev_track_on', $raw ) ? ( empty( $raw['rev_track_on'] ) ? 0 : 1 ) : (int) $old['rev_track_on'];
		$out['rev_engine_on']    = array_key_exists( 'rev_engine_on', $raw ) ? ( empty( $raw['rev_engine_on'] ) ? 0 : 1 ) : (int) $old['rev_engine_on'];
		foreach ( array( 'rev_adsense_on', 'rev_adsense_label', 'rev_adsense_hide_editors' ) as $adsense_key ) {
			$out[ $adsense_key ] = array_key_exists( $adsense_key, $raw ) ? ( empty( $raw[ $adsense_key ] ) ? 0 : 1 ) : (int) $old[ $adsense_key ];
		}

		$provider = array_key_exists( 'default_provider', $raw ) ? sanitize_key( (string) $raw['default_provider'] ) : (string) $old['default_provider'];
		$out['default_provider'] = ( '' !== $provider && \Autopotamus\Core\Providers\Registry::get( $provider ) ) ? $provider : '';
		return $out;
	}
}
