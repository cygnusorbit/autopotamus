<?php
/**
 * The one layout renderer for the admin screens, ported from DocuKnow core/layout/Renderer.php (plan 4I). A layout tree (see Tree) places named
 * components (see Components); every skin's structure is drawn by this renderer. Per-node sizes and frames are emitted as scoped CSS rules, never as inline style attributes.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Layout;

use Autopotamus\Core\Skins\Packs;

defined( 'ABSPATH' ) || exit;

final class Renderer {

	/**
	 * Render a slot (for example "frame") with the active skin's layout. The parts are escaped by the components; the scoped CSS rules come first, in one style element.
	 *
	 * @param string $slot Slot id.
	 * @param array  $ctx  Render context for the components.
	 */
	public static function slot( string $slot, array $ctx = array() ): string {
		$slot  = Tree::is_slot( $slot ) ? $slot : 'frame';
		$css   = array();
		$html  = self::render( Packs::layout_for( $slot ), array_merge( $ctx, array( 'slot' => $slot ) ), $css );
		$rules = $css ? '<style id="ap-lay-css-' . esc_attr( $slot ) . '">' . implode( '', $css ) . '</style>' : '';
		return $rules . '<div class="ap-lay ap-lay--' . esc_attr( $slot ) . '" data-ap-slot="' . esc_attr( $slot ) . '">' . $html . '</div>';
	}

	/**
	 * Render a validated tree. Scoped CSS rules are collected in $css.
	 *
	 * @param array $tree Layout tree.
	 * @param array $ctx  Render context.
	 * @param array $css  Collected CSS rules (by reference).
	 */
	public static function render( array $tree, array $ctx = array(), array &$css = array() ): string {
		return self::node( $tree, $ctx, $css, 'grid' );
	}

	/**
	 * Render one node.
	 *
	 * @param array  $node        Node.
	 * @param array  $ctx         Render context.
	 * @param array  $css         CSS rules.
	 * @param string $parent_mode Parent layout mode.
	 */
	private static function node( array $node, array $ctx, array &$css, string $parent_mode ): string {
		$type = (string) ( $node['type'] ?? '' );
		$id   = (string) ( $node['id'] ?? '' );
		if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) ) {
			return '';
		}
		$classes = array( 'ap-lay-n-' . $id ) + array();
		foreach ( (array) ( $node['hide'] ?? array() ) as $device => $hidden ) {
			if ( true === $hidden && in_array( $device, Tree::DEVICES, true ) ) {
				$classes[] = 'ap-lay-hide-' . $device;
			}
		}

		switch ( $type ) {
			case 'page':
				return '<div class="' . esc_attr( implode( ' ', array_merge( array( 'ap-lay-page' ), $classes ) ) ) . '">' . self::children( $node, $ctx, $css, 'grid' ) . '</div>';

			case 'region':
				return self::container( $node, $ctx, $css, 'region', $classes );

			case 'row':
				$inner = self::children( $node, $ctx, $css, 'grid' );
				return '<div class="' . esc_attr( implode( ' ', array_merge( array( 'ap-lay-row' ), $classes ) ) ) . '">' . $inner . '</div>';

			case 'column':
				self::span_rule( $node, $id, $css );
				return self::container( $node, $ctx, $css, 'column', $classes );

			case 'component':
				$name = (string) ( $node['component'] ?? '' );
				$html = Components::render( $name, (array) ( $node['props'] ?? array() ), $ctx );
				if ( '' === $html ) {
					return '';
				}
				return '<div class="' . esc_attr( implode( ' ', array_merge( array( 'ap-lay-comp', 'ap-lay-comp--' . str_replace( '.', '-', $name ) ), $classes ) ) ) . '">' . $html . '</div>';
		}
		return '';
	}

	/**
	 * Region or column: grid children flow normally, free children are placed by frame.
	 */
	private static function container( array $node, array $ctx, array &$css, string $kind, array $classes ): string {
		$id    = (string) $node['id'];
		$mode  = Tree::mode_of( $node );
		$attrs = '';
		if ( 'region' === $kind ) {
			$name = in_array( $node['region'] ?? '', Tree::REGIONS, true ) ? (string) $node['region'] : 'main';
			$tags = array(
				'header'  => 'header',
				'sidebar' => 'aside',
				'aside'   => 'aside',
				'footer'  => 'footer',
				'main'    => 'main',
			);
			$is_frame = 'frame' === ( $ctx['slot'] ?? '' );
			$tag      = ( 'main' === $name && ! $is_frame ) ? 'div' : ( $tags[ $name ] ?? 'div' );
			$classes = array_merge( array( 'ap-lay-region', 'ap-lay-region--' . $name ), $classes );
			if ( 'main' === $name && $is_frame ) {
				// The frame's main region is the page: the existing page styles (.ap-page) apply to it.
				$classes[] = 'ap-page';
				$attrs     = ' id="ap-main"';
			}
		} else {
			$tag     = 'div';
			$classes = array_merge( array( 'ap-lay-col' ), $classes );
		}

		if ( 'free' === $mode ) {
			$inner     = self::free_children( $node, $ctx, $css );
			$classes[] = 'ap-lay-free';
			if ( ! self::has_mobile_frames( $node ) ) {
				$classes[] = 'ap-lay-free--stack';
			}
			$css[ 'h-' . $id ] = '.ap-lay-n-' . $id . '{--ap-lay-free-h:' . self::free_height( $node ) . '}';
		} else {
			$inner = self::children( $node, $ctx, $css, 'grid' );
		}
		if ( '' === trim( $inner ) ) {
			return '';
		}
		return '<' . $tag . ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attrs . '>' . $inner . '</' . $tag . '>';
	}

	/**
	 * Render children in order.
	 */
	private static function children( array $node, array $ctx, array &$css, string $mode ): string {
		$html = '';
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( is_array( $child ) ) {
				$html .= self::node( $child, $ctx, $css, $mode );
			}
		}
		return $html;
	}

	/**
	 * Free children: sorted by layer (z) so reading order and keyboard order follow the layers.
	 */
	private static function free_children( array $node, array $ctx, array &$css ): string {
		$children = array_values(
			array_filter(
				(array) ( $node['children'] ?? array() ),
				static function ( $child ): bool {
					return is_array( $child ) && isset( $child['frame'] ) && Tree::frame_ok( $child['frame'] );
				}
			)
		);
		usort(
			$children,
			static function ( array $a, array $b ): int {
				return $a['frame']['z'] <=> $b['frame']['z'];
			}
		);
		$html = '';
		foreach ( $children as $child ) {
			$id = (string) ( $child['id'] ?? '' );
			if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) ) {
				continue;
			}
			$css[ 'f-' . $id ] = self::frame_rule( $child, $id );
			$html             .= '<div class="ap-lay-free__item ap-lay-f-' . esc_attr( $id ) . '">' . self::node( $child, $ctx, $css, 'free' ) . '</div>';
		}
		return $html;
	}

	/**
	 * CSS variables for a free item: desktop frame plus tablet and mobile overrides (ints only).
	 */
	private static function frame_rule( array $child, string $id ): string {
		$decl = self::frame_vars( $child['frame'], '' );
		foreach ( array(
			'tablet' => '-t',
			'mobile' => '-m',
		) as $device => $suffix ) {
			$frame = $child['device'][ $device ]['frame'] ?? null;
			if ( null !== $frame && Tree::frame_ok( $frame ) ) {
				$decl .= self::frame_vars( $frame, $suffix );
			}
		}
		return '.ap-lay-f-' . $id . '{' . $decl . '}';
	}

	/**
	 * Frame to CSS variables.
	 *
	 * @param array  $frame  Validated frame.
	 * @param string $suffix '' desktop, '-t' tablet, '-m' mobile.
	 */
	private static function frame_vars( array $frame, string $suffix ): string {
		$out = '';
		foreach ( array( 'x', 'y', 'w', 'h', 'z' ) as $key ) {
			$out .= '--' . $key . $suffix . ':' . (int) $frame[ $key ] . ';';
		}
		return $out;
	}

	/**
	 * Whether any child has a mobile frame (otherwise the canvas stacks on phones).
	 */
	private static function has_mobile_frames( array $node ): bool {
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( is_array( $child ) && isset( $child['device']['mobile']['frame'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Height of a free canvas: the lowest bottom edge of its children.
	 */
	private static function free_height( array $node ): int {
		$height = 0;
		foreach ( (array) ( $node['children'] ?? array() ) as $child ) {
			if ( is_array( $child ) && isset( $child['frame'] ) && Tree::frame_ok( $child['frame'] ) ) {
				$height = max( $height, (int) $child['frame']['y'] + (int) $child['frame']['h'] );
			}
		}
		return $height;
	}

	/**
	 * Column span rule: desktop, tablet (inherits desktop), mobile (defaults to full width).
	 */
	private static function span_rule( array $node, string $id, array &$css ): void {
		if ( ! isset( $node['span'] ) ) {
			return;
		}
		$span = $node['span'];
		if ( is_int( $span ) ) {
			$span = array( 'desktop' => $span );
		}
		if ( ! is_array( $span ) ) {
			return;
		}
		$map  = array(
			'desktop' => '--ap-lay-span-d',
			'tablet'  => '--ap-lay-span-t',
			'mobile'  => '--ap-lay-span-m',
		);
		$decl = '';
		foreach ( $map as $device => $var ) {
			$value = $span[ $device ] ?? ( $node['device'][ $device ]['span'] ?? null );
			if ( is_int( $value ) && $value >= 1 && $value <= 12 ) {
				$decl .= $var . ':' . $value . ';';
			}
		}
		if ( '' !== $decl ) {
			$css[ 's-' . $id ] = '.ap-lay-n-' . $id . '{' . $decl . '}';
		}
	}
}
