<?php
/**
 * Switches for the Core modules that can be turned off. Everything is on until the owner turns a module off.
 * Off hides the module's screens and stops its public or scheduled work. Nothing is deleted.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class CoreModules {

	public const OPTION = 'autopotamus_modules_off';

	/**
	 * Module ids that can be turned off, with a short name and what off does.
	 *
	 * @return array<string,array{name:string,desc:string}>
	 */
	public static function switchable(): array {
		return array(
			'social'    => array(
				'name' => __( 'Social Media', 'autopotamus' ),
				'desc' => __( 'Accounts, posts, calendar and repurposing. Off stops scheduled posting.', 'autopotamus' ),
			),
			'revenue'   => array(
				'name' => __( 'Revenue Manager', 'autopotamus' ),
				'desc' => __( 'Offers, adverts and AdSense. Off stops adverts and AdSense output on your public pages.', 'autopotamus' ),
			),
			'seo'       => array(
				'name' => __( 'SEO Manager', 'autopotamus' ),
				'desc' => __( 'Keyword Vault, audits, Search Console, rank tracker and redirects. Off stops the Search Console sync and your redirects.', 'autopotamus' ),
			),
			'autopilot' => array(
				'name' => __( 'Autopilot', 'autopotamus' ),
				'desc' => __( 'The daily automatic article requests. Off stops them.', 'autopotamus' ),
			),
			'leads'     => array(
				'name' => __( 'Leads', 'autopotamus' ),
				'desc' => __( 'Sign-up forms, inbox, contacts and campaigns. Off removes the sign-up form from your pages. The email send queue and the unsubscribe page keep working so nobody is left unable to unsubscribe.', 'autopotamus' ),
			),
		);
	}

	/**
	 * Ids only, with no translated text, so this is safe to call before WordPress loads translations.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array( 'social', 'revenue', 'seo', 'autopilot', 'leads' );
	}

	/**
	 * Module ids switched off.
	 *
	 * @return string[]
	 */
	public static function off(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id ) {
			if ( is_string( $id ) && in_array( $id, self::ids(), true ) ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a module is on. Modules that cannot be turned off are always on.
	 *
	 * @param string $id Module (menu group) id.
	 */
	public static function is_on( string $id ): bool {
		return ! in_array( $id, self::off(), true );
	}

	/**
	 * Save which modules are on. Unknown ids are ignored.
	 *
	 * @param string[] $on_ids Switchable ids that are on.
	 */
	public static function save( array $on_ids ): void {
		$off = array();
		foreach ( self::ids() as $id ) {
			if ( ! in_array( $id, $on_ids, true ) ) {
				$off[] = $id;
			}
		}
		update_option( self::OPTION, $off, true );
	}
}
