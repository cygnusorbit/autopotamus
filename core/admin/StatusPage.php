<?php
/**
 * Status page: what is installed and whether the minimum versions are met. Only facts read from this site; nothing is sent anywhere.
 * Minimum versions come from the plugin header, so they are written in one place.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Modules;

defined( 'ABSPATH' ) || exit;

final class StatusPage {

	/**
	 * Version and environment checks, shared with the Setup Wizard.
	 *
	 * @return array<int,array{0:string,1:string,2:?bool}> Label, value, ok (null when it is only information).
	 */
	public static function checks(): array {
		$need = get_file_data(
			AUTOPOTAMUS_FILE,
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
			)
		);
		$rows = array(
			array( __( 'Autopotamus', 'autopotamus' ), AUTOPOTAMUS_VERSION, null ),
			array( __( 'Extension API', 'autopotamus' ), (string) AUTOPOTAMUS_API_VERSION, null ),
			array(
				__( 'WordPress', 'autopotamus' ),
				/* translators: 1: installed version, 2: minimum version. */
				sprintf( __( '%1$s (needs %2$s or newer)', 'autopotamus' ), get_bloginfo( 'version' ), $need['wp'] ),
				version_compare( get_bloginfo( 'version' ), $need['wp'], '>=' ),
			),
			array(
				__( 'PHP', 'autopotamus' ),
				/* translators: 1: installed version, 2: minimum version. */
				sprintf( __( '%1$s (needs %2$s or newer)', 'autopotamus' ), PHP_VERSION, $need['php'] ),
				version_compare( PHP_VERSION, $need['php'], '>=' ),
			),
			array(
				__( 'Autopotamus Pro', 'autopotamus' ),
				defined( 'AUTOPOTAMUS_PRO_VERSION' )
					/* translators: %s: Pro version. */
					? sprintf( __( 'Active, version %s', 'autopotamus' ), AUTOPOTAMUS_PRO_VERSION )
					: __( 'Not active', 'autopotamus' ),
				null,
			),
		);

		$rows[] = array(
			__( 'Encryption for API keys', 'autopotamus' ),
			\Autopotamus\Core\Crypto::available() ? __( 'libsodium, self-test run just now', 'autopotamus' ) : __( 'libsodium is missing on this server', 'autopotamus' ),
			\Autopotamus\Core\Crypto::self_test(),
		);
		$sources  = array(
			'constant' => __( 'AUTOPOTAMUS_SECRET in wp-config.php', 'autopotamus' ),
			'salts'    => __( 'WordPress salts in wp-config.php', 'autopotamus' ),
			'database' => __( 'Generated salts stored in the database (add salts to wp-config.php)', 'autopotamus' ),
		);
		$source   = \Autopotamus\Core\Crypto::key_source();
		$rows[]   = array( __( 'Encryption key comes from', 'autopotamus' ), $sources[ $source ], 'database' !== $source );

		return $rows;
	}

	/**
	 * Print check rows as a table.
	 *
	 * @param array  $rows  Rows from checks().
	 * @param string $title Optional card title; the Setup Wizard prints the rows inside its own card and passes none.
	 */
	public static function print_rows( array $rows, string $title = '' ): void {
		echo '<div class="ap-card">';
		if ( '' !== $title ) {
			Ui::card_head( $title );
		}
		echo '<table class="ap-table"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] );
			if ( null !== $row[2] ) {
				echo ' <span class="ap-badge ' . ( $row[2] ? 'ap-badge--ok' : 'ap-badge--bad' ) . '">' . ( $row[2] ? esc_html__( 'OK', 'autopotamus' ) : esc_html__( 'Needs attention', 'autopotamus' ) ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		self::print_rows( self::checks(), __( 'Setup and health', 'autopotamus' ) );

		$defs = Modules::all();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Modules', 'autopotamus' ), number_format_i18n( count( $defs ) ) );
		if ( ! $defs ) {
			echo '<p class="ap-muted">' . esc_html__( 'No modules are registered yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><tbody>';
		foreach ( $defs as $id => $def ) {
			echo '<tr><th scope="row">' . esc_html( (string) $def['name'] ) . '</th><td>' . ( Modules::is_enabled( (string) $id ) ? esc_html__( 'On', 'autopotamus' ) : esc_html__( 'Off', 'autopotamus' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
