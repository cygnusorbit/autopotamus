<?php
/**
 * Appearance screen (plan 4I): the skin for the whole site, and dark mode for the person using the screen.
 * The skin is the setting "skin" (read through the filter autopotamus_active_skin). Dark mode is user meta, so each person chooses for themselves.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Skins\Contrast;
use Autopotamus\Core\Skins\Packs;
use Autopotamus\Core\Skins\Skin;
use Autopotamus\Core\Skins\Tokens;

defined( 'ABSPATH' ) || exit;

final class AppearancePage {

	public const ACTION   = 'autopotamus_appearance';
	public const USERMETA = 'autopotamus_scheme';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_filter( 'autopotamus_active_skin', array( self::class, 'chosen_skin' ), 5 );
	}

	/**
	 * The skin chosen on this screen, when that pack is registered; otherwise the value that came in.
	 *
	 * @param mixed $current Id passed through the filter.
	 */
	public static function chosen_skin( $current ): string {
		$chosen = sanitize_key( (string) Settings::get( 'skin' ) );
		return ( '' !== $chosen && null !== Packs::get( $chosen ) ) ? $chosen : (string) $current;
	}

	/**
	 * Colour scheme for the current person: light or dark.
	 */
	public static function scheme(): string {
		return 'dark' === get_user_meta( get_current_user_id(), self::USERMETA, true ) ? 'dark' : 'light';
	}

	/**
	 * Save the choices, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$skin = isset( $_POST['skin'] ) ? sanitize_key( wp_unslash( $_POST['skin'] ) ) : '';
		if ( '' !== $skin && null !== Packs::get( $skin ) ) {
			$all         = Settings::get();
			$all['skin'] = $skin;
			update_option( Settings::OPTION, Settings::sanitize( $all ) );
		}
		$dark = ! empty( $_POST['dark_mode'] );
		update_user_meta( get_current_user_id(), self::USERMETA, $dark ? 'dark' : 'light' );
		Notices::flash( 'success', __( 'Appearance saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'appearance' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$active = Packs::active_id();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		Ui::card_head( __( 'Skin', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'The look of the Autopotamus screens. It applies to the whole site.', 'autopotamus' ) . '</p>';
		echo '<div class="ap-skins" role="radiogroup" aria-label="' . esc_attr__( 'Skin', 'autopotamus' ) . '">';
		foreach ( Packs::all() as $id => $pack ) {
			$name = (string) ( $pack['name'] ?? $id );
			$desc = (string) ( $pack['description'] ?? '' );
			echo '<label class="ap-skin"><input type="radio" name="skin" value="' . esc_attr( (string) $id ) . '"' . checked( $active, (string) $id, false ) . ' />';
			echo '<span class="ap-skin__body"><span class="ap-skin__swatches" aria-hidden="true">';
			foreach ( array( 'primary', 'link', 'muted', 'border' ) as $token ) {
				echo '<span class="ap-skin__swatch" style="background:' . esc_attr( self::swatch( $pack, $token ) ) . '"></span>';
			}
			echo '</span><span class="ap-skin__name">' . esc_html( $name ) . '</span>';
			if ( '' !== $desc ) {
				echo '<span class="ap-skin__desc">' . esc_html( $desc ) . '</span>';
			}
			echo '</span></label>';
		}
		echo '</div>';
		echo '<h2 class="ap-subtitle">' . esc_html__( 'Colour scheme', 'autopotamus' ) . '</h2>';
		Ui::toggle(
			'dark_mode',
			'dark' === self::scheme(),
			__( 'Dark mode', 'autopotamus' ),
			__( 'Only for you. Other people on this site keep their own choice.', 'autopotamus' )
		);
		submit_button();
		echo '</form>';
		self::render_refused();
		self::render_contrast();
	}

	/**
	 * List the skins that were refused and why, so a skin author sees the reason.
	 */
	private static function render_refused(): void {
		$errors = Packs::errors();
		if ( ! $errors ) {
			return;
		}
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Skins that were not loaded', 'autopotamus' ), number_format_i18n( count( $errors ) ), 'bad' );
		echo '<ul>';
		foreach ( $errors as $dir => $messages ) {
			echo '<li><strong>' . esc_html( basename( (string) $dir ) ) . '</strong>: ' . esc_html( implode( '; ', array_map( 'strval', (array) $messages ) ) ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Contrast report for the active skin, light and dark.
	 */
	private static function render_contrast(): void {
		$layers = Skin::layers();
		$light  = Tokens::resolve( $layers, 'light' );
		$dark   = Tokens::resolve( $layers, 'dark' );
		echo '<details class="ap-card"><summary class="ap-subtitle">' . esc_html__( 'Contrast report for the active skin', 'autopotamus' ) . '</summary>';
		echo '<p class="ap-muted">' . esc_html__( 'Text needs 4.5:1 and chart colours 3:1 against the card (WCAG AA). A skin that misses a required check is not loaded. Rows marked advice only never stop a skin.', 'autopotamus' ) . '</p>';
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Check', 'autopotamus' ), __( 'Needs', 'autopotamus' ), __( 'Light', 'autopotamus' ), __( 'Dark', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( Contrast::rows( $light, $dark ) as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['label'] ) . ( $row['gated'] ? '' : ' ' . esc_html__( '(advice only)', 'autopotamus' ) ) . '</td><td>' . esc_html( (string) $row['need'] ) . '</td>';
			foreach ( array( 'light', 'dark' ) as $mode ) {
				$cell  = $row[ $mode ];
				$class = $cell['pass'] ? 'ap-badge--ok' : ( $row['gated'] ? 'ap-badge--bad' : '' );
				$word  = $cell['pass'] ? __( 'Pass', 'autopotamus' ) : ( $row['gated'] ? __( 'Fail', 'autopotamus' ) : __( 'Below target', 'autopotamus' ) );
				echo '<td>' . esc_html( (string) $cell['text'] ) . ' <span class="ap-badge ' . esc_attr( $class ) . '">' . esc_html( $word ) . '</span></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></details>';
	}

	/**
	 * One preview colour of a pack: the pack's own light value, else the foundation default.
	 *
	 * @param array  $pack  Pack.
	 * @param string $token Colour token without the "color-" prefix.
	 */
	private static function swatch( array $pack, string $token ): string {
		$name  = 'color-' . $token;
		$light = isset( $pack['tokens']['light'] ) && is_array( $pack['tokens']['light'] ) ? $pack['tokens']['light'] : array();
		$value = $light[ $name ] ?? \Autopotamus\Core\Skins\Tokens::light_defaults()[ $name ] ?? '#cccccc';
		$clean = \Autopotamus\Core\Skins\Tokens::sanitize_color( (string) $value );
		return '' !== $clean ? $clean : '#cccccc';
	}
}
