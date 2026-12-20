<?php
/**
 * Connections: store your own AI provider keys (encrypted), test them, pick the default provider.
 * Keys are never shown back. The only external request is the Test connection button (disclosed in readme.txt).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\ImageSources;
use Autopotamus\Core\Providers\Registry;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class ConnectionsPage {

	public const ACTION       = 'autopotamus_provider';
	public const ACTION_IMAGE = 'autopotamus_image_source';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION_IMAGE, array( self::class, 'handle_image' ) );
	}

	/**
	 * Secret id for a provider.
	 *
	 * @param string $provider_id Provider id.
	 */
	public static function secret_id( string $provider_id ): string {
		return 'provider_' . $provider_id;
	}

	/**
	 * Remember a message for the next page view of this user.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 */
	private static function notice( string $type, string $text ): void {
		Notices::flash( $type, $text );
	}

	/**
	 * Handle save, remove and test.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$id       = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$provider = Registry::get( $id );
		$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( ! $provider ) {
			self::notice( 'error', __( 'Unknown provider.', 'autopotamus' ) );
		} elseif ( 'save' === $op ) {
			// Keys are printable ASCII without spaces; anything else is dropped, and the length is capped.
			$raw = isset( $_POST['key'] ) ? (string) wp_unslash( $_POST['key'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$key = substr( (string) preg_replace( '/[^\x21-\x7E]/', '', $raw ), 0, 512 );
			if ( '' === $key ) {
				self::notice( 'error', __( 'Enter a key first.', 'autopotamus' ) );
			} elseif ( Secrets::set( self::secret_id( $id ), $key ) ) {
				/* translators: %s: provider name. */
				self::notice( 'success', sprintf( __( 'Saved the %s key.', 'autopotamus' ), $provider->name() ) );
			} else {
				self::notice( 'error', __( 'The key could not be saved because encryption is not available on this server.', 'autopotamus' ) );
			}
		} elseif ( 'remove' === $op ) {
			Secrets::delete( self::secret_id( $id ) );
			/* translators: %s: provider name. */
			self::notice( 'success', sprintf( __( 'Removed the %s key.', 'autopotamus' ), $provider->name() ) );
		} elseif ( 'test' === $op ) {
			$key = Secrets::get( self::secret_id( $id ) );
			if ( null === $key ) {
				self::notice( 'error', __( 'Save a key first. A stored key that cannot be read must be entered again.', 'autopotamus' ) );
			} else {
				$result = $provider->test( $key );
				self::notice( $result['ok'] ? 'success' : 'error', $result['message'] );
			}
		}
		wp_safe_redirect( Menu::url( 'connections' ) );
		exit;
	}

	/**
	 * Handle save, remove and test for an image source key.
	 */
	public static function handle_image(): void {
		check_admin_referer( self::ACTION_IMAGE );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$id      = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$sources = ImageSources::all();
		if ( ! isset( $sources[ $id ] ) ) {
			self::notice( 'error', __( 'Unknown image source.', 'autopotamus' ) );
		} elseif ( 'save' === $op ) {
			// Keys are printable ASCII without spaces; anything else is dropped, and the length is capped.
			$raw = isset( $_POST['key'] ) ? (string) wp_unslash( $_POST['key'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$key = substr( (string) preg_replace( '/[^\x21-\x7E]/', '', $raw ), 0, 512 );
			if ( '' === $key ) {
				self::notice( 'error', __( 'Enter a key first.', 'autopotamus' ) );
			} elseif ( Secrets::set( ImageSources::secret_id( $id ), $key ) ) {
				/* translators: %s: image source name. */
				self::notice( 'success', sprintf( __( 'Saved the %s key.', 'autopotamus' ), $sources[ $id ]['name'] ) );
			} else {
				self::notice( 'error', __( 'The key could not be saved because encryption is not available on this server.', 'autopotamus' ) );
			}
		} elseif ( 'remove' === $op ) {
			Secrets::delete( ImageSources::secret_id( $id ) );
			/* translators: %s: image source name. */
			self::notice( 'success', sprintf( __( 'Removed the %s key.', 'autopotamus' ), $sources[ $id ]['name'] ) );
		} elseif ( 'test' === $op ) {
			$key = Secrets::get( ImageSources::secret_id( $id ) );
			if ( null === $key ) {
				self::notice( 'error', __( 'Save a key first. A stored key that cannot be read must be entered again.', 'autopotamus' ) );
			} elseif ( ! is_callable( $sources[ $id ]['test'] ?? null ) ) {
				self::notice( 'error', __( 'This image source has no connection test.', 'autopotamus' ) );
			} else {
				$result = call_user_func( $sources[ $id ]['test'], $key );
				self::notice( ! empty( $result['ok'] ) ? 'success' : 'error', (string) ( $result['message'] ?? '' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'connections' ) );
		exit;
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		settings_errors();
		Notices::show();

		$providers = Registry::all();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Connections', 'autopotamus' ) );
		settings_fields( Settings::GROUP );
		echo '<p><label for="ap-default-provider">' . esc_html__( 'Default provider', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-default-provider" name="' . esc_attr( Settings::OPTION ) . '[default_provider]"><option value="">' . esc_html__( 'None', 'autopotamus' ) . '</option>';
		foreach ( $providers as $id => $provider ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( Settings::get( 'default_provider' ), $id, false ) . '>' . esc_html( $provider->name() ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="ap-budget">' . esc_html__( 'Monthly budget (USD)', 'autopotamus' ) . '</label><br />';
		echo '<input type="number" min="0" step="any" class="small-text" id="ap-budget" name="' . esc_attr( Settings::OPTION ) . '[monthly_budget]" value="' . esc_attr( (string) Settings::get( 'monthly_budget' ) ) . '" /></p>';
		echo '<p class="ap-muted">' . esc_html__( 'AI does not run until a budget is set. It stops once this month\'s recorded cost reaches it. Costs are estimates from the prices below, which you take from your provider\'s price page.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-image-source">' . esc_html__( 'Image source', 'autopotamus' ) . '</label><br />';
		echo '<select id="ap-image-source" name="' . esc_attr( Settings::OPTION ) . '[image_source]"><option value="">' . esc_html__( 'None', 'autopotamus' ) . '</option>';
		foreach ( ImageSources::all() as $source_id => $source ) {
			echo '<option value="' . esc_attr( (string) $source_id ) . '"' . selected( Settings::get( 'image_source' ), $source_id, false ) . '>' . esc_html( (string) ( $source['name'] ?? $source_id ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-muted">' . esc_html__( 'Where licensed images come from. An image is fetched only when you press Add image on a draft, or when the switch below is on.', 'autopotamus' ) . '</p>';
		Ui::toggle( Settings::OPTION . '[image_webp]', (bool) Settings::get( 'image_webp' ), __( 'Convert images to WebP', 'autopotamus' ), __( 'Smaller files. If this server cannot make WebP, the original file is kept.', 'autopotamus' ) );
		Ui::toggle( Settings::OPTION . '[image_auto]', (bool) Settings::get( 'image_auto' ), __( 'Add an image when a draft is created', 'autopotamus' ), __( 'Each AI Writer run can override this. Needs an image source and its key.', 'autopotamus' ) );
		foreach ( $providers as $id => $provider ) {
			$cfg  = Settings::provider_cfg( $id );
			$base = Settings::OPTION . '[provider_cfg][' . $id . ']';
			echo '<h2 class="ap-subtitle">' . esc_html( $provider->name() ) . '</h2>';
			echo '<p><label for="ap-model-' . esc_attr( $id ) . '">' . esc_html__( 'Model name', 'autopotamus' ) . '</label><br />';
			echo '<input type="text" class="regular-text" id="ap-model-' . esc_attr( $id ) . '" name="' . esc_attr( $base . '[model]' ) . '" value="' . esc_attr( $cfg['model'] ) . '" spellcheck="false" /></p>';
			echo '<p><label for="ap-pin-' . esc_attr( $id ) . '">' . esc_html__( 'Price per 1M input tokens (USD)', 'autopotamus' ) . '</label><br />';
			echo '<input type="number" min="0" step="any" class="small-text" id="ap-pin-' . esc_attr( $id ) . '" name="' . esc_attr( $base . '[price_in]' ) . '" value="' . esc_attr( $cfg['price_in'] ) . '" /></p>';
			echo '<p><label for="ap-pout-' . esc_attr( $id ) . '">' . esc_html__( 'Price per 1M output tokens (USD)', 'autopotamus' ) . '</label><br />';
			echo '<input type="number" min="0" step="any" class="small-text" id="ap-pout-' . esc_attr( $id ) . '" name="' . esc_attr( $base . '[price_out]' ) . '" value="' . esc_attr( $cfg['price_out'] ) . '" /></p>';
		}
		submit_button();
		echo '</form>';

		foreach ( $providers as $id => $provider ) {
			$state = Secrets::status( self::secret_id( $id ) );
			$words = array(
				'missing'    => __( 'No key saved', 'autopotamus' ),
				'ok'         => __( 'Key saved', 'autopotamus' ),
				'unreadable' => __( 'A key is stored but cannot be read (the encryption key changed). Enter it again.', 'autopotamus' ),
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
			Ui::card_head( $provider->name(), 'ok' === $state ? __( 'Key saved', 'autopotamus' ) : ( 'missing' === $state ? __( 'No key saved', 'autopotamus' ) : __( 'Needs attention', 'autopotamus' ) ), 'ok' === $state ? 'ok' : ( 'missing' === $state ? 'warn' : 'bad' ) );
			if ( 'unreadable' === $state ) {
				echo '<p class="ap-muted">' . esc_html( $words[ $state ] ) . '</p>';
			}
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="provider" value="' . esc_attr( $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<p><label for="ap-key-' . esc_attr( $id ) . '">' . esc_html__( 'API key', 'autopotamus' ) . '</label><br />';
			echo '<input type="password" class="regular-text" id="ap-key-' . esc_attr( $id ) . '" name="key" value="" autocomplete="new-password" spellcheck="false" /></p>';
			/* translators: %s: provider name. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Test connection sends your key to %s, from this site, once.', 'autopotamus' ), $provider->name() ) ) . '</p>';
			if ( '' !== Registry::key_url( $id ) ) {
				echo '<p><a href="' . esc_url( Registry::key_url( $id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get an API key (opens the provider\'s page)', 'autopotamus' ) . '</a></p>';
			}
			echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save key', 'autopotamus' ) . '</button> ';
			if ( 'missing' !== $state ) {
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> ';
				echo '<button type="submit" class="button" name="op" value="remove">' . esc_html__( 'Remove key', 'autopotamus' ) . '</button>';
			}
			echo '</p></form>';
		}
		self::render_image_sources();
	}

	/**
	 * One card per image source: key state, save, test and remove.
	 */
	private static function render_image_sources(): void {
		$words = array(
			'missing'    => __( 'No key saved', 'autopotamus' ),
			'ok'         => __( 'Key saved', 'autopotamus' ),
			'unreadable' => __( 'A key is stored but cannot be read (the encryption key changed). Enter it again.', 'autopotamus' ),
		);
		foreach ( ImageSources::all() as $id => $source ) {
			if ( ! empty( $source['uses_provider'] ) ) {
				continue;
			}
			$id    = (string) $id;
			$name  = (string) ( $source['name'] ?? $id );
			$state = Secrets::status( ImageSources::secret_id( $id ) );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
			Ui::card_head( $name . ' ' . __( '(images)', 'autopotamus' ), 'ok' === $state ? __( 'Key saved', 'autopotamus' ) : ( 'missing' === $state ? __( 'No key saved', 'autopotamus' ) : __( 'Needs attention', 'autopotamus' ) ), 'ok' === $state ? 'ok' : ( 'missing' === $state ? 'warn' : 'bad' ) );
			if ( 'unreadable' === $state ) {
				echo '<p class="ap-muted">' . esc_html( $words[ $state ] ) . '</p>';
			}
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_IMAGE ) . '" /><input type="hidden" name="source" value="' . esc_attr( $id ) . '" />';
			wp_nonce_field( self::ACTION_IMAGE );
			echo '<p><label for="ap-imgkey-' . esc_attr( $id ) . '">' . esc_html__( 'API key', 'autopotamus' ) . '</label><br />';
			echo '<input type="password" class="regular-text" id="ap-imgkey-' . esc_attr( $id ) . '" name="key" value="" autocomplete="new-password" spellcheck="false" /></p>';
			/* translators: %s: image source name. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Test connection sends one small search to %s, from this site, with your key in the web address (the service requires this).', 'autopotamus' ), $name ) ) . '</p>';
			echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save key', 'autopotamus' ) . '</button> ';
			if ( 'missing' !== $state ) {
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> ';
				echo '<button type="submit" class="button" name="op" value="remove">' . esc_html__( 'Remove key', 'autopotamus' ) . '</button>';
			}
			echo '</p></form>';
		}
	}
}
