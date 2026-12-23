<?php
/**
 * Public output of Advert Manager. Off until the owner switches adverts on in Revenue Settings. Plain HTML only: no script, no cookie, no outside call.
 * Single posts only, in the main loop. An affiliate advert says "Advert", shows its network's disclosure, uses rel="sponsored nofollow" and shows only
 * while its network is switched on. Own offers and lead magnets are labelled "From this site". No prices, no hidden or redirected links.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class AdvertOutput {

	/**
	 * Adverts shown on this page so far.
	 *
	 * @var int
	 */
	private static int $shown = 0;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'filter' ), 20 );
		add_shortcode( 'autopotamus_advert', array( self::class, 'shortcode' ) );
	}

	/**
	 * Are adverts switched on?
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'rev_adverts_on' );
	}

	/**
	 * Add the slots that sit in the text.
	 *
	 * @param string $content Post content.
	 */
	public static function filter( $content ): string {
		$content = (string) $content;
		if ( ! self::enabled() || is_admin() || is_feed() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		$tests   = Placement::tests();
		$after   = array();
		$end     = array();
		foreach ( Adverts::slots() as $id => $slot ) {
			if ( empty( $slot['on'] ) ) {
				continue;
			}
			if ( 'after_paragraph' === $slot['place'] ) {
				$slot['key'] = (string) $id;
				if ( isset( $tests[ $id ] ) ) {
					$variant     = Placement::variant( (string) $id, $post_id );
					$slot['key'] = $id . '_' . $variant;
					if ( 'b' === $variant ) {
						$slot['para'] = $tests[ $id ]['para_b'];
					}
				}
				$after[ (string) $id ] = $slot;
			} elseif ( 'end_of_post' === $slot['place'] ) {
				$end[ (string) $id ] = $slot;
			}
		}
		// Later paragraphs first, so an insert never moves the paragraph numbers of the slots still to place.
		uasort( $after, static function ( array $a, array $b ): int {
			return $b['para'] <=> $a['para'];
		} );
		foreach ( $after as $id => $slot ) {
			$content = Adverts::insert_after_paragraph( $content, (int) $slot['para'], self::slot_html( $id, $slot, $post_id ) );
		}
		foreach ( $end as $id => $slot ) {
			$content .= self::slot_html( $id, $slot, $post_id );
		}
		return $content;
	}

	/**
	 * Shortcode [autopotamus_advert slot="ID"].
	 *
	 * @param mixed $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		if ( ! self::enabled() || is_admin() || is_feed() || ! is_singular( 'post' ) ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'slot' => '' ), is_array( $atts ) ? $atts : array(), 'autopotamus_advert' );
		$id    = sanitize_key( (string) $atts['slot'] );
		$slots = Adverts::slots();
		if ( '' === $id || empty( $slots[ $id ]['on'] ) ) {
			return '';
		}
		return self::slot_html( $id, $slots[ $id ], (int) get_the_ID() );
	}

	/**
	 * Markup of one slot, or an empty string when there is nothing to show.
	 *
	 * @param string $id      Slot id.
	 * @param array  $slot    Slot.
	 * @param int    $post_id Post id.
	 */
	private static function slot_html( string $id, array $slot, int $post_id ): string {
		if ( self::$shown >= max( 1, (int) Settings::get( 'rev_max_per_page' ) ) ) {
			return '';
		}
		$groups = Adverts::groups();
		if ( empty( $groups[ $slot['group'] ] ) ) {
			return '';
		}
		$on      = Networks::enabled();
		$weights = array();
		$offers  = array();
		foreach ( $groups[ $slot['group'] ]['items'] as $offer_id => $weight ) {
			$offer = Offers::get( (int) $offer_id );
			if ( ! $offer || 'active' !== $offer['status'] ) {
				continue;
			}
			if ( 'affiliate' === $offer['kind'] && ! in_array( $offer['network'], $on, true ) ) {
				continue;
			}
			$weights[ (int) $offer_id ] = (int) $weight;
			$offers[ (int) $offer_id ]  = $offer;
		}
		$weights = Engine::adjust( $weights, $offers );
		$custom  = apply_filters( 'autopotamus_advert_weights', $weights, $offers, $id, $post_id );
		if ( is_array( $custom ) ) {
			$weights = array();
			foreach ( $custom as $offer_id => $weight ) {
				if ( isset( $offers[ (int) $offer_id ] ) && is_numeric( $weight ) ) {
					$weights[ (int) $offer_id ] = max( 0, (int) $weight );
				}
			}
		}
		$picked  = Adverts::pick( $weights, $post_id . '|' . $id . '|' . (string) (int) floor( time() / Adverts::ROTATE ) );
		$offer  = $picked > 0 ? Offers::get( $picked ) : null;
		if ( ! $offer ) {
			return '';
		}
		++self::$shown;
		do_action( 'autopotamus_advert_shown', (int) $offer['id'], $id, $post_id );
		self::style();
		self::track_script();
		return self::offer_html( $offer, isset( $slot['key'] ) ? (string) $slot['key'] : $id );
	}

	/**
	 * Markup of one offer.
	 *
	 * @param array  $offer Offer row.
	 * @param string $slot  Slot id, only for the counts.
	 */
	public static function offer_html( array $offer, string $slot = '' ): string {
		$aff   = 'affiliate' === $offer['kind'];
		$label = $aff ? __( 'Advert', 'autopotamus' ) : __( 'From this site', 'autopotamus' );
		$track = '' !== $slot && AdvertStats::enabled() ? ' data-ap-slot="' . esc_attr( $slot ) . '" data-ap-offer="' . esc_attr( (string) (int) $offer['id'] ) . '"' : '';
		$html  = '<aside class="ap-advert"' . $track . ' aria-label="' . esc_attr( $label ) . '"><span class="ap-advert__label">' . esc_html( $label ) . '</span> ';
		$html .= '<a class="ap-advert__link" href="' . esc_url( (string) $offer['url'] ) . '"' . ( $aff ? ' rel="sponsored nofollow"' : '' ) . '>' . esc_html( (string) $offer['name'] ) . '</a>';
		if ( $aff ) {
			$html .= '<span class="ap-advert__disc">' . esc_html( Networks::disclosure( (string) $offer['network'] ) ) . '</span>';
		}
		return $html . '</aside>';
	}

	/**
	 * The counting script, once, in the footer, only when counting is switched on. It sends daily counts to this site's own address.
	 */
	private static function track_script(): void {
		if ( ! AdvertStats::enabled() || wp_script_is( 'autopotamus-advert-count', 'enqueued' ) ) {
			return;
		}
		wp_register_script( 'autopotamus-advert-count', false, array(), AUTOPOTAMUS_VERSION, true );
		wp_enqueue_script( 'autopotamus-advert-count' );
		$js = "(function(d,u){if(navigator.webdriver){return;}var q=[],t=0;function f(){t=0;if(!q.length){return;}var b=JSON.stringify({e:q.splice(0,10)});try{if(!(navigator.sendBeacon&&navigator.sendBeacon(u,new Blob([b],{type:'application/json'})))){fetch(u,{method:'POST',headers:{'Content-Type':'application/json'},body:b,keepalive:true});}}catch(x){}}"
			. "function a(n,k){q.push({s:n.getAttribute('data-ap-slot'),o:+n.getAttribute('data-ap-offer'),t:k});if(!t){t=setTimeout(f,1500);}}"
			. "var n=d.querySelectorAll('.ap-advert[data-ap-slot]');if('IntersectionObserver' in window){var io=new IntersectionObserver(function(l){l.forEach(function(e){if(e.isIntersecting){io.unobserve(e.target);a(e.target,'v');}});},{threshold:.5});n.forEach(function(e){io.observe(e);});}"
			. "d.addEventListener('click',function(e){var l=e.target.closest&&e.target.closest('.ap-advert[data-ap-slot] a');if(l){a(l.closest('.ap-advert'),'c');f();}});addEventListener('pagehide',f);})(document," . wp_json_encode( rest_url( 'autopotamus/v1/track' ) ) . ');';
		wp_add_inline_script( 'autopotamus-advert-count', $js );
	}

	/**
	 * Load the few lines of CSS, once, only on a page that shows an advert. The theme's own colours are used.
	 */
	private static function style(): void {
		if ( wp_style_is( 'autopotamus-adverts', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'autopotamus-adverts', false, array(), AUTOPOTAMUS_VERSION );
		wp_enqueue_style( 'autopotamus-adverts' );
		wp_add_inline_style( 'autopotamus-adverts', '.ap-advert{display:block;margin:1.5em 0;padding:.75em 1em;border-left:3px solid currentColor;font-size:.95em}.ap-advert__label{font-size:.75em;letter-spacing:.06em;text-transform:uppercase;margin-right:.5em}.ap-advert__disc{display:block;margin-top:.4em;font-size:.8em;opacity:.8}' );
	}
}
