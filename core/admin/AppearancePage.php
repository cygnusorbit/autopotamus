<?php
/**
 * Appearance screen (plan 4I): the skin for the whole site, and dark mode for the person using the screen.
 * The skin is the setting "skin" (read through the filter autopotamus_active_skin). Dark mode is user meta, so each person chooses for themselves.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Layout\Screens;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Skins\Contrast;
use Autopotamus\Core\Skins\Packs;
use Autopotamus\Core\Skins\Skin;
use Autopotamus\Core\Skins\Tokens;

defined( 'ABSPATH' ) || exit;

final class AppearancePage {

	public const ACTION   = 'autopotamus_appearance';
	public const USERMETA = 'autopotamus_scheme';
	public const DENSITY  = 'autopotamus_density';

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
	 * Spacing for the current person: compact (the default) or comfortable.
	 */
	public static function density(): string {
		return 'comfortable' === get_user_meta( get_current_user_id(), self::DENSITY, true ) ? 'comfortable' : 'compact';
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
		$compact = ! empty( $_POST['compact_mode'] );
		update_user_meta( get_current_user_id(), self::DENSITY, $compact ? 'compact' : 'comfortable' );
		Notices::flash( 'success', __( 'Appearance saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'appearance' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Screens::render(
			'appearance',
			array(
				'notices'  => array( Notices::class, 'show' ),
				'skin'     => array( self::class, 'block_skin' ),
				'tabs'     => array( self::class, 'block_tabs' ),
				'mine'     => array( SkinEditor::class, 'block_mine' ),
				'import'   => array( SkinEditor::class, 'block_import' ),
				'editor'   => array( SkinEditor::class, 'block_editor' ),
				'refused'  => array( self::class, 'render_refused' ),
				'contrast' => array( self::class, 'render_contrast' ),
			),
			array(),
			self::blocks_for_view()
		);
	}

	/**
	 * Which tab is open: "skin" or "tools" (import and contrast report).
	 */
	private static function view(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'skin'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		return 'tools' === $tab ? 'tools' : 'skin';
	}

	/**
	 * Blocks the classic layout shows for the open tab. The editor opens alone.
	 *
	 * @return string[]
	 */
	private static function blocks_for_view(): array {
		if ( isset( $_GET['edit'] ) && '' !== sanitize_key( wp_unslash( $_GET['edit'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which blocks to show; nothing is changed.
			return array( 'notices', 'editor' );
		}
		return 'tools' === self::view() ? array( 'notices', 'tabs', 'refused', 'import', 'contrast' ) : array( 'notices', 'tabs', 'skin', 'mine' );
	}

	/**
	 * Block: the two tabs of the screen.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_tabs( array $props = array(), array $ctx = array() ): void {
		$view = self::view();
		$base = Menu::url( 'appearance' );
		echo '<nav class="ap-filters" aria-label="' . esc_attr__( 'Appearance views', 'autopotamus' ) . '">';
		echo '<a href="' . esc_url( $base ) . '"' . ( 'skin' === $view ? ' aria-current="true"' : '' ) . '>' . esc_html__( 'Appearance', 'autopotamus' ) . '</a>';
		echo '<a href="' . esc_url( add_query_arg( 'tab', 'tools', $base ) ) . '"' . ( 'tools' === $view ? ' aria-current="true"' : '' ) . '>' . esc_html__( 'Import and Contrast Report', 'autopotamus' ) . '</a>';
		echo '</nav>';
	}

	/**
	 * Block: skin, colour scheme and spacing form.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_skin( array $props = array(), array $ctx = array() ): void {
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
			echo '<span class="ap-skin__body"><span class="ap-skin__top"><span class="ap-skin__swatches" aria-hidden="true">';
			foreach ( array( 'primary', 'link', 'muted', 'border' ) as $token ) {
				echo '<span class="ap-skin__swatch" style="background:' . esc_attr( self::swatch( $pack, $token ) ) . '"></span>';
			}
			echo '</span>' . Ui::sketch( (string) ( $pack['structure'] ?? 'classic' ) ) . '</span><span class="ap-skin__name">' . esc_html( $name ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Ui::sketch returns escaped markup.
			if ( '' !== $desc ) {
				echo '<span class="ap-skin__desc">' . esc_html( $desc ) . '</span>';
			}
			echo '</span></label>';
		}
		echo '</div>';
		echo '<div class="ap-prefrow"><div class="ap-prefrow__item"><h2 class="ap-subtitle">' . esc_html__( 'Colour scheme', 'autopotamus' ) . '</h2>';
		Ui::toggle(
			'dark_mode',
			'dark' === self::scheme(),
			__( 'Dark mode', 'autopotamus' ),
			__( 'Only for you. Other people on this site keep their own choice.', 'autopotamus' )
		);
		echo '</div><div class="ap-prefrow__item"><h2 class="ap-subtitle">' . esc_html__( 'Spacing', 'autopotamus' ) . '</h2>';
		Ui::toggle(
			'compact_mode',
			'compact' === self::density(),
			__( 'Compact spacing', 'autopotamus' ),
			__( 'Tighter cards, fields and tables, so more fits on the screen. Only for you. Turn it off for roomier spacing.', 'autopotamus' )
		);
		echo '</div><div class="ap-prefrow__save">';
		submit_button( '', 'primary', 'submit', false );
		echo '</div></div></form>';
	}

	/**
	 * List the skins that were refused and why, so a skin author sees the reason.
	 */
	public static function render_refused( array $props = array(), array $ctx = array() ): void {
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
	public static function render_contrast( array $props = array(), array $ctx = array() ): void {
		$layers = Skin::layers();
		$light  = Tokens::resolve( $layers, 'light' );
		$dark   = Tokens::resolve( $layers, 'dark' );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Contrast report for the active skin', 'autopotamus' ) );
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
		echo '</tbody></table></div>';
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
