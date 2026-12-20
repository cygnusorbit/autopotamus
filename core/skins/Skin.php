<?php
/**
 * Skin composition: token layers for the admin screens.
 *
 * Layer order, later wins: the foundation defaults, then the active skin pack. Density and the owner's own colour choices
 * join as later layers when the skin screen is built (plan 4I).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

defined( 'ABSPATH' ) || exit;

final class Skin {

	/**
	 * Token layers for the current site.
	 */
	public static function layers(): array {
		$layers = array( Tokens::defaults() );
		$pack   = Packs::active();
		if ( null !== $pack ) {
			$layers[] = $pack['tokens'];
		}
		return $layers;
	}

	/**
	 * The token CSS for the admin screens.
	 */
	public static function css(): string {
		return Tokens::css( self::layers() );
	}
}
