<?php
/**
 * Site Profile: the answers from the Setup Wizard, stored as one record on this site (plan section 5). Nothing is sent anywhere by saving it.
 * fields() is the single definition used for both the form and the sanitising.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class SiteProfile {

	public const OPTION = 'autopotamus_profile';

	/**
	 * Fields per wizard step. type: text, textarea, select, number, toggle.
	 *
	 * @return array<string,array<string,array<string,mixed>>> Step id => field id => definition.
	 */
	public static function fields(): array {
		return array(
			'business' => array(
				'site_type' => array(
					'type'    => 'select',
					'label'   => __( 'Site type', 'autopotamus' ),
					'help'    => __( 'Pick the closest match.', 'autopotamus' ),
					'options' => array(
						'blog'     => __( 'Blog', 'autopotamus' ),
						'store'    => __( 'Store', 'autopotamus' ),
						'local'    => __( 'Local business', 'autopotamus' ),
						'agency'   => __( 'Agency client', 'autopotamus' ),
					),
				),
				'niche'     => array( 'type' => 'text', 'label' => __( 'Niche', 'autopotamus' ), 'help' => __( 'The subject your site is about, in a few words.', 'autopotamus' ), 'placeholder' => __( 'e.g. dog training for first-time owners', 'autopotamus' ), 'max' => 120 ),
				'country'   => array( 'type' => 'text', 'label' => __( 'Target country', 'autopotamus' ), 'help' => __( 'Where most of your readers live.', 'autopotamus' ), 'placeholder' => __( 'e.g. Thailand', 'autopotamus' ), 'max' => 80 ),
				'language'  => array( 'type' => 'text', 'label' => __( 'Language', 'autopotamus' ), 'help' => __( 'The language your articles are written in.', 'autopotamus' ), 'placeholder' => __( 'e.g. English', 'autopotamus' ), 'max' => 40 ),
				'audience'  => array( 'type' => 'text', 'label' => __( 'Audience', 'autopotamus' ), 'help' => __( 'Who you write for.', 'autopotamus' ), 'placeholder' => __( 'e.g. busy parents who want quick, practical tips', 'autopotamus' ), 'max' => 200 ),
			),
			'goal'     => array(
				'outcome'          => array(
					'type'    => 'select',
					'label'   => __( 'Main outcome', 'autopotamus' ),
					'help'    => __( 'What you want your articles to achieve most.', 'autopotamus' ),
					'options' => array(
						'traffic' => __( 'Traffic', 'autopotamus' ),
						'leads'   => __( 'Leads', 'autopotamus' ),
						'sales'   => __( 'Sales', 'autopotamus' ),
					),
				),
				'suggest_keywords' => array(
					'type'  => 'toggle',
					'label' => __( 'Suggest target keywords for me', 'autopotamus' ),
					'desc'  => __( 'Suggestions are shown for you to review. Nothing is saved without your click.', 'autopotamus' ),
				),
			),
			'voice'    => array(
				'tone'          => array(
					'type'        => 'text',
					'label'       => __( 'Tone', 'autopotamus' ),
					'help'        => __( 'How the writing should feel. Click a word or type your own.', 'autopotamus' ),
					'placeholder' => __( 'e.g. friendly and clear, like a helpful expert', 'autopotamus' ),
					'suggest'     => array( __( 'Friendly', 'autopotamus' ), __( 'Professional', 'autopotamus' ), __( 'Expert', 'autopotamus' ), __( 'Warm', 'autopotamus' ), __( 'Playful', 'autopotamus' ), __( 'Straightforward', 'autopotamus' ) ),
					'max'         => 120,
				),
				'reading_level' => array(
					'type'    => 'select',
					'label'   => __( 'Reading level', 'autopotamus' ),
					'help'    => __( 'How easy the articles are to read.', 'autopotamus' ),
					'empty_help' => __( 'The AI picks a level that suits your topic.', 'autopotamus' ),
					'option_help' => array(
						'simple'   => __( 'Short sentences and everyday words, easy for anyone.', 'autopotamus' ),
						'general'  => __( 'Clear and friendly for most readers.', 'autopotamus' ),
						'advanced' => __( 'Longer sentences and specialist terms for expert readers.', 'autopotamus' ),
					),
					'options' => array(
						'simple'   => __( 'Simple', 'autopotamus' ),
						'general'  => __( 'General', 'autopotamus' ),
						'advanced' => __( 'Advanced', 'autopotamus' ),
					),
				),
				'avoid_words'   => array(
					'type'        => 'textarea',
					'label'       => __( 'Words to avoid', 'autopotamus' ),
					'help'        => __( 'Words or phrases the AI should never use. Separate them with commas.', 'autopotamus' ),
					'placeholder' => __( 'e.g. cheap, guaranteed, game-changer', 'autopotamus' ),
					'suggest'     => array( __( 'game-changer', 'autopotamus' ), __( 'unlock', 'autopotamus' ), __( 'delve', 'autopotamus' ), __( 'revolutionary', 'autopotamus' ), __( 'cutting-edge', 'autopotamus' ) ),
					'max'         => 500,
				),
			),
			'rules'    => array(
				'articles_per_week' => array( 'type' => 'number', 'label' => __( 'Articles per week', 'autopotamus' ), 'help' => __( 'How many new articles you plan to publish each week.', 'autopotamus' ), 'min' => 0, 'max' => 100 ),
				'word_min'          => array( 'type' => 'number', 'label' => __( 'Minimum words per article', 'autopotamus' ), 'help' => __( 'The Content Score checks each article length against these two numbers.', 'autopotamus' ), 'min' => 0, 'max' => 20000 ),
				'word_max'          => array( 'type' => 'number', 'label' => __( 'Maximum words per article', 'autopotamus' ), 'min' => 0, 'max' => 20000 ),
			),
		);
	}

	/**
	 * Does this wizard step have profile fields?
	 *
	 * @param string $step Step id.
	 */
	public static function has_step( string $step ): bool {
		return isset( self::fields()[ $step ] );
	}

	/**
	 * Saved profile (every field present; empty string or 0 when not answered), or one value.
	 *
	 * @param string|null $key Field id.
	 * @return mixed
	 */
	public static function get( ?string $key = null ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$all    = array();
		foreach ( self::fields() as $fields ) {
			foreach ( $fields as $id => $def ) {
				$all[ $id ] = $stored[ $id ] ?? ( 'toggle' === $def['type'] ? 0 : '' );
			}
		}
		return null === $key ? $all : ( $all[ $key ] ?? null );
	}

	/**
	 * Answered fields as "Label: value" lines for AI prompts (select fields show their label; toggles and empty fields are skipped).
	 *
	 * @param string[] $ids Field ids to include, in order.
	 * @return string[]
	 */
	public static function facts( array $ids ): array {
		$values = self::get();
		$lines  = array();
		foreach ( $ids as $id ) {
			foreach ( self::fields() as $fields ) {
				if ( ! isset( $fields[ $id ] ) || 'toggle' === $fields[ $id ]['type'] || '' === (string) $values[ $id ] ) {
					continue;
				}
				$value = 'select' === $fields[ $id ]['type'] ? ( $fields[ $id ]['options'][ $values[ $id ] ] ?? '' ) : (string) $values[ $id ];
				if ( '' !== $value ) {
					$lines[] = $fields[ $id ]['label'] . ': ' . $value;
				}
			}
		}
		return $lines;
	}

	/**
	 * Sanitise and save the answers of one step. Unknown keys are ignored.
	 *
	 * @param string $step  Step id.
	 * @param array  $input Raw posted values (already unslashed).
	 * @return true|\WP_Error
	 */
	public static function save_step( string $step, array $input ) {
		if ( ! self::has_step( $step ) ) {
			return new \WP_Error( 'autopotamus_profile_step', __( 'This step has nothing to save.', 'autopotamus' ) );
		}
		$clean = array();
		foreach ( self::fields()[ $step ] as $id => $def ) {
			$raw = isset( $input[ $id ] ) && is_scalar( $input[ $id ] ) ? (string) $input[ $id ] : '';
			switch ( $def['type'] ) {
				case 'select':
					$clean[ $id ] = isset( $def['options'][ $raw ] ) ? $raw : '';
					break;
				case 'number':
					$clean[ $id ] = is_numeric( $raw ) ? max( (int) $def['min'], min( (int) $def['max'], (int) $raw ) ) : '';
					break;
				case 'toggle':
					$clean[ $id ] = '1' === $raw ? 1 : 0;
					break;
				case 'textarea':
					$clean[ $id ] = mb_substr( sanitize_textarea_field( $raw ), 0, (int) $def['max'] );
					break;
				default:
					$clean[ $id ] = mb_substr( sanitize_text_field( $raw ), 0, (int) $def['max'] );
			}
		}
		if ( isset( $clean['word_min'], $clean['word_max'] ) && '' !== $clean['word_min'] && '' !== $clean['word_max'] && $clean['word_min'] > $clean['word_max'] ) {
			return new \WP_Error( 'autopotamus_profile_words', __( 'The minimum words must not be above the maximum words. Nothing was saved.', 'autopotamus' ) );
		}
		update_option( self::OPTION, array_merge( (array) get_option( self::OPTION, array() ), $clean ), false );
		return true;
	}
}
