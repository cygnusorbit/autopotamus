<?php
/**
 * Keyword Vault: the right half of Keyword Research. Every saved keyword with search and filters, and the Add keyword popup. Actions use the forms of KeywordsPage.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Keywords;
use Autopotamus\Core\Layout\Screens;
use Autopotamus\Core\SearchConsole;
use Autopotamus\Core\TopicMap;

defined( 'ABSPATH' ) || exit;

final class KeywordVaultPage {

	private const PER_PAGE = 50;

	/**
	 * Print the vault. Keyword Research shows the page notices.
	 */
	public static function render(): void {
		Screens::render(
			'seo_vault',
			array(
				'filters' => array( self::class, 'block_filters' ),
				'list'    => array( self::class, 'block_list' ),
				'pages'   => array( self::class, 'block_pages' ),
			)
		);
	}

	/**
	 * The filters of this request, read once.
	 */
	private static function read(): array {
		static $state = null;
		if ( null !== $state ) {
			return $state;
		}
		$status = isset( $_GET['status'] ) && 'archived' === sanitize_key( wp_unslash( $_GET['status'] ) ) ? 'archived' : 'active'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$intent = isset( $_GET['intent'] ) ? sanitize_key( wp_unslash( $_GET['intent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$intent = isset( Keywords::intents()[ $intent ] ) ? $intent : '';
		$stage  = isset( $_GET['stage'] ) ? sanitize_key( wp_unslash( $_GET['stage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$stage  = isset( Keywords::stages()[ $stage ] ) ? $stage : '';
		$search = isset( $_GET['q'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['q'] ) ), 0, 120 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$base   = Menu::url( 'keywords' );
		$state  = compact( 'status', 'intent', 'stage', 'search', 'page', 'base' );
		return $state;
	}

	/**
	 * The rows of this request, read once.
	 */
	private static function result(): array {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		[
			'status' => $status,
			'intent' => $intent,
			'stage'  => $stage,
			'search' => $search,
			'page'   => $page,
			'base'   => $base,
		] = self::read();
		$posts    = 'active' === $status ? TopicMap::posts() : array();
		$ranks    = 'active' === $status ? SearchConsole::rankings()['rows'] : array();
		$stage_of = static function ( array $row ) use ( $posts, $ranks ): string {
			return Keywords::stage( null !== TopicMap::cover( $row, $posts ), $ranks[ (int) $row['id'] ] ?? null );
		};
		if ( '' !== $stage && 'active' === $status ) {
			$matching = array_values(
				array_filter(
					Keywords::query( $status, $intent, $search, 1, 500 ),
					static function ( array $row ) use ( $stage_of, $stage ): bool {
						return $stage_of( $row ) === $stage;
					}
				)
			);
			$total    = count( $matching );
			$rows     = array_slice( $matching, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		} else {
			$total = Keywords::count( $status, $intent, $search );
			$rows  = Keywords::query( $status, $intent, $search, $page, self::PER_PAGE );
		}
		$out = array(
			'rows'     => $rows,
			'total'    => $total,
			'stage_of' => $stage_of,
		);
		return $out;
	}

	/**
	 * Block: search and filters.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_filters( array $props = array(), array $ctx = array() ): void {
		[
			'status' => $status,
			'intent' => $intent,
			'stage'  => $stage,
			'search' => $search,
			'page'   => $page,
			'base'   => $base,
		] = self::read();
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-card ap-fieldrow">';
		Ui::card_head( __( 'Keyword Vault', 'autopotamus' ), '', 'info', '', '<button type="button" class="button button-primary" data-ap-open="ap-add-keyword">' . esc_html__( 'Add keyword', 'autopotamus' ) . '</button>' );
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'keywords' ) ) . '" />';
		echo '<p><label for="ap-vault-q">' . esc_html__( 'Search', 'autopotamus' ) . '</label><br /><input type="search" class="regular-text" maxlength="120" id="ap-vault-q" name="q" value="' . esc_attr( $search ) . '" /></p>';
		echo '<p><label for="ap-vault-intent">' . esc_html__( 'Intent', 'autopotamus' ) . '</label><br /><select id="ap-vault-intent" name="intent"><option value="">' . esc_html__( 'Any intent', 'autopotamus' ) . '</option>';
		foreach ( Keywords::intents() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $intent, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-vault-status">' . esc_html__( 'Status', 'autopotamus' ) . '</label><br /><select id="ap-vault-status" name="status">';
		echo '<option value="active"' . selected( $status, 'active', false ) . '>' . esc_html__( 'Active', 'autopotamus' ) . ' (' . esc_html( (string) Keywords::total( 'active' ) ) . ')</option>';
		echo '<option value="archived"' . selected( $status, 'archived', false ) . '>' . esc_html__( 'Archived', 'autopotamus' ) . ' (' . esc_html( (string) Keywords::total( 'archived' ) ) . ')</option>';
		echo '</select></p>';
		echo '<p><label for="ap-vault-stage">' . esc_html__( 'Stage (active keywords)', 'autopotamus' ) . '</label><br /><select id="ap-vault-stage" name="stage"><option value="">' . esc_html__( 'Any stage', 'autopotamus' ) . '</option>';
		foreach ( Keywords::stages() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $stage, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><button type="submit" class="button">' . esc_html__( 'Show keywords', 'autopotamus' ) . '</button></p></form>';
		self::add_dialog();
	}

	/**
	 * The Add keyword popup. It sits outside the filter form because forms cannot nest.
	 */
	private static function add_dialog(): void {
		echo '<dialog id="ap-add-keyword" class="ap-dialog" aria-label="' . esc_attr__( 'Add keyword', 'autopotamus' ) . '">';
		KeywordsPage::form_open( 'ap-card' );
		Ui::card_head( __( 'Add keyword', 'autopotamus' ), '', 'info', '', '<button type="button" class="button" data-ap-close="1" aria-label="' . esc_attr__( 'Close', 'autopotamus' ) . '">&times;</button>' );
		echo '<p><label for="ap-kw-new">' . esc_html__( 'Keyword', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="120" id="ap-kw-new" name="keyword" required autofocus /></p>';
		echo '<p><label for="ap-kw-intent-new">' . esc_html__( 'Intent', 'autopotamus' ) . '</label><br />';
		KeywordsPage::intent_select( 'intent', '', 'ap-kw-intent-new' );
		echo '</p><p><button type="button" class="button" data-ap-close="1">' . esc_html__( 'Cancel', 'autopotamus' ) . '</button> <button type="submit" class="button button-primary" name="op" value="add">' . esc_html__( 'Add keyword', 'autopotamus' ) . '</button></p></form></dialog>';
	}

	/**
	 * Block: the keyword table.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_list( array $props = array(), array $ctx = array() ): void {
		$status = self::read()['status'];
		[
			'rows'     => $rows,
			'total'    => $total,
			'stage_of' => $stage_of,
		] = self::result();
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No keywords match.', 'autopotamus' ) . '</p>';
			return;
		}
		echo '<div class="ap-card">';
		Ui::card_head( 'active' === $status ? __( 'Active', 'autopotamus' ) : __( 'Archived', 'autopotamus' ), number_format_i18n( $total ) );
		echo '<table class="ap-table ap-kw-table"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$row_stage = 'active' === $status ? $stage_of( $row ) : '';
			$badge     = array( 'researched' => 'info', 'targeted' => 'warn', 'ranking' => 'ok' );
			echo '<tr><td data-sort="' . esc_attr( $row['keyword'] ) . '"><strong>' . esc_html( $row['keyword'] ) . '</strong><br />' . ( '' !== $row_stage ? '<span class="ap-badge ap-badge--' . esc_attr( $badge[ $row_stage ] ) . '">' . esc_html( Keywords::stages()[ $row_stage ] ) . '</span>' : '<span class="ap-muted">' . esc_html__( 'Archived', 'autopotamus' ) . '</span>' ) . '</td><td><div class="ap-kw-actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both branches escaped.
			KeywordsPage::form_open();
			echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ) . '" />';
			echo '<label class="screen-reader-text" for="ap-kw-intent-' . esc_attr( $row['id'] ) . '">' . esc_html__( 'Intent', 'autopotamus' ) . '</label>';
			KeywordsPage::intent_select( 'intent', $row['intent'], 'ap-kw-intent-' . $row['id'] );
			echo ' <button type="submit" class="button" name="op" value="intent">' . esc_html__( 'Save', 'autopotamus' ) . '</button></form>';
			KeywordsPage::form_open();
			echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ) . '" />';
			echo '<button type="submit" class="button" name="op" value="' . esc_attr( 'active' === $status ? 'archive' : 'restore' ) . '">' . esc_html( 'active' === $status ? __( 'Archive', 'autopotamus' ) : __( 'Restore', 'autopotamus' ) ) . '</button></form>';
			echo '</div></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Block: paging links.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_pages( array $props = array(), array $ctx = array() ): void {
		[
			'status' => $status,
			'intent' => $intent,
			'stage'  => $stage,
			'search' => $search,
			'page'   => $page,
			'base'   => $base,
		] = self::read();
		$total = self::result()['total'];
		if ( ! self::result()['rows'] ) {
			return;
		}

		$links = paginate_links(
			array(
				'base'      => add_query_arg(
					array(
						'status' => $status,
						'intent' => $intent,
						'stage'  => $stage,
						'q'      => $search,
						'paged'  => '%#%',
					),
					$base
				),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( $total / self::PER_PAGE ),
				'type'      => 'plain',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		if ( $links ) {
			echo '<p class="ap-pagination">' . wp_kses_post( $links ) . '</p>';
		}
	}
}
