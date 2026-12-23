<?php
/**
 * Skin editor (plan 4I): make, change, copy, delete, export and import custom skins on the Appearance screen.
 * A custom skin is data only (see Skins\UserSkins): colours for light and dark, a few sizes, a font and a page structure. No code can be added.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Settings;
use Autopotamus\Core\Skins\Packs;
use Autopotamus\Core\Skins\Structures;
use Autopotamus\Core\Skins\Tokens;
use Autopotamus\Core\Skins\UserSkins;

defined( 'ABSPATH' ) || exit;

final class SkinEditor {

	public const ACTION = 'autopotamus_skin';
	public const EXPORT = 'autopotamus_skin_export';
	private const DRAFT = 'autopotamus_skin_draft_';

	/** Sizes the editor offers: token => label. */
	private const SIZES = array(
		'radius'      => 'Corner radius',
		'radius-lg'   => 'Large corner radius',
		'sidebar-w'   => 'Module column width',
		'content-max' => 'Widest content',
		'gap'         => 'Gap between cards',
		'card-pad'    => 'Card padding',
		'control-h'   => 'Field and button height',
		'fs-base'     => 'Text size',
	);

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::EXPORT, array( self::class, 'export' ) );
	}

	/**
	 * Check the person may do this. Dies with 403 otherwise.
	 */
	private static function guard(): void {
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Address of the editor for a skin id (or "new").
	 *
	 * @param string $id Skin id, "new" or ''.
	 */
	private static function edit_url( string $id ): string {
		$url = Menu::url( 'appearance' );
		return '' === $id ? $url : add_query_arg( 'edit', $id, $url );
	}

	/**
	 * Save, copy, delete or import, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		self::guard();
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id     = isset( $_POST['skin_id'] ) ? sanitize_key( wp_unslash( $_POST['skin_id'] ) ) : '';
		$result = null;
		$to     = '';
		if ( 'save' === $op ) {
			$posted = array(
				'name'      => isset( $_POST['skin_name'] ) ? sanitize_text_field( wp_unslash( $_POST['skin_name'] ) ) : '',
				'desc'      => isset( $_POST['skin_desc'] ) ? sanitize_text_field( wp_unslash( $_POST['skin_desc'] ) ) : '',
				'structure' => isset( $_POST['structure'] ) ? sanitize_key( wp_unslash( $_POST['structure'] ) ) : '',
				'tokens'    => self::posted_tokens(),
			);
			$result = UserSkins::save( 'new' === $id ? '' : $id, $posted['name'], $posted['desc'], $posted['tokens'], $posted['structure'] );
			if ( ! $result['ok'] ) {
				set_transient( self::DRAFT . get_current_user_id(), $posted + array( 'id' => $id ), 300 );
				$to = self::edit_url( '' === $id ? 'new' : $id );
			} else {
				$to = self::edit_url( $result['id'] );
			}
		} elseif ( 'duplicate' === $op ) {
			$result = UserSkins::duplicate( $id );
			$to     = $result['ok'] ? self::edit_url( $result['id'] ) : self::edit_url( '' );
		} elseif ( 'delete' === $op ) {
			$deleted = UserSkins::delete( $id );
			if ( $deleted && sanitize_key( (string) Settings::get( 'skin' ) ) === $id ) {
				$all         = Settings::get();
				$all['skin'] = Packs::DEFAULT;
				update_option( Settings::OPTION, Settings::sanitize( $all ) );
			}
			$result = array(
				'ok'     => $deleted,
				'id'     => '',
				'errors' => $deleted ? array() : array( __( 'That skin does not exist.', 'autopotamus' ) ),
			);
			$to     = self::edit_url( '' );
		} elseif ( 'import' === $op ) {
			$json   = isset( $_POST['skin_json'] ) ? (string) wp_unslash( $_POST['skin_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON text; parsed, then every value is checked by the skin rules.
			$result = UserSkins::import( $json );
			$to     = $result['ok'] ? self::edit_url( $result['id'] ) : add_query_arg( 'tab', 'tools', self::edit_url( '' ) );
		}
		if ( null !== $result ) {
			if ( $result['ok'] ) {
				Notices::flash( 'success', 'delete' === $op ? __( 'Skin deleted.', 'autopotamus' ) : __( 'Skin saved.', 'autopotamus' ) );
			} else {
				Notices::flash( 'error', implode( ' ', array_map( 'strval', $result['errors'] ) ) );
			}
		}
		wp_safe_redirect( '' !== $to ? $to : self::edit_url( '' ) );
		exit;
	}

	/**
	 * The token fields of the editor form, as posted. Names are cleaned here; values are checked again by the skin rules.
	 */
	private static function posted_tokens(): array {
		$out = Tokens::empty_set();
		if ( ! isset( $_POST['tokens'] ) || ! is_array( $_POST['tokens'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
			return $out;
		}
		$raw = wp_unslash( $_POST['tokens'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in handle(); every value is cleaned below.
		foreach ( array_keys( $out ) as $part ) {
			foreach ( is_array( $raw[ $part ] ?? null ) ? $raw[ $part ] : array() as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$out[ $part ][ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
				}
			}
		}
		return $out;
	}

	/**
	 * Download a skin as a JSON file.
	 */
	public static function export(): void {
		check_admin_referer( self::EXPORT );
		self::guard();
		$id   = isset( $_GET['skin'] ) ? sanitize_key( wp_unslash( $_GET['skin'] ) ) : '';
		$json = UserSkins::export( $id );
		if ( '' === $json ) {
			wp_die( esc_html__( 'That skin does not exist.', 'autopotamus' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autopotamus-skin-' . $id . '.json"' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download made by wp_json_encode.
		exit;
	}

	/**
	 * Hidden fields every skin form carries.
	 *
	 * @param string $op Operation.
	 * @param string $id Skin id.
	 */
	private static function form_open( string $op, string $id = '', string $class = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="' . esc_attr( $op ) . '" /><input type="hidden" name="skin_id" value="' . esc_attr( $id ) . '" />';
		wp_nonce_field( self::ACTION );
	}

	/**
	 * Block: your skins, with Edit, Copy, Export and Delete, a button to make a new one, and Import.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_mine( array $props = array(), array $ctx = array() ): void {
		$mine = UserSkins::all();
		echo '<div class="ap-card">';
		echo '<div class="ap-card__head"><h2 class="ap-card__title">' . esc_html__( 'Your skins', 'autopotamus' ) . '</h2><span class="ap-card__tools"><span class="ap-badge ap-badge--info">' . esc_html( number_format_i18n( count( $mine ) ) . ' / ' . number_format_i18n( UserSkins::MAX ) ) . '</span>';
		echo '<a class="button button-primary" href="' . esc_url( self::edit_url( 'new' ) ) . '">' . esc_html__( 'New skin', 'autopotamus' ) . '</a></span></div>';
		echo '<p class="ap-muted">' . esc_html__( 'Make your own skin, or copy one you like and change it. A skin is colours, sizes and a page structure; it never contains code.', 'autopotamus' ) . '</p>';
		if ( $mine ) {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $mine as $id => $row ) {
				$id = (string) $id;
				echo '<tr><td>' . esc_html( (string) ( $row['name'] ?? $id ) ) . '</td><td class="ap-skinacts">';
				echo '<a class="button" href="' . esc_url( self::edit_url( $id ) ) . '">' . esc_html__( 'Edit', 'autopotamus' ) . '</a> ';
				self::form_open( 'duplicate', $id, 'ap-inline' );
				echo '<button type="submit" class="button">' . esc_html__( 'Copy', 'autopotamus' ) . '</button></form> ';
				echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::EXPORT . '&skin=' . rawurlencode( $id ) ), self::EXPORT ) ) . '">' . esc_html__( 'Export', 'autopotamus' ) . '</a> ';
				self::form_open( 'delete', $id, 'ap-inline' );
				echo '<button type="submit" class="button" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this skin for good?', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * Block: import a skin from pasted skin file text.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_import( array $props = array(), array $ctx = array() ): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Import a skin', 'autopotamus' ) );
		self::form_open( 'import' );
		echo '<p><label for="ap-skin-json">' . esc_html__( 'Paste the skin file text here', 'autopotamus' ) . '</label><textarea id="ap-skin-json" name="skin_json" rows="6" class="large-text code"></textarea></p>';
		echo '<p class="ap-skinimport__save"><button type="submit" class="button button-primary">' . esc_html__( 'Import', 'autopotamus' ) . '</button></p></form></div>';
	}

	/**
	 * Block: the editor form with a live preview. Shown when ?edit=<id> or ?edit=new is in the address.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_editor( array $props = array(), array $ctx = array() ): void {
		$id = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects what to show; nothing is changed.
		if ( '' === $id ) {
			return;
		}
		$mine = UserSkins::all();
		if ( 'new' !== $id && ! isset( $mine[ $id ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That skin does not exist, or it is not one of yours. Copy it first to change it.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$row   = 'new' === $id ? array(
			'name'      => '',
			'tokens'    => Tokens::empty_set(),
			'structure' => Structures::DEFAULT,
		) : $mine[ $id ];
		$row   = $row + array( 'description' => '' );
		$key   = self::DRAFT . get_current_user_id();
		$draft = get_transient( $key );
		if ( is_array( $draft ) && ( $draft['id'] ?? null ) === $id ) {
			delete_transient( $key );
			$row = array(
				'name'        => (string) ( $draft['name'] ?? '' ),
				'description' => (string) ( $draft['desc'] ?? '' ),
				'tokens'      => is_array( $draft['tokens'] ?? null ) ? $draft['tokens'] : Tokens::empty_set(),
				'structure'   => (string) ( $draft['structure'] ?? Structures::DEFAULT ),
			);
		}
		wp_enqueue_script( 'autopotamus-skin-editor', AUTOPOTAMUS_URL . 'assets/js/skin-editor.js', array(), \Autopotamus\Core\Assets::ver( 'assets/js/skin-editor.js' ), true );
		$tokens = is_array( $row['tokens'] ) ? $row['tokens'] : Tokens::empty_set();

		echo '<div class="ap-card ap-skinedit" data-ap-skin-editor>';
		Ui::card_head( 'new' === $id ? __( 'New skin', 'autopotamus' ) : __( 'Edit skin', 'autopotamus' ) );
		self::form_open( 'save', $id );
		echo '<p class="ap-skinedit__field"><label for="ap-skin-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><input type="text" id="ap-skin-name" name="skin_name" class="regular-text" maxlength="60" required value="' . esc_attr( (string) $row['name'] ) . '" /></p>';
		echo '<p class="ap-skinedit__field"><label for="ap-skin-desc">' . esc_html__( 'Short description', 'autopotamus' ) . '</label><input type="text" id="ap-skin-desc" name="skin_desc" class="regular-text" maxlength="200" value="' . esc_attr( (string) $row['description'] ) . '" /></p>';

		echo '<div class="ap-skinedit__cols"><div class="ap-skinedit__main">';
		echo '<h2 class="ap-subtitle">' . esc_html__( 'Page structure', 'autopotamus' ) . '</h2><div class="ap-skins" role="radiogroup" aria-label="' . esc_attr__( 'Page structure', 'autopotamus' ) . '">';
		foreach ( Structures::all() as $sid => $structure ) {
			echo '<label class="ap-skin"><input type="radio" name="structure" value="' . esc_attr( (string) $sid ) . '"' . checked( (string) $row['structure'], (string) $sid, false ) . ' /><span class="ap-skin__body"><span class="ap-skin__top">' . Ui::sketch( (string) $sid ) . '</span><span class="ap-skin__name">' . esc_html( (string) $structure['label'] ) . '</span><span class="ap-skin__desc">' . esc_html( (string) $structure['description'] ) . '</span></span></label>';
		}
		echo '</div>';

		echo '<details class="ap-tokset"><summary class="ap-subtitle">' . esc_html__( 'Sizes and font', 'autopotamus' ) . '</summary><div class="ap-tokgrid">';
		$shared  = is_array( $tokens['shared'] ?? null ) ? $tokens['shared'] : array();
		$default = Tokens::shared_defaults();
		echo '<label class="ap-tokrow"><span class="ap-tokrow__name">' . esc_html__( 'Font', 'autopotamus' ) . '</span><select name="tokens[shared][font]" data-ap-token="font" data-ap-scheme="both"><option value="">' . esc_html__( 'Default', 'autopotamus' ) . '</option>';
		foreach ( array(
			'theme'  => __( 'WordPress admin font', 'autopotamus' ),
			'inter'  => 'Inter',
			'system' => __( 'System font', 'autopotamus' ),
			'serif'  => __( 'Serif', 'autopotamus' ),
			'mono'   => __( 'Monospace', 'autopotamus' ),
		) as $fkey => $flabel ) {
			echo '<option value="' . esc_attr( $fkey ) . '" data-ap-stack="' . esc_attr( Tokens::font_stack( $fkey ) ) . '"' . selected( (string) ( $shared['font'] ?? '' ), $fkey, false ) . '>' . esc_html( $flabel ) . '</option>';
		}
		echo '</select></label>';
		foreach ( self::SIZES as $token => $label ) {
			echo '<label class="ap-tokrow"><span class="ap-tokrow__name">' . esc_html( $label ) . '</span><input type="text" name="tokens[shared][' . esc_attr( $token ) . ']" data-ap-token="' . esc_attr( $token ) . '" data-ap-scheme="both" value="' . esc_attr( (string) ( $shared[ $token ] ?? '' ) ) . '" placeholder="' . esc_attr( (string) ( $default[ $token ] ?? '' ) ) . '" /></label>';
		}
		echo '</div><p class="ap-muted">' . esc_html__( 'Leave a field empty to keep the standard value. Sizes look like 12px or 0.75rem.', 'autopotamus' ) . '</p></details>';

		foreach ( array(
			'light' => __( 'Light colours', 'autopotamus' ),
			'dark'  => __( 'Dark colours', 'autopotamus' ),
		) as $scheme => $title ) {
			self::colours( $scheme, $title, is_array( $tokens[ $scheme ] ?? null ) ? $tokens[ $scheme ] : array() );
		}

		echo '</div><aside class="ap-skinedit__aside" aria-label="' . esc_attr__( 'Preview', 'autopotamus' ) . '"><h2 class="ap-subtitle">' . esc_html__( 'Preview', 'autopotamus' ) . '</h2><div class="ap-skinprev-wrap">';
		foreach ( array( 'light', 'dark' ) as $scheme ) {
			echo '<div class="ap-admin ap-skinprev" data-ap-prev="' . esc_attr( $scheme ) . '" data-scheme="' . esc_attr( $scheme ) . '"><p class="ap-skinprev__title">' . esc_html( 'light' === $scheme ? __( 'Light', 'autopotamus' ) : __( 'Dark', 'autopotamus' ) ) . '</p><p>' . esc_html__( 'Body text on a card.', 'autopotamus' ) . '</p><p class="ap-skinprev__muted">' . esc_html__( 'Quiet text.', 'autopotamus' ) . '</p><p><span class="ap-skinprev__btn">' . esc_html__( 'Primary button', 'autopotamus' ) . '</span> <span class="ap-skinprev__link">' . esc_html__( 'A link', 'autopotamus' ) . '</span></p>';
			echo '<p class="ap-skinprev__tags"><span class="ap-skinprev__tag ap-skinprev__tag--ok">' . esc_html__( 'Done', 'autopotamus' ) . '</span><span class="ap-skinprev__tag ap-skinprev__tag--warn">' . esc_html__( 'Check', 'autopotamus' ) . '</span><span class="ap-skinprev__tag ap-skinprev__tag--bad">' . esc_html__( 'Problem', 'autopotamus' ) . '</span></p>';
			echo '<p class="ap-skinprev__menu"><span>' . esc_html__( 'Menu', 'autopotamus' ) . '</span><span class="is-current">' . esc_html__( 'Open item', 'autopotamus' ) . '</span></p><p class="ap-skinprev__chart" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></p></div>';
		}
		echo '</div></aside></div>';
		echo '<p class="ap-muted">' . esc_html__( 'Saving checks that text is easy to read in light and dark (WCAG AA). If a colour fails, nothing is saved and the message names it.', 'autopotamus' ) . '</p>';
		echo '<p class="ap-skinedit__actions"><button type="submit" class="button button-primary">' . esc_html__( 'Save skin', 'autopotamus' ) . '</button> <a class="button" href="' . esc_url( self::edit_url( '' ) ) . '">' . esc_html__( 'Close', 'autopotamus' ) . '</a></p>';
		echo '</form></div>';
	}

	/**
	 * Colour groups: key => label, hint, whether open, and the colours (token name without "color-") in it.
	 *
	 * @return array<string,array{label:string,hint:string,open:bool,tokens:string[]}>
	 */
	private static function groups(): array {
		return array(
			'main'    => array(
				'label'  => __( 'Main colours', 'autopotamus' ),
				'hint'   => __( 'The look of every screen.', 'autopotamus' ),
				'open'   => true,
				'tokens' => array( 'primary', 'primary-foreground', 'primary-hover', 'background', 'foreground', 'card', 'card-foreground', 'link', 'border', 'input', 'ring' ),
			),
			'quiet'   => array(
				'label'  => __( 'Quiet areas and buttons', 'autopotamus' ),
				'hint'   => __( 'Soft backgrounds, grey text, plain buttons and the delete button.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'muted', 'muted-foreground', 'secondary', 'secondary-foreground', 'accent', 'accent-foreground', 'destructive' ),
			),
			'menu'    => array(
				'label'  => __( 'Menu column', 'autopotamus' ),
				'hint'   => __( 'The dark column with the module items.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'sidebar', 'sidebar-foreground', 'sidebar-muted', 'sidebar-active', 'sidebar-hover', 'sidebar-border', 'sidebar-sub', 'sidebar-pill' ),
			),
			'status'  => array(
				'label'  => __( 'Status messages', 'autopotamus' ),
				'hint'   => __( 'Done, warning, problem and information notices and badges.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'success', 'success-bg', 'success-border', 'warning', 'warning-bg', 'warning-border', 'danger', 'danger-bg', 'danger-border', 'info', 'info-bg', 'info-border' ),
			),
			'badges'  => array(
				'label'  => __( 'Badges and tags', 'autopotamus' ),
				'hint'   => __( 'Small labels.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'badge-new', 'badge-fixed', 'badge-improved', 'badge-removed', 'badge-primary-bg', 'badge-primary-border', 'badge-primary-fg', 'tag-bg', 'tag-border', 'tag-fg', 'pricing-highlight' ),
			),
			'charts'  => array(
				'label'  => __( 'Charts', 'autopotamus' ),
				'hint'   => __( 'Six colours that must stay easy to tell apart.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'chart-1', 'chart-2', 'chart-3', 'chart-4', 'chart-5', 'chart-6' ),
			),
			'modules' => array(
				'label'  => __( 'Module colours', 'autopotamus' ),
				'hint'   => __( 'One accent for each module.', 'autopotamus' ),
				'open'   => false,
				'tokens' => array( 'module-dashboard', 'module-content', 'module-social', 'module-revenue', 'module-seo', 'module-autopilot', 'module-leads', 'module-ai', 'module-settings' ),
			),
		);
	}

	/**
	 * Plain names and one-line hints for colours that need one; others get a name made from the token.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function names(): array {
		return array(
			'primary'            => array( __( 'Brand colour', 'autopotamus' ), __( 'Main buttons and highlights.', 'autopotamus' ) ),
			'primary-foreground' => array( __( 'Text on brand colour', 'autopotamus' ), __( 'Words on a main button.', 'autopotamus' ) ),
			'primary-hover'      => array( __( 'Brand colour on hover', 'autopotamus' ), __( 'A main button under the pointer.', 'autopotamus' ) ),
			'background'         => array( __( 'Page background', 'autopotamus' ), __( 'Behind the cards.', 'autopotamus' ) ),
			'foreground'         => array( __( 'Text', 'autopotamus' ), __( 'Normal text on the page.', 'autopotamus' ) ),
			'card'               => array( __( 'Card background', 'autopotamus' ), __( 'Boxes that hold content.', 'autopotamus' ) ),
			'card-foreground'    => array( __( 'Text on cards', 'autopotamus' ), '' ),
			'link'               => array( __( 'Links', 'autopotamus' ), '' ),
			'border'             => array( __( 'Borders', 'autopotamus' ), __( 'Lines around cards and tables.', 'autopotamus' ) ),
			'input'              => array( __( 'Field border', 'autopotamus' ), __( 'Around text fields and menus.', 'autopotamus' ) ),
			'ring'               => array( __( 'Focus outline', 'autopotamus' ), __( 'Shown when a field or button is selected by keyboard.', 'autopotamus' ) ),
			'muted'              => array( __( 'Soft background', 'autopotamus' ), __( 'Table headings, quiet panels.', 'autopotamus' ) ),
			'muted-foreground'   => array( __( 'Grey text', 'autopotamus' ), __( 'Hints and small print.', 'autopotamus' ) ),
			'secondary'          => array( __( 'Plain button', 'autopotamus' ), '' ),
			'secondary-foreground' => array( __( 'Text on plain button', 'autopotamus' ), '' ),
			'accent'             => array( __( 'Selected item background', 'autopotamus' ), __( 'The open item in a list.', 'autopotamus' ) ),
			'accent-foreground'  => array( __( 'Selected item text', 'autopotamus' ), '' ),
			'destructive'        => array( __( 'Delete and error colour', 'autopotamus' ), '' ),
			'sidebar'            => array( __( 'Menu background', 'autopotamus' ), '' ),
			'sidebar-foreground' => array( __( 'Menu text', 'autopotamus' ), '' ),
			'sidebar-muted'      => array( __( 'Menu quiet text', 'autopotamus' ), __( 'Section names and idle items.', 'autopotamus' ) ),
			'sidebar-active'     => array( __( 'Menu open item', 'autopotamus' ), '' ),
			'sidebar-hover'      => array( __( 'Menu item on hover', 'autopotamus' ), __( 'May be see-through, for example rgba(255,255,255,0.1).', 'autopotamus' ) ),
			'sidebar-border'     => array( __( 'Menu lines', 'autopotamus' ), '' ),
			'sidebar-sub'        => array( __( 'Menu sub-list background', 'autopotamus' ), '' ),
			'sidebar-pill'       => array( __( 'Menu version label', 'autopotamus' ), '' ),
			'success'            => array( __( 'Done text', 'autopotamus' ), '' ),
			'success-bg'         => array( __( 'Done background', 'autopotamus' ), '' ),
			'success-border'     => array( __( 'Done border', 'autopotamus' ), '' ),
			'warning'            => array( __( 'Warning text', 'autopotamus' ), '' ),
			'warning-bg'         => array( __( 'Warning background', 'autopotamus' ), '' ),
			'warning-border'     => array( __( 'Warning border', 'autopotamus' ), '' ),
			'danger'             => array( __( 'Problem text', 'autopotamus' ), '' ),
			'danger-bg'          => array( __( 'Problem background', 'autopotamus' ), '' ),
			'danger-border'      => array( __( 'Problem border', 'autopotamus' ), '' ),
			'info'               => array( __( 'Information text', 'autopotamus' ), '' ),
			'info-bg'            => array( __( 'Information background', 'autopotamus' ), '' ),
			'info-border'        => array( __( 'Information border', 'autopotamus' ), '' ),
		);
	}

	/**
	 * The colour fields of one scheme, in folded groups with plain names. Every field keeps its token name, so saving is unchanged.
	 *
	 * @param string $scheme light or dark.
	 * @param string $title  Heading.
	 * @param array  $values Saved overrides for this scheme.
	 */
	private static function colours( string $scheme, string $title, array $values ): void {
		$defaults = 'dark' === $scheme ? Tokens::dark_defaults() : Tokens::light_defaults();
		$placed   = array();
		echo '<details class="ap-tokset"' . ( 'light' === $scheme ? ' open' : '' ) . '><summary class="ap-subtitle">' . esc_html( $title ) . '</summary>';
		foreach ( self::groups() as $group ) {
			$rows = array();
			foreach ( $group['tokens'] as $suffix ) {
				if ( isset( $defaults[ 'color-' . $suffix ] ) ) {
					$rows[]                           = 'color-' . $suffix;
					$placed[ 'color-' . $suffix ] = true;
				}
			}
			self::colour_group( $scheme, $group['label'], $group['hint'], $group['open'], $rows, $values, $defaults );
		}
		$rest = array_keys( array_diff_key( $defaults, $placed ) );
		self::colour_group( $scheme, __( 'Other colours', 'autopotamus' ), '', false, $rest, $values, $defaults );
		echo '</details>';
	}

	/**
	 * One folded group of colour rows. Prints nothing when it has no rows.
	 *
	 * @param string   $scheme   light or dark.
	 * @param string   $label    Group name.
	 * @param string   $hint     What the group is for.
	 * @param bool     $open     Open at first.
	 * @param string[] $rows     Token names.
	 * @param array    $values   Saved overrides.
	 * @param array    $defaults Standard values.
	 */
	private static function colour_group( string $scheme, string $label, string $hint, bool $open, array $rows, array $values, array $defaults ): void {
		if ( ! $rows ) {
			return;
		}
		echo '<details class="ap-tokgroup"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html( $label ) . '<span class="ap-tokgroup__count">' . esc_html( number_format_i18n( count( $rows ) ) ) . '</span>' . ( '' !== $hint ? '<span class="ap-tokgroup__hint">' . esc_html( $hint ) . '</span>' : '' ) . '</summary><div class="ap-tokgrid ap-tokgrid--colours">';
		foreach ( $rows as $name ) {
			self::colour_row( $scheme, $name, (string) ( $values[ $name ] ?? '' ), (string) $defaults[ $name ] );
		}
		echo '</div></details>';
	}

	/**
	 * One colour: a plain name with a hint, a picker for plain #rrggbb values and a text field for any valid colour.
	 *
	 * @param string $scheme  light or dark.
	 * @param string $name    Token name, for example color-primary.
	 * @param string $value   Saved override or ''.
	 * @param string $default Standard value.
	 */
	private static function colour_row( string $scheme, string $name, string $value, string $default ): void {
		$suffix = substr( $name, 6 );
		$names  = self::names();
		$label  = isset( $names[ $suffix ] ) ? $names[ $suffix ][0] : ucfirst( str_replace( '-', ' ', $suffix ) );
		$hint   = isset( $names[ $suffix ] ) ? $names[ $suffix ][1] : '';
		$shown  = '' !== $value ? $value : $default;
		$hex    = preg_match( '/^#[0-9a-f]{6}$/i', $shown ) ? $shown : '#000000';
		$id     = 'ap-t-' . $scheme . '-' . $name;
		echo '<div class="ap-tokrow ap-tokrow--colour"><label class="ap-tokrow__name" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( '' !== $hint ? '<span class="ap-tokrow__hint">' . esc_html( $hint ) . '</span>' : '' ) . '</label>';
		echo '<input type="color" class="ap-tokrow__pick" value="' . esc_attr( $hex ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: colour name. */ __( '%s: pick a colour', 'autopotamus' ), $label ) ) . '" data-ap-pick />';
		echo '<input type="text" id="' . esc_attr( $id ) . '" name="tokens[' . esc_attr( $scheme ) . '][' . esc_attr( $name ) . ']" data-ap-token="' . esc_attr( $name ) . '" data-ap-scheme="' . esc_attr( $scheme ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '" /></div>';
	}
}
