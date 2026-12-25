<?php
/**
 * Settings tools: what Autopotamus stores (row counts), and settings export and import.
 * An export holds settings only. It never holds API keys, tokens, passwords, contacts, an email address or a user id.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class DataTools {

	public const PLUGIN    = 'autopotamus';
	public const MAX_BYTES = 204800;

	/** Settings that belong to one site or one person and are never exported. */
	private const NOT_EXPORTED = array( 'autopilot_user', 'weekly_email_to' );

	/** Settings that act on the public site or send email: an import never switches them on. */
	private const NEVER_SWITCHED_ON = array( 'autopilot_on', 'autopilot_publish', 'weekly_email_on', 'rev_adverts_on', 'rev_track_on', 'rev_engine_on', 'rev_adsense_on', 'leads_form_on' );

	/**
	 * Tables Autopotamus keeps, by table key.
	 *
	 * @return array<string,string> Table key => label.
	 */
	public static function tables(): array {
		return array(
			'runs'      => __( 'Activity Log', 'autopotamus' ),
			'versions'  => __( 'Saved versions (for Undo)', 'autopotamus' ),
			'approvals' => __( 'Approval Queue', 'autopotamus' ),
			'keywords'  => __( 'Keywords', 'autopotamus' ),
			'offers'    => __( 'Offers', 'autopotamus' ),
			'leads'     => __( 'Leads', 'autopotamus' ),
			'terms'     => __( 'Lists and tags', 'autopotamus' ),
			'term_map'  => __( 'List and tag links', 'autopotamus' ),
			'mail'      => __( 'Email templates and campaigns', 'autopotamus' ),
			'sends'     => __( 'Sending queue', 'autopotamus' ),
			'welcome'   => __( 'Welcome sequence queue', 'autopotamus' ),
			'social'    => __( 'Social posts', 'autopotamus' ),
		);
	}

	/**
	 * Row count for each table; null when the table does not exist yet.
	 *
	 * @return array<string,?int>
	 */
	public static function counts(): array {
		global $wpdb;
		$out = array();
		foreach ( array_keys( self::tables() ) as $key ) {
			$table = Db::table( $key );
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, owner-only screen.
			$out[ $key ] = $found === $table ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, owner-only screen.
		}
		return $out;
	}

	/**
	 * The settings file content.
	 *
	 * @return array{plugin:string,version:string,exported:string,settings:array}
	 */
	public static function export_payload(): array {
		$settings = Settings::get();
		foreach ( self::NOT_EXPORTED as $key ) {
			unset( $settings[ $key ] );
		}
		return array(
			'plugin'   => self::PLUGIN,
			'version'  => AUTOPOTAMUS_VERSION,
			'exported' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'settings' => $settings,
		);
	}

	/**
	 * Read a settings file. Returns the settings found in it, or a WP_Error: size, json, plugin, settings.
	 *
	 * @param string $json File content.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function parse( string $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'size', __( 'The file is larger than 200 KB.', 'autopotamus' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'json', __( 'The file is not valid JSON.', 'autopotamus' ) );
		}
		if ( ( $data['plugin'] ?? '' ) !== self::PLUGIN ) {
			return new \WP_Error( 'plugin', __( 'This is not an Autopotamus settings file.', 'autopotamus' ) );
		}
		if ( empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'settings', __( 'The file holds no settings.', 'autopotamus' ) );
		}
		return $data['settings'];
	}

	/**
	 * Settings to store: the stored settings with the file's known settings laid over them.
	 * Unknown names, site-bound settings and the switches in NEVER_SWITCHED_ON are left out of the file's part.
	 *
	 * @param array<string,mixed> $incoming Settings read from a file.
	 * @return array{0:array<string,mixed>,1:int,2:string[]} New raw settings, how many were applied, names kept off.
	 */
	public static function merge( array $incoming ): array {
		$known   = Settings::defaults();
		$applied = array();
		$kept    = array();
		foreach ( $incoming as $key => $value ) {
			$key = (string) $key;
			if ( ! array_key_exists( $key, $known ) || in_array( $key, self::NOT_EXPORTED, true ) ) {
				continue;
			}
			if ( in_array( $key, self::NEVER_SWITCHED_ON, true ) ) {
				if ( ! empty( $value ) ) {
					$kept[] = $key;
				}
				continue;
			}
			$applied[ $key ] = $value;
		}
		return array( array_merge( Settings::get(), $applied ), count( $applied ), $kept );
	}
}
