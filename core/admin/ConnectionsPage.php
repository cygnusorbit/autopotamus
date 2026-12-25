<?php
/**
 * Agents screen: store your own AI provider keys (encrypted), test them, pick the default provider.
 * A saved key is never sent back to the page; only its last 4 characters are shown. The only external request is the Test connection button (disclosed in readme.txt).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\ImageSources;
use Autopotamus\Core\ModelDefaults;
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
	 * Store the model name and prices posted from a provider card. The caller has checked the nonce and the capability. Settings::sanitize cleans the values and keeps every setting that is not sent.
	 *
	 * @param string $id Provider id.
	 */
	private static function save_model( string $id ): void {
		$cfg = array();
		foreach ( array( 'model', 'price_in', 'price_out' ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
			if ( ! isset( $_POST[ $field ] ) ) {
				return;
			}
			$cfg[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
		}
		update_option( Settings::OPTION, array( 'provider_cfg' => array( $id => $cfg ) ) );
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
			self::save_model( $id );
			// Keys are printable ASCII without spaces; anything else is dropped, and the length is capped.
			$raw = isset( $_POST['key'] ) ? (string) wp_unslash( $_POST['key'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			$key = substr( (string) preg_replace( '/[^\x21-\x7E]/', '', $raw ), 0, 512 );
			if ( '' === $key ) {
				/* translators: %s: provider name. */
				self::notice( 'success', sprintf( __( 'Saved the %s settings.', 'autopotamus' ), $provider->name() ) );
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
				Secrets::record_test( self::secret_id( $id ), $result );
				self::notice( $result['ok'] ? 'success' : 'error', $result['message'] );
			}
		}
		wp_safe_redirect( $provider ? add_query_arg( 'provider', $id, Menu::url( 'connections' ) ) : Menu::url( 'connections' ) );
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
				Secrets::record_test( ImageSources::secret_id( $id ), (array) $result );
				self::notice( ! empty( $result['ok'] ) ? 'success' : 'error', (string) ( $result['message'] ?? '' ) );
			}
		}
		wp_safe_redirect( isset( $sources[ $id ] ) ? add_query_arg( 'provider', 'img_' . $id, Menu::url( 'connections' ) ) : Menu::url( 'connections' ) );
		exit;
	}

	/**
	 * The cards the picker offers: id => array( name, secret id ).
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function choices(): array {
		$out = array();
		foreach ( Registry::all() as $id => $provider ) {
			$out[ (string) $id ] = array( $provider->name(), self::secret_id( (string) $id ) );
		}
		foreach ( ImageSources::all() as $id => $source ) {
			if ( empty( $source['uses_provider'] ) ) {
				$out[ 'img_' . $id ] = array( (string) ( $source['name'] ?? $id ) . ' ' . __( '(images)', 'autopotamus' ), ImageSources::secret_id( (string) $id ) );
			}
		}
		return $out;
	}

	/**
	 * Which card to show: the one asked for, else the first with a saved key, else none.
	 *
	 * @param array<string,array{0:string,1:string}> $choices Picker choices.
	 */
	private static function picked( array $choices ): string {
		$asked = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which card is visible.
		if ( isset( $choices[ $asked ] ) ) {
			return $asked;
		}
		foreach ( $choices as $id => $choice ) {
			if ( 'missing' !== Secrets::status( $choice[1] ) ) {
				return (string) $id;
			}
		}
		return '';
	}

	/**
	 * The drop-down that picks a card. Without scripts, the Show button reloads the page.
	 *
	 * @param array<string,array{0:string,1:string}> $choices Picker choices.
	 * @param string                                 $picked  Chosen id.
	 */
	private static function render_picker( array $choices, string $picked ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-picker">';
		echo '<input type="hidden" name="page" value="autopotamus-connections" />';
		echo '<label for="ap-pick">' . esc_html__( 'Provider', 'autopotamus' ) . '</label>';
		echo '<select id="ap-pick" name="provider" data-ap-picker><option value="">' . esc_html__( 'Choose a provider', 'autopotamus' ) . '</option>';
		foreach ( $choices as $id => $choice ) {
			/* translators: %s: provider name. */
			$label = 'missing' === Secrets::status( $choice[1] ) ? $choice[0] : sprintf( __( '%s (key saved)', 'autopotamus' ), $choice[0] );
			echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( $picked, (string) $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<noscript><p><button type="submit" class="button">' . esc_html__( 'Show', 'autopotamus' ) . '</button></p></noscript></form>';
	}

	/**
	 * Card badge for a key: text and style.
	 *
	 * @param string $secret_id Secret id.
	 * @return array{0:string,1:string}
	 */
	private static function badge( string $secret_id ): array {
		$state = Secrets::status( $secret_id );
		if ( 'ok' !== $state ) {
			return 'missing' === $state ? array( __( 'No key saved', 'autopotamus' ), 'warn' ) : array( __( 'Needs attention', 'autopotamus' ), 'bad' );
		}
		$test = Secrets::checked( $secret_id );
		if ( null === $test ) {
			return array( __( 'Not tested', 'autopotamus' ), 'warn' );
		}
		/* translators: %s: date of the last test. */
		return $test['ok'] ? array( sprintf( __( 'Connected %s', 'autopotamus' ), wp_date( (string) get_option( 'date_format' ), $test['at'] ) ), 'ok' ) : array( __( 'Failed', 'autopotamus' ), 'bad' );
	}

	/**
	 * The key box. A saved key shows as dots plus its last 4 characters; the box itself stays empty, so saving keeps the stored key.
	 *
	 * @param string $field     Element id.
	 * @param string $secret_id Secret id.
	 */
	private static function key_field( string $field, string $secret_id ): void {
		$saved = 'ok' === Secrets::status( $secret_id );
		echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html__( 'API key', 'autopotamus' ) . '</label><br />';
		echo '<input type="password" class="regular-text" id="' . esc_attr( $field ) . '" name="key" value="" placeholder="' . esc_attr( $saved ? str_repeat( '•', 12 ) . Secrets::tail( $secret_id ) : '' ) . '" autocomplete="new-password" spellcheck="false" />';
		if ( $saved ) {
			echo '<br /><span class="ap-muted">' . esc_html__( 'Saved. Type a new key to replace it.', 'autopotamus' ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		settings_errors();
		Notices::show();

		$providers = Registry::all();
		echo '<form method="post" action="options.php" class="ap-card">';
		Ui::card_head( __( 'Agents', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'The AI services that write for you.', 'autopotamus' ) . '</p>';
		settings_fields( Settings::GROUP );
		echo '<div class="ap-formgrid">';
		echo '<div class="ap-formgrid__item"><label for="ap-default-provider">' . esc_html__( 'Default provider', 'autopotamus' ) . '</label>';
		echo '<select id="ap-default-provider" aria-describedby="ap-default-provider-help" name="' . esc_attr( Settings::OPTION ) . '[default_provider]"><option value="">' . esc_html__( 'None', 'autopotamus' ) . '</option>';
		foreach ( $providers as $id => $provider ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( Settings::get( 'default_provider' ), $id, false ) . '>' . esc_html( $provider->name() ) . '</option>';
		}
		echo '</select><span class="ap-muted" id="ap-default-provider-help">' . esc_html__( 'Writes your articles, unless a module has its own provider.', 'autopotamus' ) . '</span></div>';
		echo '<div class="ap-formgrid__item"><label for="ap-budget">' . esc_html__( 'Monthly budget (USD)', 'autopotamus' ) . '</label>';
		echo '<input type="number" min="0" step="any" id="ap-budget" aria-describedby="ap-budget-help" name="' . esc_attr( Settings::OPTION ) . '[monthly_budget]" value="' . esc_attr( (string) Settings::get( 'monthly_budget' ) ) . '" />';
		echo '<span class="ap-muted" id="ap-budget-help">' . esc_html__( 'AI runs only with a budget, and stops when this month\'s estimated cost reaches it.', 'autopotamus' ) . '</span></div>';
		echo '</div>';
		submit_button();
		echo '</form>';

		$choices = self::choices();
		$picked  = self::picked( $choices );
		self::render_picker( $choices, $picked );

		foreach ( $providers as $id => $provider ) {
			$state = Secrets::status( self::secret_id( $id ) );
			$words = array(
				'missing'    => __( 'No key saved', 'autopotamus' ),
				'ok'         => __( 'Key saved', 'autopotamus' ),
				'unreadable' => __( 'A key is stored but cannot be read (the encryption key changed). Enter it again.', 'autopotamus' ),
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card" data-ap-pick="' . esc_attr( (string) $id ) . '"' . ( (string) $id === $picked ? '' : ' hidden' ) . '>';
			Ui::card_head( $provider->name(), ...self::badge( self::secret_id( $id ) ) );
			if ( 'unreadable' === $state ) {
				echo '<p class="ap-muted">' . esc_html( $words[ $state ] ) . '</p>';
			}
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="provider" value="' . esc_attr( $id ) . '" />';
			wp_nonce_field( self::ACTION );
			self::key_field( 'ap-key-' . $id, self::secret_id( $id ) );
			self::render_advanced( $id );
			/* translators: %s: provider name. */
			echo '<div class="ap-cardfoot"><p class="ap-muted">' . esc_html( sprintf( __( 'Test connection sends your key to %s, from this site, once.', 'autopotamus' ), $provider->name() ) );
			if ( '' !== Registry::key_url( $id ) ) {
				echo ' <a href="' . esc_url( Registry::key_url( $id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get an API key (opens the provider\'s page)', 'autopotamus' ) . '</a>';
			}
			echo '</p><p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save', 'autopotamus' ) . '</button> ';
			if ( 'missing' !== $state ) {
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> ';
				echo '<button type="submit" class="button" name="op" value="remove">' . esc_html__( 'Remove key', 'autopotamus' ) . '</button>';
			}
			echo '</p></div></form>';
		}
		self::render_image_sources( $picked );
	}

	/**
	 * The model in use and its price, with the closed Advanced section where both can be changed. It opens by itself when a price is missing.
	 *
	 * @param string $id Provider id.
	 */
	private static function render_advanced( string $id ): void {
		$saved    = Settings::provider_saved( $id );
		$used     = Settings::provider_cfg( $id );
		$defaults = ModelDefaults::all()[ $id ] ?? array();
		$priced   = '' !== $used['price_in'] && '' !== $used['price_out'];
		if ( $priced ) {
			/* translators: 1: model name, 2: input price, 3: output price. */
			echo '<p class="ap-muted ap-fields__side">' . esc_html( sprintf( __( 'Uses %1$s. Estimated price per 1M tokens: $%2$s in, $%3$s out.', 'autopotamus' ), $used['model'], $used['price_in'], $used['price_out'] ) ) . '</p>';
		} else {
			echo '<p class="ap-muted ap-fields__side">' . esc_html__( 'No price is known for this model. Enter both prices under Advanced.', 'autopotamus' ) . '</p>';
		}
		$listed = $defaults['models'][ $used['model'] ] ?? array();
		echo '<details class="ap-details"' . ( $priced ? '' : ' open' ) . '><summary>' . esc_html__( 'Advanced', 'autopotamus' ) . '</summary><div class="ap-fields">';
		echo '<p class="ap-muted">' . esc_html__( 'Leave a box empty to use the automatic value.', 'autopotamus' ) . '</p>';
		echo '<p><label for="ap-model-' . esc_attr( $id ) . '">' . esc_html__( 'Model', 'autopotamus' ) . '</label><br />';
		echo '<input type="text" class="regular-text" id="ap-model-' . esc_attr( $id ) . '" name="model" value="' . esc_attr( $saved['model'] ) . '" placeholder="' . esc_attr( (string) ( $defaults['default'] ?? '' ) ) . '" list="ap-models-' . esc_attr( $id ) . '" spellcheck="false" autocomplete="off" /></p>';
		echo '<datalist id="ap-models-' . esc_attr( $id ) . '">';
		foreach ( array_keys( $defaults['models'] ?? array() ) as $model ) {
			echo '<option value="' . esc_attr( (string) $model ) . '"></option>';
		}
		echo '</datalist>';
		echo '<p><label for="ap-pin-' . esc_attr( $id ) . '">' . esc_html__( 'Price per 1M input tokens (USD)', 'autopotamus' ) . '</label><br />';
		echo '<input type="number" min="0" step="any" class="small-text" id="ap-pin-' . esc_attr( $id ) . '" name="price_in" value="' . esc_attr( $saved['price_in'] ) . '" placeholder="' . esc_attr( (string) ( $listed[0] ?? '' ) ) . '" /></p>';
		echo '<p><label for="ap-pout-' . esc_attr( $id ) . '">' . esc_html__( 'Price per 1M output tokens (USD)', 'autopotamus' ) . '</label><br />';
		echo '<input type="number" min="0" step="any" class="small-text" id="ap-pout-' . esc_attr( $id ) . '" name="price_out" value="' . esc_attr( $saved['price_out'] ) . '" placeholder="' . esc_attr( (string) ( $listed[1] ?? '' ) ) . '" /></p>';
		/* translators: %s: date. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Built-in prices were checked on %s. Providers change them, so set a spending limit with your provider too.', 'autopotamus' ), ModelDefaults::CHECKED ) ) . '</p>';
		echo '</div></details>';
	}

	/**
	 * One card per image source: key state, save, test and remove.
	 *
	 * @param string $picked Chosen picker id.
	 */
	private static function render_image_sources( string $picked ): void {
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
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card" data-ap-pick="' . esc_attr( 'img_' . $id ) . '"' . ( 'img_' . $id === $picked ? '' : ' hidden' ) . '>';
			Ui::card_head( $name . ' ' . __( '(images)', 'autopotamus' ), ...self::badge( ImageSources::secret_id( $id ) ) );
			if ( 'unreadable' === $state ) {
				echo '<p class="ap-muted">' . esc_html( $words[ $state ] ) . '</p>';
			}
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_IMAGE ) . '" /><input type="hidden" name="source" value="' . esc_attr( $id ) . '" />';
			wp_nonce_field( self::ACTION_IMAGE );
			self::key_field( 'ap-imgkey-' . $id, ImageSources::secret_id( $id ) );
			/* translators: %s: image source name. */
			echo '<div class="ap-cardfoot"><p class="ap-muted">' . esc_html( sprintf( __( 'Test connection sends one small search to %s, from this site, with your key in the web address (the service requires this).', 'autopotamus' ), $name ) ) . '</p>';
			echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save key', 'autopotamus' ) . '</button> ';
			if ( 'missing' !== $state ) {
				echo '<button type="submit" class="button" name="op" value="test">' . esc_html__( 'Test connection', 'autopotamus' ) . '</button> ';
				echo '<button type="submit" class="button" name="op" value="remove">' . esc_html__( 'Remove key', 'autopotamus' ) . '</button>';
			}
			echo '</p></div></form>';
		}
	}
}
