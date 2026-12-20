<?php
/**
 * SEO Manager > Competitor Check: compare up to 3 pages you type with one of your own posts. Uses admin-post with a nonce and the admin capability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\CompetitorCheck;

defined( 'ABSPATH' ) || exit;

final class CompetitorPage {

	public const ACTION = 'autopotamus_competitor';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Transient key for this person's latest result.
	 */
	private static function key(): string {
		return 'autopotamus_comp_' . get_current_user_id();
	}

	/**
	 * Request the pages and keep the figures for an hour.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$raw   = isset( $_POST['url'] ) && is_array( $_POST['url'] ) ? array_slice( wp_unslash( $_POST['url'] ), 0, CompetitorCheck::MAX_PAGES ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each address is cleaned by esc_url_raw below.
		$urls  = array();
		foreach ( $raw as $u ) {
			$u = is_string( $u ) ? trim( $u ) : '';
			if ( '' !== $u ) {
				$urls[] = $u;
			}
		}
		if ( ! $urls ) {
			Notices::flash( 'error', __( 'Type at least one competitor page address.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'seo_competitor' ) );
			exit;
		}
		$pages = array();
		foreach ( $urls as $u ) {
			$res     = CompetitorCheck::fetch( $u );
			$pages[] = is_wp_error( $res ) ? array( 'url' => esc_url_raw( $u ), 'error' => $res->get_error_message() ) : $res;
		}
		$own      = null;
		$own_text = '';
		$post_id  = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post     = $post_id ? get_post( $post_id ) : null;
		if ( $post instanceof \WP_Post && 'post' === $post->post_type && 'publish' === $post->post_status ) {
			$own             = CompetitorCheck::analyse( (string) $post->post_content, home_url() );
			$own['title']    = get_the_title( $post );
			$own['url']      = (string) get_permalink( $post );
			$own_text        = wp_strip_all_tags( (string) $post->post_content );
		}
		$good = array_values( array_filter( $pages, static fn( $p ) => empty( $p['error'] ) ) );
		set_transient(
			self::key(),
			array(
				'own'   => $own,
				'pages' => $pages,
				'gaps'  => $own ? CompetitorCheck::gaps( $own_text, $good ) : array(),
			),
			HOUR_IN_SECONDS
		);
		wp_safe_redirect( Menu::url( 'seo_competitor' ) );
		exit;
	}

	/**
	 * One comparison row.
	 *
	 * @param string $label Row heading.
	 * @param array  $page  Figures.
	 */
	private static function row( string $label, array $page ): void {
		$h2 = 0;
		foreach ( $page['headings'] as $h ) {
			if ( $h['level'] >= 2 ) {
				++$h2;
			}
		}
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $page['title'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $page['words'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $h2 ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $page['images'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $page['links_in'] ) ) . ' / ' . esc_html( number_format_i18n( $page['links_out'] ) ) . '</td><td>' . ( $page['faq'] ? esc_html__( 'Yes', 'autopotamus' ) : esc_html__( 'No', 'autopotamus' ) ) . '</td></tr>';
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Pages to compare', 'autopotamus' ), '3', 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-comp-post">' . esc_html__( 'Your post (optional)', 'autopotamus' ) . '</label><br /><select id="ap-comp-post" name="post_id"><option value="0">' . esc_html__( 'None', 'autopotamus' ) . '</option>';
		foreach ( $posts as $p ) {
			echo '<option value="' . esc_attr( (string) $p->ID ) . '">' . esc_html( get_the_title( $p ) ) . '</option>';
		}
		echo '</select></p>';
		for ( $i = 1; $i <= CompetitorCheck::MAX_PAGES; $i++ ) {
			/* translators: %d: number. */
			echo '<p><label for="ap-comp-url-' . esc_attr( (string) $i ) . '">' . esc_html( sprintf( __( 'Competitor page %d', 'autopotamus' ), $i ) ) . '</label><br /><input type="url" class="regular-text" maxlength="500" id="ap-comp-url-' . esc_attr( (string) $i ) . '" name="url[]" placeholder="https://" /></p>';
		}
		echo '<p class="ap-muted">' . esc_html__( 'When you press the button, your server requests each address once, from your site and not from your visitors. Nothing from your site is sent. Pages that block requests will show an error. Search results are not used: you choose the pages.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Check pages', 'autopotamus' ) . '</button></p></form>';

		$stored = get_transient( self::key() );
		if ( ! is_array( $stored ) || empty( $stored['pages'] ) ) {
			return;
		}
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Comparison', 'autopotamus' ), esc_html( (string) count( $stored['pages'] ) ), 'info' );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Title', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Words', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Sub-headings', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Images', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Links in / out', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'FAQ markup', 'autopotamus' ) . '</th></tr></thead><tbody>';
		if ( ! empty( $stored['own'] ) ) {
			self::row( __( 'Your post', 'autopotamus' ), $stored['own'] );
		}
		foreach ( $stored['pages'] as $page ) {
			if ( ! empty( $page['error'] ) ) {
				echo '<tr><th scope="row">' . esc_html( (string) $page['url'] ) . '</th><td colspan="6"><span class="ap-badge ap-badge--bad">' . esc_html( (string) $page['error'] ) . '</span></td></tr>';
				continue;
			}
			self::row( (string) wp_parse_url( (string) $page['url'], PHP_URL_HOST ), $page );
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'Words are counted on the page text without menus and footers. Links in / out count links to the same site and to other sites. These are figures to compare, not a ranking score.', 'autopotamus' ) . '</p></div>';

		if ( ! empty( $stored['own'] ) ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Topics competitors cover that your post does not seem to', 'autopotamus' ), esc_html( (string) count( (array) $stored['gaps'] ) ), 'warn' );
			if ( empty( $stored['gaps'] ) ) {
				echo '<p class="ap-muted">' . esc_html__( 'No competitor sub-heading stood out as missing.', 'autopotamus' ) . '</p></div>';
			} else {
				echo '<ul>';
				foreach ( (array) $stored['gaps'] as $g ) {
					echo '<li>' . esc_html( (string) $g ) . '</li>';
				}
				echo '</ul><p class="ap-muted">' . esc_html__( 'A heading is listed when fewer than half of its longer words appear in your post. Read them as ideas, not as orders.', 'autopotamus' ) . '</p></div>';
			}
		}
	}
}
