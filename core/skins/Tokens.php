<?php
/**
 * Skin tokens: the defaults of the foundation skin "Mint", validation and CSS output.
 *
 * Ported from DocuKnow core/Tokens.php (plan 4I). Variables use the shared --wee- prefix and are scoped to .ap-admin.
 * A token set has the shape array( 'shared' => [k=>v], 'light' => [k=>v], 'dark' => [k=>v] ). Layers merge in order, later wins.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

defined( 'ABSPATH' ) || exit;

final class Tokens {

	public const SCOPE = '.ap-admin';

	/**
	 * Empty token set.
	 */
	public static function empty_set(): array {
		return array(
			'shared' => array(),
			'light'  => array(),
			'dark'   => array(),
		);
	}

	/**
	 * Non-colour tokens. Compact density is the default.
	 */
	public static function shared_defaults(): array {
		return array(
			'font'          => 'theme',
			'space'         => '4px',
			'radius'        => '8px',
			'radius-sm'     => '4px',
			'radius-md'     => '8px',
			'radius-lg'     => '12px',
			'fs-xs'         => '11px',
			'fs-sm'         => '12px',
			'fs-md'         => '13px',
			'fs-base'       => '14px',
			'fs-body'       => '14px',
			'fs-lg'         => '16px',
			'fs-xl'         => '18px',
			'fs-2xl'        => '20px',
			'fs-3xl'        => '24px',
			'fw-normal'     => '400',
			'fw-medium'     => '500',
			'fw-semibold'   => '600',
			'fw-bold'       => '700',
			'motion'        => '150ms',
			'shadow-sm'     => '0 1px 2px rgba(16,24,40,.05)',
			'control-h'     => '38px',
			'control-h-sm'  => '28px',
			'control-h-lg'  => '40px',
			'control-px'    => '14px',
			'control-fs'    => '13px',
			'control-gap'   => '6px',
			'badge-h'       => '24px',
			'badge-h-sm'    => '20px',
			'badge-px'      => '7px',
			'card-header-h' => '48px',
			'card-px'       => '16px',
			'card-py'       => '12px',
			'card-pad'      => '16px',
			'gap'           => '12px',
			'field-gap'     => '8px',
			'table-head-h'  => '36px',
			'table-cell-px' => '12px',
			'table-cell-py' => '8px',
			'table-edge-px' => '16px',
			'sidebar-w'     => '280px',
			'content-w'     => '760px',
			'content-max'   => '1280px',
			'stat-min-w'    => '180px',
			'chart-h'       => '200px',
		);
	}

	/**
	 * Roomier spacing for people who switch Compact spacing off on the Appearance screen (the spacing used before Compact became the default).
	 */
	public static function comfortable(): array {
		return array(
			'card-header-h' => '56px',
			'card-px'       => '20px',
			'card-py'       => '16px',
			'card-pad'      => '20px',
			'gap'           => '16px',
			'field-gap'     => '13px',
			'table-head-h'  => '40px',
			'table-cell-px' => '16px',
			'table-cell-py' => '12px',
			'table-edge-px' => '20px',
		);
	}

	/**
	 * Light palette. Primary purple #7f3f98 (the DocuKnow logo colour); the link colour is a darker purple for contrast.
	 */
	public static function light_defaults(): array {
		return array(
			'color-background'           => '#ffffff',
			'color-foreground'           => '#344054',
			'color-card'                 => '#ffffff',
			'color-card-foreground'      => '#344054',
			'color-muted'                => '#faf7fc',
			'color-muted-foreground'     => '#667085',
			'color-secondary'            => '#ffffff',
			'color-secondary-foreground' => '#344054',
			'color-accent'               => '#f6f0f9',
			'color-accent-foreground'    => '#5e2d73',
			'color-primary'              => '#7f3f98',
			'color-primary-foreground'   => '#ffffff',
			'color-primary-hover'        => '#6a3380',
			'color-link'                 => '#6b3483',
			'color-border'               => '#efe9f4',
			'color-input'                => '#d5cddc',
			'color-ring'                 => '#7f3f98',
			'color-destructive'          => '#dc2626',
			'color-badge-new'            => '#15803d',
			'color-badge-fixed'          => '#b45309',
			'color-badge-improved'       => '#027a48',
			'color-badge-removed'        => '#dc2626',
			'color-badge-primary-bg'     => '#f7f1fa',
			'color-badge-primary-border' => '#e3cfec',
			'color-badge-primary-fg'     => '#5e2d73',
			'color-tag-bg'               => '#f1e6f6',
			'color-tag-border'           => '#d8bde6',
			'color-tag-fg'               => '#5a2b6e',
			'color-pricing-highlight'    => '#7f3f98',
			'color-chart-1'              => '#7f3f98',
			'color-chart-2'              => '#0891b2',
			'color-chart-3'              => '#b45309',
			'color-chart-4'              => '#1e40af',
			'color-chart-5'              => '#be185d',
			'color-chart-6'              => '#1f2937',
			'color-module-dashboard'     => '#7f3f98',
			'color-module-content'       => '#7f3f98',
			'color-module-social'        => '#be185d',
			'color-module-revenue'       => '#b45309',
			'color-module-seo'           => '#0e7490',
			'color-module-autopilot'     => '#0369a1',
			'color-module-leads'         => '#15803d',
			'color-module-ai'            => '#4338ca',
			'color-module-settings'      => '#475569',
			'color-sidebar'               => '#212121',
			'color-sidebar-foreground'    => '#d4d4dc',
			'color-sidebar-muted'         => '#a0a0b0',
			'color-sidebar-active'        => 'rgba(255,255,255,.14)',
			'color-sidebar-hover'         => 'rgba(255,255,255,.07)',
			'color-sidebar-border'        => 'rgba(255,255,255,.1)',
			'color-sidebar-sub'           => 'rgba(0,0,0,.15)',
			'color-sidebar-pill'          => 'rgba(255,255,255,.05)',
			'color-success'              => '#027a48',
			'color-success-bg'           => '#ecfdf3',
			'color-success-border'       => '#abefc6',
			'color-warning'              => '#b45309',
			'color-warning-bg'           => '#fffaeb',
			'color-warning-border'       => '#fedf89',
			'color-danger'               => '#b42318',
			'color-danger-bg'            => '#fef3f2',
			'color-danger-border'        => '#fecdca',
			'color-info'                 => '#1d4ed8',
			'color-info-bg'              => '#eff6ff',
			'color-info-border'          => '#bfdbfe',
		);
	}

	/**
	 * Dark palette.
	 */
	public static function dark_defaults(): array {
		return array(
			'color-background'           => '#09090b',
			'color-foreground'           => '#fafafa',
			'color-card'                 => '#09090b',
			'color-card-foreground'      => '#fafafa',
			'color-muted'                => '#18181b',
			'color-muted-foreground'     => '#a1a1aa',
			'color-secondary'            => '#27272a',
			'color-secondary-foreground' => '#fafafa',
			'color-accent'               => '#27272a',
			'color-accent-foreground'    => '#fafafa',
			'color-primary'              => '#9b57b4',
			'color-primary-foreground'   => '#ffffff',
			'color-primary-hover'        => '#8a49a2',
			'color-link'                 => '#d2aee1',
			'color-border'               => '#27272a',
			'color-input'                => '#27272a',
			'color-ring'                 => '#b57fcb',
			'color-destructive'          => '#f87171',
			'color-badge-new'            => '#4ade80',
			'color-badge-fixed'          => '#fbbf24',
			'color-badge-improved'       => '#32d583',
			'color-badge-removed'        => '#f87171',
			'color-badge-primary-bg'     => 'rgba(155,87,180,.18)',
			'color-badge-primary-border' => 'rgba(155,87,180,.35)',
			'color-badge-primary-fg'     => '#d2aee1',
			'color-tag-bg'               => 'rgba(155,87,180,.2)',
			'color-tag-border'           => 'rgba(155,87,180,.45)',
			'color-tag-fg'               => '#d2aee1',
			'color-pricing-highlight'    => '#9b57b4',
			'color-chart-1'              => '#b57fcb',
			'color-chart-2'              => '#2dd4bf',
			'color-chart-3'              => '#fbbf24',
			'color-chart-4'              => '#60a5fa',
			'color-chart-5'              => '#fb7185',
			'color-chart-6'              => '#e2e8f0',
			'color-module-dashboard'     => '#b57fcb',
			'color-module-content'       => '#b57fcb',
			'color-module-social'        => '#fb7185',
			'color-module-revenue'       => '#fbbf24',
			'color-module-seo'           => '#2dd4bf',
			'color-module-autopilot'     => '#38bdf8',
			'color-module-leads'         => '#4ade80',
			'color-module-ai'            => '#a5b4fc',
			'color-module-settings'      => '#94a3b8',
			'color-sidebar'               => '#141416',
			'color-sidebar-foreground'    => '#d4d4dc',
			'color-sidebar-muted'         => '#a0a0b0',
			'color-sidebar-active'        => 'rgba(255,255,255,.14)',
			'color-sidebar-hover'         => 'rgba(255,255,255,.07)',
			'color-sidebar-border'        => 'rgba(255,255,255,.1)',
			'color-sidebar-sub'           => 'rgba(0,0,0,.15)',
			'color-sidebar-pill'          => 'rgba(255,255,255,.05)',
			'color-success'              => '#32d583',
			'color-success-bg'           => '#0b2a1d',
			'color-success-border'       => '#14532d',
			'color-warning'              => '#fbbf24',
			'color-warning-bg'           => '#2b1d05',
			'color-warning-border'       => '#78350f',
			'color-danger'               => '#f87171',
			'color-danger-bg'            => '#2d0f0f',
			'color-danger-border'        => '#7f1d1d',
			'color-info'                 => '#60a5fa',
			'color-info-bg'              => '#0b1f3a',
			'color-info-border'          => '#1e3a8a',
		);
	}

	/**
	 * Full defaults as one token set.
	 */
	public static function defaults(): array {
		return array(
			'shared' => self::shared_defaults(),
			'light'  => self::light_defaults(),
			'dark'   => self::dark_defaults(),
		);
	}

	/**
	 * Names of all colour tokens.
	 */
	public static function color_keys(): array {
		return array_keys( self::light_defaults() );
	}

	/**
	 * CSS font stack for a font choice. "theme" follows the WordPress admin font.
	 *
	 * @param string $key Font choice.
	 */
	public static function font_stack( string $key ): string {
		$system = 'ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif';
		switch ( $key ) {
			case 'inter':
				return '"Inter",' . $system;
			case 'system':
				return $system;
			case 'serif':
				return 'Georgia,"Times New Roman",Times,serif';
			case 'mono':
				return 'ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace';
			default:
				return 'inherit';
		}
	}

	/**
	 * Validate and normalise one colour. Returns '' when invalid.
	 *
	 * @param mixed $value Raw value (hex, rgb(), rgba(), hsl(), hsla()).
	 */
	public static function sanitize_color( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$v = strtolower( trim( (string) $value ) );
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $v ) ) {
			return $v;
		}
		$alpha = '(?:\s*[,\/]\s*(?:0|1|0?\.\d+|\d{1,3}%))?';
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})' . $alpha . '\s*\)$/', $v, $m ) ) {
			return ( $m[1] <= 255 && $m[2] <= 255 && $m[3] <= 255 ) ? $v : '';
		}
		if ( preg_match( '/^hsla?\(\s*(\d{1,3}(?:\.\d+)?)(?:deg)?\s*[, ]\s*(\d{1,3}(?:\.\d+)?)%\s*[, ]\s*(\d{1,3}(?:\.\d+)?)%' . $alpha . '\s*\)$/', $v, $m ) ) {
			return ( $m[1] <= 360 && $m[2] <= 100 && $m[3] <= 100 ) ? $v : '';
		}
		return '';
	}

	/**
	 * Validate a non-colour token value. Returns '' when invalid.
	 *
	 * @param string $key   Token name.
	 * @param mixed  $value Raw value.
	 */
	private static function shared_value( string $key, $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 'font' === $key ) {
			return in_array( $value, array( 'theme', 'inter', 'system', 'serif', 'mono' ), true ) ? $value : '';
		}
		if ( 0 === strpos( $key, 'fw-' ) ) {
			return preg_match( '/^[1-9]00$/', $value ) ? $value : '';
		}
		if ( 'motion' === $key ) {
			return preg_match( '/^\d{1,4}ms$/', $value ) ? $value : '';
		}
		if ( 'shadow-sm' === $key ) {
			return preg_match( '/^(?:none|0 \d{1,2}px \d{1,3}px rgba\(\d{1,3},\s?\d{1,3},\s?\d{1,3},\s?(?:0|1|0?\.\d{1,2})\))$/', $value ) ? $value : '';
		}
		return preg_match( '/^\d{1,4}(?:\.\d{1,2})?(?:px|rem)$/', $value ) ? $value : '';
	}

	/**
	 * Sanitize a token set read from a pack file. Unknown names and invalid values are reported, never used.
	 *
	 * @param mixed $raw Raw token set.
	 * @return array{set:array,errors:string[]}
	 */
	public static function sanitize_set( $raw ): array {
		$errors = array();
		$set    = self::empty_set();
		if ( ! is_array( $raw ) ) {
			return array(
				'set'    => $set,
				'errors' => $errors,
			);
		}
		$allowed = array_keys( self::shared_defaults() );
		$shared  = isset( $raw['shared'] ) && is_array( $raw['shared'] ) ? $raw['shared'] : array();
		foreach ( $shared as $key => $value ) {
			$key = (string) $key;
			if ( ! in_array( $key, $allowed, true ) ) {
				$errors[] = 'tokens.shared.' . $key . ': unknown token';
				continue;
			}
			if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
				continue;
			}
			$clean = self::shared_value( $key, $value );
			if ( '' === $clean ) {
				$errors[] = 'tokens.shared.' . $key . ': invalid value';
				continue;
			}
			$set['shared'][ $key ] = $clean;
		}
		foreach ( array( 'light', 'dark' ) as $scheme ) {
			$colors = isset( $raw[ $scheme ] ) && is_array( $raw[ $scheme ] ) ? $raw[ $scheme ] : array();
			foreach ( $colors as $key => $value ) {
				$key = (string) $key;
				if ( ! in_array( $key, self::color_keys(), true ) ) {
					$errors[] = 'tokens.' . $scheme . '.' . $key . ': unknown token';
					continue;
				}
				if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
					continue;
				}
				$clean = self::sanitize_color( $value );
				if ( '' === $clean ) {
					$errors[] = 'tokens.' . $scheme . '.' . $key . ': invalid colour';
					continue;
				}
				$set[ $scheme ][ $key ] = $clean;
			}
		}
		return array(
			'set'    => $set,
			'errors' => $errors,
		);
	}

	/**
	 * Merge layers into one flat map for a scheme.
	 *
	 * @param array  $layers Token sets, later wins.
	 * @param string $scheme 'light' or 'dark'.
	 */
	public static function resolve( array $layers, string $scheme ): array {
		$out = array();
		foreach ( $layers as $layer ) {
			$out = array_merge( $out, (array) ( $layer['shared'] ?? array() ), (array) ( $layer[ $scheme ] ?? array() ) );
		}
		return $out;
	}

	/**
	 * CSS variables for all layers: the light set on the scope, then only what differs for dark on [data-scheme="dark"].
	 *
	 * @param array $layers Token sets.
	 */
	public static function css( array $layers ): string {
		$light = self::resolve( $layers, 'light' );
		$dark  = self::resolve( $layers, 'dark' );
		$out   = self::SCOPE . '{' . self::decl( $light ) . self::aliases() . '}';
		$only  = array_diff_assoc( $dark, $light );
		if ( $only ) {
			$out .= self::SCOPE . '[data-scheme="dark"]{' . self::decl( $only ) . '}';
		}
		$out .= self::SCOPE . '[data-density="comfortable"]{' . self::decl( self::comfortable() ) . '}';
		return $out;
	}

	/**
	 * Component aliases built only from the tokens above (no new colours).
	 */
	private static function aliases(): string {
		return '--wee-toggle-on:var(--wee-color-primary);--wee-toggle-off:var(--wee-color-input);--wee-toggle-thumb:var(--wee-color-background);--wee-table-head-bg:var(--wee-color-muted);--wee-table-row-hover:var(--wee-color-accent);';
	}

	/**
	 * Turn a flat map into CSS declarations.
	 *
	 * @param array $vars Token map.
	 */
	private static function decl( array $vars ): string {
		$css = '';
		foreach ( $vars as $key => $value ) {
			$value = 'font' === $key ? self::font_stack( (string) $value ) : (string) $value;
			$css  .= '--wee-' . $key . ':' . str_replace( array( ';', '{', '}', '<', '>' ), '', $value ) . ';';
		}
		return $css;
	}
}
