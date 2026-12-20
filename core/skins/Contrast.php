<?php
/**
 * Contrast checks for skins (WCAG 2.x). A skin is refused when a required pair of colours is too close, in light or in dark.
 * A semi-transparent colour is measured as it looks: a transparent background over the card, a transparent text colour over its background.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

defined( 'ABSPATH' ) || exit;

final class Contrast {

	public const MIN_TEXT           = 4.5;
	public const MIN_UI             = 3.0;
	public const MIN_CHART_DISTANCE = 10.0;

	/**
	 * Colour-blindness matrices (Machado et al., full severity) applied to linear RGB.
	 */
	private const CVD = array(
		'protan' => array(
			array( 0.152286, 1.052583, -0.204868 ),
			array( 0.114503, 0.786281, 0.099216 ),
			array( -0.003882, -0.048116, 1.051998 ),
		),
		'deutan' => array(
			array( 0.367322, 0.860646, -0.227968 ),
			array( 0.280085, 0.672501, 0.047413 ),
			array( -0.011820, 0.042940, 0.968881 ),
		),
		'tritan' => array(
			array( 1.255528, -0.076749, -0.178779 ),
			array( -0.078411, 0.930809, 0.147602 ),
			array( 0.004733, 0.691367, 0.303900 ),
		),
	);

	/**
	 * Checked pairs: foreground token, background token (without the "color-" prefix), minimum ratio, required (true) or advice only, label.
	 *
	 * @return array<int,array{0:string,1:string,2:float,3:bool,4:string}>
	 */
	public static function pairs(): array {
		$t     = self::MIN_TEXT;
		$pairs = array(
			array( 'foreground', 'background', $t, true, __( 'Body text on the page', 'autopotamus' ) ),
			array( 'card-foreground', 'card', $t, true, __( 'Text on cards', 'autopotamus' ) ),
			array( 'muted-foreground', 'background', $t, true, __( 'Quiet text on the page', 'autopotamus' ) ),
			array( 'muted-foreground', 'muted', $t, true, __( 'Quiet text on a tinted area', 'autopotamus' ) ),
			array( 'muted-foreground', 'card', $t, true, __( 'Quiet text on cards', 'autopotamus' ) ),
			array( 'secondary-foreground', 'secondary', $t, true, __( 'Text on secondary buttons', 'autopotamus' ) ),
			array( 'accent-foreground', 'accent', $t, true, __( 'Text on highlighted rows', 'autopotamus' ) ),
			array( 'primary-foreground', 'primary', $t, true, __( 'Text on primary buttons', 'autopotamus' ) ),
			array( 'primary-foreground', 'primary-hover', $t, true, __( 'Text on primary buttons when hovered', 'autopotamus' ) ),
			array( 'link', 'background', $t, true, __( 'Links on the page', 'autopotamus' ) ),
			array( 'link', 'card', $t, true, __( 'Links on cards', 'autopotamus' ) ),
			array( 'link', 'muted', $t, true, __( 'Links on a tinted area', 'autopotamus' ) ),
			array( 'destructive', 'background', $t, true, __( 'Error text on the page', 'autopotamus' ) ),
			array( 'destructive', 'card', $t, true, __( 'Error text on cards', 'autopotamus' ) ),
			array( 'badge-primary-fg', 'badge-primary-bg', $t, true, __( 'Badge text', 'autopotamus' ) ),
			array( 'tag-fg', 'tag-bg', $t, true, __( 'Tag text', 'autopotamus' ) ),
			array( 'success', 'success-bg', $t, true, __( 'Success text', 'autopotamus' ) ),
			array( 'warning', 'warning-bg', $t, true, __( 'Warning text', 'autopotamus' ) ),
			array( 'danger', 'danger-bg', $t, true, __( 'Danger text', 'autopotamus' ) ),
			array( 'info', 'info-bg', $t, true, __( 'Information text', 'autopotamus' ) ),
		);
		for ( $i = 1; $i <= 6; $i++ ) {
			/* translators: %d: chart colour number, 1 to 6. */
			$pairs[] = array( 'chart-' . $i, 'card', self::MIN_UI, true, sprintf( __( 'Chart colour %d against the card', 'autopotamus' ), $i ) );
		}
		foreach ( array( 'dashboard', 'content', 'social', 'revenue', 'seo', 'autopilot', 'leads', 'ai', 'settings' ) as $module ) {
			/* translators: %s: module id, for example seo. */
			$pairs[] = array( 'module-' . $module, 'card', self::MIN_UI, false, sprintf( __( 'Module colour (%s) against the card', 'autopotamus' ), $module ) );
		}
		$pairs[] = array( 'input', 'background', self::MIN_UI, false, __( 'Form field border', 'autopotamus' ) );
		$pairs[] = array( 'ring', 'background', self::MIN_UI, false, __( 'Focus ring', 'autopotamus' ) );
		return $pairs;
	}

	/**
	 * Parse a colour (hex, rgb(), hsl()) into red, green, blue and alpha, each 0 to 1. Null when it cannot be read.
	 *
	 * @param string $value Colour text.
	 * @return float[]|null
	 */
	public static function parse_rgba( string $value ): ?array {
		$c = strtolower( trim( $value ) );
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $c, $m ) ) {
			$h = $m[1];
			if ( strlen( $h ) <= 4 ) {
				$h = (string) preg_replace( '/(.)/', '$1$1', $h );
			}
			$alpha = 8 === strlen( $h ) ? hexdec( substr( $h, 6, 2 ) ) / 255 : 1.0;
			return array( (float) ( hexdec( substr( $h, 0, 2 ) ) / 255 ), (float) ( hexdec( substr( $h, 2, 2 ) ) / 255 ), (float) ( hexdec( substr( $h, 4, 2 ) ) / 255 ), (float) $alpha );
		}
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})(?:\s*[,\/]\s*([0-9.]+%?))?\s*\)$/', $c, $m ) ) {
			$alpha = isset( $m[4] ) ? self::alpha( $m[4] ) : 1.0;
			return array( min( 255, (int) $m[1] ) / 255, min( 255, (int) $m[2] ) / 255, min( 255, (int) $m[3] ) / 255, min( 1.0, $alpha ) );
		}
		if ( preg_match( '/^hsla?\(\s*(\d{1,3}(?:\.\d+)?)(?:deg)?\s*[, ]\s*(\d{1,3}(?:\.\d+)?)%\s*[, ]\s*(\d{1,3}(?:\.\d+)?)%(?:\s*[,\/]\s*([0-9.]+%?))?\s*\)$/', $c, $m ) ) {
			$alpha = isset( $m[4] ) ? self::alpha( $m[4] ) : 1.0;
			$rgb   = self::hsl( (float) $m[1], min( 100.0, (float) $m[2] ) / 100, min( 100.0, (float) $m[3] ) / 100 );
			return array( $rgb[0], $rgb[1], $rgb[2], min( 1.0, $alpha ) );
		}
		return null;
	}

	/**
	 * Parse an opaque colour into red, green, blue from 0 to 1. Null when it cannot be read or has transparency.
	 *
	 * @param string $value Colour text.
	 * @return float[]|null
	 */
	public static function parse( string $value ): ?array {
		$c = self::parse_rgba( $value );
		return ( null === $c || $c[3] < 1 ) ? null : array( $c[0], $c[1], $c[2] );
	}

	/**
	 * Alpha text ("0.5" or "50%") as 0 to 1.
	 *
	 * @param string $text Alpha text.
	 */
	private static function alpha( string $text ): float {
		return '%' === substr( $text, -1 ) ? (float) $text / 100 : (float) $text;
	}

	/**
	 * Hue, saturation and lightness to red, green, blue.
	 *
	 * @param float $h Hue in degrees.
	 * @param float $s Saturation 0 to 1.
	 * @param float $l Lightness 0 to 1.
	 * @return float[]
	 */
	private static function hsl( float $h, float $s, float $l ): array {
		$h = fmod( $h, 360.0 ) / 360;
		$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p = 2 * $l - $q;
		$f = static function ( float $t ) use ( $p, $q ): float {
			if ( $t < 0 ) {
				$t += 1;
			}
			if ( $t > 1 ) {
				$t -= 1;
			}
			if ( $t < 1 / 6 ) {
				return $p + ( $q - $p ) * 6 * $t;
			}
			if ( $t < 1 / 2 ) {
				return $q;
			}
			if ( $t < 2 / 3 ) {
				return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
			}
			return $p;
		};
		return array( $f( $h + 1 / 3 ), $f( $h ), $f( $h - 1 / 3 ) );
	}

	/**
	 * One channel to linear light.
	 *
	 * @param float $c Channel 0 to 1.
	 */
	private static function linear( float $c ): float {
		return $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}

	/**
	 * One linear channel back to the screen value, kept inside 0 to 1.
	 *
	 * @param float $c Linear channel.
	 */
	private static function encode( float $c ): float {
		$c = max( 0.0, $c );
		$v = $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow( $c, 1 / 2.4 ) - 0.055;
		return min( 1.0, max( 0.0, $v ) );
	}

	/**
	 * Relative luminance.
	 *
	 * @param float[] $rgb Colour.
	 */
	private static function luminance( array $rgb ): float {
		return 0.2126 * self::linear( $rgb[0] ) + 0.7152 * self::linear( $rgb[1] ) + 0.0722 * self::linear( $rgb[2] );
	}

	/**
	 * Contrast ratio of two opaque colours, 1 to 21. Null when either cannot be read or has transparency.
	 *
	 * @param string $a First colour.
	 * @param string $b Second colour.
	 */
	public static function ratio( string $a, string $b ): ?float {
		$x = self::parse( $a );
		$y = self::parse( $b );
		return ( null === $x || null === $y ) ? null : self::ratio_rgb( $x, $y );
	}

	/**
	 * Contrast ratio of two opaque colours given as numbers.
	 *
	 * @param float[] $x First colour.
	 * @param float[] $y Second colour.
	 */
	private static function ratio_rgb( array $x, array $y ): float {
		$la = self::luminance( $x );
		$lb = self::luminance( $y );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * A colour with transparency laid over an opaque one.
	 *
	 * @param float[] $top  Red, green, blue, alpha.
	 * @param float[] $base Red, green, blue.
	 * @return float[]
	 */
	private static function blend( array $top, array $base ): array {
		$a = $top[3];
		return array( $a * $top[0] + ( 1 - $a ) * $base[0], $a * $top[1] + ( 1 - $a ) * $base[1], $a * $top[2] + ( 1 - $a ) * $base[2] );
	}

	/**
	 * One token as an opaque colour: a transparent colour is laid over $base, which is the card colour when not given.
	 *
	 * @param array      $colors Resolved colour tokens for one mode.
	 * @param string     $token  Token name with the "color-" prefix.
	 * @param float[]|null $base Opaque colour underneath, or null for the card.
	 * @return float[]|null
	 */
	private static function opaque( array $colors, string $token, ?array $base = null ): ?array {
		$c = isset( $colors[ $token ] ) ? self::parse_rgba( (string) $colors[ $token ] ) : null;
		if ( null === $c ) {
			return null;
		}
		if ( $c[3] >= 1 ) {
			return array( $c[0], $c[1], $c[2] );
		}
		if ( null === $base ) {
			$base = isset( $colors['color-card'] ) ? self::parse( (string) $colors['color-card'] ) : null;
		}
		return null === $base ? null : self::blend( $c, $base );
	}

	/**
	 * Contrast ratio of a text token on a background token as they look on screen: a transparent background is laid over the card,
	 * a transparent text colour over its background. Null when a colour cannot be read.
	 *
	 * @param array  $colors Resolved colour tokens for one mode.
	 * @param string $fg     Text token without the "color-" prefix.
	 * @param string $bg     Background token without the "color-" prefix.
	 */
	public static function measure( array $colors, string $fg, string $bg ): ?float {
		$back = self::opaque( $colors, 'color-' . $bg );
		if ( null === $back ) {
			return null;
		}
		$front = self::opaque( $colors, 'color-' . $fg, $back );
		return null === $front ? null : self::ratio_rgb( $front, $back );
	}

	/**
	 * Colour as CIE Lab (from screen RGB).
	 *
	 * @param float[] $rgb Screen RGB 0 to 1.
	 * @return float[]
	 */
	private static function lab( array $rgb ): array {
		$r = self::linear( $rgb[0] );
		$g = self::linear( $rgb[1] );
		$b = self::linear( $rgb[2] );
		$x = ( 0.4124 * $r + 0.3576 * $g + 0.1805 * $b ) / 0.95047;
		$y = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
		$z = ( 0.0193 * $r + 0.1192 * $g + 0.9505 * $b ) / 1.08883;
		$f = static function ( float $t ): float {
			return $t > 0.008856 ? pow( $t, 1 / 3 ) : 7.787 * $t + 16 / 116;
		};
		return array( 116 * $f( $y ) - 16, 500 * ( $f( $x ) - $f( $y ) ), 200 * ( $f( $y ) - $f( $z ) ) );
	}

	/**
	 * A colour as seen with one kind of colour blindness.
	 *
	 * @param float[] $rgb  Screen RGB.
	 * @param string  $kind protan, deutan or tritan.
	 * @return float[]
	 */
	private static function simulate( array $rgb, string $kind ): array {
		$lin = array( self::linear( $rgb[0] ), self::linear( $rgb[1] ), self::linear( $rgb[2] ) );
		$out = array();
		foreach ( self::CVD[ $kind ] as $row ) {
			$out[] = self::encode( $row[0] * $lin[0] + $row[1] * $lin[1] + $row[2] * $lin[2] );
		}
		return $out;
	}

	/**
	 * Smallest colour difference (delta E) between any two of the six chart colours, over normal, protan, deutan and tritan vision.
	 * Null when a chart colour is missing or cannot be measured.
	 *
	 * @param array $colors Resolved colour tokens for one mode.
	 */
	public static function chart_distance( array $colors ): ?float {
		$list = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			$rgb = self::opaque( $colors, 'color-chart-' . $i );
			if ( null === $rgb ) {
				return null;
			}
			$list[] = $rgb;
		}
		$min = null;
		foreach ( array( '', 'protan', 'deutan', 'tritan' ) as $kind ) {
			$labs = array();
			foreach ( $list as $rgb ) {
				$labs[] = self::lab( '' === $kind ? $rgb : self::simulate( $rgb, $kind ) );
			}
			for ( $i = 0; $i < 6; $i++ ) {
				for ( $j = $i + 1; $j < 6; $j++ ) {
					$d   = sqrt( pow( $labs[ $i ][0] - $labs[ $j ][0], 2 ) + pow( $labs[ $i ][1] - $labs[ $j ][1], 2 ) + pow( $labs[ $i ][2] - $labs[ $j ][2], 2 ) );
					$min = null === $min ? $d : min( $min, $d );
				}
			}
		}
		return $min;
	}

	/**
	 * Reasons a skin fails the required checks, in light and in dark. Empty when it passes.
	 *
	 * @param array $light Resolved colour tokens, light.
	 * @param array $dark  Resolved colour tokens, dark.
	 * @return string[]
	 */
	public static function failures( array $light, array $dark ): array {
		$out = array();
		foreach ( array(
			'light' => $light,
			'dark'  => $dark,
		) as $mode => $colors ) {
			foreach ( self::pairs() as $pair ) {
				if ( ! $pair[3] || ! isset( $colors[ 'color-' . $pair[0] ], $colors[ 'color-' . $pair[1] ] ) ) {
					continue;
				}
				$ratio = self::measure( $colors, $pair[0], $pair[1] );
				if ( null === $ratio ) {
					$out[] = 'contrast (' . $mode . '): "' . $pair[0] . '" on "' . $pair[1] . '" cannot be read; use hex, rgb() or hsl() colours';
				} elseif ( $ratio < $pair[2] ) {
					$out[] = 'contrast (' . $mode . '): "' . $pair[0] . '" on "' . $pair[1] . '" is ' . number_format( $ratio, 2, '.', '' ) . ':1, needs ' . $pair[2] . ':1';
				}
			}
			$distance = self::chart_distance( $colors );
			if ( null !== $distance && $distance < self::MIN_CHART_DISTANCE ) {
				$out[] = 'contrast (' . $mode . '): two chart colours are too alike (' . number_format( $distance, 1, '.', '' ) . ', needs ' . self::MIN_CHART_DISTANCE . ') in normal or colour-blind vision';
			}
		}
		return $out;
	}

	/**
	 * Rows for the Contrast report: label, needed value, whether it is required, and a result per mode.
	 *
	 * @param array $light Resolved colour tokens, light.
	 * @param array $dark  Resolved colour tokens, dark.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( array $light, array $dark ): array {
		$rows = array();
		foreach ( self::pairs() as $pair ) {
			$row = array(
				'label' => $pair[4],
				'need'  => $pair[2] . ':1',
				'gated' => $pair[3],
			);
			foreach ( array(
				'light' => $light,
				'dark'  => $dark,
			) as $mode => $colors ) {
				$ratio = ( isset( $colors[ 'color-' . $pair[0] ], $colors[ 'color-' . $pair[1] ] ) ) ? self::measure( $colors, $pair[0], $pair[1] ) : null;
				$row[ $mode ] = array(
					'text' => null === $ratio ? '-' : number_format( $ratio, 2, '.', '' ) . ':1',
					'pass' => null !== $ratio && $ratio >= $pair[2],
				);
			}
			$rows[] = $row;
		}
		$row = array(
			'label' => __( 'Six chart colours told apart, also with colour blindness', 'autopotamus' ),
			'need'  => (string) self::MIN_CHART_DISTANCE,
			'gated' => true,
		);
		foreach ( array(
			'light' => $light,
			'dark'  => $dark,
		) as $mode => $colors ) {
			$d            = self::chart_distance( $colors );
			$row[ $mode ] = array(
				'text' => null === $d ? '-' : number_format( $d, 1, '.', '' ),
				'pass' => null !== $d && $d >= self::MIN_CHART_DISTANCE,
			);
		}
		$rows[] = $row;
		return $rows;
	}
}
