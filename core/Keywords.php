<?php
/**
 * Keywords: the list of search phrases the site targets. Abilities keyword_add, keyword_intent, keyword_archive, keyword_restore and keyword_suggest.
 * Archive is reversible (Restore). Suggestions come from the AI, are shown for review and are saved only when the owner adds them.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Keywords {

	public const STATUSES = array( 'active', 'archived' );

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Search intent labels (plan section 4 item 1).
	 *
	 * @return array<string,string>
	 */
	public static function intents(): array {
		return array(
			'informational' => __( 'Informational', 'autopotamus' ),
			'commercial'    => __( 'Commercial', 'autopotamus' ),
			'transactional' => __( 'Transactional', 'autopotamus' ),
			'navigational'  => __( 'Navigational', 'autopotamus' ),
		);
	}

	/**
	 * Add the keyword abilities to the registry.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'keyword_add'     => array(
				'label'    => __( 'Add a keyword', 'autopotamus' ),
				'callback' => array( self::class, 'ability_add' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'keyword_intent'  => array(
				'label'    => __( 'Set a keyword intent', 'autopotamus' ),
				'callback' => array( self::class, 'ability_intent' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'keyword_archive' => array(
				'label'    => __( 'Archive a keyword', 'autopotamus' ),
				'callback' => array( self::class, 'ability_archive' ),
				'preview'  => array( self::class, 'preview_archive' ),
				'risk'     => 'medium',
				'ai'       => false,
			),
			'keyword_restore' => array(
				'label'    => __( 'Restore a keyword', 'autopotamus' ),
				'callback' => array( self::class, 'ability_restore' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'keyword_suggest' => array(
				'label'    => __( 'Suggest keywords', 'autopotamus' ),
				'callback' => array( self::class, 'ability_suggest' ),
				'risk'     => 'low',
				'ai'       => true,
			),
		);
	}

	/**
	 * Stages of an active keyword, worked out from the site each time.
	 *
	 * @return array<string,string> Stage id => label.
	 */
	public static function stages(): array {
		return array(
			'researched' => __( 'Researched', 'autopotamus' ),
			'targeted'   => __( 'Targeted', 'autopotamus' ),
			'ranking'    => __( 'Ranking', 'autopotamus' ),
		);
	}

	/**
	 * The stage of a keyword: Ranking when Search Console shows impressions for it, Targeted when a post covers it, otherwise Researched.
	 *
	 * @param bool       $covered A post covers the keyword.
	 * @param array|null $rank    The keyword's stored Search Console row (impr key), or null.
	 */
	public static function stage( bool $covered, ?array $rank ): string {
		if ( null !== $rank && (int) ( $rank['impr'] ?? 0 ) > 0 ) {
			return 'ranking';
		}
		return $covered ? 'targeted' : 'researched';
	}

	/**
	 * Most active keywords allowed; 0 means no limit. The owner sets it in Settings; Pro can override with the filter.
	 */
	public static function limit(): int {
		return max( 0, (int) apply_filters( 'autopotamus_keyword_limit', (int) Settings::get( 'keyword_limit' ) ) );
	}

	/**
	 * Clean a keyword: one line, single spaces, lower case, 2 to 120 characters. Returns an empty string when it is not usable.
	 *
	 * @param mixed $raw Raw text.
	 */
	public static function normalize( $raw ): string {
		$text = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
		$text = mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
		$len  = mb_strlen( $text );
		return ( $len < 2 || $len > 120 ) ? '' : $text;
	}

	/**
	 * One keyword row by id, or null.
	 *
	 * @param int $id Keyword id.
	 * @return array<string,string>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'keywords' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Does this keyword exist (active or archived)? Returns its row or null.
	 *
	 * @param string $keyword Normalised keyword.
	 * @return array<string,string>|null
	 */
	public static function find( string $keyword ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE keyword = %s', Db::table( 'keywords' ), $keyword ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Number of keywords with a status.
	 *
	 * @param string $status active or archived.
	 */
	public static function total( string $status ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Db::table( 'keywords' ), in_array( $status, self::STATUSES, true ) ? $status : 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * One page of keywords with a status, newest first.
	 *
	 * @param string $status   active or archived.
	 * @param int    $page     Page number from 1.
	 * @param int    $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function page( string $status, int $page, int $per_page ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', Db::table( 'keywords' ), in_array( $status, self::STATUSES, true ) ? $status : 'active', $per_page, max( 0, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One page of keywords with a status, optionally filtered by intent and a search word, newest first.
	 *
	 * @param string $status   active or archived.
	 * @param string $intent   An intent id, or an empty string for any.
	 * @param string $search   Part of the keyword, or an empty string.
	 * @param int    $page     Page number from 1.
	 * @param int    $per_page Rows per page.
	 * @return array<int,array<string,string>>
	 */
	public static function query( string $status, string $intent, string $search, int $page, int $per_page ): array {
		global $wpdb;
		$intent = isset( self::intents()[ $intent ] ) ? $intent : '';
		$like   = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = %s AND (%s = '' OR intent = %s) AND (%s = '' OR keyword LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d", Db::table( 'keywords' ), in_array( $status, self::STATUSES, true ) ? $status : 'active', $intent, $intent, $like, $like, $per_page, max( 0, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of keywords that query() matches.
	 *
	 * @param string $status active or archived.
	 * @param string $intent An intent id, or an empty string for any.
	 * @param string $search Part of the keyword, or an empty string.
	 */
	public static function count( string $status, string $intent, string $search ): int {
		global $wpdb;
		$intent = isset( self::intents()[ $intent ] ) ? $intent : '';
		$like   = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = %s AND (%s = '' OR intent = %s) AND (%s = '' OR keyword LIKE %s)", Db::table( 'keywords' ), in_array( $status, self::STATUSES, true ) ? $status : 'active', $intent, $intent, $like, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * Refuse when the active keyword limit is reached.
	 *
	 * @return \WP_Error|null
	 */
	private static function check_limit() {
		$limit = self::limit();
		if ( $limit > 0 && self::total( 'active' ) >= $limit ) {
			/* translators: %d: keyword limit. */
			return new \WP_Error( 'autopotamus_keyword_limit', sprintf( __( 'You have reached the limit of %d active keywords. Archive one or raise the limit in SEO Settings.', 'autopotamus' ), $limit ) );
		}
		return null;
	}

	/**
	 * Ability keyword_add.
	 *
	 * @param array $input keyword, intent (optional).
	 * @return array|\WP_Error
	 */
	public static function ability_add( array $input ) {
		global $wpdb;
		$keyword = self::normalize( $input['keyword'] ?? '' );
		if ( '' === $keyword ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'Type a keyword of 2 to 120 characters.', 'autopotamus' ) );
		}
		$existing = self::find( $keyword );
		if ( $existing ) {
			return new \WP_Error( 'autopotamus_keyword', 'archived' === $existing['status'] ? __( 'That keyword is in your archive. Restore it instead.', 'autopotamus' ) : __( 'That keyword is already in your list.', 'autopotamus' ) );
		}
		$limit = self::check_limit();
		if ( $limit ) {
			return $limit;
		}
		$intent = isset( $input['intent'] ) && is_scalar( $input['intent'] ) && isset( self::intents()[ (string) $input['intent'] ] ) ? (string) $input['intent'] : '';
		$ok     = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'keywords' ),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'keyword'    => $keyword,
				'intent'     => $intent,
				'status'     => 'active',
			),
			array( '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'The keyword could not be saved.', 'autopotamus' ) );
		}
		return array(
			'id'      => (int) $wpdb->insert_id,
			/* translators: %s: keyword. */
			'summary' => sprintf( __( 'Added the keyword "%s".', 'autopotamus' ), $keyword ),
		);
	}

	/**
	 * Ability keyword_intent.
	 *
	 * @param array $input id, intent (empty clears it).
	 * @return array|\WP_Error
	 */
	public static function ability_intent( array $input ) {
		global $wpdb;
		$row    = self::get( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );
		$intent = isset( $input['intent'] ) && is_scalar( $input['intent'] ) ? (string) $input['intent'] : '';
		if ( ! $row ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'That keyword was not found.', 'autopotamus' ) );
		}
		if ( '' !== $intent && ! isset( self::intents()[ $intent ] ) ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'That intent is not one of the choices.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'keywords' ), array( 'intent' => $intent ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		/* translators: %s: keyword. */
		return array( 'summary' => sprintf( __( 'Saved the intent for "%s".', 'autopotamus' ), $row['keyword'] ) );
	}

	/**
	 * Before and after text for the Approval Queue when keyword_archive is requested from outside the admin.
	 *
	 * @param array $input id.
	 * @return array{before:string,after:string}
	 */
	public static function preview_archive( array $input ): array {
		$row = self::get( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );
		return array(
			'before' => $row ? $row['keyword'] . ' (' . $row['status'] . ')' : '',
			'after'  => $row ? $row['keyword'] . ' (archived)' : '',
		);
	}

	/**
	 * Ability keyword_archive.
	 *
	 * @param array $input id.
	 * @return array|\WP_Error
	 */
	public static function ability_archive( array $input ) {
		return self::set_status( isset( $input['id'] ) ? absint( $input['id'] ) : 0, 'archived' );
	}

	/**
	 * Ability keyword_restore.
	 *
	 * @param array $input id.
	 * @return array|\WP_Error
	 */
	public static function ability_restore( array $input ) {
		$limit = self::check_limit();
		if ( $limit ) {
			return $limit;
		}
		return self::set_status( isset( $input['id'] ) ? absint( $input['id'] ) : 0, 'active' );
	}

	/**
	 * Move a keyword between active and archived.
	 *
	 * @param int    $id     Keyword id.
	 * @param string $status Target status.
	 * @return array|\WP_Error
	 */
	private static function set_status( int $id, string $status ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'That keyword was not found.', 'autopotamus' ) );
		}
		if ( $row['status'] === $status ) {
			return new \WP_Error( 'autopotamus_keyword', __( 'Nothing changed, because the keyword already has that status.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'keywords' ), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return array(
			'summary' => 'archived' === $status
				/* translators: %s: keyword. */
				? sprintf( __( 'Archived the keyword "%s".', 'autopotamus' ), $row['keyword'] )
				/* translators: %s: keyword. */
				: sprintf( __( 'Restored the keyword "%s".', 'autopotamus' ), $row['keyword'] ),
		);
	}

	/**
	 * Transient key that holds the current user's suggestions for one hour.
	 */
	public static function suggestions_key(): string {
		return 'autopotamus_suggest_' . get_current_user_id();
	}

	/**
	 * The suggestion request. A seed word is the whole topic, so the site's niche, audience and outcome are left out; without one they are the topic.
	 *
	 * @param int      $count  Number of keywords to ask for.
	 * @param string   $seed   Seed word, or an empty string.
	 * @param string[] $site   Facts about the site's subject.
	 * @param string[] $market Target country and language.
	 */
	public static function suggest_prompt( int $count, string $seed, array $site, array $market ): string {
		$seed = trim( str_replace( '"', '', $seed ) );
		$ask  = '' !== $seed
			? sprintf( 'Suggest %1$d search keywords that people type into Google about "%2$s". Every keyword must be about "%2$s". %3$s', $count, $seed, implode( '. ', $market ) )
			: sprintf( 'Suggest %1$d search keywords that people type into Google, for a website with these facts. %2$s', $count, implode( '. ', array_merge( $site, $market ) ) );
		return rtrim( $ask, '. ' ) . '. Write each keyword on its own line, in the language of the site, with no numbering, no quotes and no commentary.';
	}

	/**
	 * Ability keyword_suggest: ask the default provider for keyword ideas from the Site Profile and an optional seed word. Nothing is saved except the review list.
	 *
	 * @param array $input seed, country and language (all optional; country and language default to the Site Profile).
	 * @return array|\WP_Error
	 */
	public static function ability_suggest( array $input ) {
		$seed    = isset( $input['seed'] ) && is_scalar( $input['seed'] ) ? mb_substr( sanitize_text_field( (string) $input['seed'] ), 0, 80 ) : '';
		$profile = SiteProfile::get();
		if ( '' === $seed && '' === $profile['niche'] ) {
			return new \WP_Error( 'autopotamus_suggest', __( 'Type a seed word, or enter your niche in the Setup Wizard first.', 'autopotamus' ) );
		}
		$country = isset( $input['country'] ) && is_scalar( $input['country'] ) ? mb_substr( sanitize_text_field( (string) $input['country'] ), 0, 80 ) : '';
		$lang    = isset( $input['language'] ) && is_scalar( $input['language'] ) ? mb_substr( sanitize_text_field( (string) $input['language'] ), 0, 40 ) : '';
		$country = '' !== $country ? $country : (string) $profile['country'];
		$lang    = '' !== $lang ? $lang : (string) $profile['language'];
		$market = array();
		if ( '' !== $country ) {
			$market[] = __( 'Target country', 'autopotamus' ) . ': ' . $country;
		}
		if ( '' !== $lang ) {
			$market[] = __( 'Language', 'autopotamus' ) . ': ' . $lang;
		}
		$count  = max( 1, min( 30, (int) apply_filters( 'autopotamus_suggest_count', 10 ) ) );
		$prompt = self::suggest_prompt( $count, $seed, SiteProfile::facts( array( 'niche', 'audience', 'outcome' ) ), $market );
		$reply = Generator::complete( $prompt, (int) apply_filters( 'autopotamus_suggest_max_tokens', 400 ), 'seo' );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$list = array();
		foreach ( (array) preg_split( '/\R/u', $reply['text'] ) as $line ) {
			$keyword = self::normalize( preg_replace( '/^\s*(?:[-*\x{2022}]|\d+[.)])\s+/u', '', (string) $line ) );
			if ( '' !== $keyword && ! in_array( $keyword, $list, true ) && ! self::find( $keyword ) ) {
				$list[] = $keyword;
			}
		}
		$list = array_slice( $list, 0, $count );
		set_transient( self::suggestions_key(), $list, HOUR_IN_SECONDS );
		return array(
			'suggestions' => $list,
			/* translators: %d: number of suggestions. */
			'summary'     => sprintf( _n( '%d new keyword suggestion is ready to review.', '%d new keyword suggestions are ready to review.', count( $list ), 'autopotamus' ), count( $list ) ),
			'log'         => $reply['log'],
		);
	}
}
