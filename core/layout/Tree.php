<?php
/**
 * Layout tree schema. One format for packs, the renderer and (later) the Designer.
 *
 * Node types: page > region > row > column > row/component ... ; component is a leaf.
 * A region or column has mode 'grid' (default) or 'free'. Children of a free container carry a frame.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Layout;

defined( 'ABSPATH' ) || exit;

final class Tree {

	public const REGIONS   = array( 'header', 'sidebar', 'main', 'aside', 'footer' );
	/** Screens a layout can describe. P133 has the page frame; later phases add more. */
	public const SLOTS     = array( 'frame' );
	public const SCREEN_RE = '/^screen-[a-z0-9_]{1,40}$/';
	public const MAX_DEPTH = 8;
	public const MAX_NODES = 500;
	public const DEVICES   = array( 'desktop', 'tablet', 'mobile' );

	private const KEYS     = array( 'id', 'type', 'label', 'region', 'mode', 'span', 'component', 'props', 'frame', 'hide', 'device', 'children' );
	private const CHILDREN = array(
		'page'      => array( 'region' ),
		'region'    => array( 'row', 'component' ),
		'row'       => array( 'column' ),
		'column'    => array( 'row', 'component' ),
		'component' => array(),
	);

	/**
	 * Validate a tree.
	 *
	 * @param mixed      $tree  Decoded JSON.
	 * @param array|null $known Known component names, or null to skip that check.
	 * @return array{ok:bool,errors:string[]}
	 */
	public static function validate( $tree, ?array $known = null ): array {
		$errors = array();
		$ids    = array();
		$count  = 0;
		if ( ! is_array( $tree ) ) {
			return array(
				'ok'     => false,
				'errors' => array( 'layout must be an object' ),
			);
		}
		self::walk( $tree, 0, null, null, $ids, $count, $errors, $known );
		return array(
			'ok'     => empty( $errors ),
			'errors' => $errors,
		);
	}

	/**
	 * Walk one node and its children.
	 *
	 * @param array       $node        Node.
	 * @param int         $depth       Depth (page is 0).
	 * @param string|null $parent_type Parent node type.
	 * @param string|null $parent_mode Parent layout mode.
	 * @param array       $ids         Seen ids.
	 * @param int         $count       Node counter.
	 * @param array       $errors      Collected errors.
	 * @param array|null  $known       Known components.
	 */
	private static function walk( array $node, int $depth, ?string $parent_type, ?string $parent_mode, array &$ids, int &$count, array &$errors, ?array $known ): void {
		++$count;
		$id = isset( $node['id'] ) && is_string( $node['id'] ) ? $node['id'] : '';
		if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) ) {
			$errors[] = 'node #' . $count . ': invalid or missing id';
			$id       = '#' . $count;
		} elseif ( isset( $ids[ $id ] ) ) {
			$errors[] = $id . ': duplicate id';
		}
		$ids[ $id ] = true;

		if ( $count > self::MAX_NODES ) {
			$errors[] = 'layout has more than ' . self::MAX_NODES . ' nodes';
			return;
		}
		if ( $depth > self::MAX_DEPTH ) {
			$errors[] = $id . ': nested deeper than ' . self::MAX_DEPTH . ' levels';
			return;
		}
		foreach ( array_keys( $node ) as $key ) {
			if ( ! in_array( $key, self::KEYS, true ) ) {
				$errors[] = $id . ': unknown key "' . $key . '"';
			}
		}
		$type = isset( $node['type'] ) && is_string( $node['type'] ) ? $node['type'] : '';
		if ( ! isset( self::CHILDREN[ $type ] ) ) {
			$errors[] = $id . ': unknown type';
			return;
		}
		if ( null === $parent_type && 'page' !== $type ) {
			$errors[] = $id . ': root must be a page';
		}
		if ( null !== $parent_type && ! in_array( $type, self::CHILDREN[ $parent_type ], true ) ) {
			$errors[] = $id . ': a ' . $type . ' cannot sit inside a ' . $parent_type;
		}

		self::check_fields( $node, $id, $type, $parent_mode, $errors, $known );

		$children = $node['children'] ?? array();
		if ( ! is_array( $children ) || ( $children && array_keys( $children ) !== range( 0, count( $children ) - 1 ) ) ) {
			$errors[] = $id . ': children must be a list';
			return;
		}
		if ( 'component' === $type && $children ) {
			$errors[] = $id . ': a component cannot have children';
			return;
		}
		$mode = self::mode_of( $node );
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) ) {
				$errors[] = $id . ': child is not an object';
				continue;
			}
			self::walk( $child, $depth + 1, $type, $mode, $ids, $count, $errors, $known );
		}
	}

	/**
	 * Layout mode of a container node.
	 *
	 * @param array $node Node.
	 */
	public static function mode_of( array $node ): string {
		return isset( $node['mode'] ) && 'free' === $node['mode'] ? 'free' : 'grid';
	}

	/**
	 * Check the fields that depend on the node type.
	 */
	private static function check_fields( array $node, string $id, string $type, ?string $parent_mode, array &$errors, ?array $known ): void {
		if ( 'region' === $type && ( ! isset( $node['region'] ) || ! in_array( $node['region'], self::REGIONS, true ) ) ) {
			$errors[] = $id . ': region must be one of ' . implode( ', ', self::REGIONS );
		}
		if ( isset( $node['region'] ) && 'region' !== $type ) {
			$errors[] = $id . ': "region" only belongs on a region';
		}
		if ( isset( $node['mode'] ) ) {
			if ( ! in_array( $type, array( 'region', 'column' ), true ) ) {
				$errors[] = $id . ': "mode" only belongs on a region or column';
			} elseif ( ! in_array( $node['mode'], array( 'grid', 'free' ), true ) ) {
				$errors[] = $id . ': mode must be grid or free';
			}
		}
		if ( isset( $node['span'] ) ) {
			if ( 'column' !== $type ) {
				$errors[] = $id . ': "span" only belongs on a column';
			} elseif ( ! self::span_ok( $node['span'] ) ) {
				$errors[] = $id . ': span must be 1-12 or {desktop,tablet,mobile} of 1-12';
			}
		}
		if ( 'component' === $type ) {
			$name = $node['component'] ?? '';
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z0-9_]+\.[a-z0-9_]+$/', $name ) ) {
				$errors[] = $id . ': component needs a name like "shell.nav"';
			} elseif ( null !== $known && ! in_array( $name, $known, true ) ) {
				$errors[] = $id . ': unknown component "' . $name . '"';
			}
		} elseif ( isset( $node['component'] ) ) {
			$errors[] = $id . ': "component" only belongs on a component';
		}
		if ( isset( $node['props'] ) ) {
			if ( 'component' !== $type || ! self::props_ok( $node['props'] ) ) {
				$errors[] = $id . ': props must be scalar values on a component';
			}
		}
		if ( 'free' === $parent_mode && in_array( $type, array( 'row', 'component' ), true ) ) {
			if ( ! isset( $node['frame'] ) || ! self::frame_ok( $node['frame'] ) ) {
				$errors[] = $id . ': children of a free container need a frame {x,y,w,h,z}';
			}
		} elseif ( isset( $node['frame'] ) ) {
			$errors[] = $id . ': "frame" only belongs inside a free container';
		}
		if ( isset( $node['hide'] ) ) {
			$hide = $node['hide'];
			if ( ! is_array( $hide ) ) {
				$errors[] = $id . ': hide must be an object';
			} else {
				foreach ( $hide as $device => $value ) {
					if ( ! in_array( $device, self::DEVICES, true ) || ! is_bool( $value ) ) {
						$errors[] = $id . ': hide takes desktop, tablet, mobile as true/false';
					}
				}
			}
		}
		if ( isset( $node['device'] ) ) {
			self::check_device( $node['device'], $id, $parent_mode, $errors );
		}
		if ( isset( $node['label'] ) && ( ! is_string( $node['label'] ) || strlen( $node['label'] ) > 60 ) ) {
			$errors[] = $id . ': label must be text of 60 characters or fewer';
		}
	}

	/**
	 * Per-device overrides (tablet, mobile): frame and span only.
	 *
	 * @param mixed $device      Value of the "device" key.
	 * @param string $id         Node id.
	 * @param string|null $parent_mode Parent mode.
	 * @param array $errors      Errors.
	 */
	private static function check_device( $device, string $id, ?string $parent_mode, array &$errors ): void {
		if ( ! is_array( $device ) ) {
			$errors[] = $id . ': device must be an object';
			return;
		}
		foreach ( $device as $name => $override ) {
			if ( ! in_array( $name, array( 'tablet', 'mobile' ), true ) || ! is_array( $override ) ) {
				$errors[] = $id . ': device takes tablet and mobile objects';
				continue;
			}
			foreach ( $override as $key => $value ) {
				if ( 'frame' === $key && 'free' === $parent_mode && self::frame_ok( $value ) ) {
					continue;
				}
				if ( 'span' === $key && self::span_ok( $value ) ) {
					continue;
				}
				$errors[] = $id . ': device.' . $name . '.' . $key . ' is not allowed here';
			}
		}
	}

	/**
	 * Column span: int 1-12 or per-device ints.
	 *
	 * @param mixed $span Span value.
	 */
	public static function span_ok( $span ): bool {
		if ( is_int( $span ) ) {
			return $span >= 1 && $span <= 12;
		}
		if ( ! is_array( $span ) || ! $span ) {
			return false;
		}
		foreach ( $span as $device => $value ) {
			if ( ! in_array( $device, self::DEVICES, true ) || ! is_int( $value ) || $value < 1 || $value > 12 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Frame: ints x,y (0-4000), w,h (1-4000), z (0-999).
	 *
	 * @param mixed $frame Frame value.
	 */
	public static function frame_ok( $frame ): bool {
		if ( ! is_array( $frame ) || 5 !== count( $frame ) || array_diff_key( array_flip( array( 'x', 'y', 'w', 'h', 'z' ) ), $frame ) ) {
			return false;
		}
		foreach ( array( 'x', 'y' ) as $key ) {
			if ( ! is_int( $frame[ $key ] ) || $frame[ $key ] < 0 || $frame[ $key ] > 4000 ) {
				return false;
			}
		}
		foreach ( array( 'w', 'h' ) as $key ) {
			if ( ! is_int( $frame[ $key ] ) || $frame[ $key ] < 1 || $frame[ $key ] > 4000 ) {
				return false;
			}
		}
		return is_int( $frame['z'] ) && $frame['z'] >= 0 && $frame['z'] <= 999;
	}

	/**
	 * Props: short keys, scalar values.
	 *
	 * @param mixed $props Props value.
	 */
	private static function props_ok( $props ): bool {
		if ( ! is_array( $props ) ) {
			return false;
		}
		foreach ( $props as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9_]{1,30}$/', $key ) ) {
				return false;
			}
			if ( ! is_scalar( $value ) || ( is_string( $value ) && strlen( $value ) > 500 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a name is a slot: the frame, or a screen ("screen-<id>").
	 *
	 * @param string $slot Slot id.
	 */
	public static function is_slot( string $slot ): bool {
		return in_array( $slot, self::SLOTS, true ) || 1 === preg_match( self::SCREEN_RE, $slot );
	}

	/**
	 * Built-in layout used when a skin has none for a slot. The "frame" slot is the classic page frame (header bar, module column, title, screen).
	 *
	 * @param string $slot Slot id.
	 */
	public static function fallback( string $slot ): array {
		if ( 1 === preg_match( self::SCREEN_RE, $slot ) ) {
			$items = array();
			foreach ( Screens::blocks( substr( $slot, 7 ) ) as $i => $name ) {
				$items[] = array(
					'id'        => 'b' . ( $i + 1 ),
					'type'      => 'component',
					'component' => $name,
				);
			}
			return array(
				'id'       => 'page',
				'type'     => 'page',
				'children' => array(
					array(
						'id'       => 'body',
						'type'     => 'region',
						'region'   => 'main',
						'children' => $items,
					),
				),
			);
		}
		if ( 'frame' !== $slot ) {
			return array(
				'id'       => 'page',
				'type'     => 'page',
				'children' => array(),
			);
		}
		return array(
			'id'       => 'page',
			'type'     => 'page',
			'children' => array(
				array(
					'id'       => 'hdr',
					'type'     => 'region',
					'region'   => 'header',
					'children' => array(
						array(
							'id'        => 'hdr-bar',
							'type'      => 'component',
							'component' => 'shell.bar',
						),
					),
				),
				array(
					'id'       => 'side',
					'type'     => 'region',
					'region'   => 'sidebar',
					'children' => array(
						array(
							'id'        => 'side-nav',
							'type'      => 'component',
							'component' => 'shell.nav',
						),
					),
				),
				array(
					'id'       => 'main',
					'type'     => 'region',
					'region'   => 'main',
					'children' => array(
						array(
							'id'        => 'main-title',
							'type'      => 'component',
							'component' => 'shell.title',
						),
						array(
							'id'        => 'main-screen',
							'type'      => 'component',
							'component' => 'shell.screen',
						),
					),
				),
			),
		);
	}
}
