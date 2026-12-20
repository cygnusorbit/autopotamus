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
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Deleted. The contacts stay.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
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
		echo '<p class="ap-muted">' . esc_html__( 'A list groups contacts by purpose, for example "Weekly tips". You choose lists on a contact.', 'autopotamus' ) . '</p>';
		self::manage( 'list' );
	}

	/**
	 * The Tags and Segments screen.
	 */
	public static function tags(): void {
		Notices::show();
		echo '<p class="ap-muted">' . esc_html__( 'A tag is a quick label on a contact. A segment is a saved search you can open again with one click.', 'autopotamus' ) . '</p>';
		self::manage( 'tag' );
		self::segments();
	}

	/**
	 * The table and add form of one kind.
	 *
	 * @param string $kind list or tag.
	 */
	private static function manage( string $kind ): void {
		$word = 'list' === $kind ? __( 'list', 'autopotamus' ) : __( 'tag', 'autopotamus' );
		echo '<div class="ap-card">';
		Ui::card_head( 'list' === $kind ? __( 'Lists', 'autopotamus' ) : __( 'Tags', 'autopotamus' ) );
		$items = Terms::all( $kind );
		if ( ! $items ) {
			/* translators: %s: list or tag. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'No %s yet. Add the first one below.', 'autopotamus' ), $word ) ) . '</p>';
		} else {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Description', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Contacts', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $items as $item ) {
				echo '<tr><td colspan="2"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
				echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $item['id'] ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<label class="screen-reader-text" for="ap-term-name-' . esc_attr( (string) $item['id'] ) . '">' . esc_html__( 'Name', 'autopotamus' ) . '</label><input type="text" id="ap-term-name-' . esc_attr( (string) $item['id'] ) . '" name="name" maxlength="' . esc_attr( (string) Terms::NAME_MAX ) . '" value="' . esc_attr( $item['name'] ) . '" /> ';
				echo '<label class="screen-reader-text" for="ap-term-desc-' . esc_attr( (string) $item['id'] ) . '">' . esc_html__( 'Description', 'autopotamus' ) . '</label><input type="text" id="ap-term-desc-' . esc_attr( (string) $item['id'] ) . '" name="description" maxlength="' . esc_attr( (string) Terms::DESC_MAX ) . '" value="' . esc_attr( $item['description'] ) . '" /> ';
				echo '<button type="submit" class="button" name="op" value="save">' . esc_html__( 'Save', 'autopotamus' ) . '</button> ';
				echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this? The contacts stay, only the label goes.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button>';
				echo '</form></td><td class="ap-num">' . esc_html( number_format_i18n( $item['count'] ) ) . '</td>';
				echo '<td><a class="button" href="' . esc_url( add_query_arg( 'term', (string) $item['id'], Menu::url( 'leads_contacts' ) ) ) . '">' . esc_html__( 'View contacts', 'autopotamus' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '" /><input type="hidden" name="id" value="0" />';
		wp_nonce_field( self::ACTION );
		/* translators: %s: list or tag. */
		echo '<p><label for="ap-new-' . esc_attr( $kind ) . '">' . esc_html( sprintf( __( 'New %s', 'autopotamus' ), $word ) ) . '</label><br /><input type="text" id="ap-new-' . esc_attr( $kind ) . '" name="name" maxlength="' . esc_attr( (string) Terms::NAME_MAX ) . '" required /> <button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Add', 'autopotamus' ) . '</button></p></form></div>';
	}

	/**
	 * Saved segments and the form to save one.
	 */
	private static function segments(): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Segments', 'autopotamus' ) );
		$all = Segments::all();
		if ( $all ) {
			echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Name', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Filters', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Contacts', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
			foreach ( $all as $id => $seg ) {
				$args  = array_filter( array( 'sub' => $seg['sub'], 'term' => $seg['term'], 'q' => $seg['q'] ) );
				$bits  = array();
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
				echo '<tr><td>' . esc_html( $seg['name'] ) . '</td><td>' . esc_html( implode( ' + ', $bits ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( Leads::total( $args ) ) ) . '</td><td>';
				echo '<a class="button" href="' . esc_url( add_query_arg( $args, Menu::url( 'leads_contacts' ) ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a> ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="segment" value="' . esc_attr( (string) $id ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="segment_delete">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'No segments yet. Choose filters below and save them.', 'autopotamus' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-seg-name">' . esc_html__( 'Segment name', 'autopotamus' ) . '</label><br /><input type="text" id="ap-seg-name" name="name" maxlength="' . esc_attr( (string) Segments::NAME_MAX ) . '" required /></p>';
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
		echo '</select></p><p><label for="ap-seg-q">' . esc_html__( 'Email or name contains', 'autopotamus' ) . '</label><br /><input type="text" id="ap-seg-q" name="q" maxlength="80" /></p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="segment_save">' . esc_html__( 'Save segment', 'autopotamus' ) . '</button></p></form></div>';
	}
}
