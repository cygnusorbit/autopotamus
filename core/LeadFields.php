<?php
/**
 * Custom fields of contacts: the definitions (label, type, choices) are kept in one option, the values as JSON on each contact.
 * Types: text, number, date, select, radio.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class LeadFields {

	public const OPTION    = 'autopotamus_lead_fields';
	public const MAX       = 20;
	public const LABEL_MAX = 60;
	public const CHOICES   = 20;
	public const CHOICE_MAX = 60;
	public const VALUE_MAX = 191;

	/**
	 * The field types.
	 *
	 * @return array<string,string>
	 */
	public static function types(): array {
		return array(
			'text'   => __( 'Text', 'autopotamus' ),
			'number' => __( 'Number', 'autopotamus' ),
			'date'   => __( 'Date', 'autopotamus' ),
			'select' => __( 'Select (drop-down)', 'autopotamus' ),
			'radio'  => __( 'Radio (pick one)', 'autopotamus' ),
		);
	}

	/**
	 * All field definitions: slug to label, type and choices.
	 *
	 * @return array<string,array{label:string,type:string,options:string[]}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $slug => $def ) {
			if ( is_string( $slug ) && is_array( $def ) && isset( $def['label'], $def['type'] ) && isset( self::types()[ $def['type'] ] ) ) {
				$out[ $slug ] = array(
					'label'   => (string) $def['label'],
					'type'    => (string) $def['type'],
					'options' => isset( $def['options'] ) && is_array( $def['options'] ) ? array_map( 'strval', $def['options'] ) : array(),
				);
			}
		}
		return $out;
	}

	/**
	 * Add a field. Returns its slug, or a WP_Error: label, type, choices, limit.
	 *
	 * @param string $label   Label.
	 * @param string $type    Type.
	 * @param string $choices One choice per line (select and radio).
	 * @return string|\WP_Error
	 */
	public static function add( string $label, string $type, string $choices ) {
		$label = Leads::cut( trim( sanitize_text_field( $label ) ), self::LABEL_MAX );
		if ( '' === $label ) {
			return new \WP_Error( 'label', __( 'Please type a label.', 'autopotamus' ) );
		}
		if ( ! isset( self::types()[ $type ] ) ) {
			return new \WP_Error( 'type', __( 'Unknown type.', 'autopotamus' ) );
		}
		$all = self::all();
		if ( count( $all ) >= self::MAX ) {
			return new \WP_Error( 'limit', __( 'The limit of 20 fields is reached. Delete one first.', 'autopotamus' ) );
		}
		$options = array();
		if ( 'select' === $type || 'radio' === $type ) {
			foreach ( preg_split( '/\r\n|\r|\n/', $choices ) as $line ) {
				$line = Leads::cut( trim( sanitize_text_field( $line ) ), self::CHOICE_MAX );
				if ( '' !== $line && ! in_array( $line, $options, true ) ) {
					$options[] = $line;
				}
			}
			$options = array_slice( $options, 0, self::CHOICES );
			if ( count( $options ) < 2 ) {
				return new \WP_Error( 'choices', __( 'Type at least two choices, one on each line.', 'autopotamus' ) );
			}
		}
		$base = str_replace( '-', '_', sanitize_title( $label ) );
		$base = '' !== $base ? substr( $base, 0, 36 ) : 'field';
		$slug = $base;
		for ( $i = 2; isset( $all[ $slug ] ); $i++ ) {
			$slug = $base . '_' . $i;
		}
		$all[ $slug ] = array( 'label' => $label, 'type' => $type, 'options' => $options );
		update_option( self::OPTION, $all, false );
		return $slug;
	}

	/**
	 * Delete a field definition. Values already saved on contacts stay but are no longer shown.
	 *
	 * @param string $slug Field slug.
	 */
	public static function delete( string $slug ): bool {
		$all = self::all();
		if ( ! isset( $all[ $slug ] ) ) {
			return false;
		}
		unset( $all[ $slug ] );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Keep only valid, non-empty values for defined fields.
	 *
	 * @param array $raw Slug to typed value.
	 * @return array<string,string>
	 */
	public static function clean_values( array $raw ): array {
		$out = array();
		foreach ( self::all() as $slug => $def ) {
			$value = isset( $raw[ $slug ] ) && is_scalar( $raw[ $slug ] ) ? Leads::cut( trim( sanitize_text_field( (string) $raw[ $slug ] ) ), self::VALUE_MAX ) : '';
			if ( '' === $value ) {
				continue;
			}
			if ( 'number' === $def['type'] && ! is_numeric( $value ) ) {
				continue;
			}
			if ( 'date' === $def['type'] ) {
				$parts = explode( '-', $value );
				if ( 3 !== count( $parts ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
					continue;
				}
			}
			if ( in_array( $def['type'], array( 'select', 'radio' ), true ) && ! in_array( $value, $def['options'], true ) ) {
				continue;
			}
			$out[ $slug ] = $value;
		}
		return $out;
	}
}
