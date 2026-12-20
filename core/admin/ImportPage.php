<?php
/**
 * Import and Export screen. Step one checks the file (or the WordPress users) and shows the counts; step two adds the people only after the owner confirms.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Terms;
use Autopotamus\Core\Transfer;

defined( 'ABSPATH' ) || exit;

final class ImportPage {

	public const PREPARE = 'autopotamus_import_prepare';
	public const RUN     = 'autopotamus_import_run';
	public const EXPORT  = 'autopotamus_export';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::PREPARE, array( self::class, 'prepare' ) );
		add_action( 'admin_post_' . self::RUN, array( self::class, 'run' ) );
		add_action( 'admin_post_' . self::EXPORT, array( self::class, 'export' ) );
	}

	/**
	 * Step one: read and check the file or the users, keep the result and go to the confirm step.
	 */
	public static function prepare(): void {
		check_admin_referer( self::PREPARE );
		self::guard();
		$back   = Menu::url( 'leads_import' );
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'csv';
		$skip   = isset( $_POST['skip_test'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['skip_test'] ) );
		if ( 'users' === $source ) {
			$rows = Transfer::wp_user_rows();
		} else {
			$source = 'csv';
			$file   = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part is checked below; the file is read from the PHP temp file only.
			$error  = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
			$tmp    = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
			$name   = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
			$size   = isset( $file['size'] ) ? (int) $file['size'] : 0;
			if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				Notices::flash( 'error', __( 'Choose a CSV file first.', 'autopotamus' ) );
				wp_safe_redirect( $back );
				exit;
			}
			if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'csv', 'txt' ), true ) || $size > Transfer::MAX_BYTES ) {
				Notices::flash( 'error', __( 'Use a .csv file of at most 2 MB.', 'autopotamus' ) );
				wp_safe_redirect( $back );
				exit;
			}
			$rows = Transfer::read_csv( $tmp );
			if ( is_wp_error( $rows ) ) {
				Notices::flash( 'error', $rows->get_error_message() );
				wp_safe_redirect( $back );
				exit;
			}
		}
		$result = Transfer::check( $rows, $skip );
		Transfer::stage( $result['valid'], $result['counts'], $source );
		wp_safe_redirect( add_query_arg( 'step', 'confirm', $back ) );
		exit;
	}

	/**
	 * Step two: add the checked people, or cancel.
	 */
	public static function run(): void {
		check_admin_referer( self::RUN );
		self::guard();
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'cancel' === $op ) {
			Transfer::clear();
			Notices::flash( 'success', __( 'Import cancelled. Nothing was added.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'leads_import' ) );
			exit;
		}
		if ( ! isset( $_POST['permission'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['permission'] ) ) ) {
			Notices::flash( 'error', __( 'Turn on the permission switch first. Nothing was added.', 'autopotamus' ) );
			wp_safe_redirect( add_query_arg( 'step', 'confirm', Menu::url( 'leads_import' ) ) );
			exit;
		}
		if ( null === Transfer::staged() ) {
			Notices::flash( 'error', __( 'The checked list has expired. Please start again.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'leads_import' ) );
			exit;
		}
		$res = Transfer::run(
			isset( $_POST['sub_status'] ) ? sanitize_key( wp_unslash( $_POST['sub_status'] ) ) : 'pending',
			isset( $_POST['list'] ) ? absint( wp_unslash( $_POST['list'] ) ) : 0,
			isset( $_POST['tag'] ) ? absint( wp_unslash( $_POST['tag'] ) ) : 0
		);
		Notices::flash(
			'success',
			sprintf(
				/* translators: 1: added, 2: skipped, 3: failed. */
				__( 'Import done: %1$s added, %2$s skipped (already on the list), %3$s failed.', 'autopotamus' ),
				number_format_i18n( $res['added'] ),
				number_format_i18n( $res['skipped'] ),
				number_format_i18n( $res['failed'] )
			)
		);
		wp_safe_redirect( Menu::url( 'leads_contacts' ) );
		exit;
	}

	/**
	 * Download all contacts (or one subscription status) as a CSV file.
	 */
	public static function export(): void {
		check_admin_referer( self::EXPORT );
		self::guard();
		$sub     = isset( $_POST['sub'] ) ? sanitize_key( wp_unslash( $_POST['sub'] ) ) : '';
		$filters = isset( Leads::sub_statuses()[ $sub ] ) ? array( 'sub' => $sub ) : array();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autopotamus-contacts-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- byte order mark so spreadsheet programs read UTF-8.
		fputcsv( $out, Transfer::export_head(), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- streaming the download.
		$page = 1;
		do {
			$rows = Leads::page( $filters, $page, 500 );
			$ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
			$list = Terms::names_for_leads( $ids, 'list' );
			$tag  = Terms::names_for_leads( $ids, 'tag' );
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				fputcsv( $out, Transfer::export_line( $row, array_values( $list[ $id ] ?? array() ), array_values( $tag[ $id ] ?? array() ) ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- streaming the download.
			}
			++$page;
		} while ( 500 === count( $rows ) );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$staged = 'confirm' === $step ? Transfer::staged() : null;
		if ( null !== $staged ) {
			self::confirm( $staged );
			return;
		}
		self::import_form();
		self::export_form();
	}

	/**
	 * The first step form.
	 */
	private static function import_form(): void {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Import contacts', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::PREPARE ) . '" />';
		wp_nonce_field( self::PREPARE );
		echo '<p class="ap-muted">' . esc_html__( 'Step 1 of 2. Nothing is added yet: you will see a count first. The first line of a CSV file needs a column called email. Other columns used: name (or first_name and last_name), and the label of any custom field.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-import-source">' . esc_html__( 'Where from', 'autopotamus' ) . '</label><br /><select id="ap-import-source" name="source"><option value="csv">' . esc_html__( 'A CSV file (up to 5,000 contacts, 2 MB)', 'autopotamus' ) . '</option><option value="users">' . esc_html__( 'WordPress users of this site', 'autopotamus' ) . '</option></select></p>';
		echo '<p><label for="ap-import-file">' . esc_html__( 'CSV file (only for the CSV choice)', 'autopotamus' ) . '</label><br /><input type="file" id="ap-import-file" name="csv" accept=".csv,.txt,text/csv" /></p>';
		Ui::toggle( 'skip_test', true, __( 'Skip made-up addresses', 'autopotamus' ), __( 'Leaves out example.com, localhost, .test and similar addresses.', 'autopotamus' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Check the list', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * The export card.
	 */
	private static function export_form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Export contacts', 'autopotamus' ), number_format_i18n( Leads::total( array() ) ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::EXPORT ) . '" />';
		wp_nonce_field( self::EXPORT );
		echo '<p class="ap-muted">' . esc_html__( 'Your contacts are yours. This downloads a CSV file with every contact, its lists, tags, custom fields and consent record. The file is made when you click and is not kept on the server.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-export-sub">' . esc_html__( 'Which contacts', 'autopotamus' ) . '</label><br /><select id="ap-export-sub" name="sub"><option value="">' . esc_html__( 'All contacts', 'autopotamus' ) . '</option>';
		foreach ( Leads::sub_statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><button type="submit" class="button">' . esc_html__( 'Download CSV', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * The confirm step with the counts.
	 *
	 * @param array $staged Staged import.
	 */
	private static function confirm( array $staged ): void {
		$c = $staged['counts'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Check the counts', 'autopotamus' ), number_format_i18n( (int) $c['valid'] ), $c['valid'] > 0 ? 'ok' : 'warn' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RUN ) . '" />';
		wp_nonce_field( self::RUN );
		echo '<p class="ap-muted">' . esc_html__( 'Step 2 of 2. Nothing has been added yet.', 'autopotamus' ) . '</p>';
		echo '<table class="ap-table"><tbody>';
		foreach ( array(
			__( 'Rows in the file', 'autopotamus' )             => $c['total'],
			__( 'Will be added', 'autopotamus' )                => $c['valid'],
			__( 'Already on your list', 'autopotamus' )         => $c['existing'],
			__( 'Repeated in the file', 'autopotamus' )         => $c['repeated'],
			__( 'Not a valid email address', 'autopotamus' )    => $c['invalid'],
			__( 'Made-up address (skipped)', 'autopotamus' )    => $c['test'],
		) as $label => $n ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( (int) $n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $c['valid'] > 0 ) {
			echo '<p><label for="ap-import-sub">' . esc_html__( 'Status of the new contacts', 'autopotamus' ) . '</label><br /><select id="ap-import-sub" name="sub_status"><option value="pending">' . esc_html__( 'Pending (they have not confirmed)', 'autopotamus' ) . '</option><option value="subscribed">' . esc_html__( 'Subscribed (they agreed to get your emails)', 'autopotamus' ) . '</option></select></p>';
			foreach ( array( 'list' => array( 'list', __( 'Put them in a list (optional)', 'autopotamus' ) ), 'tag' => array( 'tag', __( 'Give them a tag (optional)', 'autopotamus' ) ) ) as $kind => $info ) {
				$items = Terms::all( $kind );
				if ( ! $items ) {
					continue;
				}
				echo '<p><label for="ap-import-' . esc_attr( $info[0] ) . '">' . esc_html( $info[1] ) . '</label><br /><select id="ap-import-' . esc_attr( $info[0] ) . '" name="' . esc_attr( $info[0] ) . '"><option value="0"></option>';
				foreach ( $items as $item ) {
					echo '<option value="' . esc_attr( (string) $item['id'] ) . '">' . esc_html( $item['name'] ) . '</option>';
				}
				echo '</select></p>';
			}
			Ui::toggle( 'permission', false, __( 'I have the right to contact these people', 'autopotamus' ), __( 'You are responsible for the permission (for example GDPR, PDPA, CAN-SPAM). Imported people have no sign-up record, so they have no consent time.', 'autopotamus' ) );
			echo '<p><button type="submit" class="button button-primary" name="op" value="run">' . esc_html__( 'Add these contacts', 'autopotamus' ) . '</button> ';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'There is nothing new to add.', 'autopotamus' ) . '</p><p>';
		}
		echo '<button type="submit" class="button" name="op" value="cancel">' . esc_html__( 'Cancel', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * Stop when the person may not do this.
	 */
	private static function guard(): void {
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
	}
}
