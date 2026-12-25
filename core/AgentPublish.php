<?php
/**
 * Agent approve and publish: when the owner switches it on, an outside agent (REST or MCP) may save its own draft and publish it without the Approval Queue.
 * The plugin checks every condition; the agent cannot change or skip them. Off by default. Autopilot and the AI Writer are not affected.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class AgentPublish {

	public const OPTION         = 'autopotamus_agent_publish';
	public const LOG            = 'autopotamus_agent_publish_log';
	public const LOCK           = 'autopotamus_agent_publish_lock';
	public const META_AGENT     = '_autopotamus_agent';
	public const META_PUBLISHED = '_autopotamus_agent_published';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Starting values. The switch is off.
	 *
	 * @return array{on:bool,weekly:int,min_score:int,need_keyword:bool,block_similar:bool,need_length:bool}
	 */
	public static function defaults(): array {
		return array(
			'on'            => false,
			'weekly'        => 7,
			'min_score'     => 80,
			'need_keyword'  => true,
			'block_similar' => true,
			'need_length'   => true,
		);
	}

	/**
	 * Keep values inside their limits: 1 to 50 a week, score 50 to 100.
	 *
	 * @param array $raw Unchecked values.
	 * @return array{on:bool,weekly:int,min_score:int,need_keyword:bool,block_similar:bool}
	 */
	public static function clean( array $raw ): array {
		$raw += self::defaults();
		return array(
			'on'            => ! empty( $raw['on'] ),
			'weekly'        => max( 1, min( 50, (int) $raw['weekly'] ) ),
			'min_score'     => max( 50, min( 100, (int) $raw['min_score'] ) ),
			'need_keyword'  => ! empty( $raw['need_keyword'] ),
			'block_similar' => ! empty( $raw['block_similar'] ),
			'need_length'   => ! empty( $raw['need_length'] ),
		);
	}

	/**
	 * The owner's settings.
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return self::clean( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Times of agent saves or publishes in the last seven days. Saves and publishes are kept in separate options, so a save running at the same moment as a publish cannot erase it from the limit.
	 * Kept apart from the posts, so deleting a post does not free a place.
	 *
	 * @param string $kind saved or published.
	 * @return int[]
	 */
	public static function recent( string $kind ): array {
		wp_cache_delete( self::LOG . '_' . $kind, 'options' );
		$times = get_option( self::LOG . '_' . $kind, array() );
		$since = time() - 7 * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				array_map( 'intval', is_array( $times ) ? $times : array() ),
				static function ( int $t ) use ( $since ): bool {
					return $t > $since;
				}
			)
		);
	}

	/**
	 * Remember one save or publish.
	 *
	 * @param string $kind saved or published.
	 */
	public static function note( string $kind ): void {
		$times   = self::recent( $kind );
		$times[] = time();
		update_option( self::LOG . '_' . $kind, $times, false );
	}

	/**
	 * How many drafts an agent may save without the queue in seven days: three tries for each article it may publish.
	 */
	public static function save_limit(): int {
		return max( 1, (int) apply_filters( 'autopotamus_agent_save_limit', self::settings()['weekly'] * 3 ) );
	}

	/**
	 * May this request run now instead of waiting in the Approval Queue? Publishing always runs, and refuses by itself when a condition is not met.
	 *
	 * @param string $id     Ability id.
	 * @param string $source Request source.
	 */
	public static function runs_directly( string $id, string $source ): bool {
		if ( 'rest' !== $source && 'mcp' !== $source ) {
			return false;
		}
		if ( 'draft_publish' === $id ) {
			return true;
		}
		return 'draft_save' === $id && self::settings()['on'] && count( self::recent( 'saved' ) ) < self::save_limit();
	}

	/**
	 * Why a draft may not be published, or an empty string. Pure function of the facts and the settings.
	 *
	 * @param array $f paused, agent, published_before, status, edited, keyword, similar (titles), score, missed (check labels), used, words, word_min, word_max.
	 * @param array $s Settings from clean().
	 */
	public static function refusal( array $f, array $s ): string {
		if ( ! $s['on'] ) {
			return __( 'Publishing by agents is switched off. The draft waits for a person.', 'autopotamus' );
		}
		if ( $f['paused'] ) {
			return __( 'AI is paused. Switch off "Pause all AI" in Settings to run this.', 'autopotamus' );
		}
		if ( ! $f['agent'] ) {
			return __( 'Only a draft saved by your AI agent can be published this way.', 'autopotamus' );
		}
		if ( $f['published_before'] ) {
			return __( 'This article was published once already. A person has to publish it again.', 'autopotamus' );
		}
		if ( 'draft' !== $f['status'] ) {
			return __( 'This post is not a draft.', 'autopotamus' );
		}
		if ( $f['edited'] ) {
			return __( 'The draft was edited after the agent saved it, so a person has to publish it.', 'autopotamus' );
		}
		if ( $s['need_keyword'] && ! $f['keyword'] ) {
			return __( 'The draft has no active keyword, and your conditions need one.', 'autopotamus' );
		}
		if ( $s['block_similar'] && $f['similar'] ) {
			/* translators: %s: titles of similar posts. */
			return sprintf( __( 'A similar post exists: %s.', 'autopotamus' ), '"' . implode( '", "', $f['similar'] ) . '"' );
		}
		if ( $s['need_length'] ) {
			if ( $f['word_min'] < 1 || $f['word_max'] < $f['word_min'] ) {
				return __( 'Set the minimum and maximum words in the Setup Wizard (Content rules) first.', 'autopotamus' );
			}
			if ( $f['words'] < $f['word_min'] || $f['words'] > $f['word_max'] ) {
				/* translators: 1: words in the article, 2: minimum words, 3: maximum words. */
				return sprintf( __( 'The article has %1$d words; your range is %2$d to %3$d.', 'autopotamus' ), $f['words'], $f['word_min'], $f['word_max'] );
			}
		}
		if ( $f['score'] < $s['min_score'] ) {
			/* translators: 1: score of the draft, 2: lowest score allowed, 3: checks that lost points. */
			return sprintf( __( 'Content Score %1$d is under %2$d. Lost points: %3$s.', 'autopotamus' ), $f['score'], $s['min_score'], implode( ', ', $f['missed'] ) );
		}
		if ( $f['used'] >= $s['weekly'] ) {
			/* translators: %d: weekly limit. */
			return sprintf( __( 'The limit of %d published articles in 7 days is reached.', 'autopotamus' ), $s['weekly'] );
		}
		return '';
	}

	/**
	 * Add the ability.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'draft_publish' => array(
				'label'    => __( 'Approve and publish an AI agent draft', 'autopotamus' ),
				'callback' => array( self::class, 'ability_publish' ),
				'preview'  => array( self::class, 'preview' ),
				'risk'     => 'high',
				'ai'       => false,
				'schema'   => array(
					'type'       => 'object',
					'required'   => array( 'post_id' ),
					'properties' => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => 'The post_id returned when you saved the draft. Publishing is refused, with the reason, unless the owner switched it on and every condition is met.',
						),
					),
				),
			),
		);
	}

	/**
	 * Before and after text for the Approval Queue.
	 *
	 * @param array $input post_id.
	 * @return array{before:string,after:string}
	 */
	public static function preview( array $input ): array {
		$post = get_post( absint( $input['post_id'] ?? 0 ) );
		return array(
			'before' => '',
			/* translators: %s: article title. */
			'after'  => $post ? sprintf( __( 'Publish "%s"', 'autopotamus' ), $post->post_title ) : '',
		);
	}

	/**
	 * Take the publish lock. INSERT IGNORE on the options table, as WordPress does for its updater lock, so two calls cannot both pass.
	 */
	private static function lock(): bool {
		global $wpdb;
		$sql = "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no')";
		if ( $wpdb->query( $wpdb->prepare( $sql, self::LOCK, time() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- atomic lock.
			return true;
		}
		// A lock left by a request that died is dropped after two minutes.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", self::LOCK, time() - 2 * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock.
		return (bool) $wpdb->query( $wpdb->prepare( $sql, self::LOCK, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- atomic lock.
	}

	/**
	 * Release the publish lock.
	 */
	private static function unlock(): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock.
	}

	/**
	 * Ability draft_publish.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_publish( array $input ) {
		if ( ! self::lock() ) {
			return new \WP_Error( 'autopotamus_publish_busy', __( 'Another article is being published. Try again in a moment.', 'autopotamus' ) );
		}
		try {
			$post_id = absint( $input['post_id'] ?? 0 );
			return self::publish( $post_id, Autopilot::publishing_hash( $post_id ) );
		} finally {
			self::unlock();
		}
	}

	/**
	 * Check the conditions and publish. Only called while the lock is held.
	 *
	 * @param int         $post_id        Post id.
	 * @param string|null $autopilot_hash Text hash of the draft Autopilot just wrote, when Autopilot is the caller; null for an agent.
	 * @return array|\WP_Error
	 */
	private static function publish( int $post_id, ?string $autopilot_hash = null ) {
		clean_post_cache( $post_id );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || 'post' !== $post->post_type ) {
			return new \WP_Error( 'autopotamus_publish', __( 'That post was not found.', 'autopotamus' ) );
		}
		if ( ! current_user_can( 'publish_post', $post->ID ) ) {
			return new \WP_Error( 'autopotamus_forbidden', __( 'You do not have permission to run this.', 'autopotamus' ) );
		}
		$saved    = null === $autopilot_hash ? (string) get_post_meta( $post->ID, self::META_AGENT, true ) : $autopilot_hash;
		$settings = self::settings();
		if ( null !== $autopilot_hash ) {
			// Autopilot has its own switch; every other condition is the same.
			$settings['on'] = (bool) Settings::get( 'autopilot_publish' );
		}
		$keyword = Keywords::get( (int) get_post_meta( $post->ID, Writer::META_KW_ID, true ) );
		$keyword = $keyword && 'active' === $keyword['status'] ? $keyword : null;
		delete_post_meta( $post->ID, ContentScore::META );
		$rating = ContentScore::for_post( $post );
		$missed = array();
		foreach ( $rating['checks'] as $check ) {
			if ( $check['applies'] && $check['points'] < $check['max'] ) {
				$missed[] = $check['label'];
			}
		}
		$reason = self::refusal(
			array(
				'paused'           => (bool) Settings::get( 'pause_ai' ),
				'agent'            => '' !== $saved,
				'published_before' => '' !== (string) get_post_meta( $post->ID, self::META_PUBLISHED, true ),
				'status'           => $post->post_status,
				'edited'           => '' !== $saved && Versions::post_hash( $post ) !== $saved,
				'keyword'          => null !== $keyword,
				'similar'          => $keyword ? Writer::similar_titles( $keyword, (int) $post->ID ) : array(),
				'score'            => (int) $rating['score'],
				'missed'           => $missed,
				'used'             => count( self::recent( 'published' ) ),
				'words'            => count( ContentScore::words( $post->post_content ) ),
				'word_min'         => (int) SiteProfile::get( 'word_min' ),
				'word_max'         => (int) SiteProfile::get( 'word_max' ),
			),
			$settings
		);
		if ( '' !== $reason ) {
			return new \WP_Error( 'autopotamus_publish_refused', $reason );
		}
		$done = wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'publish',
			),
			true
		);
		clean_post_cache( $post->ID );
		$live = get_post( $post->ID );
		if ( is_wp_error( $done ) || ! $live || 'publish' !== $live->post_status ) {
			return new \WP_Error( 'autopotamus_publish', __( 'WordPress did not publish the post. It was left as it is.', 'autopotamus' ) );
		}
		self::note( 'published' );
		update_post_meta( $post->ID, self::META_PUBLISHED, (string) time() );
		$version = Versions::record_publish( $live );
		/* translators: 1: article title, 2: Content Score. */
		$summary = sprintf( __( 'Published "%1$s" (Content Score %2$d).', 'autopotamus' ), mb_substr( $live->post_title, 0, 80 ), (int) $rating['score'] );
		if ( is_wp_error( $version ) ) {
			$summary .= ' ' . $version->get_error_message();
		}
		return array(
			'post_id'  => $live->ID,
			'link'     => (string) get_permalink( $live ),
			'summary'  => $summary,
			'versions' => is_wp_error( $version ) ? array() : array( $version ),
		);
	}
}
