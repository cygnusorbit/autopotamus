<?php
/**
 * Adverts: groups (offers with a weight each) and slots (where a group shows). Stored in one option. Pure helpers choose the offer and place the markup.
 * Plan 4F: decisions are per page and time period (cache-safe), nothing is hidden after loading, no cloaking.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Adverts {

	public const OPTION     = 'autopotamus_adverts';
	public const MAX_GROUPS = 20;
	public const MAX_SLOTS  = 20;
	public const MAX_ITEMS  = 50;
	public const ROTATE     = 21600;

	/**
	 * Hook registration: the public output (see AdvertOutput).
	 */
	public static function init(): void {
		AdvertOutput::init();
	}

	/**
	 * Where a slot can show.
	 *
	 * @return array<string,string>
	 */
	public static function places(): array {
		return array(
			'after_paragraph' => __( 'After a paragraph', 'autopotamus' ),
			'end_of_post'     => __( 'At the end of the post', 'autopotamus' ),
			'shortcode'       => __( 'Only where I put the shortcode', 'autopotamus' ),
		);
	}

	/**
	 * Stored data, checked.
	 *
	 * @return array{groups:array<string,array>,slots:array<string,array>}
	 */
	private static function data(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$groups = array();
		foreach ( is_array( $stored['groups'] ?? null ) ? $stored['groups'] : array() as $id => $g ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $g ) || ! isset( $g['name'] ) || ! is_string( $g['name'] ) ) {
				continue;
			}
			$items = array();
			foreach ( is_array( $g['items'] ?? null ) ? $g['items'] : array() as $offer_id => $weight ) {
				if ( (int) $offer_id > 0 && (int) $weight > 0 ) {
					$items[ (int) $offer_id ] = min( 100, (int) $weight );
				}
			}
			$groups[ $id ] = array(
				'name'  => $g['name'],
				'items' => $items,
			);
		}
		$slots = array();
		foreach ( is_array( $stored['slots'] ?? null ) ? $stored['slots'] : array() as $id => $sl ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $sl ) || ! isset( $sl['name'], $sl['place'], $sl['group'] ) || ! is_string( $sl['name'] ) || ! isset( self::places()[ (string) $sl['place'] ] ) ) {
				continue;
			}
			$slots[ $id ] = array(
				'name'  => $sl['name'],
				'place' => (string) $sl['place'],
				'para'  => max( 1, min( 20, (int) ( $sl['para'] ?? 3 ) ) ),
				'group' => sanitize_key( (string) $sl['group'] ),
				'on'    => empty( $sl['on'] ) ? 0 : 1,
			);
		}
		return array(
			'groups' => $groups,
			'slots'  => $slots,
		);
	}

	/**
	 * Groups: id => array( name, items: offer id => weight ).
	 *
	 * @return array<string,array{name:string,items:array<int,int>}>
	 */
	public static function groups(): array {
		return self::data()['groups'];
	}

	/**
	 * Slots: id => array( name, place, para, group, on ).
	 *
	 * @return array<string,array{name:string,place:string,para:int,group:string,on:int}>
	 */
	public static function slots(): array {
		return self::data()['slots'];
	}

	/**
	 * Add (empty id) or change a group.
	 *
	 * @param string       $id    Group id, or empty for a new group.
	 * @param string       $name  Name.
	 * @param array<int,int> $items Offer id => weight (1 to 100).
	 * @return string|\WP_Error The id.
	 */
	public static function save_group( string $id, string $name, array $items ) {
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, 60 ) );
		if ( '' === $name ) {
			return new \WP_Error( 'autopotamus_advert', __( 'Enter a name for the group.', 'autopotamus' ) );
		}
		$clean = array();
		foreach ( $items as $offer_id => $weight ) {
			$offer_id = (int) $offer_id;
			$weight   = max( 1, min( 100, (int) $weight ) );
			if ( $offer_id > 0 && Offers::get( $offer_id ) ) {
				$clean[ $offer_id ] = $weight;
			}
		}
		if ( ! $clean ) {
			return new \WP_Error( 'autopotamus_advert', __( 'Switch on at least one offer for the group.', 'autopotamus' ) );
		}
		if ( count( $clean ) > self::MAX_ITEMS ) {
			/* translators: %d: most offers in a group. */
			return new \WP_Error( 'autopotamus_advert', sprintf( __( 'A group can hold up to %d offers.', 'autopotamus' ), self::MAX_ITEMS ) );
		}
		$data = self::data();
		if ( '' === $id ) {
			if ( count( $data['groups'] ) >= self::MAX_GROUPS ) {
				/* translators: %d: most groups. */
				return new \WP_Error( 'autopotamus_advert', sprintf( __( 'You can keep up to %d groups. Delete one first.', 'autopotamus' ), self::MAX_GROUPS ) );
			}
			$id = 'g' . strtolower( wp_generate_password( 8, false, false ) );
		} elseif ( ! isset( $data['groups'][ $id ] ) ) {
			return new \WP_Error( 'autopotamus_advert', __( 'That group no longer exists.', 'autopotamus' ) );
		}
		$data['groups'][ $id ] = array(
			'name'  => $name,
			'items' => $clean,
		);
		update_option( self::OPTION, $data, false );
		return $id;
	}

	/**
	 * Delete a group that no slot uses.
	 *
	 * @param string $id Group id.
	 * @return true|\WP_Error
	 */
	public static function delete_group( string $id ) {
		$data = self::data();
		if ( ! isset( $data['groups'][ $id ] ) ) {
			return new \WP_Error( 'autopotamus_advert', __( 'That group no longer exists.', 'autopotamus' ) );
		}
		foreach ( $data['slots'] as $slot ) {
			if ( $slot['group'] === $id ) {
				/* translators: %s: slot name. */
				return new \WP_Error( 'autopotamus_advert', sprintf( __( 'The slot "%s" uses this group. Change or delete that slot first.', 'autopotamus' ), $slot['name'] ) );
			}
		}
		unset( $data['groups'][ $id ] );
		update_option( self::OPTION, $data, false );
		return true;
	}

	/**
	 * Add (empty id) or change a slot.
	 *
	 * @param string $id Slot id, or empty for a new slot.
	 * @param array  $in name, place, para, group, on.
	 * @return string|\WP_Error The id.
	 */
	public static function save_slot( string $id, array $in ) {
		$data  = self::data();
		$name  = trim( mb_substr( sanitize_text_field( isset( $in['name'] ) && is_scalar( $in['name'] ) ? (string) $in['name'] : '' ), 0, 60 ) );
		$place = isset( $in['place'] ) && is_scalar( $in['place'] ) ? (string) $in['place'] : '';
		$group = isset( $in['group'] ) && is_scalar( $in['group'] ) ? sanitize_key( (string) $in['group'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'autopotamus_advert', __( 'Enter a name for the slot.', 'autopotamus' ) );
		}
		if ( ! isset( self::places()[ $place ] ) ) {
			return new \WP_Error( 'autopotamus_advert', __( 'Choose where the slot shows.', 'autopotamus' ) );
		}
		if ( ! isset( $data['groups'][ $group ] ) ) {
			return new \WP_Error( 'autopotamus_advert', __( 'Choose a group. Make one on the Groups view first.', 'autopotamus' ) );
		}
		if ( '' === $id ) {
			if ( count( $data['slots'] ) >= self::MAX_SLOTS ) {
				/* translators: %d: most slots. */
				return new \WP_Error( 'autopotamus_advert', sprintf( __( 'You can keep up to %d slots. Delete one first.', 'autopotamus' ), self::MAX_SLOTS ) );
			}
			$id = 's' . strtolower( wp_generate_password( 8, false, false ) );
		} elseif ( ! isset( $data['slots'][ $id ] ) ) {
			return new \WP_Error( 'autopotamus_advert', __( 'That slot no longer exists.', 'autopotamus' ) );
		}
		$data['slots'][ $id ] = array(
			'name'  => $name,
			'place' => $place,
			'para'  => max( 1, min( 20, absint( $in['para'] ?? 3 ) ) ),
			'group' => $group,
			'on'    => empty( $in['on'] ) ? 0 : 1,
		);
		update_option( self::OPTION, $data, false );
		return $id;
	}

	/**
	 * Delete a slot.
	 *
	 * @param string $id Slot id.
	 */
	public static function delete_slot( string $id ): bool {
		$data = self::data();
		if ( ! isset( $data['slots'][ $id ] ) ) {
			return false;
		}
		unset( $data['slots'][ $id ] );
		update_option( self::OPTION, $data, false );
		return true;
	}

	/**
	 * Choose one offer id by weight. The same seed always gives the same answer, so a page looks the same for everyone in a time period.
	 *
	 * @param array<int,int> $weights Offer id => weight.
	 * @param string         $seed    Text that stays the same for one page, slot and time period.
	 * @return int Offer id, or 0 when nothing can be chosen.
	 */
	public static function pick( array $weights, string $seed ): int {
		$weights = array_filter( array_map( 'intval', $weights ), static function ( int $w ): bool {
			return $w > 0;
		} );
		$total = array_sum( $weights );
		if ( $total < 1 ) {
			return 0;
		}
		$point = (int) sprintf( '%u', crc32( $seed ) ) % $total;
		foreach ( $weights as $offer_id => $weight ) {
			if ( $point < $weight ) {
				return (int) $offer_id;
			}
			$point -= $weight;
		}
		return 0;
	}

	/**
	 * Put markup after the Nth closing paragraph tag. When the text has fewer paragraphs the text is returned unchanged.
	 *
	 * @param string $content Post content.
	 * @param int    $n       Paragraph number from 1.
	 * @param string $html    Markup to insert.
	 */
	public static function insert_after_paragraph( string $content, int $n, string $html ): string {
		if ( $n < 1 || '' === $html || ! preg_match_all( '/<\/p>/i', $content, $found, PREG_OFFSET_CAPTURE ) || count( $found[0] ) < $n ) {
			return $content;
		}
		$at = $found[0][ $n - 1 ][1] + 4;
		return substr( $content, 0, $at ) . $html . substr( $content, $at );
	}
}
