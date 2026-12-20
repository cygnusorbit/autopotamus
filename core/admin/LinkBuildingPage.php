<?php
/**
 * Link Building screen: Link ideas and Orphaned posts. Read-only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\LinkBuilding;

defined( 'ABSPATH' ) || exit;

final class LinkBuildingPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$data = LinkBuilding::analyse();
		$view = isset( $_GET['view'] ) && 'orphans' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'orphans' : 'ideas'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$orph = array_keys( array_filter( $data['graph']['count'], static function ( int $n ): bool { return 0 === $n; } ) );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Link Building', 'autopotamus' ), sprintf( /* translators: 1: posts, 2: orphaned posts. */ __( '%1$d posts, %2$d orphaned', 'autopotamus' ), count( $data['posts'] ), count( $orph ) ), $orph ? 'warn' : 'ok' );
		echo '<p class="ap-muted">' . esc_html__( 'Looks at your published posts (up to 500). No AI is used and nothing is sent or changed. Add the links yourself in the post editor. Outreach drafts are not built yet.', 'autopotamus' ) . '</p></div>';
		Ui::sub_tabs(
			array(
				'ideas'   => array( __( 'Link ideas', 'autopotamus' ), add_query_arg( 'view', 'ideas', Menu::url( 'seo_links' ) ) ),
				'orphans' => array( __( 'Orphaned posts', 'autopotamus' ), add_query_arg( 'view', 'orphans', Menu::url( 'seo_links' ) ) ),
			),
			$view,
			static function () use ( $view, $data, $orph ): void {
				'orphans' === $view ? self::orphans( $data, $orph ) : self::ideas( $data );
			},
			__( 'Link Building views', 'autopotamus' )
		);
	}

	/**
	 * Title of a post as an edit link.
	 *
	 * @param array $data Analysis.
	 * @param int   $id   Post id.
	 */
	private static function post_link( array $data, int $id ): string {
		$post = $data['posts'][ $id ] ?? null;
		if ( ! $post ) {
			return '';
		}
		$link = get_edit_post_link( $id, 'raw' );
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $post->post_title ) . '</a>' : esc_html( $post->post_title );
	}

	/**
	 * Link ideas.
	 *
	 * @param array $data Analysis.
	 */
	private static function ideas( array $data ): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Link ideas', 'autopotamus' ), number_format_i18n( count( $data['ideas'] ) ) );
		if ( ! $data['ideas'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'No ideas found. An idea appears when one post mentions the topic of another post without linking to it.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'In this post', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Link the words', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'To this post', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Links in', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $data['ideas'] as $idea ) {
			echo '<tr><td>' . self::post_link( $data, $idea['source'] ) . '</td><td>' . esc_html( $idea['phrase'] ) . '</td><td>' . self::post_link( $data, $idea['target'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( (int) ( $data['graph']['count'][ $idea['target'] ] ?? 0 ) ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post_link() escapes.
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Orphaned posts.
	 *
	 * @param array $data  Analysis.
	 * @param int[] $orph  Post ids nobody links to.
	 */
	private static function orphans( array $data, array $orph ): void {
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Orphaned posts', 'autopotamus' ), number_format_i18n( count( $orph ) ) );
		if ( ! $orph ) {
			echo '<p class="ap-muted">' . esc_html__( 'Every published post has at least one link from another post.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$ideas = array();
		foreach ( $data['ideas'] as $idea ) {
			$ideas[ $idea['target'] ] = ( $ideas[ $idea['target'] ] ?? 0 ) + 1;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Post', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Date', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Link ideas for it', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $orph as $id ) {
			$post = $data['posts'][ $id ] ?? null;
			if ( $post ) {
				echo '<tr><td>' . self::post_link( $data, (int) $id ) . '</td><td class="ap-nowrap">' . esc_html( get_the_date( 'Y-m-d', $post ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $ideas[ $id ] ?? 0 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- post_link() escapes.
			}
		}
		echo '</tbody></table></div>';
	}
}
