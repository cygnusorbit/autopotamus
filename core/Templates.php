<?php
/**
 * Writing templates: saved extra instructions the owner can add to an AI Writer run. Stored in one option, at most MAX entries.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Templates {

	public const OPTION    = 'autopotamus_templates';
	public const MAX       = 20;
	public const NAME_MAX  = 60;
	public const TEXT_MAX  = 1000;

	/**
	 * All templates, id => array( name, text ).
	 *
	 * @return array<string,array{name:string,text:string}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $row ) {
			if ( is_array( $row ) && isset( $row['name'], $row['text'] ) && is_string( $row['name'] ) && is_string( $row['text'] ) && '' !== sanitize_key( (string) $id ) ) {
				$out[ sanitize_key( (string) $id ) ] = array(
					'name' => $row['name'],
					'text' => $row['text'],
				);
			}
		}
		return $out;
	}

	/**
	 * One template, or null.
	 *
	 * @param string $id Template id.
	 * @return array{name:string,text:string}|null
	 */
	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Add a template (empty id) or change one.
	 *
	 * @param string $id   Existing id, or an empty string for a new template.
	 * @param string $name Name, shown in lists.
	 * @param string $text Extra instructions.
	 * @return string|\WP_Error The id.
	 */
	public static function save( string $id, string $name, string $text ) {
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, self::NAME_MAX ) );
		$text = trim( mb_substr( sanitize_textarea_field( $text ), 0, self::TEXT_MAX ) );
		if ( '' === $name || '' === $text ) {
			return new \WP_Error( 'autopotamus_template', __( 'Enter a name and the instructions.', 'autopotamus' ) );
		}
		$all = self::all();
		if ( '' === $id ) {
			if ( count( $all ) >= self::MAX ) {
				/* translators: %d: most templates. */
				return new \WP_Error( 'autopotamus_template', sprintf( __( 'You can keep up to %d templates. Delete one first.', 'autopotamus' ), self::MAX ) );
			}
			$id = 't' . strtolower( wp_generate_password( 8, false, false ) );
		} elseif ( ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'autopotamus_template', __( 'That template no longer exists.', 'autopotamus' ) );
		}
		$all[ $id ] = array(
			'name' => $name,
			'text' => $text,
		);
		update_option( self::OPTION, $all, false );
		return $id;
	}

	/**
	 * Delete a template.
	 *
	 * @param string $id Template id.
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
	 * The sentence added to a prompt for a template, or an empty string when the template does not exist.
	 *
	 * @param string $id Template id.
	 */
	public static function prompt_part( string $id ): string {
		$row = self::get( $id );
		return $row ? 'Also follow these extra instructions from the site owner: ' . $row['text'] : '';
	}
}
