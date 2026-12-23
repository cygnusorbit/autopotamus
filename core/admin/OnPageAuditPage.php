<?php
/**
 * On-Page Audit screen: choose a post and a keyword, see a score and the list of checks (see OnPageAudit). Read-only: nothing is saved or changed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Keywords;
use Autopotamus\Core\OnPageAudit;
use Autopotamus\Core\SeoAdapters;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class OnPageAuditPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice, nothing is saved.
		$keyword = isset( $_GET['keyword'] ) ? Keywords::normalize( sanitize_text_field( wp_unslash( $_GET['keyword'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice.
		$posts   = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'post_status'      => array( 'publish', 'draft', 'pending', 'future' ),
				'numberposts'      => 100,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-card ap-fieldrow">';
		Ui::card_head( __( 'Choose a post', 'autopotamus' ) );
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'seo_audit' ) ) . '" />';
		echo '<p><label for="ap-audit-post">' . esc_html__( 'Post or page', 'autopotamus' ) . '</label><br /><select id="ap-audit-post" name="post"><option value="">' . esc_html__( 'Choose one', 'autopotamus' ) . '</option>';
		foreach ( $posts as $item ) {
			echo '<option value="' . esc_attr( (string) $item->ID ) . '"' . selected( $post_id, $item->ID, false ) . '>' . esc_html( '' !== $item->post_title ? $item->post_title : __( '(no title)', 'autopotamus' ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-audit-keyword">' . esc_html__( 'Keyword (leave empty to use the SEO plugin focus keyword)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" maxlength="120" id="ap-audit-keyword" name="keyword" list="ap-audit-keywords" value="' . esc_attr( $keyword ) . '" /><datalist id="ap-audit-keywords">';
		foreach ( Keywords::query( 'active', '', '', 1, 100 ) as $row ) {
			echo '<option value="' . esc_attr( $row['keyword'] ) . '"></option>';
		}
		echo '</datalist></p><p><button type="submit" class="button button-primary">' . esc_html__( 'Run audit', 'autopotamus' ) . '</button></p></form>';

		if ( $post_id < 1 ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			echo '<p class="ap-muted">' . esc_html__( 'That post was not found, or you may not edit it.', 'autopotamus' ) . '</p>';
			return;
		}
		if ( '' === $keyword ) {
			$keyword = Keywords::normalize( SeoAdapters::read( $post_id, 'focus' ) );
		}
		$result = OnPageAudit::run(
			array(
				'title'     => $post->post_title,
				'slug'      => $post->post_name,
				'html'      => $post->post_content,
				'meta'      => SeoAdapters::read( $post_id, 'desc' ),
				'keyword'   => $keyword,
				'min_words' => (int) Settings::get( 'audit_min_words' ),
				'host'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
		$variant = $result['score'] >= 80 ? 'ok' : ( $result['score'] >= 50 ? 'warn' : 'bad' );
		$labels  = array(
			OnPageAudit::PASS => __( 'Good', 'autopotamus' ),
			OnPageAudit::WARN => __( 'Improve', 'autopotamus' ),
			OnPageAudit::FAIL => __( 'Fix', 'autopotamus' ),
		);
		$badges  = array(
			OnPageAudit::PASS => 'ok',
			OnPageAudit::WARN => 'warn',
			OnPageAudit::FAIL => 'bad',
		);
		echo '<div class="ap-card">';
		/* translators: %d: score out of 100. */
		Ui::card_head( $post->post_title, sprintf( __( 'Score %d of 100', 'autopotamus' ), $result['score'] ), $variant, (string) get_edit_post_link( $post_id, 'raw' ) );
		if ( ! $result['has_keyword'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'No keyword was chosen and the SEO plugin has no focus keyword for this post, so the keyword checks were skipped.', 'autopotamus' ) . '</p>';
		} else {
			/* translators: %s: keyword. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Keyword: %s', 'autopotamus' ), $keyword ) ) . '</p>';
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Check', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Result', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Detail', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $result['checks'] as $check ) {
			echo '<tr><th scope="row">' . esc_html( $check['label'] ) . '</th><td><span class="ap-badge ap-badge--' . esc_attr( $badges[ $check['status'] ] ) . '">' . esc_html( $labels[ $check['status'] ] ) . '</span></td><td>' . esc_html( $check['detail'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'The checks read the saved post text only. Nothing is sent anywhere and nothing is changed.', 'autopotamus' ) . '</p></div>';
	}
}
