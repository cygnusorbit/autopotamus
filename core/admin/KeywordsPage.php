<?php
/**
 * Keywords and Topics screen (Keywords list for now): add, suggest, set intent, archive and restore. Every action runs through Abilities::run.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Keywords;

defined( 'ABSPATH' ) || exit;

final class KeywordsPage {

	public const ACTION = 'autopotamus_keywords';

	private const PER_PAGE = 50;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Run the clicked action as an ability, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$text   = static function ( string $name ): string {
			return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in handle().
		};
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$result = null;
		if ( 'add' === $op ) {
			$result = Abilities::run(
				'keyword_add',
				array(
					'keyword' => $text( 'keyword' ),
					'intent'  => sanitize_key( $text( 'intent' ) ),
				),
				'admin'
			);
		} elseif ( 'suggest' === $op ) {
			$result = Abilities::run( 'keyword_suggest', array( 'seed' => $text( 'seed' ) ), 'admin' );
		} elseif ( 'intent' === $op ) {
			$result = Abilities::run(
				'keyword_intent',
				array(
					'id'     => $id,
					'intent' => sanitize_key( $text( 'intent' ) ),
				),
				'admin'
			);
		} elseif ( 'archive' === $op || 'restore' === $op ) {
			$result = Abilities::run( 'keyword_' . $op, array( 'id' => $id ), 'admin' );
		} elseif ( 'clear' === $op ) {
			delete_transient( Keywords::suggestions_key() );
		}
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} elseif ( is_array( $result ) && isset( $result['summary'] ) ) {
			Notices::flash( 'success', (string) $result['summary'] );
		}
		wp_safe_redirect( Menu::url( 'keywords' ) );
		exit;
	}

	/**
	 * Print the opening of a small form for this screen.
	 *
	 * @param string $class CSS class.
	 */
	private static function form_open( string $class = 'ap-inline' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
	}

	/**
	 * Print an intent select.
	 *
	 * @param string $name     Field name.
	 * @param string $selected Selected intent.
	 * @param string $id       Element id.
	 */
	private static function intent_select( string $name, string $selected, string $id ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"><option value="">' . esc_html__( 'Not set', 'autopotamus' ) . '</option>';
		foreach ( Keywords::intents() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $selected, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$status = isset( $_GET['status'] ) && 'archived' === sanitize_key( wp_unslash( $_GET['status'] ) ) ? 'archived' : 'active'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$limit  = Keywords::limit();
		$active = Keywords::total( 'active' );

		echo '<p class="ap-muted">';
		echo esc_html(
			$limit > 0
				/* translators: 1: active keywords, 2: keyword limit. */
				? sprintf( __( '%1$d of %2$d active keywords used.', 'autopotamus' ), $active, $limit )
				/* translators: %d: active keywords. */
				: sprintf( __( '%d active keywords. There is no limit set.', 'autopotamus' ), $active )
		);
		echo '</p>';

		self::form_open( 'ap-card' );
		echo '<p><label for="ap-kw-new">' . esc_html__( 'Keyword', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="120" id="ap-kw-new" name="keyword" /></p>';
		echo '<p><label for="ap-kw-intent-new">' . esc_html__( 'Intent', 'autopotamus' ) . '</label><br />';
		self::intent_select( 'intent', '', 'ap-kw-intent-new' );
		echo '</p><p><button type="submit" class="button button-primary" name="op" value="add">' . esc_html__( 'Add keyword', 'autopotamus' ) . '</button></p></form>';

		self::form_open( 'ap-card' );
		echo '<p><label for="ap-kw-seed">' . esc_html__( 'Seed word (optional)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="80" id="ap-kw-seed" name="seed" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Pressing the button sends your niche, country, language, audience, main outcome and the seed word to your default provider, once. Suggestions are saved only when you add them.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button" name="op" value="suggest">' . esc_html__( 'Suggest keywords', 'autopotamus' ) . '</button></p></form>';

		$suggested = get_transient( Keywords::suggestions_key() );
		if ( is_array( $suggested ) && $suggested ) {
			echo '<div class="ap-card"><h2 class="ap-subtitle">' . esc_html__( 'Suggestions to review', 'autopotamus' ) . '</h2><table class="ap-table"><tbody>';
			foreach ( $suggested as $keyword ) {
				if ( Keywords::find( (string) $keyword ) ) {
					continue;
				}
				echo '<tr><th scope="row">' . esc_html( (string) $keyword ) . '</th><td>';
				self::form_open();
				echo '<input type="hidden" name="keyword" value="' . esc_attr( (string) $keyword ) . '" />';
				echo '<button type="submit" class="button" name="op" value="add">' . esc_html__( 'Add keyword', 'autopotamus' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
			self::form_open();
			echo '<button type="submit" class="button" name="op" value="clear">' . esc_html__( 'Clear suggestions', 'autopotamus' ) . '</button></form></div>';
		}

		$base = Menu::url( 'keywords' );
		echo '<p class="ap-filters">';
		foreach ( array(
			'active'   => __( 'Active', 'autopotamus' ),
			'archived' => __( 'Archived', 'autopotamus' ),
		) as $key => $label ) {
			echo '<a href="' . esc_url( 'active' === $key ? $base : add_query_arg( 'status', $key, $base ) ) . '"' . ( $key === $status ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . ' (' . esc_html( (string) Keywords::total( $key ) ) . ')</a> ';
		}
		echo '</p>';

		$rows = Keywords::page( $status, $page, self::PER_PAGE );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No keywords here yet.', 'autopotamus' ) . '</p>';
			return;
		}
		echo '<div class="ap-card"><table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Keyword', 'autopotamus' ), __( 'Intent', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['keyword'] ) . '</td><td>';
			self::form_open();
			echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ) . '" />';
			self::intent_select( 'intent', $row['intent'], 'ap-kw-intent-' . $row['id'] );
			echo ' <button type="submit" class="button" name="op" value="intent">' . esc_html__( 'Save', 'autopotamus' ) . '</button></form></td><td>';
			self::form_open();
			echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ) . '" />';
			echo '<button type="submit" class="button" name="op" value="' . esc_attr( 'active' === $status ? 'archive' : 'restore' ) . '">' . esc_html( 'active' === $status ? __( 'Archive', 'autopotamus' ) : __( 'Restore', 'autopotamus' ) ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', 'active' === $status ? $base : add_query_arg( 'status', $status, $base ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( Keywords::total( $status ) / self::PER_PAGE ),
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
