<?php
/**
 * Repurpose: turn one published article into one Draft post for each chosen account. Only drafts are made; the owner reviews each and sends it through the approval gate.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Repurpose {

	/**
	 * Cut a text to a length, ending with an ellipsis when it was longer.
	 *
	 * @param string $text Text.
	 * @param int    $max  Most characters.
	 */
	private static function trim_to( string $text, int $max ): string {
		$text = trim( $text );
		if ( $max < 1 ) {
			return '';
		}
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		return rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…';
	}

	/**
	 * Build one draft for one account.
	 *
	 * @param array       $acc     Account row.
	 * @param string      $title   Article title.
	 * @param string      $summary Short summary.
	 * @param string      $url     Article address.
	 * @param string      $image   Featured image address or empty.
	 * @param string|null $ai      Caption from the AI provider, or null for the rule-based text.
	 * @return array Either array( 'skip' => reason ) or array( 'data' => fields for Social::save_post ).
	 */
	public static function compose( array $acc, string $title, string $summary, string $url, string $image, ?string $ai ): array {
		$net = (string) $acc['network'];
		if ( 'instagram' === $net && ! preg_match( '/\.jpe?g$/i', (string) wp_parse_url( $image, PHP_URL_PATH ) ) ) {
			return array( 'skip' => __( 'Instagram needs a JPEG featured image on the article.', 'autopotamus' ) );
		}
		$set  = Social::settings();
		$tags = 1 === $set['auto_hashtags'] ? Social::clean_hashtags( (string) $set['hashtags'] ) : '';
		$room = Social::limit( $net ) - ( '' !== $tags ? mb_strlen( $tags ) + 2 : 0 ) - ( 'x' === $net ? 2 + Social::X_URL_LEN : 0 );
		if ( null !== $ai && '' !== trim( $ai ) ) {
			$text = self::trim_to( $ai, $room );
		} elseif ( 'x' === $net ) {
			$text = self::trim_to( $title, $room );
			$left = $room - mb_strlen( $text ) - 2;
			if ( $text === $title && $left > 45 && '' !== $summary ) {
				$text .= "\n\n" . self::trim_to( $summary, $left );
			}
		} else {
			$text = self::trim_to( '' !== $summary ? $title . "\n\n" . $summary : $title, $room );
		}
		return array(
			'data' => array(
				'account'      => (string) $acc['id'],
				'content'      => $text,
				'hashtags'     => $tags,
				'link'         => $url,
				'image_url'    => 'instagram' === $net ? $image : '',
				'scheduled_at' => '',
			),
		);
	}

	/**
	 * Make the drafts.
	 *
	 * @param int      $post_id     Article id.
	 * @param string[] $account_ids Chosen account ids.
	 * @param bool     $ai          Ask the owner's AI provider for the wording.
	 * @return array{made:int,skipped:string[]}|\WP_Error
	 */
	public static function make( int $post_id, array $account_ids, bool $ai ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'post', __( 'Choose a published article.', 'autopotamus' ) );
		}
		$all    = Social::accounts();
		$chosen = array();
		foreach ( $account_ids as $id ) {
			if ( isset( $all[ $id ] ) ) {
				$chosen[ $id ] = $all[ $id ];
			}
		}
		if ( ! $chosen ) {
			return new \WP_Error( 'accounts', __( 'Choose at least one account.', 'autopotamus' ) );
		}
		$title   = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		$summary = trim( wp_trim_words( wp_strip_all_tags( strip_shortcodes( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ) ), 40, '…' ) );
		$url     = (string) get_permalink( $post );
		$image   = (string) get_the_post_thumbnail_url( $post, 'large' );
		$texts   = array();
		if ( $ai ) {
			$res = Abilities::run( 'social_caption', array( 'post_id' => $post_id, 'networks' => array_values( array_unique( array_column( $chosen, 'network' ) ) ) ), 'admin' );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$texts = (array) ( $res['texts'] ?? array() );
		}
		$made    = 0;
		$skipped = array();
		foreach ( $chosen as $acc ) {
			$c = self::compose( $acc, $title, $summary, $url, $image, isset( $texts[ $acc['network'] ] ) ? (string) $texts[ $acc['network'] ] : null );
			if ( isset( $c['skip'] ) ) {
				$skipped[] = $acc['name'] . ': ' . $c['skip'];
				continue;
			}
			$res = Social::save_post( 0, $c['data'] );
			if ( is_wp_error( $res ) ) {
				$skipped[] = $acc['name'] . ': ' . $res->get_error_message();
			} else {
				++$made;
			}
		}
		return array( 'made' => $made, 'skipped' => $skipped );
	}
}
