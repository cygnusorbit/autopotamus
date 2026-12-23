<?php
/**
 * Custom skins: skins the site owner makes on the Appearance screen. They are data only (a name, tokens and layouts), kept in one option, and pass
 * the same checks as a skin folder before they are saved or shown. Id of a custom skin always starts with "my-".
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

defined( 'ABSPATH' ) || exit;

final class UserSkins {

	public const OPTION   = 'autopotamus_user_skins';
	public const MAX      = 20;
	public const FORMAT   = 'autopotamus-skin';
	public const MAX_JSON = 524288;

	/**
	 * Stored custom skins: id => name, description, tokens, structure, updated.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $row ) {
			$id = (string) $id;
			if ( 0 === strpos( $id, 'my-' ) && is_array( $row ) ) {
				$out[ $id ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Register the stored skins as packs (source "custom"). A stored skin that no longer passes the checks is listed as refused and not loaded.
	 */
	public static function register(): void {
		foreach ( self::all() as $id => $row ) {
			$result = Packs::from_data( self::to_data( $id, $row ) );
			if ( $result['ok'] ) {
				Packs::add( $result['pack'], 'custom' );
			} else {
				Packs::note_errors( 'custom skin ' . $id, $result['errors'] );
			}
		}
	}

	/**
	 * The data of a stored skin in the shape Packs::from_data reads.
	 *
	 * @param string $id  Skin id.
	 * @param array  $row Stored row.
	 */
	private static function to_data( string $id, array $row ): array {
		return array(
			'id'          => $id,
			'name'        => (string) ( $row['name'] ?? '' ),
			'description' => (string) ( $row['description'] ?? '' ),
			'tokens'      => is_array( $row['tokens'] ?? null ) ? $row['tokens'] : array(),
			'layouts'     => Structures::layouts( (string) ( $row['structure'] ?? Structures::DEFAULT ) ),
			'structure'   => (string) ( $row['structure'] ?? Structures::DEFAULT ),
		);
	}

	/**
	 * Make or change a custom skin.
	 *
	 * @param string $id        Existing custom id, or '' for a new skin.
	 * @param string $name      Name.
	 * @param string $desc      Description.
	 * @param array  $tokens    Raw tokens: shared, light, dark.
	 * @param string $structure Structure id.
	 * @return array{ok:bool,id:string,errors:string[]}
	 */
	public static function save( string $id, string $name, string $desc, array $tokens, string $structure ): array {
		$all  = self::all();
		$name = trim( mb_substr( wp_strip_all_tags( $name ), 0, 60 ) );
		$desc = trim( mb_substr( wp_strip_all_tags( $desc ), 0, 200 ) );
		if ( '' === $name ) {
			return self::fail( __( 'Give the skin a name.', 'autopotamus' ) );
		}
		if ( '' !== $id && ! isset( $all[ $id ] ) ) {
			return self::fail( __( 'That skin does not exist.', 'autopotamus' ) );
		}
		if ( '' === $id && count( $all ) >= self::MAX ) {
			/* translators: %d: most custom skins allowed. */
			return self::fail( sprintf( __( 'You can keep %d custom skins. Delete one first.', 'autopotamus' ), self::MAX ) );
		}
		$structure = Structures::has( $structure ) ? $structure : Structures::DEFAULT;
		$clean     = self::clean_tokens( $tokens );
		$new_id    = '' !== $id ? $id : self::new_id( $name, $all );
		$row       = array(
			'name'        => $name,
			'description' => $desc,
			'tokens'      => $clean,
			'structure'   => $structure,
			'updated'     => time(),
		);
		$check     = Packs::from_data( self::to_data( $new_id, $row ) );
		if ( ! $check['ok'] ) {
			return array(
				'ok'     => false,
				'id'     => $new_id,
				'errors' => $check['errors'],
			);
		}
		$all[ $new_id ] = $row;
		update_option( self::OPTION, $all, false );
		return array(
			'ok'     => true,
			'id'     => $new_id,
			'errors' => array(),
		);
	}

	/**
	 * Keep only known, non-empty values of a raw token set. Values are validated by Packs::from_data afterwards.
	 *
	 * @param array $raw Raw tokens.
	 */
	public static function clean_tokens( array $raw ): array {
		$out = Tokens::empty_set();
		foreach ( array( 'shared', 'light', 'dark' ) as $part ) {
			foreach ( is_array( $raw[ $part ] ?? null ) ? $raw[ $part ] : array() as $key => $value ) {
				if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					$out[ $part ][ sanitize_key( (string) $key ) ] = trim( (string) $value );
				}
			}
		}
		return $out;
	}

	/**
	 * A free id for a new skin.
	 *
	 * @param string $name Name.
	 * @param array  $all  Stored skins.
	 */
	private static function new_id( string $name, array $all ): string {
		$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
		$slug = '' !== $slug ? substr( $slug, 0, 28 ) : 'skin';
		$id   = 'my-' . $slug;
		for ( $n = 2; isset( $all[ $id ] ) || null !== Packs::get( $id ); ++$n ) {
			$id = 'my-' . $slug . '-' . $n;
		}
		return $id;
	}

	/**
	 * Copy any skin (built-in or custom) into a new custom skin.
	 *
	 * @param string $source_id Skin to copy.
	 * @return array{ok:bool,id:string,errors:string[]}
	 */
	public static function duplicate( string $source_id ): array {
		$pack = Packs::get( $source_id );
		if ( null === $pack ) {
			return self::fail( __( 'That skin does not exist.', 'autopotamus' ) );
		}
		$mine      = self::all();
		$structure = isset( $mine[ $source_id ]['structure'] ) ? (string) $mine[ $source_id ]['structure'] : self::structure_of( $pack );
		/* translators: %s: skin name. */
		return self::save( '', sprintf( __( 'Copy of %s', 'autopotamus' ), (string) $pack['name'] ), (string) $pack['description'], (array) $pack['tokens'], $structure );
	}

	/**
	 * The structure a pack's layouts match, else classic.
	 *
	 * @param array $pack Pack.
	 */
	private static function structure_of( array $pack ): string {
		foreach ( Structures::all() as $id => $structure ) {
			if ( $structure['layouts'] && $structure['layouts'] == ( $pack['layouts'] ?? array() ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- compares layout arrays by value.
				return (string) $id;
			}
		}
		return Structures::DEFAULT;
	}

	/**
	 * Delete a custom skin.
	 *
	 * @param string $id Skin id.
	 */
	public static function delete( string $id ): bool {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * A skin as a JSON file text (built-in or custom).
	 *
	 * @param string $id Skin id.
	 */
	public static function export( string $id ): string {
		$pack = Packs::get( $id );
		if ( null === $pack ) {
			return '';
		}
		return (string) wp_json_encode(
			array(
				'format'      => self::FORMAT,
				'api'         => Packs::API,
				'name'        => (string) $pack['name'],
				'description' => (string) $pack['description'],
				'structure'   => self::structure_of( $pack ),
				'tokens'      => $pack['tokens'],
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Make a custom skin from a JSON file text made by export(). The id in the file is ignored; the skin gets a new id.
	 *
	 * @param string $json File text.
	 * @return array{ok:bool,id:string,errors:string[]}
	 */
	public static function import( string $json ): array {
		if ( strlen( $json ) > self::MAX_JSON ) {
			return self::fail( __( 'The file is larger than 512 KB.', 'autopotamus' ) );
		}
		$data = json_decode( $json, true, 32 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) ) {
			return self::fail( __( 'That is not an Autopotamus skin file.', 'autopotamus' ) );
		}
		if ( (int) ( $data['api'] ?? 0 ) > Packs::API || (int) ( $data['api'] ?? 0 ) < 1 ) {
			return self::fail( __( 'This skin file needs a newer Autopotamus.', 'autopotamus' ) );
		}
		return self::save( '', (string) ( $data['name'] ?? '' ), (string) ( $data['description'] ?? '' ), is_array( $data['tokens'] ?? null ) ? $data['tokens'] : array(), (string) ( $data['structure'] ?? '' ) );
	}

	/**
	 * One-message failure result.
	 *
	 * @param string $message Message.
	 * @return array{ok:bool,id:string,errors:string[]}
	 */
	private static function fail( string $message ): array {
		return array(
			'ok'     => false,
			'id'     => '',
			'errors' => array( $message ),
		);
	}
}
