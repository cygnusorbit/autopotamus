<?php
/**
 * Ability email_draft: ask the owner's own AI provider for an email draft and save it as a Template. Nothing is sent; no contact data goes to the provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class EmailAi {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Add the ability to the registry.
	 *
	 * @param mixed $defs Abilities so far.
	 * @return array
	 */
	public static function register( $defs ): array {
		$defs                = is_array( $defs ) ? $defs : array();
		$defs['email_draft'] = array(
			'label'    => __( 'Write an email draft', 'autopotamus' ),
			'callback' => array( self::class, 'ability' ),
			'risk'     => 'low',
			'ai'       => true,
		);
		return $defs;
	}

	/**
	 * Goals and tones the owner can choose.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function options(): array {
		return array(
			'goal' => array(
				'welcome'      => __( 'Welcome', 'autopotamus' ),
				'newsletter'   => __( 'Newsletter', 'autopotamus' ),
				'promotional'  => __( 'Promotion', 'autopotamus' ),
				'announcement' => __( 'Announcement', 'autopotamus' ),
				'followup'     => __( 'Follow-up', 'autopotamus' ),
			),
			'tone' => array(
				'friendly'     => __( 'Friendly', 'autopotamus' ),
				'professional' => __( 'Professional', 'autopotamus' ),
				'playful'      => __( 'Playful', 'autopotamus' ),
				'direct'       => __( 'Direct', 'autopotamus' ),
			),
		);
	}

	/**
	 * Split a provider reply into a subject and an HTML body.
	 *
	 * @param string $reply Raw reply text.
	 * @return array{subject:string,body:string}
	 */
	public static function parse( string $reply ): array {
		$reply   = trim( $reply );
		$subject = '';
		if ( preg_match( '/^\s*subject\s*:\s*(.+?)\s*(?:\R|$)/i', $reply, $m ) ) {
			$subject = trim( $m[1], " \t\"'*" );
			$reply   = trim( (string) preg_replace( '/^\s*subject\s*:.*?(?:\R|$)/i', '', $reply, 1 ) );
		}
		$body = false === stripos( $reply, '<p' ) ? wpautop( esc_html( $reply ) ) : $reply;
		return array( 'subject' => $subject, 'body' => wp_kses_post( $body ) );
	}

	/**
	 * The ability: write a draft and save it as a template.
	 *
	 * @param array $input topic, goal, tone.
	 * @return array|\WP_Error
	 */
	public static function ability( array $input ) {
		$topic = isset( $input['topic'] ) && is_scalar( $input['topic'] ) ? mb_substr( sanitize_text_field( (string) $input['topic'] ), 0, 200 ) : '';
		$goal  = isset( $input['goal'], self::options()['goal'][ (string) $input['goal'] ] ) ? (string) $input['goal'] : 'newsletter';
		$tone  = isset( $input['tone'], self::options()['tone'][ (string) $input['tone'] ] ) ? (string) $input['tone'] : 'friendly';
		if ( '' === $topic ) {
			return new \WP_Error( 'autopotamus_topic', __( 'Type what the email is about first.', 'autopotamus' ) );
		}
		$facts  = SiteProfile::facts( array( 'niche', 'audience', 'outcome' ) );
		$prompt = sprintf(
			'Write a short marketing email (a %1$s email) in a %2$s tone about: %3$s. Site facts: %4$s. Rules: the first line must be "SUBJECT: " followed by a subject under 60 characters. Then the body as simple HTML using only <p>, <strong>, <a>, <ul> and <li>. Use {first_name} once for the reader\'s name. Do not add a footer, an unsubscribe line or an address; they are added automatically. No invented facts, prices or promises. Under 150 words.',
			$goal,
			$tone,
			$topic,
			$facts ? implode( '. ', $facts ) : 'none given'
		);
		$reply = Generator::complete( $prompt, (int) apply_filters( 'autopotamus_email_draft_max_tokens', 700 ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$draft = self::parse( $reply['text'] );
		if ( '' === $draft['subject'] || '' === trim( wp_strip_all_tags( $draft['body'] ) ) ) {
			return new \WP_Error( 'autopotamus_draft', __( 'The AI reply could not be read as an email. Nothing was saved. Try again.', 'autopotamus' ) );
		}
		$id = Mail::save(
			'template',
			0,
			array(
				/* translators: %s: topic. */
				'name'     => sprintf( __( 'AI draft: %s', 'autopotamus' ), $topic ),
				'category' => $goal,
				'subject'  => $draft['subject'],
				'body'     => $draft['body'],
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array(
			'template_id' => $id,
			'summary'     => __( 'An email draft was saved as a Template. Nothing was sent.', 'autopotamus' ),
			'log'         => $reply['log'],
		);
	}
}
