<?php
/**
 * Lists, and Tags with Segments. One class shows both; a list or tag is added, renamed or deleted with a nonce-protected admin-post form.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Segments;
use Autopotamus\Core\Terms;

defined( 'ABSPATH' ) || exit;

final class TermsPage {

	public const ACTION = 'autopotamus_term';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Save or delete a list, tag or segment, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'list';
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$back = Menu::url( 'tag' === $kind ? 'leads_tags' : 'leads_lists' );
		if ( 'save' === $op ) {
			$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$desc = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
			$res  = Terms::save( $kind, $id, $name, $desc );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Saved.', 'autopotamus' ) );
		} elseif ( 'delete' === $op ) {
			$ok = Terms::delete( $id );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Deleted. The leads stay.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
		} elseif ( 'segment_save' === $op ) {
			$res = Segments::save(
				isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				isset( $_POST['sub'] ) ? sanitize_key( wp_unslash( $_POST['sub'] ) ) : '',
				isset( $_POST['term'] ) ? absint( wp_unslash( $_POST['term'] ) ) : 0,
				isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : ''
			);
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Segment saved.', 'autopotamus' ) );
			$back = Menu::url( 'leads_tags' );
		} elseif ( 'segment_delete' === $op ) {
			$seg = isset( $_POST['segment'] ) ? sanitize_key( wp_unslash( $_POST['segment'] ) ) : '';
			$ok  = Segments::delete( $seg );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Segment deleted.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
			$back = Menu::url( 'leads_tags' );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The Lists screen.
	 */
	public static function lists(): void {
		Notices::show();
		LeadsView::render();
	}

	/**
	 * The Tags and Segments screen.
	 */
	public static function tags(): void {
		Notices::show();
		echo '<p class="ap-muted">' . esc_html__( 'A tag is a quick label on a lead. A segment is a saved search you can open again with one click.', 'autopotamus' ) . '</p>';
		self::manage_tags();
		self::segments();
	}

	/**
	 * The table of tags, with its Add and Edit popups.
	 */
	private static function manage_tags(): void {
		$kind  = 'tag';
		$add   = __( 'Add tag', 'autopotamus' );
		$edit  = __( 'Edit tag', 'autopotamus' );
		$items = Terms::all( $kind );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Tags', 'autopotamus' ), '', 'info', '', self::opener( 'ap-' . $kind . '-add', $add, 'button button-primary' ) );
		if ( ! $items ) {
			echo '<p class="ap-muted">' . esc_html__( 'No tags yet.', 'autopotamus' ) . '</p>';
		} else {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Description', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Leads', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $items as $item ) {
				echo '<tr><td>' . esc_html( $item['name'] ) . '</td><td>' . esc_html( $item['description'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $item['count'] ) ) . '</td><td><div class="ap-btnrow">';
				echo '<a class="button" href="' . esc_url( LeadsView::url( (string) $item['id'] ) ) . '">' . esc_html__( 'View leads', 'autopotamus' ) . '</a>';
				echo self::opener( 'ap-' . $kind . '-edit-' . (int) $item['id'], __( 'Edit', 'autopotamus' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in opener().
				self::delete_form( $kind, (int) $item['id'] );
				echo '</div></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		self::term_dialog( $kind, 'ap-' . $kind . '-add', $add, $add );
		foreach ( $items as $item ) {
			self::term_dialog( $kind, 'ap-' . $kind . '-edit-' . (int) $item['id'], $edit, __( 'Save', 'autopotamus' ), $item );
		}
	}

	/**
	 * The Delete button of one list or tag; it asks first.
	 *
	 * @param string $kind list or tag.
	 * @param int    $id   Id.
	 */
	public static function delete_form( string $kind, int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this? The leads stay, only the label goes.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form>';
	}

	/**
	 * A button that opens a popup.
	 *
	 * @param string $id    Id of the popup.
	 * @param string $label Button text.
	 * @param string $class Button classes.
	 */
	public static function opener( string $id, string $label, string $class = 'button' ): string {
		return '<button type="button" class="' . esc_attr( $class ) . '" data-ap-open="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</button>';
	}

	/**
	 * Start a popup: the dialog, its form and the card head with the close button.
	 *
	 * @param string $id    Id of the popup.
	 * @param string $title Heading.
	 */
	public static function dialog_open( string $id, string $title, string $action = self::ACTION ): void {
		echo '<dialog id="' . esc_attr( $id ) . '" class="ap-dialog" aria-label="' . esc_attr( $title ) . '"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
		Ui::card_head( $title, '', 'info', '', '<button type="button" class="button" data-ap-close="1" aria-label="' . esc_attr__( 'Close', 'autopotamus' ) . '">&times;</button>' );
	}

	/**
	 * End a popup with Cancel and the main button.
	 *
	 * @param string $op     Value sent as op.
	 * @param string $button Main button text.
	 */
	public static function dialog_close( string $op, string $button, string $extra = '' ): void {
		echo '<p class="ap-actions"><button type="button" class="button" data-ap-close="1">' . esc_html__( 'Cancel', 'autopotamus' ) . '</button> <button type="submit" class="button button-primary" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $button ) . '</button>' . $extra . '</p></form></dialog>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- extra is built from escaped parts by the caller.
	}

	/**
	 * The popup that adds or changes one list or tag.
	 *
	 * @param string     $kind   list or tag.
	 * @param string     $id     Id of the popup.
	 * @param string     $title  Heading.
	 * @param string     $button Main button text.
	 * @param array|null $item   The list or tag being changed, or null for a new one.
	 */
	public static function term_dialog( string $kind, string $id, string $title, string $button, ?array $item = null ): void {
		self::dialog_open( $id, $title );
		echo '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) ( $item['id'] ?? 0 ) ) . '" />';
		echo '<p><label for="' . esc_attr( $id ) . '-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="' . esc_attr( $id ) . '-name" name="name" maxlength="' . esc_attr( (string) Terms::NAME_MAX ) . '" value="' . esc_attr( (string) ( $item['name'] ?? '' ) ) . '" required autofocus /></p>';
		echo '<p><label for="' . esc_attr( $id ) . '-desc">' . esc_html__( 'Description', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="' . esc_attr( $id ) . '-desc" name="description" maxlength="' . esc_attr( (string) Terms::DESC_MAX ) . '" value="' . esc_attr( (string) ( $item['description'] ?? '' ) ) . '" /></p>';
		self::dialog_close( 'save', $button );
	}

	/**
	 * Saved segments and the popup to save one.
	 */
	private static function segments(): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Segments', 'autopotamus' ), '', 'info', '', self::opener( 'ap-segment-add', __( 'Save segment', 'autopotamus' ), 'button button-primary' ) );
		$all = Segments::all();
		if ( $all ) {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Filters', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Leads', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $all as $id => $seg ) {
				$args = array_filter( array( 'sub' => $seg['sub'], 'term' => $seg['term'], 'q' => $seg['q'] ) );
				$bits = array();
				if ( '' !== $seg['sub'] ) {
					$bits[] = (string) ( Leads::sub_statuses()[ $seg['sub'] ] ?? $seg['sub'] );
				}
				$term = $seg['term'] > 0 ? Terms::get( $seg['term'] ) : null;
				if ( $term ) {
					$bits[] = (string) $term['name'];
				}
				if ( '' !== $seg['q'] ) {
					$bits[] = '"' . $seg['q'] . '"';
				}
				echo '<tr><td>' . esc_html( $seg['name'] ) . '</td><td>' . esc_html( implode( ' + ', $bits ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( Leads::total( $args ) ) ) . '</td><td><div class="ap-btnrow">';
				echo '<a class="button" href="' . esc_url( LeadsView::url( $seg['term'] > 0 ? (string) $seg['term'] : 'all', array( 'sub' => $seg['sub'], 'q' => $seg['q'] ) ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="segment" value="' . esc_attr( (string) $id ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="segment_delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></div></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'No segments yet.', 'autopotamus' ) . '</p>';
		}
		echo '</div>';
		self::segment_dialog();
	}

	/**
	 * The popup that saves the chosen filters as a segment.
	 */
	private static function segment_dialog(): void {
		self::dialog_open( 'ap-segment-add', __( 'Save segment', 'autopotamus' ) );
		echo '<p><label for="ap-seg-name">' . esc_html__( 'Segment name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-seg-name" name="name" maxlength="' . esc_attr( (string) Segments::NAME_MAX ) . '" required autofocus /></p>';
		echo '<p><label for="ap-seg-sub">' . esc_html__( 'Status', 'autopotamus' ) . '</label><br /><select id="ap-seg-sub" name="sub"><option value="">' . esc_html__( 'Any status', 'autopotamus' ) . '</option>';
		foreach ( Leads::sub_statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="ap-seg-term">' . esc_html__( 'List or tag', 'autopotamus' ) . '</label><br /><select id="ap-seg-term" name="term"><option value="0">' . esc_html__( 'Any list or tag', 'autopotamus' ) . '</option>';
		foreach ( array( 'list' => __( 'Lists', 'autopotamus' ), 'tag' => __( 'Tags', 'autopotamus' ) ) as $kind => $group ) {
			echo '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( Terms::all( $kind ) as $item ) {
				echo '<option value="' . esc_attr( (string) $item['id'] ) . '">' . esc_html( $item['name'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></p><p><label for="ap-seg-q">' . esc_html__( 'Email or name contains', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-seg-q" name="q" maxlength="80" /></p>';
		self::dialog_close( 'segment_save', __( 'Save segment', 'autopotamus' ) );
	}
}
