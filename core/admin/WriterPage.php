<?php
/**
 * AI Writer screen (Generate tab): choose a keyword and create a draft. Runs the generate_article ability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\Templates;
use Autopotamus\Core\Writer;

defined( 'ABSPATH' ) || exit;

final class WriterPage {

	public const ACTION = 'autopotamus_writer';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Create a draft for the chosen keyword, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$image  = isset( $_POST['image'] ) ? sanitize_key( wp_unslash( $_POST['image'] ) ) : '';
		$result = Abilities::run(
			'generate_article',
			array(
				'keyword_id' => isset( $_POST['keyword_id'] ) ? absint( $_POST['keyword_id'] ) : 0,
				'force'      => ! empty( $_POST['force'] ),
				'template_id' => isset( $_POST['template_id'] ) ? sanitize_key( wp_unslash( $_POST['template_id'] ) ) : '',
				'image'      => in_array( $image, array( '0', '1' ), true ) ? $image : '',
			),
			'admin'
		);
		if ( is_wp_error( $result ) ) {
			Notices::flash( 'error', $result->get_error_message() );
		} else {
			Notices::flash( 'success', (string) $result['summary'] );
		}
		wp_safe_redirect( Menu::url( 'writer' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$keywords = Keywords::page( 'active', 1, 200 );
		if ( ! $keywords ) {
			echo '<p class="ap-muted">' . esc_html__( 'Add a keyword first.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Open Keywords and Topics', 'autopotamus' ) . '</a></p>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
			Ui::card_head( __( 'AI Writer', 'autopotamus' ) );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
			echo '<p><label for="ap-writer-kw">' . esc_html__( 'Keyword', 'autopotamus' ) . '</label><br /><select id="ap-writer-kw" name="keyword_id">';
			$want = isset( $_GET['keyword_id'] ) ? absint( $_GET['keyword_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of the keyword to preselect.
			foreach ( $keywords as $row ) {
				echo '<option value="' . esc_attr( $row['id'] ) . '"' . selected( $want, (int) $row['id'], false ) . '>' . esc_html( $row['keyword'] ) . '</option>';
			}
			echo '</select></p>';
			$templates = Templates::all();
			if ( $templates ) {
				echo '<p><label for="ap-writer-template">' . esc_html__( 'Template', 'autopotamus' ) . '</label><br /><select id="ap-writer-template" name="template_id"><option value="">' . esc_html__( 'No template', 'autopotamus' ) . '</option>';
				foreach ( $templates as $tid => $tpl ) {
					echo '<option value="' . esc_attr( (string) $tid ) . '">' . esc_html( $tpl['name'] ) . '</option>';
				}
				echo '</select></p>';
			}
			echo '<p><label for="ap-writer-image">' . esc_html__( 'Image', 'autopotamus' ) . '</label><br /><select id="ap-writer-image" name="image">';
			echo '<option value="">' . esc_html__( 'Use the site setting', 'autopotamus' ) . '</option><option value="1">' . esc_html__( 'Add an image', 'autopotamus' ) . '</option><option value="0">' . esc_html__( 'No image', 'autopotamus' ) . '</option></select></p>';
			Ui::toggle( 'force', false, __( 'Write it even if a similar post exists', 'autopotamus' ), __( 'Off stops when your site already has a post on this keyword.', 'autopotamus' ) );
			echo '<p class="ap-muted">' . esc_html__( 'Pressing the button sends two prompts to your default provider: one for the outline, one for the article. They use your Site Profile, the keyword and its intent. The article is saved as a draft and is never published. This can take a minute.', 'autopotamus' ) . '</p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Generate draft', 'autopotamus' ) . '</button></p></form>';
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'no_found_rows'  => true,
				'meta_key'       => Writer::META_AI, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small list, admin screen.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small list, admin screen.
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Recent AI drafts', 'autopotamus' ), number_format_i18n( count( $posts ) ) );
		if ( ! $posts ) {
			echo '<p class="ap-muted">' . esc_html__( 'No AI drafts yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Title', 'autopotamus' ), __( 'Keyword', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Date', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$status = get_post_status_object( $post->post_status );
			$link   = get_edit_post_link( $post->ID, 'raw' );
			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $post->post_title ) . '</a>' : esc_html( $post->post_title ) ) . '</td>';
			echo '<td>' . esc_html( (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true ) ) . '</td>';
			echo '<td>' . esc_html( $status ? $status->label : $post->post_status ) . '</td>';
			echo '<td class="ap-nowrap">' . esc_html( get_the_date( 'Y-m-d H:i', $post ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
