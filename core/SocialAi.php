<?php
/**
 * Ability social_caption: ask the owner's own AI provider for one caption per network for a published article. Nothing is saved or posted.
 * Only the article title, a short summary and the site profile facts go to the provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class SocialAi {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Add the ability to the registry.
	 *
	 * @param mixed $defs Abilities so far.
	 * @return array
	 */
	public static function register( $defs ): array {
		$defs                   = is_array( $defs ) ? $defs : array();
		$defs['social_caption'] = array(
			'label'    => __( 'Write social captions', 'autopotamus' ),
			'callback' => array( self::class, 'ability' ),
			'risk'     => 'low',
			'ai'       => true,
		);
		return $defs;
	}

	/**
	 * Read the captions out of a provider reply (a JSON object with one key per network).
	 *
	 * @param string   $reply    Raw reply text.
	 * @param string[] $networks Network keys that were asked for.
	 * @return array<string,string> Network => caption.
	 */
	public static function parse( string $reply, array $networks ): array {
		if ( ! preg_match( '/\{.*\}/s', $reply, $m ) ) {
			return array();
		}
		$data = json_decode( $m[0], true );
		$out  = array();
		foreach ( is_array( $data ) ? $networks : array() as $net ) {
			if ( isset( $data[ $net ] ) && is_string( $data[ $net ] ) ) {
				$text = trim( wp_strip_all_tags( $data[ $net ] ) );
				if ( '' !== $text ) {
					$out[ $net ] = $text;
				}
			}
		}
		return $out;
	}

	/**
	 * The ability.
	 *
	 * @param array $input post_id and networks.
	 * @return array|\WP_Error
	 */
	public static function ability( array $input ) {
		$post = isset( $input['post_id'] ) ? get_post( absint( $input['post_id'] ) ) : null;
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_post', __( 'Choose a published article first.', 'autopotamus' ) );
		}
		$nets = array_values( array_intersect( array_keys( Social::networks() ), isset( $input['networks'] ) && is_array( $input['networks'] ) ? array_map( 'strval', $input['networks'] ) : array() ) );
		if ( ! $nets ) {
			return new \WP_Error( 'autopotamus_networks', __( 'Choose at least one account first.', 'autopotamus' ) );
		}
		$title   = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		$summary = trim( wp_trim_words( wp_strip_all_tags( strip_shortcodes( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ) ), 80, '' ) );
		$facts   = SiteProfile::facts( array( 'niche', 'audience', 'outcome' ) );
		$sizes   = array( 'facebook' => 400, 'instagram' => 600, 'x' => 200 );
		$asks    = array();
		foreach ( $nets as $net ) {
			$asks[] = sprintf( '"%1$s" (under %2$d characters)', $net, $sizes[ $net ] ?? 300 );
		}
		$prompt = sprintf(
			'Write social media captions that invite people to read this article. Article title: %1$s. Article summary: %2$s. Site facts: %3$s. Return only one JSON object with these keys: %4$s. Each value is the caption text. Rules: no hashtags, no links, no emojis, no invented facts, prices or promises, plain sentences, one clear reason to read.',
			$title,
			$summary,
			$facts ? implode( '. ', $facts ) : 'none given',
			implode( ', ', $asks )
		);
		$reply = Generator::complete( $prompt, (int) apply_filters( 'autopotamus_social_caption_max_tokens', 500 ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$texts = self::parse( $reply['text'], $nets );
		if ( ! $texts ) {
			return new \WP_Error( 'autopotamus_captions', __( 'The AI reply could not be read as captions. Nothing was made. Try again.', 'autopotamus' ) );
		}
		return array(
			'texts'   => $texts,
			'summary' => __( 'Captions were written. Nothing was posted.', 'autopotamus' ),
			'log'     => $reply['log'],
		);
	}
}
