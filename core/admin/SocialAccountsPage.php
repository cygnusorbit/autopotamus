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
use Autopotamus\Core\SocialConnect;

defined( 'ABSPATH' ) || exit;

final class SocialAccountsPage {

	public const ACTION = 'autopotamus_social_account';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . SocialConnect::CALLBACK, array( self::class, 'callback' ) );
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
		} elseif ( 'save_app' === $op || 'forget_app' === $op || 'connect' === $op ) {
			$net = SocialConnect::net( $text( 'net' ) );
			if ( 'forget_app' === $op ) {
				SocialConnect::forget_app( $net );
				Notices::flash( 'success', __( 'The app details were removed.', 'autopotamus' ) );
			} elseif ( 'save_app' === $op ) {
				$res = SocialConnect::save_app( $net, $text( 'app_id' ), $text( 'app_secret' ) );
				Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'The app details were saved. Now click Connect.', 'autopotamus' ) );
			} else {
				$url = SocialConnect::begin( $net );
				if ( ! is_wp_error( $url ) ) {
					wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the owner's own click sends him to Meta's sign-in page.
					exit;
				}
				Notices::flash( 'error', $url->get_error_message() );
			}
		} elseif ( 'pick' === $op || 'discard' === $op ) {
			if ( 'discard' === $op ) {
				SocialConnect::discard();
				Notices::flash( 'success', __( 'The list was discarded. Nothing was connected.', 'autopotamus' ) );
			} else {
				$chosen = array();
				$raw    = isset( $_POST['pages'] ) && is_array( $_POST['pages'] ) ? wp_unslash( $_POST['pages'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; keys and values are checked one by one below.
				foreach ( $raw as $page_id => $on ) {
					if ( '1' === (string) $on && preg_match( '/^\d{5,25}$/', (string) $page_id ) ) {
						$chosen[] = (string) $page_id;
					}
				}
				$res = SocialConnect::save_pages( $chosen );
				if ( is_wp_error( $res ) ) {
					Notices::flash( 'error', $res->get_error_message() );
				} elseif ( $res['errors'] ) {
					Notices::flash( 'error', implode( ' ', $res['errors'] ) );
				} else {
					/* translators: %s: number of Pages. */
					Notices::flash( 'success', sprintf( _n( '%s Page was connected. Click Test connection to check it.', '%s Pages were connected. Click Test connection to check them.', $res['added'], 'autopotamus' ), number_format_i18n( $res['added'] ) ) );
				}
			}
		} elseif ( 'remove' === $op ) {
			$res = Social::remove_account( $id );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'The account and its saved token were removed.', 'autopotamus' ) );
		}
		wp_safe_redirect( Menu::url( 'social_accounts' ) );
		exit;
	}

	/**
	 * Meta sends the owner back here after the sign-in. The one-time check value, not a nonce, proves the return is ours.
	 */
	public static function callback(): void {
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$q = array();
		foreach ( array( 'state', 'code', 'error', 'error_description' ) as $key ) {
			$q[ $key ] = isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Meta's return carries no nonce; SocialConnect::finish() checks the one-time state value.
		}
		$res = SocialConnect::finish( $q );
		if ( is_wp_error( $res ) ) {
			Notices::flash( 'error', $res->get_error_message() );
		} elseif ( 'instagram' === $res['kind'] || 'x' === $res['kind'] ) {
			/* translators: 1: network, 2: account name. */
			Notices::flash( 'success', sprintf( __( '%1$s account %2$s is connected. Click Test connection to check it.', 'autopotamus' ), 'x' === $res['kind'] ? 'X' : 'Instagram', $res['name'] ) );
		} else {
			/* translators: %s: number of Pages. */
			Notices::flash( 'success', sprintf( _n( 'Facebook found %s Page. Tick it below to connect it.', 'Facebook found %s Pages. Tick the ones to connect below.', $res['count'], 'autopotamus' ), number_format_i18n( $res['count'] ) ) );
		}
		wp_safe_redirect( Menu::url( 'social_accounts' ) );
		exit;
	}

	/**
	 * Short note under the token badge: when a one-click Instagram token ends, or why its renewal failed.
	 *
	 * @param array $acc Account row.
	 */
	private static function expiry_note( array $acc ): string {
		if ( empty( $acc['expires'] ) ) {
			return '';
		}
		/* translators: %s: date. */
		$out = '<br /><span class="ap-muted">' . esc_html( sprintf( __( 'Renews itself before %s', 'autopotamus' ), wp_date( get_option( 'date_format' ), (int) $acc['expires'] ) ) ) . '</span>';
		if ( ! empty( $acc['note'] ) ) {
			/* translators: %s: reason from Instagram. */
			$out .= '<br /><span class="ap-muted">' . esc_html( sprintf( __( 'Last renewal failed: %s', 'autopotamus' ), (string) $acc['note'] ) ) . '</span>';
		}
		return $out;
	}

	/**
	 * The connect card for one network: app details, then the Connect button.
	 *
	 * @param string $net fb or ig.
	 */
	private static function app_block( string $net ): void {
		$label = SocialConnect::label( $net );
		$apps  = SocialConnect::apps();
		$ready = SocialConnect::ready( $net );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-field">';
		echo '<h3 class="ap-subtitle">' . esc_html( $label ) . '</h3>';
		if ( 'x' === $net ) {
			echo '<p class="ap-muted">' . esc_html__( 'In the X developer console, open your app, set up User authentication with OAuth 2.0, choose Web App (confidential client) with permission Read and write, add the return address above as the callback URL, then copy the OAuth 2.0 Client ID and Client Secret from Keys and tokens. X bills your own developer account for each post (about $0.015, or $0.20 with a link; it can change).', 'autopotamus' ) . '</p>';
		} elseif ( 'ig' === $net ) {
			echo '<p class="ap-muted">' . esc_html__( 'In your Meta app, add Instagram with Instagram Login. Use the Instagram app ID and Instagram app secret shown there (they differ from the Meta app ID), add your account as an Instagram tester or owner, and add the return address above under Business login settings.', 'autopotamus' ) . '</p>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'In your Meta Business app, add Facebook Login, paste the return address above under Valid OAuth redirect URIs, and copy the app ID and app secret from App settings, Basic.', 'autopotamus' ) . '</p>';
		}
		if ( $ready ) {
			/* translators: %s: app ID. */
			echo '<p><span class="ap-badge ap-badge--ok">' . esc_html__( 'App details saved', 'autopotamus' ) . '</span> <span class="ap-muted">' . esc_html( sprintf( __( 'App ID %s, secret hidden', 'autopotamus' ), $apps[ $net ] ) ) . '</span></p>';
		}
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="net" value="' . esc_attr( $net ) . '" />';
		wp_nonce_field( self::ACTION );
		$names = array( 'fb' => array( __( 'App ID', 'autopotamus' ), __( 'App secret', 'autopotamus' ) ), 'ig' => array( __( 'Instagram app ID', 'autopotamus' ), __( 'Instagram app secret', 'autopotamus' ) ), 'x' => array( __( 'OAuth 2.0 Client ID', 'autopotamus' ), __( 'OAuth 2.0 Client Secret', 'autopotamus' ) ) );
		self::field( 'ap-app-' . $net . '-id', $names[ $net ][0], 'app_id', 'x' === $net ? 'text' : 'numeric', 'x' === $net ? 100 : 25 );
		self::field( 'ap-app-' . $net . '-secret', $names[ $net ][1], 'app_secret', 'password', 'x' === $net ? 100 : 64 );
		echo '<p><button type="submit" class="button" name="op" value="save_app">' . esc_html__( 'Save app details', 'autopotamus' ) . '</button>';
		if ( $ready ) {
			/* translators: %s: network name. */
			echo ' <button type="submit" class="button button-primary" name="op" value="connect">' . esc_html( sprintf( __( 'Connect with %s', 'autopotamus' ), $label ) ) . '</button> <button type="submit" class="button" name="op" value="forget_app">' . esc_html__( 'Remove app details', 'autopotamus' ) . '</button>';
		}
		echo '</p></form>';
	}

	/**
	 * The Pages that wait for a choice, then the one-click connect card.
	 */
	private static function connect_card(): void {
		$pending = SocialConnect::pending();
		if ( $pending ) {
			$room = max( 0, Social::MAX_ACCOUNTS - count( Social::accounts() ) );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
			Ui::card_head( __( 'Choose the Pages to connect', 'autopotamus' ), number_format_i18n( count( $pending ) ), 'info' );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			wp_nonce_field( self::ACTION );
			/* translators: %s: number of accounts that can still be added. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'You can connect up to 5 accounts; %s more can be added. The list waits for 15 minutes.', 'autopotamus' ), number_format_i18n( $room ) ) ) . '</p>';
			foreach ( $pending as $i => $page ) {
				/* translators: %s: Facebook Page ID. */
				Ui::toggle( 'pages[' . $page['id'] . ']', $i < $room, $page['name'], sprintf( __( 'Page ID %s', 'autopotamus' ), $page['id'] ) );
			}
			echo '<p><button type="submit" class="button button-primary" name="op" value="pick">' . esc_html__( 'Connect the ticked Pages', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="discard">' . esc_html__( 'Discard the list', 'autopotamus' ) . '</button></p></form>';
		}
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Connect with one click', 'autopotamus' ), 'Facebook, Instagram, X', 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'You use your own developer app, so no account of ours is involved. Save your app details once, then click Connect: the network asks you to sign in and allow posting, and brings you back here. Nothing is sent before you click Connect.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-oauth-return">' . esc_html__( 'Return address to add in your developer app', 'autopotamus' ) . '</label><br /><input type="text" readonly="readonly" class="large-text code" id="ap-oauth-return" value="' . esc_attr( SocialConnect::redirect_uri() ) . '" onfocus="this.select();" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Meta and X usually accept only secure (https) return addresses; a local test site may need the network\'s development mode.', 'autopotamus' ) . '</p>';
		self::app_block( 'fb' );
		self::app_block( 'ig' );
		self::app_block( 'x' );
		echo '</div>';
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
				echo '<tr><td>' . esc_html( $acc['name'] ) . '</td><td>' . esc_html( Social::network_label( (string) $acc['network'] ) ) . '</td><td class="ap-nowrap">' . esc_html( '' !== (string) $acc['page_id'] ? $acc['page_id'] : '-' ) . '</td><td><span class="ap-badge ap-badge--' . ( 'ok' === $state ? 'ok' : 'bad' ) . '">' . esc_html( 'ok' === $state ? __( 'Saved, hidden', 'autopotamus' ) : __( 'Unreadable', 'autopotamus' ) ) . '</span>' . self::expiry_note( $acc ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( $acc['id'] ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> <button type="submit" class="button" name="op" value="remove" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Remove this account and its saved token?', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Remove', 'autopotamus' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		self::connect_card();
		echo '<details class="ap-details"><summary>' . esc_html__( 'Advanced: paste a token yourself', 'autopotamus' ) . '</summary>';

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
		echo '</details>';
		echo '<p class="ap-muted">' . esc_html__( 'Tokens and keys are sent to the network only when you click Connect or Test connection, when a post you approved is due, and (Instagram, connected with one click) once a day to renew the token before it ends.', 'autopotamus' ) . '</p>';
	}
}
