<?php
/**
 * AI Writer: ability generate_article. Keyword -> outline -> draft, saved as a WordPress draft flagged as AI-generated. Never publishes.
 * A similar-post check runs first (cannibalization guard) and can be overridden for one run.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Writer {

	public const META_AI      = '_autopotamus_ai';
	public const META_KEYWORD = '_autopotamus_keyword';
	public const META_KW_ID   = '_autopotamus_keyword_id';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Add the ability to the registry.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'generate_article' => array(
				'label'    => __( 'Generate an article draft', 'autopotamus' ),
				'callback' => array( self::class, 'ability_generate' ),
				'preview'  => array( self::class, 'preview' ),
				'risk'     => 'medium',
				'ai'       => true,
			),
			// Text written by an outside agent: no provider is called, so 'ai' is false; Pause all AI is checked in the callback.
			'draft_save'       => array(
				'label'    => __( 'Save a draft written by an AI agent', 'autopotamus' ),
				'callback' => array( self::class, 'ability_save' ),
				'preview'  => array( self::class, 'preview_save' ),
				'risk'     => 'medium',
				'ai'       => false,
				'schema'   => array(
					'type'       => 'object',
					'required'   => array( 'title', 'content' ),
					'properties' => array(
						'title'   => array(
							'type'        => 'string',
							'description' => 'Article title, plain text.',
						),
						'content' => array(
							'type'        => 'string',
							'description' => 'Article body as HTML using only h2, h3, h4, p, ul, ol, li, strong, em and blockquote. At least 20 words. Do not repeat the title.',
						),
						'keyword' => array(
							'type'        => 'string',
							'description' => 'Optional: an active Autopotamus keyword this article targets, written exactly.',
						),
						'force'   => array(
							'type'        => 'boolean',
							'description' => 'Optional: save even if a similar post already exists.',
						),
					),
				),
			),
		);
	}

	/**
	 * The active keyword named in the input (keyword_id or keyword text), null when none is named.
	 *
	 * @param array $input keyword_id or keyword.
	 * @return array|\WP_Error|null
	 */
	private static function named_keyword( array $input ) {
		$id   = isset( $input['keyword_id'] ) ? absint( $input['keyword_id'] ) : 0;
		$text = isset( $input['keyword'] ) ? trim( sanitize_text_field( (string) $input['keyword'] ) ) : '';
		if ( ! $id && '' === $text ) {
			return null;
		}
		$rows = $id ? array_filter( array( Keywords::get( $id ) ) ) : Keywords::page( 'active', 1, 200 );
		foreach ( $rows as $row ) {
			if ( 'active' === $row['status'] && ( $id || 0 === strcasecmp( $row['keyword'], $text ) ) ) {
				return $row;
			}
		}
		return new \WP_Error( 'autopotamus_writer', __( 'Choose an active keyword first.', 'autopotamus' ) );
	}

	/**
	 * What the owner reads in the Approval Queue before saving an agent's article.
	 *
	 * @param array $input title, content, keyword.
	 * @return array{before:string,after:string}
	 */
	public static function preview_save( array $input ): array {
		$title = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		$body  = wp_strip_all_tags( (string) preg_replace( '#</(h[2-4]|p|li|blockquote)>#i', "$0\n", (string) ( $input['content'] ?? '' ) ) );
		return array(
			'before' => '',
			'after'  => trim( $title . "\n\n" . $body ),
		);
	}

	/**
	 * Ability draft_save: keep an article an outside agent wrote, as a draft. No provider is called and nothing is published.
	 *
	 * @param array $input title, content, keyword or keyword_id (optional), force (optional).
	 * @return array|\WP_Error
	 */
	public static function ability_save( array $input ) {
		if ( Settings::get( 'pause_ai' ) ) {
			return new \WP_Error( 'autopotamus_paused', __( 'AI is paused. Switch off "Pause all AI" in Settings to run this.', 'autopotamus' ) );
		}
		$title = mb_substr( sanitize_text_field( (string) ( $input['title'] ?? '' ) ), 0, 200 );
		$body  = trim( wp_kses( (string) ( $input['content'] ?? '' ), self::allowed_html() ) );
		$words = count( ContentScore::words( $body ) );
		if ( '' === $title || $words < 20 ) {
			return new \WP_Error( 'autopotamus_writer', __( 'Send a title and an article of at least 20 words.', 'autopotamus' ) );
		}
		$kw = self::named_keyword( $input );
		if ( is_wp_error( $kw ) ) {
			return $kw;
		}
		if ( $kw && empty( $input['force'] ) ) {
			$similar = self::similar_titles( $kw );
			if ( $similar ) {
				/* translators: %s: titles of similar posts. */
				return new \WP_Error( 'autopotamus_similar', sprintf( __( 'A similar post already exists: %s. Send force to save it anyway.', 'autopotamus' ), '"' . implode( '", "', $similar ) . '"' ) );
			}
		}
		$meta = array( self::META_AI => '1' );
		if ( $kw ) {
			$meta[ self::META_KEYWORD ] = $kw['keyword'];
			$meta[ self::META_KW_ID ]   = (string) $kw['id'];
		}
		// wp_insert_post expects slashed text, so backslashes in the article survive.
		$created = Versions::create_draft( wp_slash( $title ), wp_slash( $body ), $meta );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		// Marks the draft as the agent's own, with the text as saved, so publishing can tell whether a person edited it.
		$saved = get_post( (int) $created['post_id'] );
		update_post_meta( (int) $created['post_id'], AgentPublish::META_AGENT, Versions::post_hash( $saved ) );
		AgentPublish::note( 'saved' );
		/* translators: 1: article title, 2: word count. */
		$summary = sprintf( __( 'Created the draft "%1$s" (%2$d words). It is not published.', 'autopotamus' ), mb_substr( $title, 0, 80 ), $words );
		$seo     = $kw ? SeoAdapters::apply( (int) $created['post_id'], $kw['keyword'], $body ) : array();
		if ( $seo ) {
			/* translators: %s: names of SEO plugins. */
			$summary .= ' ' . sprintf( __( 'SEO fields filled for %s.', 'autopotamus' ), implode( ', ', $seo ) );
		}
		$versions = array( $created['version_id'] );
		$log      = array();
		if ( Settings::get( 'image_auto' ) ) {
			self::add_image( (int) $created['post_id'], $summary, $versions, $log );
		}
		return array(
			'post_id'  => $created['post_id'],
			'summary'  => $summary,
			'versions' => $versions,
			'log'      => $log,
		);
	}

	/**
	 * Add the draft's image and report it in the summary. A failure is noted, never fatal: the draft is already saved.
	 *
	 * @param int    $post_id  Draft id.
	 * @param string $summary  Text for the log, extended here.
	 * @param int[]  $versions Undo records, extended here.
	 * @param array  $log      Log fields; the image cost is added.
	 */
	private static function add_image( int $post_id, string &$summary, array &$versions, array &$log ): void {
		$added = Images::ability_fetch( array( 'post_id' => $post_id ) );
		if ( is_wp_error( $added ) ) {
			/* translators: %s: reason. */
			$summary .= ' ' . sprintf( __( 'No image added: %s', 'autopotamus' ), $added->get_error_message() );
			return;
		}
		$summary .= ' ' . $added['summary'];
		if ( isset( $added['log']['cost_micro'] ) ) {
			$log['cost_micro'] = ( $log['cost_micro'] ?? 0 ) + (int) $added['log']['cost_micro'];
		}
		$versions = array_merge( $versions, $added['versions'] );
	}

	/**
	 * Before and after text for the Approval Queue.
	 *
	 * @param array $input keyword_id.
	 * @return array{before:string,after:string}
	 */
	public static function preview( array $input ): array {
		$kw = Keywords::get( isset( $input['keyword_id'] ) ? absint( $input['keyword_id'] ) : 0 );
		return array(
			'before' => '',
			/* translators: %s: keyword. */
			'after'  => $kw ? sprintf( __( 'New draft for "%s"', 'autopotamus' ), $kw['keyword'] ) : '',
		);
	}

	/**
	 * Existing posts that already target this keyword: same keyword id on an earlier AI draft, or the keyword inside a title.
	 *
	 * @param array $kw      Keyword row (id and keyword).
	 * @param int   $exclude Post id to leave out (the draft being rated).
	 * @return string[] Titles of up to three similar posts.
	 */
	public static function similar_titles( array $kw, int $exclude = 0 ): array {
		$statuses = array( 'publish', 'draft', 'pending', 'future', 'private' );
		$found    = array();
		$by_meta  = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => $statuses,
				'posts_per_page'   => 5,
				'no_found_rows'    => true,
				'meta_key'         => self::META_KW_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small result set, admin click only.
				'meta_value'       => (string) $kw['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small result set, admin click only.
			)
		);
		$by_text  = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => $statuses,
				'posts_per_page'   => 20,
				'no_found_rows'    => true,
				's'                => $kw['keyword'],
				'suppress_filters' => false,
			)
		);
		foreach ( array_merge( $by_meta, $by_text ) as $post ) {
			if ( $exclude > 0 && (int) $post->ID === $exclude ) {
				continue;
			}
			if ( in_array( (int) $post->ID, array_keys( $found ), true ) ) {
				continue;
			}
			$is_meta = (string) get_post_meta( $post->ID, self::META_KW_ID, true ) === (string) $kw['id'];
			if ( $is_meta || false !== mb_stripos( $post->post_title, $kw['keyword'] ) ) {
				$found[ (int) $post->ID ] = $post->post_title;
			}
		}
		return array_slice( array_values( $found ), 0, 3 );
	}

	/**
	 * Keyword ids that already have an AI draft (any state) or a request waiting in the Approval Queue.
	 *
	 * @return array{0:int[],1:int[]} Used ids, then waiting ids.
	 */
	public static function busy_ids(): array {
		$used = array();
		foreach ( Drafts::all() as $post ) {
			$used[] = (int) get_post_meta( $post->ID, self::META_KW_ID, true );
		}
		$pending = array();
		foreach ( Approvals::page( 'pending', 1, 200 ) as $request ) {
			if ( in_array( $request['ability'], array( 'generate_article', 'draft_save' ), true ) ) {
				$input     = json_decode( (string) $request['input'], true );
				$named     = is_array( $input ) ? self::named_keyword( $input ) : null;
				$pending[] = is_array( $named ) ? (int) $named['id'] : 0;
			}
		}
		return array( $used, $pending );
	}

	/**
	 * Split an AI reply into a title (first non-empty line) and an HTML body (the rest). Pure text handling.
	 *
	 * @param string $text Reply text.
	 * @return array{title:string,body:string}
	 */
	public static function split_draft( string $text ): array {
		$text  = trim( $text );
		$text  = (string) preg_replace( '/^```[a-z]*\R|\R```\s*$/i', '', $text );
		$lines = preg_split( '/\R/u', trim( $text ), 2 );
		$title = trim( html_entity_decode( wp_strip_all_tags( (string) ( $lines[0] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
		$title = trim( (string) preg_replace( '/^\s*(?:#+|title\s*:)\s*/i', '', $title ) );
		return array(
			'title' => $title,
			'body'  => trim( (string) ( $lines[1] ?? '' ) ),
		);
	}

	/**
	 * HTML tags an AI draft may contain.
	 *
	 * @return array<string,array>
	 */
	public static function allowed_html(): array {
		return array(
			'h2'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'p'          => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'blockquote' => array(),
		);
	}

	/**
	 * Ability generate_article.
	 *
	 * @param array $input keyword_id, force (optional: write even when a similar post exists).
	 * @return array|\WP_Error
	 */
	public static function ability_generate( array $input ) {
		$kw = Keywords::get( isset( $input['keyword_id'] ) ? absint( $input['keyword_id'] ) : 0 );
		if ( ! $kw || 'active' !== $kw['status'] ) {
			return new \WP_Error( 'autopotamus_writer', __( 'Choose an active keyword first.', 'autopotamus' ) );
		}
		$min = (int) SiteProfile::get( 'word_min' );
		$max = (int) SiteProfile::get( 'word_max' );
		if ( $min < 1 || $max < 1 ) {
			return new \WP_Error( 'autopotamus_writer', __( 'Set the minimum and maximum words in the Setup Wizard (Content rules) first.', 'autopotamus' ) );
		}
		if ( empty( $input['force'] ) ) {
			$similar = self::similar_titles( $kw );
			if ( $similar ) {
				/* translators: %s: titles of similar posts. */
				return new \WP_Error( 'autopotamus_similar', sprintf( __( 'A similar post already exists: %s. Switch on "Write it even if a similar post exists" to continue.', 'autopotamus' ), '"' . implode( '", "', $similar ) . '"' ) );
			}
		}
		$facts = SiteProfile::facts( array( 'niche', 'country', 'language', 'audience', 'tone', 'reading_level', 'avoid_words' ) );
		$facts = $facts ? implode( '. ', $facts ) . '.' : '';
		$template = isset( $input['template_id'] ) ? sanitize_key( (string) $input['template_id'] ) : '';
		if ( '' !== $template ) {
			$extra = Templates::prompt_part( $template );
			if ( '' === $extra ) {
				return new \WP_Error( 'autopotamus_template', __( 'That template no longer exists. Choose another or none.', 'autopotamus' ) );
			}
			$facts = trim( $facts . ' ' . $extra );
		}
		$intent = '' !== $kw['intent'] ? ' ' . sprintf( /* translators: %s: search intent. */ __( 'The search intent is %s.', 'autopotamus' ), strtolower( Keywords::intents()[ $kw['intent'] ] ?? $kw['intent'] ) ) : '';

		$outline = Generator::complete(
			sprintf(
				'Write an outline for a web article that targets the search keyword "%1$s". %2$s%3$s Return only the outline: the article title on the first line, then one heading per line, each starting with "H2: " or "H3: ". Use the language of the site. No commentary.',
				$kw['keyword'],
				$facts,
				$intent
			),
			max( 100, (int) apply_filters( 'autopotamus_outline_max_tokens', 600 ) ),
			'content'
		);
		if ( is_wp_error( $outline ) ) {
			return $outline;
		}
		$ratio  = max( 1, (int) apply_filters( 'autopotamus_tokens_per_word', 2 ) );
		$cap    = max( 400, (int) apply_filters( 'autopotamus_article_max_tokens_cap', 8000 ) );
		$draft  = Generator::complete(
			sprintf(
				"Write the full article for the search keyword \"%1\$s\". %2\$s%3\$s Length: between %4\$d and %5\$d words. Follow this outline:\n%6\$s\nOutput format: the first line is the article title as plain text, then a blank line, then the article body as HTML using only h2, h3, p, ul, ol, li, strong and em tags. Do not repeat the title inside the body. No markdown, no links, no commentary.",
				$kw['keyword'],
				$facts,
				$intent,
				$min,
				$max,
				$outline['text']
			),
			min( $cap, max( 400, (int) ceil( $max * $ratio ) + 200 ) ),
			'content'
		);
		$log = $outline['log'];
		if ( is_wp_error( $draft ) ) {
			return new \WP_Error( $draft->get_error_code(), $draft->get_error_message(), array( 'log' => $log ) );
		}
		$log['tokens_in']  += $draft['log']['tokens_in'];
		$log['tokens_out'] += $draft['log']['tokens_out'];
		$log['cost_micro'] += $draft['log']['cost_micro'];

		$parts = self::split_draft( $draft['text'] );
		$body  = wp_kses( $parts['body'], self::allowed_html() );
		$words = count( ContentScore::words( $body ) );
		if ( '' === $parts['title'] || $words < 20 ) {
			return new \WP_Error( 'autopotamus_writer', __( 'The AI reply did not look like an article, so nothing was saved. The cost was still logged.', 'autopotamus' ), array( 'log' => $log ) );
		}
		$created = Versions::create_draft(
			mb_substr( $parts['title'], 0, 200 ),
			$body,
			array(
				self::META_AI      => '1',
				self::META_KEYWORD => $kw['keyword'],
				self::META_KW_ID   => (string) $kw['id'],
			)
		);
		if ( is_wp_error( $created ) ) {
			return new \WP_Error( $created->get_error_code(), $created->get_error_message(), array( 'log' => $log ) );
		}
		$seo      = SeoAdapters::apply( (int) $created['post_id'], $kw['keyword'], $body );
		$versions = array( $created['version_id'] );
		$summary = sprintf(
			/* translators: 1: article title, 2: word count. */
			__( 'Created the draft "%1$s" (%2$d words). It is not published.', 'autopotamus' ),
			mb_substr( $parts['title'], 0, 80 ),
			$words
		);
		if ( $seo ) {
			/* translators: %s: names of SEO plugins. */
			$summary .= ' ' . sprintf( __( 'SEO fields filled for %s.', 'autopotamus' ), implode( ', ', $seo ) );
		}
		$image = isset( $input['image'] ) ? (string) $input['image'] : '';
		if ( '1' === $image || ( '' === $image && Settings::get( 'image_auto' ) ) ) {
			self::add_image( (int) $created['post_id'], $summary, $versions, $log );
		}
		return array(
			'post_id'  => $created['post_id'],
			'summary'  => $summary,
			'versions' => $versions,
			'log'      => $log,
		);
	}
}
