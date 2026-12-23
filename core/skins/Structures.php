<?php
/**
 * Page structures a skin can choose. A structure is the frame layout a skin carries plus a name that core CSS follows (data-structure on the page frame).
 * "classic" carries no layout and uses the built-in frame. More structures are added here as data, never as code in a skin.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

use Autopotamus\Core\Layout\Tree;

defined( 'ABSPATH' ) || exit;

final class Structures {

	public const DEFAULT = 'classic';

	/**
	 * The structures: id => label, description and layouts.
	 *
	 * @return array<string,array{label:string,description:string,layouts:array}>
	 */
	public static function all(): array {
		return array(
			self::DEFAULT => array(
				'label'       => __( 'Classic', 'autopotamus' ),
				'description' => __( 'The module column on the left, the screen on the right.', 'autopotamus' ),
				'layouts'     => array(),
			),
			'rail'        => array(
				'label'       => __( 'Rail', 'autopotamus' ),
				'description' => __( 'A slim icon column on the left that opens when you point at it. More room for the screen.', 'autopotamus' ),
				'layouts'     => array( 'frame' => Tree::fallback( 'frame' ) ),
			),
			'top'         => array(
				'label'       => __( 'Top bar', 'autopotamus' ),
				'description' => __( 'The module menu as one bar across the top, the screen below it at full width. On a phone it is the usual column.', 'autopotamus' ),
				'layouts'     => array( 'frame' => Tree::fallback( 'frame' ) ),
			),
			'right'       => array(
				'label'       => __( 'Right column', 'autopotamus' ),
				'description' => __( 'The module column on the right of the screen. On a phone it stays on top.', 'autopotamus' ),
				'layouts'     => array( 'frame' => self::main_before_sidebar( Tree::fallback( 'frame' ) ) ),
			),
		);
	}

	/**
	 * The frame with the main region placed before the sidebar region.
	 *
	 * @param array $tree Frame tree.
	 */
	private static function main_before_sidebar( array $tree ): array {
		$by_region = array();
		foreach ( $tree['children'] as $child ) {
			$by_region[ (string) ( $child['region'] ?? '' ) ] = $child;
		}
		$tree['children'] = array_values( array_filter( array( $by_region['header'] ?? null, $by_region['main'] ?? null, $by_region['sidebar'] ?? null ) ) );
		return $tree;
	}

	/**
	 * Layouts of a structure; unknown ids give the classic one.
	 *
	 * @param string $id Structure id.
	 * @return array<string,array>
	 */
	public static function layouts( string $id ): array {
		$all = self::all();
		return $all[ $id ]['layouts'] ?? $all[ self::DEFAULT ]['layouts'];
	}

	/**
	 * Whether an id is a known structure.
	 *
	 * @param string $id Structure id.
	 */
	public static function has( string $id ): bool {
		return isset( self::all()[ $id ] );
	}
}
