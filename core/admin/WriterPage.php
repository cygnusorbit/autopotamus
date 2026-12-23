<?php
/**
 * AI Writer screen (Generate tab): choose a keyword and create a draft. Runs the generate_article ability.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Budget;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Generator;
use Autopotamus\Core\Keywords;
use Autopotamus\Core\Layout\Screens;
use Autopotamus\Core\SiteProfile;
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
	 * The "Before you write" card: what the writer needs and whether it is in place. Hidden once everything is done.
	 *
	 * @param bool $has_keyword Is there an active keyword.
	 */
	private static function render_checklist( bool $has_keyword ): void {
		$steps = array(
			array( __( 'Add a keyword', 'autopotamus' ), __( 'The phrase you want a post to rank for.', 'autopotamus' ), $has_keyword, 'keywords', __( 'Open Keyword Research', 'autopotamus' ) ),
			array( __( 'Connect an AI provider', 'autopotamus' ), __( 'Choose a provider and save its key, model and prices.', 'autopotamus' ), Generator::usable( Generator::provider_for( 'content' ) ), 'connections', __( 'Open Connections', 'autopotamus' ) ),
			array( __( 'Set a monthly budget', 'autopotamus' ), __( 'AI does not run without one.', 'autopotamus' ), Budget::cap_micro() > 0, 'connections', __( 'Open Connections', 'autopotamus' ) ),
			array( __( 'Set the word limits', 'autopotamus' ), __( 'The least and most words an article may have, under Content rules in the Setup Wizard.', 'autopotamus' ), (int) SiteProfile::get( 'word_min' ) > 0 && (int) SiteProfile::get( 'word_max' ) > 0, 'wizard', __( 'Open Setup Wizard', 'autopotamus' ) ),
		);
		$done = 0;
		foreach ( $steps as $step ) {
			$done += $step[2] ? 1 : 0;
		}
		if ( count( $steps ) === $done ) {
			return;
		}
		echo '<div class="ap-card">';
		/* translators: 1: steps done, 2: number of steps. */
		Ui::card_head( __( 'Before you write', 'autopotamus' ), sprintf( __( '%1$d of %2$d done', 'autopotamus' ), $done, count( $steps ) ), 'warn' );
		echo '<table class="ap-table"><tbody>';
		foreach ( $steps as $step ) {
			echo '<tr><td><strong>' . esc_html( $step[0] ) . '</strong><span class="ap-muted ap-draft__meta">' . esc_html( $step[1] ) . '</span></td><td>';
			if ( $step[2] ) {
				echo '<span class="ap-badge ap-badge--ok">' . esc_html__( 'Done', 'autopotamus' ) . '</span>';
			} else {
				echo '<a class="button" href="' . esc_url( Menu::url( $step[3] ) ) . '">' . esc_html( $step[4] ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Screens::render(
			'writer',
			array(
				'notices'   => array( Notices::class, 'show' ),
				'checklist' => array( self::class, 'block_checklist' ),
				'form'      => array( self::class, 'block_form' ),
				'drafts'    => array( self::class, 'block_drafts' ),
			)
		);
	}

	/**
	 * The active keywords, read once per request.
	 */
	private static function keywords(): array {
		static $keywords = null;
		if ( null === $keywords ) {
			$keywords = Keywords::page( 'active', 1, 200 );
		}
		return $keywords;
	}

	/**
	 * Block: what the writer needs.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_checklist( array $props = array(), array $ctx = array() ): void {
		self::render_checklist( (bool) self::keywords() );
	}

	/**
	 * Block: the draft form, or the first step when there is no keyword.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_form( array $props = array(), array $ctx = array() ): void {
		$keywords = self::keywords();
		if ( ! $keywords ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'AI Writer', 'autopotamus' ) );
			echo '<p class="ap-muted">' . esc_html__( 'A keyword is the phrase you want a post to rank for. Add one first, then come back here to write a draft for it.', 'autopotamus' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Add a keyword', 'autopotamus' ) . '</a></p></div>';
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
			echo '</select> <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Add another keyword', 'autopotamus' ) . '</a></p>';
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
	}

	/**
	 * Block: recent AI drafts.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Context.
	 */
	public static function block_drafts( array $props = array(), array $ctx = array() ): void {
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
