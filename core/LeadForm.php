<?php
/**
 * The public sign-up form: printed after single posts when switched on, or by the shortcode [autopotamus_optin].
 * Consent is a switch that starts off. Protection: a hidden field bots fill in, a signed time stamp (the form must have been open for a few seconds), and a limit per visitor.
 * There is no nonce on purpose: a nonce would break on cached pages. Nothing is sent anywhere.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class LeadForm {

	public const ACTION      = 'autopotamus_optin';
	public const MIN_SECONDS = 3;
	public const RATE_MAX    = 10;

	/**
	 * Forms printed on this page (used for unique ids).
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Post id that already shows a form (the shortcode runs before the automatic one).
	 *
	 * @var int
	 */
	private static $printed_for = 0;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'filter' ), 22 );
		add_shortcode( 'autopotamus_optin', array( self::class, 'shortcode' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add the form after the text of a single post when the owner switched it on.
	 *
	 * @param mixed $content Post content.
	 */
	public static function filter( $content ): string {
		$content = (string) $content;
		if ( ! Settings::get( 'leads_form_on' ) || is_admin() || is_feed() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( self::$printed_for === (int) get_the_ID() ) {
			return $content;
		}
		return $content . self::form();
	}

	/**
	 * Shortcode [autopotamus_optin offer="ID"].
	 *
	 * @param mixed $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		if ( is_admin() || is_feed() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'offer' => '' ), is_array( $atts ) ? $atts : array(), 'autopotamus_optin' );
		return self::form( array( 'offer' => absint( $atts['offer'] ) ) );
	}

	/**
	 * A signed time stamp: the time, a dot, and a keyed hash of the time.
	 */
	public static function token(): string {
		$time = (string) time();
		return $time . '.' . substr( hash_hmac( 'sha256', $time, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Seconds since the token was made, or null when it is missing or was not made by this site.
	 *
	 * @param string $token Token from the form.
	 */
	public static function token_age( string $token ): ?int {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return null;
		}
		$expected = substr( hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) ), 0, 20 );
		if ( ! hash_equals( $expected, $parts[1] ) ) {
			return null;
		}
		return time() - (int) $parts[0];
	}

	/**
	 * Answer codes and the line shown for each.
	 *
	 * @return array<string,string>
	 */
	public static function messages(): array {
		return array(
			'ok'      => (string) Settings::get( 'leads_thanks' ),
			'bad'     => __( 'Please check your email address.', 'autopotamus' ),
			'consent' => __( 'Please switch on the agreement to subscribe.', 'autopotamus' ),
			'wait'    => __( 'Please wait a few seconds and try again.', 'autopotamus' ),
			'busy'    => __( 'Too many tries. Please try again later.', 'autopotamus' ),
		);
	}

	/**
	 * Markup of the form.
	 *
	 * @param array $args offer (offer id), preview (true on the admin screen: no hidden fields, button off).
	 */
	public static function form( array $args = array() ): string {
		$preview = ! empty( $args['preview'] );
		$post_id = ( ! $preview && is_singular( 'post' ) ) ? (int) get_the_ID() : 0;
		self::style();
		++self::$count;
		if ( $post_id > 0 ) {
			self::$printed_for = $post_id;
		}
		$uid     = 'ap-optin-' . self::$count;
		$privacy = (string) Settings::get( 'leads_privacy_url' );
		$html    = '<form class="ap-optin" id="' . esc_attr( 1 === self::$count ? 'ap-optin' : $uid ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html   .= '<h3 class="ap-optin__title">' . esc_html( (string) Settings::get( 'leads_heading' ) ) . '</h3>';
		if ( ! $preview ) {
			$code     = isset( $_GET['ap_optin'] ) ? sanitize_key( wp_unslash( $_GET['ap_optin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only answer code, matched against a fixed list.
			$messages = self::messages();
			if ( '' !== $code && isset( $messages[ $code ] ) && 1 === self::$count ) {
				$html .= '<p class="ap-optin__msg" role="status">' . esc_html( $messages[ $code ] ) . '</p>';
			}
			$html .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			$html .= '<input type="hidden" name="ap_post" value="' . esc_attr( (string) $post_id ) . '" />';
			$html .= '<input type="hidden" name="ap_offer" value="' . esc_attr( (string) ( isset( $args['offer'] ) ? absint( $args['offer'] ) : 0 ) ) . '" />';
			$html .= '<input type="hidden" name="ap_t" value="' . esc_attr( self::token() ) . '" />';
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $utm ) {
				$value = isset( $_GET[ $utm ] ) ? Leads::cut( sanitize_text_field( wp_unslash( $_GET[ $utm ] ) ), Leads::UTM_MAX ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only campaign tags from the address, sanitized and cut.
				if ( '' !== $value ) {
					$html .= '<input type="hidden" name="ap_' . esc_attr( $utm ) . '" value="' . esc_attr( $value ) . '" />';
				}
			}
			$html .= '<p class="ap-optin__hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'autopotamus' ) . ' <input type="text" name="ap_website" value="" tabindex="-1" autocomplete="off" /></label></p>';
		}
		if ( Settings::get( 'leads_ask_name' ) ) {
			$html .= '<p><label for="' . esc_attr( $uid ) . '-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><input type="text" id="' . esc_attr( $uid ) . '-name" name="ap_name" maxlength="' . esc_attr( (string) Leads::NAME_MAX ) . '" autocomplete="name" /></p>';
		}
		$html .= '<p><label for="' . esc_attr( $uid ) . '-email">' . esc_html__( 'Email', 'autopotamus' ) . '</label><input type="email" id="' . esc_attr( $uid ) . '-email" name="ap_email" maxlength="' . esc_attr( (string) Leads::EMAIL_MAX ) . '" required autocomplete="email" /></p>';
		$html .= '<p><label class="ap-optin__switch" for="' . esc_attr( $uid ) . '-consent"><input type="checkbox" role="switch" id="' . esc_attr( $uid ) . '-consent" name="ap_consent" value="1" required /><span>' . esc_html( (string) Settings::get( 'leads_consent_text' ) );
		if ( '' !== $privacy ) {
			$html .= ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy policy', 'autopotamus' ) . '</a>';
		}
		$html .= '</span></label></p>';
		$html .= '<p><button type="submit" class="ap-optin__button"' . ( $preview ? ' disabled="disabled"' : '' ) . '>' . esc_html( (string) Settings::get( 'leads_button' ) ) . '</button></p>';
		return $html . '</form>';
	}

	/**
	 * Receive the form: save the lead, then go back to the page with an answer code.
	 */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form on pages that may be cached, so a nonce cannot work; protected by the hidden field, the signed time stamp and the limit per visitor. Every value is sanitized here.
		$input = array();
		foreach ( array( 'ap_email', 'ap_name', 'ap_consent', 'ap_website', 'ap_t', 'ap_post', 'ap_offer', 'ap_utm_source', 'ap_utm_medium', 'ap_utm_campaign' ) as $key ) {
			$input[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$code    = self::process( $input, $address );
		$post_id = absint( $input['ap_post'] );
		$back    = ( $post_id > 0 && 'publish' === get_post_status( $post_id ) ) ? (string) get_permalink( $post_id ) : '';
		if ( '' === $back ) {
			$back = (string) wp_get_referer();
		}
		$back = '' !== $back ? $back : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'ap_optin', $code, remove_query_arg( 'ap_optin', $back ) ) . '#ap-optin' );
		exit;
	}

	/**
	 * Check one submission and save the lead. Returns an answer code: ok, bad, consent, wait or busy.
	 * A filled hidden field answers ok and saves nothing, so bots learn nothing.
	 *
	 * @param array  $in      Cleaned form values.
	 * @param string $address Visitor address (used only to count tries; it is not stored).
	 */
	public static function process( array $in, string $address ): string {
		if ( '' !== (string) ( $in['ap_website'] ?? '' ) ) {
			return 'ok';
		}
		$age = self::token_age( (string) ( $in['ap_t'] ?? '' ) );
		if ( null === $age || $age < self::MIN_SECONDS ) {
			return 'wait';
		}
		$limit = max( 1, (int) apply_filters( 'autopotamus_optin_rate_limit', self::RATE_MAX ) );
		$key   = 'autopotamus_rl_' . md5( $address );
		$used  = (int) get_transient( $key );
		if ( $used >= $limit ) {
			return 'busy';
		}
		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
		if ( empty( $in['ap_consent'] ) ) {
			return 'consent';
		}
		$email = Leads::clean_email( (string) ( $in['ap_email'] ?? '' ) );
		if ( '' === $email ) {
			return 'bad';
		}
		$post_id = absint( $in['ap_post'] ?? 0 );
		if ( $post_id > 0 && ( 'publish' !== get_post_status( $post_id ) || 'post' !== get_post_type( $post_id ) ) ) {
			$post_id = 0;
		}
		$keyword  = $post_id > 0 ? (string) get_post_meta( $post_id, Writer::META_KEYWORD, true ) : '';
		$offer_id = absint( $in['ap_offer'] ?? 0 );
		$offer    = $offer_id > 0 ? Offers::get( $offer_id ) : null;
		$result   = Leads::add(
			array(
				'email'        => $email,
				'name'         => (string) ( $in['ap_name'] ?? '' ),
				'post_id'      => $post_id,
				'keyword'      => $keyword,
				'utm_source'   => (string) ( $in['ap_utm_source'] ?? '' ),
				'utm_medium'   => (string) ( $in['ap_utm_medium'] ?? '' ),
				'utm_campaign' => (string) ( $in['ap_utm_campaign'] ?? '' ),
				'device'       => wp_is_mobile() ? 'mobile' : 'desktop',
				'offer_id'     => $offer ? $offer_id : 0,
				'consent_text' => (string) Settings::get( 'leads_consent_text' ),
			)
		);
		if ( is_wp_error( $result ) && 'exists' !== $result->get_error_code() ) {
			return 'bad';
		}
		if ( is_int( $result ) ) {
			Welcome::enroll( $result );
		}
		return 'ok';
	}

	/**
	 * The few lines of CSS, once. Only system colour words and the page's own text colour are used, so the form fits any theme.
	 */
	private static function style(): void {
		if ( wp_style_is( 'autopotamus-optin', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'autopotamus-optin', false, array(), AUTOPOTAMUS_VERSION );
		wp_enqueue_style( 'autopotamus-optin' );
		wp_add_inline_style(
			'autopotamus-optin',
			'.ap-optin{margin:2em 0;padding:1.25em;border:1px solid;border-color:color-mix(in srgb,currentColor 25%,transparent);border-radius:8px}'
			. '.ap-optin__title{margin-top:0}.ap-optin label{display:block}.ap-optin input[type=email],.ap-optin input[type=text]{display:block;width:100%;max-width:100%;box-sizing:border-box}'
			. '.ap-optin__hp{position:absolute!important;left:-9999px;width:1px;height:1px;overflow:hidden}'
			. '.ap-optin__switch{display:flex!important;gap:.6em;align-items:flex-start;cursor:pointer}'
			. '.ap-optin__switch input{-webkit-appearance:none;appearance:none;flex:none;position:relative;width:2.4em;height:1.3em;margin:.1em 0 0;border:2px solid;border-radius:1em;background:transparent;cursor:pointer}'
			. '.ap-optin__switch input::before{content:"";position:absolute;top:50%;left:.15em;width:.8em;height:.8em;margin-top:-.4em;border-radius:50%;background:currentColor;transition:left .15s}'
			. '.ap-optin__switch input:checked{background:Highlight;border-color:Highlight}.ap-optin__switch input:checked::before{left:1.2em;background:HighlightText}'
			. '.ap-optin__switch input:focus-visible{outline:2px solid Highlight;outline-offset:2px}'
			. '@media (prefers-reduced-motion:reduce){.ap-optin__switch input::before{transition:none}}'
		);
	}
}
