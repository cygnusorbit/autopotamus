<?php
/**
 * MCP and Abilities: registers the abilities the owner switched on with the WordPress Abilities API, so an MCP server (the free WordPress MCP Adapter) can offer them to AI agents.
 * Everything is private until switched on. A call runs through Abilities::run with source 'mcp', so permission, the pause switch, the log and the Approval Queue still apply.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Mcp {

	public const OPTION   = 'autopotamus_mcp_exposed';
	public const CATEGORY = 'autopotamus';

	/**
	 * Hook registration. The hooks only fire on a site that has the Abilities API (WordPress 6.9 or newer).
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ) );
	}

	/**
	 * Ability ids the owner switched on.
	 *
	 * @return string[]
	 */
	public static function exposed(): array {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id ) {
			if ( is_string( $id ) && preg_match( '/^[a-z][a-z0-9_]{1,40}$/', $id ) ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Save the switched-on ids. Unknown ids are dropped.
	 *
	 * @param string[] $ids Ability ids.
	 */
	public static function save( array $ids ): void {
		$known = array_keys( Abilities::all() );
		$keep  = array();
		foreach ( $ids as $id ) {
			if ( is_string( $id ) && in_array( $id, $known, true ) ) {
				$keep[] = $id;
			}
		}
		update_option( self::OPTION, array_values( array_unique( $keep ) ), false );
	}

	/**
	 * The name WordPress knows an ability by: namespace/name with hyphens.
	 *
	 * @param string $id Our ability id.
	 */
	public static function name_for( string $id ): string {
		return 'autopotamus/' . str_replace( '_', '-', $id );
	}

	/**
	 * What this site can do today.
	 *
	 * @return array{api:bool,adapter:bool,endpoint:string}
	 */
	public static function status(): array {
		return array(
			'api'      => function_exists( 'wp_register_ability' ),
			'adapter'  => class_exists( '\WP\MCP\Core\McpAdapter' ),
			'endpoint' => rest_url( 'mcp/mcp-adapter-default-server' ),
		);
	}

	/**
	 * Register our ability category.
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) || ! self::exposed() ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Autopotamus', 'autopotamus' ),
				'description' => __( 'SEO, content and lead actions from Autopotamus.', 'autopotamus' ),
			)
		);
	}

	/**
	 * Register the switched-on abilities as public.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$defs = Abilities::all();
		foreach ( self::exposed() as $id ) {
			if ( ! isset( $defs[ $id ] ) ) {
				continue;
			}
			$def  = $defs[ $id ];
			$area = $def['area'];
			wp_register_ability(
				self::name_for( $id ),
				array(
					'label'               => $def['label'],
					/* translators: 1: action name, 2: risk level (low, medium or high). */
					'description'         => sprintf( __( 'Autopotamus: %1$s. Risk: %2$s. Medium and high risk requests wait for the site owner to approve them, unless the owner let agents publish their own drafts under set conditions.', 'autopotamus' ), $def['label'], $def['risk'] ),
					'category'            => self::CATEGORY,
					'input_schema'        => $def['schema'] ?? array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
					'execute_callback'    => static function ( $input = null ) use ( $id ) {
						return Abilities::run( $id, is_array( $input ) ? $input : array(), 'mcp' );
					},
					'permission_callback' => static function () use ( $area ): bool {
						return Caps::can( $area );
					},
					'meta'                => array(
						'public' => true,
						'mcp'    => array( 'public' => true ),
					),
				)
			);
		}
	}
}
