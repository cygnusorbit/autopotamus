<?php
/**
 * Social Media Posts and New Post: the list, the editor, and the confirm page that must be passed before anything is sent.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class SocialPostsPage {

	public const ACTION = 'autopotamus_social_post';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Handle every post action.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$text = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in handle(); each value is cleaned in Social.
		};
		$list = Menu::url( 'social_posts' );
		$back = $list;
		if ( 'save' === $op || 'submit' === $op ) {
			$res = Social::save_post(
				$id,
				array(
					'account'      => sanitize_key( $text( 'account' ) ),
					'content'      => $text( 'content' ),
					'hashtags'     => $text( 'hashtags' ),
					'link'         => $text( 'link' ),
					'image_url'    => $text( 'image_url' ),
					'scheduled_at' => sanitize_text_field( $text( 'scheduled_at' ) ),
				)
			);
			if ( is_wp_error( $res ) ) {
				Notices::flash( 'error', $res->get_error_message() );
				$back = $id > 0 ? add_query_arg( 'edit', (string) $id, Menu::url( 'social_new' ) ) : Menu::url( 'social_new' );
			} elseif ( 'save' === $op ) {
				Notices::flash( 'success', __( 'Draft saved.', 'autopotamus' ) );
				$back = add_query_arg( 'edit', (string) $res, Menu::url( 'social_new' ) );
			} elseif ( 1 === Social::settings()['approval'] ) {
				Social::move( (int) $res, array( 'draft' ), 'approval' );
				Notices::flash( 'success', __( 'Sent for approval. Nothing is posted until you approve it.', 'autopotamus' ) );
			} else {
				$back = add_query_arg( 'confirm', (string) $res, $list );
			}
		} elseif ( 'go' === $op ) {
			$post = Social::get( $id );
			if ( null === $post ) {
				Notices::flash( 'error', __( 'That post no longer exists.', 'autopotamus' ) );
			} elseif ( ! isset( $_POST['confirm_post'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['confirm_post'] ) ) ) {
				Notices::flash( 'error', __( 'Turn on the confirm switch first. Nothing was posted.', 'autopotamus' ) );
				$back = add_query_arg( 'confirm', (string) $id, $list );
			} elseif ( ! isset( Social::accounts()[ $post['account_id'] ] ) ) {
				Notices::flash( 'error', __( 'The Page is no longer connected.', 'autopotamus' ) );
			} else {
				$when = null !== $post['scheduled_at'] && strtotime( $post['scheduled_at'] . ' UTC' ) > time() ? (string) $post['scheduled_at'] : gmdate( 'Y-m-d H:i:s' );
				if ( Social::move( $id, array( 'draft', 'approval' ), 'scheduled', array( 'scheduled_at' => $when, 'error' => '' ) ) ) {
					Social::schedule();
					Notices::flash( 'success', __( 'Approved. It is posted at the chosen time, within a minute after it.', 'autopotamus' ) );
				} else {
					Notices::flash( 'error', __( 'That post cannot be approved in its current state.', 'autopotamus' ) );
				}
			}
		} elseif ( 'draft' === $op ) {
			$ok = Social::move( $id, array( 'approval', 'scheduled', 'failed' ), 'draft' );
			Social::schedule();
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Sent back to Draft.', 'autopotamus' ) : __( 'That post cannot be moved.', 'autopotamus' ) );
		} elseif ( 'delete' === $op ) {
			$ok = Social::delete_post( $id );
			Social::schedule();
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Deleted.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Site-time text for a stored UTC time, for display.
	 *
	 * @param mixed $utc Stored time or null.
	 */
	private static function local( $utc ): string {
		return ( is_string( $utc ) && '' !== $utc ) ? get_date_from_gmt( $utc, 'Y-m-d H:i' ) : '';
	}

	/**
	 * A one-button form for a row action.
	 *
	 * @param int    $id    Post id.
	 * @param string $op    Operation.
	 * @param string $label Button text.
	 * @param string $ask   Confirm question or empty.
	 */
	private static function button( int $id, string $op, string $label, string $ask = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<button type="submit" class="button" name="op" value="' . esc_attr( $op ) . '"' . ( '' !== $ask ? ' onclick="' . esc_attr( 'return confirm(' . wp_json_encode( $ask ) . ');' ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * The Posts list with status pills.
	 */
	public static function render_list(): void {
		Notices::show();
		$confirm = isset( $_GET['confirm'] ) ? absint( $_GET['confirm'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		if ( $confirm > 0 && null !== Social::get( $confirm ) ) {
			self::confirm( (array) Social::get( $confirm ) );
			return;
		}
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status   = isset( Social::statuses()[ $status ] ) ? $status : '';
		$counts   = Social::counts();
		$accounts = Social::accounts();
		echo '<p><a class="button button-primary" href="' . esc_url( Menu::url( 'social_new' ) ) . '">' . esc_html__( 'New post', 'autopotamus' ) . '</a></p>';
		echo '<nav aria-label="' . esc_attr__( 'Post statuses', 'autopotamus' ) . '" class="ap-filters"><a href="' . esc_url( Menu::url( 'social_posts' ) ) . '">' . esc_html( sprintf( /* translators: %d: count. */ __( 'All (%d)', 'autopotamus' ), array_sum( $counts ) ) ) . '</a>';
		foreach ( Social::statuses() as $key => $label ) {
			echo ' <a href="' . esc_url( add_query_arg( 'status', $key, Menu::url( 'social_posts' ) ) ) . '">' . esc_html( $label . ' (' . $counts[ $key ] . ')' ) . '</a>';
		}
		echo '</nav><div class="ap-card">';
		Ui::card_head( __( 'Posts', 'autopotamus' ), number_format_i18n( '' === $status ? array_sum( $counts ) : $counts[ $status ] ), 'info' );
		$rows = Social::posts( $status );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No posts here yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th>' . esc_html__( 'Post', 'autopotamus' ) . '</th><th>' . esc_html__( 'Page', 'autopotamus' ) . '</th><th>' . esc_html__( 'Status', 'autopotamus' ) . '</th><th>' . esc_html__( 'Time', 'autopotamus' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$variant = 'published' === $row['status'] ? 'ok' : ( 'failed' === $row['status'] ? 'bad' : ( 'draft' === $row['status'] ? 'info' : 'warn' ) );
			$when    = 'published' === $row['status'] ? self::local( $row['published_at'] ) : self::local( $row['scheduled_at'] );
			echo '<tr><td>' . esc_html( \Autopotamus\Core\Leads::cut( (string) $row['content'], 90 ) ) . '</td><td>' . esc_html( $accounts[ $row['account_id'] ]['name'] ?? '-' ) . '</td><td><span class="ap-badge ap-badge--' . esc_attr( $variant ) . '">' . esc_html( Social::statuses()[ $row['status'] ] ) . '</span>';
			if ( '' !== (string) $row['error'] ) {
				echo '<br /><span class="ap-muted">' . esc_html( (string) $row['error'] ) . '</span>';
			}
			echo '</td><td class="ap-nowrap">' . esc_html( $when ) . '</td><td class="ap-nowrap">';
			$id = (int) $row['id'];
			if ( 'draft' === $row['status'] ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $id, Menu::url( 'social_new' ) ) ) . '">' . esc_html__( 'Edit', 'autopotamus' ) . '</a> ';
			}
			if ( 'approval' === $row['status'] ) {
				echo '<a class="button button-primary" href="' . esc_url( add_query_arg( 'confirm', (string) $id, Menu::url( 'social_posts' ) ) ) . '">' . esc_html__( 'Review and approve', 'autopotamus' ) . '</a> ';
			}
			if ( in_array( $row['status'], array( 'approval', 'scheduled', 'failed' ), true ) ) {
				self::button( $id, 'draft', __( 'Back to Draft', 'autopotamus' ) );
			}
			if ( 'publishing' !== $row['status'] ) {
				self::button( $id, 'delete', __( 'Delete', 'autopotamus' ), __( 'Delete this post?', 'autopotamus' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The editor for a new or draft post.
	 */
	public static function render_edit(): void {
		Notices::show();
		$accounts = Social::accounts();
		if ( ! $accounts ) {
			echo '<div class="ap-card"><p>' . esc_html__( 'Connect an account first.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'social_accounts' ) ) . '">' . esc_html__( 'Open Accounts', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$edit = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$post = $edit > 0 ? Social::get( $edit ) : null;
		if ( null !== $post && 'draft' !== $post['status'] ) {
			$post = null;
			$edit = 0;
		}
		$set  = Social::settings();
		$val  = array(
			'account'  => null !== $post ? (string) $post['account_id'] : (string) key( $accounts ),
			'content'  => null !== $post ? (string) $post['content'] : '',
			'hashtags' => null !== $post ? (string) $post['hashtags'] : ( 1 === $set['auto_hashtags'] ? $set['hashtags'] : '' ),
			'link'     => null !== $post ? (string) $post['link'] : '',
			'image'    => null !== $post ? (string) $post['image_url'] : '',
			'when'     => null !== $post && null !== $post['scheduled_at'] ? get_date_from_gmt( (string) $post['scheduled_at'], 'Y-m-d\TH:i' ) : '',
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( null !== $post ? __( 'Edit draft', 'autopotamus' ) : __( 'New post', 'autopotamus' ), __( 'Social', 'autopotamus' ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $edit ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-sp-account">' . esc_html__( 'Account', 'autopotamus' ) . '</label><br /><select id="ap-sp-account" name="account">';
		foreach ( $accounts as $acc ) {
			echo '<option value="' . esc_attr( $acc['id'] ) . '"' . selected( $val['account'], $acc['id'], false ) . '>' . esc_html( $acc['name'] . ' (' . Social::network_label( (string) $acc['network'] ) . ')' ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-sp-content">' . esc_html__( 'Text (limits, hashtags included: Facebook 2000, Instagram 2200, X 280 characters)', 'autopotamus' ) . '</label><br /><textarea class="large-text" rows="7" maxlength="2200" id="ap-sp-content" name="content">' . esc_textarea( $val['content'] ) . '</textarea></p>';
		echo '<p><label for="ap-sp-tags">' . esc_html__( 'Hashtags', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" maxlength="300" id="ap-sp-tags" name="hashtags" value="' . esc_attr( $val['hashtags'] ) . '" /></p>';
		echo '<p><label for="ap-sp-link">' . esc_html__( 'Link (optional)', 'autopotamus' ) . '</label><br /><input type="url" class="large-text" maxlength="500" id="ap-sp-link" name="link" value="' . esc_attr( $val['link'] ) . '" /></p>';
		echo '<p><label for="ap-sp-image">' . esc_html__( 'Image address (needed for Instagram: a public JPEG; optional for Facebook)', 'autopotamus' ) . '</label><br /><input type="url" class="large-text" maxlength="500" id="ap-sp-image" name="image_url" value="' . esc_attr( $val['image'] ) . '" /></p>';
		echo '<p><label for="ap-sp-when">' . esc_html( sprintf( /* translators: %s: time zone. */ __( 'Post at (site time, %s; empty means as soon as you approve)', 'autopotamus' ), wp_timezone_string() ) ) . '</label><br /><input type="datetime-local" id="ap-sp-when" name="scheduled_at" value="' . esc_attr( $val['when'] ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Instagram reads the image from this address, so it must be public on the internet (a local test site does not work). Links in Instagram captions are not clickable. X posts have no images yet. Nothing is posted until you approve on the next screen.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button" name="op" value="save">' . esc_html__( 'Save draft', 'autopotamus' ) . '</button> <button type="submit" class="button button-primary" name="op" value="submit">' . esc_html( 1 === $set['approval'] ? __( 'Send for approval', 'autopotamus' ) : __( 'Review and schedule', 'autopotamus' ) ) . '</button></p></form>';
	}

	/**
	 * The confirm page: the Page, the exact text and the time, and one switch.
	 *
	 * @param array $post Post row.
	 */
	private static function confirm( array $post ): void {
		$id  = (int) $post['id'];
		$acc = Social::accounts()[ $post['account_id'] ] ?? null;
		$ok  = null !== $acc && in_array( $post['status'], array( 'draft', 'approval' ), true );
		$now = null === $post['scheduled_at'] || strtotime( $post['scheduled_at'] . ' UTC' ) <= time();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( 1 === Social::settings()['approval'] ? __( 'Review and approve', 'autopotamus' ) : __( 'Review and schedule', 'autopotamus' ), $ok ? Social::network_label( (string) ( $acc['network'] ?? 'facebook' ) ) : __( 'Not possible', 'autopotamus' ), $ok ? 'warn' : 'bad' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="ap-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Account', 'autopotamus' ) . '</th><td>' . esc_html( null !== $acc ? $acc['name'] : __( 'Not connected', 'autopotamus' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Text', 'autopotamus' ) . '</th><td style="white-space:pre-wrap">' . esc_html( Social::message( $post ) ) . '</td></tr>';
		if ( '' !== (string) $post['link'] ) {
			echo '<tr><th scope="row">' . esc_html__( 'Link', 'autopotamus' ) . '</th><td>' . esc_html( Social::tag_link( (string) $post['link'], (string) ( $acc['network'] ?? 'facebook' ) ) ) . '</td></tr>';
		}
		if ( '' !== (string) $post['image_url'] ) {
			echo '<tr><th scope="row">' . esc_html__( 'Image', 'autopotamus' ) . '</th><td>' . esc_html( (string) $post['image_url'] ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Posted', 'autopotamus' ) . '</th><td>' . esc_html( $now ? __( 'As soon as possible (within a minute)', 'autopotamus' ) : self::local( $post['scheduled_at'] ) . ' ' . wp_timezone_string() ) . '</td></tr>';
		echo '</tbody></table>';
		$label = Social::network_label( (string) ( $acc['network'] ?? 'facebook' ) );
		echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: %s: network. */ __( 'Once it is posted it can only be removed on %s itself.', 'autopotamus' ), $label ) ) . '</p>';
		if ( 'x' === ( $acc['network'] ?? '' ) ) {
			echo '<p class="ap-muted">' . esc_html__( 'X bills your own developer account for each post. The X pricing page lists about $0.015 for a post and $0.20 for a post with a link; this can change. Autopotamus charges nothing.', 'autopotamus' ) . '</p>';
		}
		if ( $ok ) {
			Ui::toggle( 'confirm_post', false, __( 'Yes, post this', 'autopotamus' ), __( 'Nothing is posted until you turn this on and click the button.', 'autopotamus' ) );
			echo '<p><button type="submit" class="button button-primary" name="op" value="go">' . esc_html( 1 === Social::settings()['approval'] ? __( 'Approve', 'autopotamus' ) : __( 'Schedule', 'autopotamus' ) ) . '</button> ';
		} else {
			echo '<p>';
		}
		echo '<a class="button" href="' . esc_url( Menu::url( 'social_posts' ) ) . '">' . esc_html__( 'Back', 'autopotamus' ) . '</a></p></form>';
	}
}
