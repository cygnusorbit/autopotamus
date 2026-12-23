<?php
/**
 * Earnings CSV import screens: upload a file, match its columns, add the rows. Shown on Revenue Manager > Earnings.
 * Both steps post to admin-post.php with a nonce and the admin capability. The file is read from the upload temp file and never kept.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Earnings;
use Autopotamus\Core\EarningsImport;

defined( 'ABSPATH' ) || exit;

final class EarningsImportPage {

	public const PREPARE = 'autopotamus_earning_prepare';
	public const RUN     = 'autopotamus_earning_import';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::PREPARE, array( self::class, 'prepare' ) );
		add_action( 'admin_post_' . self::RUN, array( self::class, 'run' ) );
	}

	/**
	 * Permission check shared by both steps.
	 */
	private static function guard(): void {
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Step one: read the file and keep its rows for the match step.
	 */
	public static function prepare(): void {
		check_admin_referer( self::PREPARE );
		self::guard();
		$back  = Menu::url( 'rev_earnings' );
		$file  = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each part is checked below; the file is read from the PHP temp file only.
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp   = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name  = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			Notices::flash( 'error', __( 'Choose a CSV file first.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'csv', 'txt' ), true ) || $size > EarningsImport::MAX_BYTES ) {
			Notices::flash( 'error', __( 'Use a .csv file of at most 2 MB.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$table = EarningsImport::read( $tmp );
		if ( is_wp_error( $table ) ) {
			Notices::flash( 'error', $table->get_error_message() );
			wp_safe_redirect( $back );
			exit;
		}
		EarningsImport::stage( $table );
		wp_safe_redirect( add_query_arg( 'step', 'match', $back ) );
		exit;
	}

	/**
	 * Step two: add the rows with the chosen columns, or cancel.
	 */
	public static function run(): void {
		check_admin_referer( self::RUN );
		self::guard();
		$back = Menu::url( 'rev_earnings' );
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'cancel' === $op ) {
			EarningsImport::clear();
			Notices::flash( 'success', __( 'Import cancelled. Nothing was added.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$table = EarningsImport::staged();
		if ( null === $table ) {
			Notices::flash( 'error', __( 'The file has expired. Please upload it again.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$back_match = add_query_arg( 'step', 'match', $back );
		$raw_map    = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is turned into a whole number below.
		$map        = array();
		foreach ( EarningsImport::FIELDS as $field ) {
			$map[ $field ] = isset( $raw_map[ $field ] ) && is_scalar( $raw_map[ $field ] ) ? max( -1, min( 99, (int) $raw_map[ $field ] ) ) : -1;
		}
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		if ( ! isset( Earnings::sources()[ $source ] ) ) {
			Notices::flash( 'error', __( 'Choose where the money in this file came from.', 'autopotamus' ) );
			wp_safe_redirect( $back_match );
			exit;
		}
		if ( $map['date'] < 0 || $map['amount'] < 0 ) {
			Notices::flash( 'error', __( 'Match a column to Date and a column to Amount first. Nothing was added.', 'autopotamus' ) );
			wp_safe_redirect( $back_match );
			exit;
		}
		$format   = isset( $_POST['date_format'] ) ? sanitize_key( wp_unslash( $_POST['date_format'] ) ) : 'auto';
		$format   = isset( EarningsImport::date_formats()[ $format ] ) ? $format : 'auto';
		$currency = isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '';
		$header   = isset( $_POST['has_header'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['has_header'] ) );
		$res      = EarningsImport::run( $table, $header, $map, $source, $currency, $format );
		EarningsImport::clear();
		$text = sprintf(
			/* translators: 1: added, 2: skipped, 3: failed. */
			__( 'Import done: %1$s added, %2$s skipped (already in the ledger), %3$s failed.', 'autopotamus' ),
			number_format_i18n( $res['added'] ),
			number_format_i18n( $res['skipped'] ),
			number_format_i18n( $res['failed'] )
		);
		if ( $res['errors'] ) {
			$text .= ' ' . implode( ' ', $res['errors'] );
		}
		Notices::flash( $res['failed'] > 0 && 0 === $res['added'] ? 'error' : 'success', $text );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * What to show on the Earnings screen: the match step when a file waits, otherwise the upload card.
	 */
	public static function render(): void {
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$data = 'match' === $step ? EarningsImport::staged() : null;
		if ( null !== $data ) {
			self::match_form( $data );
			return;
		}
		self::upload_form();
	}

	/**
	 * The upload card.
	 */
	private static function upload_form(): void {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Import earnings from a CSV file', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::PREPARE ) . '" />';
		wp_nonce_field( self::PREPARE );
		echo '<p class="ap-muted">' . esc_html__( 'Step 1 of 2. Download a report from AdSense, Amazon, Affigato or any other network as a CSV file and choose it here. Nothing is added yet: you will match the columns first. The file is read on this site and is not kept. Up to 5,000 rows and 2 MB.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-earn-file">' . esc_html__( 'CSV file', 'autopotamus' ) . '</label><br /><input type="file" id="ap-earn-file" name="csv" accept=".csv,.txt,text/csv" /></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Read the file', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * The match card: choose which column is which, and see the first rows.
	 *
	 * @param array $table Rows of cells kept from step one.
	 */
	private static function match_form( array $table ): void {
		$guess = EarningsImport::guess( $table[0] );
		$found = EarningsImport::detect( $table[0] );
		$names = array(
			'date'     => __( 'Date', 'autopotamus' ),
			'amount'   => __( 'Amount', 'autopotamus' ),
			'currency' => __( 'Currency (optional)', 'autopotamus' ),
			'article'  => __( 'Article address or post number (optional)', 'autopotamus' ),
			'id'       => __( 'Row id or order number (optional)', 'autopotamus' ),
			'note'     => __( 'Note (optional)', 'autopotamus' ),
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		/* translators: %s: number of rows. */
		Ui::card_head( __( 'Match the columns', 'autopotamus' ), sprintf( _n( '%s row', '%s rows', count( $table ) - 1, 'autopotamus' ), number_format_i18n( count( $table ) - 1 ) ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RUN ) . '" />';
		wp_nonce_field( self::RUN );
		echo '<p class="ap-muted">' . esc_html__( 'Step 2 of 2. Say which column holds what. The first rows of your file are shown below. Rows already imported before are skipped, so importing the same file twice is safe.', 'autopotamus' ) . '</p>';
		echo '<table class="ap-table"><tbody>';
		foreach ( array_slice( $table, 0, 4 ) as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . esc_html( wp_html_excerpt( $cell, 40, '...' ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		Ui::toggle( 'has_header', true, __( 'The first row is a header', 'autopotamus' ), __( 'Turn off if the first row is already data.', 'autopotamus' ) );
		echo '<p><label for="ap-ei-source">' . esc_html__( 'Where this money came from', 'autopotamus' ) . '</label><br /><select id="ap-ei-source" name="source">';
		foreach ( Earnings::sources() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $found['source'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		foreach ( $names as $field => $label ) {
			echo '<p><label for="ap-ei-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><br /><select id="ap-ei-' . esc_attr( $field ) . '" name="map[' . esc_attr( $field ) . ']"><option value="-1">' . esc_html__( '(none)', 'autopotamus' ) . '</option>';
			foreach ( $table[0] as $i => $head ) {
				/* translators: 1: column number, 2: header text. */
				echo '<option value="' . esc_attr( (string) $i ) . '"' . selected( $guess[ $field ], $i, false ) . '>' . esc_html( sprintf( __( 'Column %1$d: %2$s', 'autopotamus' ), $i + 1, wp_html_excerpt( $head, 40, '...' ) ) ) . '</option>';
			}
			echo '</select></p>';
		}
		echo '<p><label for="ap-ei-format">' . esc_html__( 'Date format in the file', 'autopotamus' ) . '</label><br /><select id="ap-ei-format" name="date_format">';
		foreach ( EarningsImport::date_formats() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-ei-defcur">' . esc_html__( 'Currency when the file has no currency column', 'autopotamus' ) . '</label><br /><input type="text" id="ap-ei-defcur" name="currency" size="4" maxlength="3" value="' . esc_attr( '' !== $found['currency'] ? $found['currency'] : 'USD' ) . '" /></p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="import">' . esc_html__( 'Add the rows', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="cancel">' . esc_html__( 'Cancel', 'autopotamus' ) . '</button></p></form>';
	}
}
