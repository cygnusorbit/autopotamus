<?php
/**
 * The connection for popup plugins (ZapPopPop first): three filters to read the lists, register a popup's fields and send a sign-up.
 * For each popup the chosen lists, the field definitions and the matching are kept in one option. No visitor data is stored there.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class FormMatch {

	public const OPTION     = 'autopotamus_form_match';
	public const MAX_FORMS  = 100;
	public const MAX_FIELDS = 50;

	/**
	 * Hook registration. Registered even while Leads is off, so a sender gets a clear answer.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_lead_options', array( self::class, 'options' ) );
		add_filter( 'autopotamus_register_form', array( self::class, 'register' ), 10, 2 );
		add_filter( 'autopotamus_capture_lead', array( self::class, 'capture' ), 10, 2 );
	}

	/**
	 * The lists a sender can offer, or null while Leads is off.
	 *
	 * @param mixed $value Value so far.
	 */
	public static function options( $value ) {
		if ( ! CoreModules::is_on( 'leads' ) ) {
			return $value;
		}
		$lists = array();
		foreach ( Terms::all( 'list' ) as $list ) {
			$lists[] = array( 'id' => (int) $list['id'], 'name' => (string) $list['name'] );
		}
		return array( 'lists' => $lists );
	}

	/**
	 * All registered forms, by key "source:popup".
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * One registered form, or null.
	 *
	 * @param string $key Form key.
	 */
	public static function get( string $key ): ?array {
		$all = self::all();
		return isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Keep a popup's lists and field definitions, and give back the address of the matching screen.
	 *
	 * @param mixed $url  Value so far.
	 * @param mixed $form source, popup_uid, title, list_ids, fields (key, label, type, options).
	 */
	public static function register( $url, $form = array() ) {
		if ( ! is_array( $form ) || ! CoreModules::is_on( 'leads' ) || ! Caps::can( 'admin' ) ) {
			return $url;
		}
		$source = sanitize_key( (string) ( $form['source'] ?? '' ) );
		$uid    = sanitize_key( (string) ( $form['popup_uid'] ?? '' ) );
		if ( '' === $source || '' === $uid ) {
			return $url;
		}
		$key = $source . ':' . $uid;
		$all = self::all();
		if ( ! isset( $all[ $key ] ) && count( $all ) >= self::MAX_FORMS ) {
			return $url;
		}
		$fields = array();
		foreach ( array_slice( (array) ( $form['fields'] ?? array() ), 0, self::MAX_FIELDS ) as $field ) {
			$name = is_array( $field ) ? sanitize_key( (string) ( $field['key'] ?? '' ) ) : '';
			if ( '' === $name ) {
				continue;
			}
			$label           = Leads::cut( sanitize_text_field( (string) ( $field['label'] ?? '' ) ), LeadFields::LABEL_MAX );
			$fields[ $name ] = array(
				'label'   => '' !== $label ? $label : $name,
				'type'    => sanitize_key( (string) ( $field['type'] ?? 'text' ) ),
				'options' => array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $field['options'] ?? array() ) ) ), 'strlen' ) ),
			);
		}
		$old = $all[ $key ] ?? null;
		$map = array();
		$new = false;
		foreach ( $fields as $name => $field ) {
			if ( self::is_email( $name, $field['type'] ) ) {
				continue;
			}
			if ( isset( $old['map'][ $name ] ) ) {
				$map[ $name ] = $old['map'][ $name ];
			} else {
				$map[ $name ] = self::suggest( $name, $field['label'] );
				$new          = true;
			}
		}
		$known       = array_map( 'intval', array_column( Terms::all( 'list' ), 'id' ) );
		$all[ $key ] = array(
			'source'    => $source,
			'popup_uid' => $uid,
			'title'     => Leads::cut( sanitize_text_field( (string) ( $form['title'] ?? $uid ) ), Leads::TEXT_MAX ),
			'list_ids'  => array_values( array_intersect( array_map( 'absint', (array) ( $form['list_ids'] ?? array() ) ), $known ) ),
			'fields'    => $fields,
			'map'       => $map,
			'saved'     => ! $new && ! empty( $old['saved'] ),
		);
		update_option( self::OPTION, $all, false );
		return add_query_arg( 'form', rawurlencode( $key ), Admin\Menu::url( 'leads_forms' ) );
	}

	/**
	 * Is this popup field the email address?
	 *
	 * @param string $name Field key.
	 * @param string $type Field type.
	 */
	public static function is_email( string $name, string $type ): bool {
		return 'email' === $type || 'email' === $name;
	}

	/**
	 * The first guess for one popup field: the name, a custom field with the same label or key, or nothing.
	 *
	 * @param string $name  Field key.
	 * @param string $label Field label.
	 */
	public static function suggest( string $name, string $label ): string {
		if ( in_array( ltrim( $name, '_' ), array( 'name', 'full_name', 'fullname', 'first_name', 'last_name' ), true ) ) {
			return 'name';
		}
		foreach ( LeadFields::all() as $slug => $def ) {
			if ( $slug === $name || 0 === strcasecmp( $def['label'], $label ) ) {
				return $slug;
			}
		}
		return '_skip';
	}

	/**
	 * Can a drop-down field hold every one of these choices? If not, a text field keeps the answers.
	 *
	 * @param string[] $options Choices of the popup field.
	 */
	private static function fits_choices( array $options ): bool {
		foreach ( $options as $option ) {
			if ( Leads::cut( $option, LeadFields::CHOICE_MAX ) !== $option ) {
				return false;
			}
		}
		$count = count( array_unique( $options ) );
		return $count > 1 && $count <= LeadFields::CHOICES;
	}

	/**
	 * Save the owner's matching, creating the fields that were asked for. Returns error lines (empty when all went well).
	 *
	 * @param string $key     Form key.
	 * @param array  $choices Popup field key to name, a field slug, _new or _skip.
	 * @return string[]
	 */
	public static function save_map( string $key, array $choices ): array {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return array( __( 'That popup is no longer connected.', 'autopotamus' ) );
		}
		$errors = array();
		foreach ( $all[ $key ]['map'] as $name => $current ) {
			$choice = isset( $choices[ $name ] ) ? sanitize_key( (string) $choices[ $name ] ) : $current;
			if ( '_new' === $choice ) {
				$field = $all[ $key ]['fields'][ $name ];
				$type  = in_array( $field['type'], array( 'number', 'date' ), true ) ? $field['type'] : 'text';
				if ( in_array( $field['type'], array( 'select', 'radio' ), true ) && self::fits_choices( $field['options'] ) ) {
					$type = $field['type'];
				}
				$made = LeadFields::add( $field['label'], $type, implode( "\n", $field['options'] ) );
				if ( is_wp_error( $made ) ) {
					$errors[] = $field['label'] . ': ' . $made->get_error_message();
					$choice   = '_skip';
				} else {
					$choice = $made;
				}
			} elseif ( 'name' !== $choice && ! isset( LeadFields::all()[ $choice ] ) ) {
				$choice = '_skip';
			}
			$all[ $key ]['map'][ $name ] = $choice;
		}
		$all[ $key ]['saved'] = true;
		update_option( self::OPTION, $all, false );
		return $errors;
	}

	/**
	 * Forget one popup's lists and matching.
	 *
	 * @param string $key Form key.
	 */
	public static function delete( string $key ): bool {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return false;
		}
		unset( $all[ $key ] );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Save one sign-up. Returns the new contact id, or a WP_Error (exists, with the id in its data, after the contact is updated).
	 * Subscribed only with consent and a confirmed address; unsubscribed, bounced and complained contacts keep their status.
	 *
	 * @param mixed $result Answer so far.
	 * @param mixed $lead   email, source, popup_uid, fields, post_id, consent, consent_text, confirmed, utm_*, device.
	 */
	public static function capture( $result, $lead = array() ) {
		if ( null !== $result || ! is_array( $lead ) || '' === sanitize_key( (string) ( $lead['source'] ?? '' ) ) ) {
			return $result;
		}
		if ( ! CoreModules::is_on( 'leads' ) ) {
			return new \WP_Error( 'leads_off', __( 'The Leads module is switched off.', 'autopotamus' ) );
		}
		$email = Leads::clean_email( (string) ( $lead['email'] ?? '' ) );
		if ( '' === $email ) {
			return new \WP_Error( 'bad_email', __( 'That is not a valid email address.', 'autopotamus' ) );
		}
		$form  = self::get( sanitize_key( (string) $lead['source'] ) . ':' . sanitize_key( (string) ( $lead['popup_uid'] ?? '' ) ) );
		$names = array();
		$raw   = array();
		foreach ( (array) ( $lead['fields'] ?? array() ) as $name => $value ) {
			$name  = sanitize_key( (string) $name );
			$value = sanitize_text_field( is_array( $value ) ? implode( ', ', array_filter( $value, 'is_scalar' ) ) : ( is_scalar( $value ) ? (string) $value : '' ) );
			if ( '' === $name || '' === $value || self::is_email( $name, (string) ( $form['fields'][ $name ]['type'] ?? '' ) ) ) {
				continue;
			}
			$target = $form['map'][ $name ] ?? self::suggest( $name, $name );
			if ( 'name' === $target ) {
				$names[] = $value;
			} elseif ( '_skip' !== $target ) {
				$raw[ $target ] = $value;
			}
		}
		$name    = Leads::cut( implode( ' ', array_unique( $names ) ), Leads::NAME_MAX );
		$values  = LeadFields::clean_values( $raw );
		$consent = ! empty( $lead['consent'] );
		$text    = $consent ? sanitize_text_field( (string) ( $lead['consent_text'] ?? '' ) ) : '';
		$status  = $consent && ! empty( $lead['confirmed'] ) ? 'subscribed' : 'pending';
		$found   = Leads::find_by_email( $email );
		if ( null === $found ) {
			$added = Leads::add(
				Leads::source_post( absint( $lead['post_id'] ?? 0 ) ) + array(
					'email'        => $email,
					'name'         => $name,
					'sub_status'   => $status,
					'owner'        => ! $consent,
					'consent_text' => $text,
					'utm_source'   => (string) ( $lead['utm_source'] ?? '' ),
					'utm_medium'   => (string) ( $lead['utm_medium'] ?? '' ),
					'utm_campaign' => (string) ( $lead['utm_campaign'] ?? '' ),
					'device'       => (string) ( $lead['device'] ?? '' ),
				)
			);
			if ( is_wp_error( $added ) ) {
				return $added;
			}
			if ( $values ) {
				Leads::set_fields( $added, $values );
			}
			self::add_lists( $added, $form );
			return $added;
		}
		$id = (int) $found['id'];
		if ( 'subscribed' === $status ) {
			Leads::confirm( $id, $text );
		}
		Leads::fill_name( $id, $name );
		$merged = Leads::fields( $found ) + $values;
		if ( $merged !== Leads::fields( $found ) ) {
			Leads::set_fields( $id, $merged );
		}
		self::add_lists( $id, $form );
		return new \WP_Error( 'exists', __( 'That email address is already on the list.', 'autopotamus' ), $id );
	}

	/**
	 * Add the popup's lists to a contact and keep the ones it has.
	 *
	 * @param int        $id   Contact id.
	 * @param array|null $form Registered form.
	 */
	private static function add_lists( int $id, ?array $form ): void {
		if ( ! empty( $form['list_ids'] ) ) {
			Terms::set_for_lead( $id, 'list', array_merge( Terms::ids_for_lead( $id, 'list' ), $form['list_ids'] ) );
		}
	}
}
