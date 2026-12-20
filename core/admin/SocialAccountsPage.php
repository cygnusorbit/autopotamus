<?php
/**
 * Social Media Accounts: connect a Facebook Page, an Instagram professional account or an X account, each with the owner's own developer app.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Social;

defined( 'ABSPATH' ) || exit;

final class SocialAccountsPage {

	public const ACTION = 'autopotamus_social_account';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add, test or remove an account.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$text = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in handle(); each value is cleaned in Social.
		};
		if ( 'add' === $op || 'add_instagram' === $op || 'add_x' === $op ) {
			if ( 'add' === $op ) {
				$res = Social::add_account( $text( 'name' ), $text( 'page_id' ), $text( 'token' ) );
			} elseif ( 'add_instagram' === $op ) {
				$res = Social::add_instagram( $text( 'name' ), $text( 'page_id' ), $text( 'token' ) );
			} else {
				$res = Social::add_x( $text( 'name' ), $text( 'api_key' ), $text( 'api_secret' ), $text( 'access_token' ), $text( 'access_secret' ) );
			}
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'The account was added. Click Test connection to check it.', 'autopotamus' ) );
		} elseif ( 'test' === $op ) {
			$acc = Social::accounts()[ $id ] ?? array();
			$net = Social::network_label( (string) ( $acc['network'] ?? 'facebook' ) );
			$res = Social::test_account( $id );
			if ( is_wp_error( $res ) ) {
				/* translators: 1: network, 2: error from the network. */
				Notices::flash( 'error', sprintf( __( '%1$s did not accept the connection: %2$s', 'autopotamus' ), $net, $res->get_error_message() ) );
			} else {
				/* translators: 1: network, 2: account name. */
				Notices::flash( 'success', sprintf( __( 'Connected. %1$s knows this account as: %2$s', 'autopotamus' ), $net, $res ) );
			}
		} elseif ( 'remove' === $op ) {
			$res = Social::remove_account( $id );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'The account and its saved token were removed.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'social_accounts' ) );
		exit;
	}

	/**
	 * One labelled input.
	 *
	 * @param string $id    Element id.
	 * @param string $label Label.
	 * @param string $name  Field name.
	 * @param string $type  text, password or numeric.
	 * @param int    $max   Max length.
	 */
	private static function field( string $id, string $label, string $name, string $type, int $max ): void {
		$numeric = 'numeric' === $type;
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br /><input type="' . esc_attr( 'password' === $type ? 'password' : 'text' ) . '" class="regular-text" maxlength="' . esc_attr( (string) $max ) . '"' . ( $numeric ? ' inputmode="numeric"' : '' ) . ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value=""' . ( 'password' === $type ? ' autocomplete="new-password"' : '' ) . ' /></p>';
	}

	/**
	 * Open an add form.
	 *
	 * @param string $title Card title.
	 * @param string $badge Network name.
	 */
	private static function form_open( string $title, string $badge ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $title, $badge, 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
	}

	/**
	 * Render.
	 */
	public static function render(): void {
		Notices::show();
		$accounts = Social::accounts();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Connected accounts', 'autopotamus' ), number_format_i18n( count( $accounts ) ), 'info' );
		if ( ! $accounts ) {
			echo '<p class="ap-muted">' . esc_html__( 'No account is connected yet.', 'autopotamus' ) . '</p>';
		} else {
			echo '<table class="ap-table"><thead><tr><th>' . esc_html__( 'Name', 'autopotamus' ) . '</th><th>' . esc_html__( 'Network', 'autopotamus' ) . '</th><th>' . esc_html__( 'ID', 'autopotamus' ) . '</th><th>' . esc_html__( 'Token', 'autopotamus' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $accounts as $acc ) {
				$state = Secrets::status( Social::secret_id( $acc['id'] ) );
				echo '<tr><td>' . esc_html( $acc['name'] ) . '</td><td>' . esc_html( Social::network_label( (string) $acc['network'] ) ) . '</td><td class="ap-nowrap">' . esc_html( '' !== (string) $acc['page_id'] ? $acc['page_id'] : '-' ) . '</td><td><span class="ap-badge ap-badge--' . ( 'ok' === $state ? 'ok' : 'bad' ) . '">' . esc_html( 'ok' === $state ? __( 'Saved, hidden', 'autopotamus' ) : __( 'Unreadable', 'autopotamus' ) ) . '</span></td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( $acc['id'] ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="remove" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Remove this account and its saved token?', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Remove', 'autopotamus' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		self::form_open( __( 'Add a Facebook Page', 'autopotamus' ), 'Facebook' );
		echo '<ol class="ap-muted"><li>' . esc_html__( 'Create a Business app at developers.facebook.com.', 'autopotamus' ) . '</li><li>' . esc_html__( 'In the Graph API Explorer, make a Page access token with the permissions pages_show_list, pages_manage_posts and pages_read_engagement. The person who makes it must be able to create content on the Page.', 'autopotamus' ) . '</li><li>' . esc_html__( 'Paste the Page name, Page ID and token below.', 'autopotamus' ) . '</li></ol>';
		self::field( 'ap-soc-name', __( 'Name (only you see it)', 'autopotamus' ), 'name', 'text', 80 );
		self::field( 'ap-soc-page', __( 'Page ID', 'autopotamus' ), 'page_id', 'numeric', 25 );
		self::field( 'ap-soc-token', __( 'Page access token', 'autopotamus' ), 'token', 'password', 1000 );
		echo '<p><button type="submit" class="button button-primary" name="op" value="add">' . esc_html__( 'Add Page', 'autopotamus' ) . '</button></p></form>';

		self::form_open( __( 'Add an Instagram account', 'autopotamus' ), 'Instagram' );
		echo '<ol class="ap-muted"><li>' . esc_html__( 'The account must be an Instagram professional account (business or creator).', 'autopotamus' ) . '</li><li>' . esc_html__( 'Create an app at developers.facebook.com, add Instagram with Instagram Login, and add your account to the app. Meta says an app that serves only an account you own or manage needs Standard Access and no App Review.', 'autopotamus' ) . '</li><li>' . esc_html__( 'Generate an access token with the permissions instagram_business_basic and instagram_business_content_publish.', 'autopotamus' ) . '</li><li>' . esc_html__( 'Paste the account name, the Instagram account ID and the token below. Instagram tokens expire; when posts start failing with a token error, remove the account and add a new token.', 'autopotamus' ) . '</li></ol>';
		self::field( 'ap-ig-name', __( 'Name (only you see it)', 'autopotamus' ), 'name', 'text', 80 );
		self::field( 'ap-ig-id', __( 'Instagram account ID', 'autopotamus' ), 'page_id', 'numeric', 25 );
		self::field( 'ap-ig-token', __( 'Instagram access token', 'autopotamus' ), 'token', 'password', 1000 );
		echo '<p><button type="submit" class="button button-primary" name="op" value="add_instagram">' . esc_html__( 'Add Instagram account', 'autopotamus' ) . '</button></p></form>';

		self::form_open( __( 'Add an X account', 'autopotamus' ), 'X' );
		echo '<ol class="ap-muted"><li>' . esc_html__( 'Create a project and app at developer.x.com and set the app permissions to Read and write.', 'autopotamus' ) . '</li><li>' . esc_html__( 'Generate the API key and secret, then the access token and secret (after setting Read and write).', 'autopotamus' ) . '</li><li>' . esc_html__( 'Paste all four below. They are stored together, encrypted, and never shown again.', 'autopotamus' ) . '</li></ol>';
		self::field( 'ap-x-name', __( 'Name (only you see it)', 'autopotamus' ), 'name', 'text', 80 );
		self::field( 'ap-x-key', __( 'API key', 'autopotamus' ), 'api_key', 'password', 200 );
		self::field( 'ap-x-secret', __( 'API key secret', 'autopotamus' ), 'api_secret', 'password', 200 );
		self::field( 'ap-x-token', __( 'Access token', 'autopotamus' ), 'access_token', 'password', 200 );
		self::field( 'ap-x-tsecret', __( 'Access token secret', 'autopotamus' ), 'access_secret', 'password', 200 );
		echo '<p class="ap-muted">' . esc_html__( 'X bills your own developer account for each call under its own pricing (the X pricing page lists about $0.015 for a post and $0.20 for a post with a link; it can change). Test connection is also a call to X.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary" name="op" value="add_x">' . esc_html__( 'Add X account', 'autopotamus' ) . '</button></p></form>';
		echo '<p class="ap-muted">' . esc_html__( 'Tokens and keys are sent to the network only when you click Test connection and when a post you approved is due.', 'autopotamus' ) . '</p>';
	}
}
