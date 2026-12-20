<?php
/**
 * WordPress personal-data tools (Tools, Export Personal Data and Erase Personal Data) for contacts.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Privacy {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	/**
	 * Add the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters                  = is_array( $exporters ) ? $exporters : array();
		$exporters['autopotamus'] = array( 'exporter_friendly_name' => __( 'Autopotamus contacts', 'autopotamus' ), 'callback' => array( self::class, 'export' ) );
		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers                  = is_array( $erasers ) ? $erasers : array();
		$erasers['autopotamus'] = array( 'eraser_friendly_name' => __( 'Autopotamus contacts', 'autopotamus' ), 'callback' => array( self::class, 'erase' ) );
		return $erasers;
	}

	/**
	 * Export what is kept about an email address.
	 *
	 * @param string $email Email address.
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email ): array {
		$row = Leads::find_by_email( (string) $email );
		if ( null === $row ) {
			return array( 'data' => array(), 'done' => true );
		}
		$id    = (int) $row['id'];
		$lists = Terms::names_for_leads( array( $id ), 'list' );
		$tags  = Terms::names_for_leads( array( $id ), 'tag' );
		$data  = array(
			array( 'name' => __( 'Email', 'autopotamus' ), 'value' => (string) $row['email'] ),
			array( 'name' => __( 'Name', 'autopotamus' ), 'value' => (string) $row['name'] ),
			array( 'name' => __( 'Subscription', 'autopotamus' ), 'value' => (string) ( Leads::sub_statuses()[ $row['sub_status'] ] ?? $row['sub_status'] ) ),
			array( 'name' => __( 'Added (UTC)', 'autopotamus' ), 'value' => (string) $row['created_at'] ),
			array( 'name' => __( 'Consent wording', 'autopotamus' ), 'value' => (string) $row['consent_text'] ),
			array( 'name' => __( 'Consent time (UTC)', 'autopotamus' ), 'value' => (string) ( $row['consent_at'] ?? '' ) ),
			array( 'name' => __( 'Lists', 'autopotamus' ), 'value' => implode( ', ', $lists[ $id ] ?? array() ) ),
			array( 'name' => __( 'Tags', 'autopotamus' ), 'value' => implode( ', ', $tags[ $id ] ?? array() ) ),
			array( 'name' => __( 'Source keyword', 'autopotamus' ), 'value' => (string) $row['keyword'] ),
			array( 'name' => __( 'Notes', 'autopotamus' ), 'value' => (string) $row['notes'] ),
		);
		$values = Leads::fields( $row );
		foreach ( LeadFields::all() as $slug => $def ) {
			if ( isset( $values[ $slug ] ) ) {
				$data[] = array( 'name' => $def['label'], 'value' => $values[ $slug ] );
			}
		}
		return array(
			'data' => array( array( 'group_id' => 'autopotamus-contact', 'group_label' => __( 'Autopotamus contact', 'autopotamus' ), 'group_description' => __( 'What the sign-up form and the site owner saved about this person.', 'autopotamus' ), 'item_id' => 'autopotamus-contact-' . $id, 'data' => $data ) ),
			'done' => true,
		);
	}

	/**
	 * Erase the contact with this email address.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public static function erase( $email ): array {
		$row     = Leads::find_by_email( (string) $email );
		$removed = null !== $row && Leads::delete( (int) $row['id'] );
		return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
