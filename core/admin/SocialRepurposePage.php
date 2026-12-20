<?php
/**
 * Social Media Repurpose: pick a published article and the accounts; one Draft is made for each. Nothing is posted.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Repurpose;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class SocialRepurposePage {

	public const ACTION = 'autopotamus_social_repurpose';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Make the drafts.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$ids     = array();
		foreach ( array_keys( Social::accounts() ) as $id ) {
			if ( isset( $_POST[ 'acc_' . $id ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ 'acc_' . $id ] ) ) ) {
				$ids[] = (string) $id;
			}
		}
		$ai   = isset( $_POST['use_ai'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['use_ai'] ) );
		$res  = Repurpose::make( $post_id, $ids, $ai );
		$back = Menu::url( 'social_repurpose' );
		if ( is_wp_error( $res ) ) {
			Notices::flash( 'error', $res->get_error_message() );
		} elseif ( $res['made'] < 1 ) {
			Notices::flash( 'error', __( 'No draft was made.', 'autopotamus' ) . ' ' . implode( ' ', $res['skipped'] ) );
		} else {
			/* translators: %d: number of drafts. */
			$msg = sprintf( _n( '%d draft was made.', '%d drafts were made.', $res['made'], 'autopotamus' ), $res['made'] ) . ' ' . __( 'Nothing is posted. Open each draft, read it, then send it for approval.', 'autopotamus' );
			if ( $res['skipped'] ) {
				$msg .= ' ' . __( 'Skipped:', 'autopotamus' ) . ' ' . implode( ' ', $res['skipped'] );
			}
			Notices::flash( 'success', $msg );
			$back = add_query_arg( 'status', 'draft', Menu::url( 'social_posts' ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render.
	 */
	public static function render(): void {
		Notices::show();
		$accounts = Social::accounts();
		if ( ! $accounts ) {
			echo '<div class="ap-card"><p>' . esc_html__( 'Connect an account first.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'social_accounts' ) ) . '">' . esc_html__( 'Open Accounts', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
		if ( ! $posts ) {
			echo '<div class="ap-card"><p class="ap-muted">' . esc_html__( 'There is no published article yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Make drafts from an article', 'autopotamus' ), __( 'Drafts only', 'autopotamus' ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-rp-post">' . esc_html__( 'Article (latest 50 published)', 'autopotamus' ) . '</label><br /><select id="ap-rp-post" name="post_id">';
		foreach ( $posts as $post ) {
			echo '<option value="' . esc_attr( (string) $post->ID ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $post ) ) . ' (' . get_the_date( 'Y-m-d', $post ) . ')' ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Make a draft for:', 'autopotamus' ) . '</p>';
		foreach ( $accounts as $acc ) {
			Ui::toggle( 'acc_' . $acc['id'], true, $acc['name'] . ' (' . Social::network_label( (string) $acc['network'] ) . ')' );
		}
		Ui::toggle( 'use_ai', false, __( 'Write the wording with my AI provider', 'autopotamus' ), __( 'Off: the text is the article title and a short summary, cut to each network limit. On: the title, a short summary and your site facts go to your own AI provider, and the cost counts toward your budget.', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'The article link is added to each draft and the default hashtags when they are switched on. Instagram uses the featured image of the article and needs it to be a JPEG; an article without one is skipped for Instagram. X posts have no image. You can change every draft before you send it.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="make">' . esc_html__( 'Make drafts', 'autopotamus' ) . '</button></p></form>';
	}
}
