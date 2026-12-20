<?php
/**
 * Refresh (6B-1, propose step): asks the default AI provider to rewrite a published post and saves the result as a proposal in post meta.
 * The live post is never changed here. A later step shows old and new side by side and applies it only after a person agrees.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Refresh {

	public const META = '_autopotamus_refresh';

	private const MAX_BODY_CHARS = 60000;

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
			'refresh_apply'   => array(
				'label'    => __( 'Apply a saved refresh proposal to a post', 'autopotamus' ),
				'callback' => array( self::class, 'ability_apply' ),
				'preview'  => array( self::class, 'preview_apply' ),
				'risk'     => 'high',
				'ai'       => false,
			),
			'refresh_reject'  => array(
				'label'    => __( 'Discard a saved refresh proposal', 'autopotamus' ),
				'callback' => array( self::class, 'ability_reject' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'refresh_propose' => array(
				'label'    => __( 'Prepare a refresh proposal for a post', 'autopotamus' ),
				'callback' => array( self::class, 'ability_propose' ),
				'preview'  => array( self::class, 'preview' ),
				'risk'     => 'medium',
				'ai'       => true,
			),
		);
	}

	/**
	 * Before and after text for the Approval Queue (the proposal itself does not exist until the AI has run).
	 *
	 * @param array $input post_id.
	 * @return array{before:string,after:string}
	 */
	public static function preview( array $input ): array {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		return array(
			'before' => '',
			/* translators: %s: post title. */
			'after'  => $post ? sprintf( __( 'Refresh proposal for "%s". The post is not changed.', 'autopotamus' ), $post->post_title ) : '',
		);
	}

	/**
	 * Prompt for the rewrite. Pure text building.
	 *
	 * @param array $a title, keyword, facts, min, max, body.
	 */
	public static function prompt( array $a ): string {
		$keyword = trim( (string) ( $a['keyword'] ?? '' ) );
		$kw_text = '' !== $keyword ? sprintf( 'Keep the search keyword "%s" as the target.', $keyword ) : '';
		return sprintf(
			"Refresh an existing published web article. Keep the same topic and the meaning of the title. %1\$s %2\$s Improve clarity, structure and completeness. Fix a statement only when you are sure it is out of date. Do not invent facts, numbers, quotes or sources, and leave claims you cannot check as they are. Keep every existing link (the a tag with its href) and every existing image (the img tag with its src and alt) exactly as written, in the same place in the text. Do not add new links or images. Length: between %3\$d and %4\$d words. Use the language of the article.\nCurrent title: %5\$s\nCurrent article (HTML):\n%6\$s\nOutput format: the first line is the article title as plain text, then a blank line, then the article body as HTML using only h2, h3, p, ul, ol, li, strong, em, a and img tags. Do not repeat the title inside the body. No markdown, no commentary.",
			$kw_text,
			(string) ( $a['facts'] ?? '' ),
			(int) ( $a['min'] ?? 0 ),
			(int) ( $a['max'] ?? 0 ),
			(string) ( $a['title'] ?? '' ),
			(string) ( $a['body'] ?? '' )
		);
	}

	/**
	 * State of a saved proposal against the post as it is now. Pure.
	 *
	 * @param array|null $proposal     Saved proposal or null.
	 * @param string     $current_hash Versions::post_hash of the post now.
	 * @return string none, ready or outdated.
	 */
	public static function status( ?array $proposal, string $current_hash ): string {
		if ( ! $proposal || empty( $proposal['base_hash'] ) ) {
			return 'none';
		}
		return (string) $proposal['base_hash'] === $current_hash ? 'ready' : 'outdated';
	}

	/**
	 * The saved proposal of a post.
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>|null
	 */
	public static function proposal( int $post_id ): ?array {
		$data = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		return is_array( $data ) && isset( $data['title'], $data['body'], $data['base_hash'] ) ? $data : null;
	}

	/**
	 * How many saved proposals are ready to apply (the 50 most recently changed posts with one). For Needs you.
	 */
	public static function waiting(): int {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small result set, admin view only.
				'meta_compare'   => 'EXISTS',
			)
		);
		$n = 0;
		foreach ( $posts as $post ) {
			if ( 'ready' === self::status( self::proposal( (int) $post->ID ), Versions::post_hash( $post ) ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Ability refresh_propose.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_propose( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'Choose a published post first.', 'autopotamus' ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'You may not edit this post.', 'autopotamus' ) );
		}
		$min = (int) SiteProfile::get( 'word_min' );
		$max = (int) SiteProfile::get( 'word_max' );
		if ( $min < 1 || $max < 1 ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'Set the minimum and maximum words in the Setup Wizard (Content rules) first.', 'autopotamus' ) );
		}
		if ( mb_strlen( $post->post_content ) > self::MAX_BODY_CHARS ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'This post is too long to refresh in one step.', 'autopotamus' ) );
		}
		$keyword = ContentHealth::keyword_for( $post );
		$facts   = SiteProfile::facts( array( 'niche', 'country', 'language', 'audience', 'tone', 'reading_level', 'avoid_words' ) );
		$facts   = $facts ? implode( '. ', $facts ) . '.' : '';
		$ratio   = max( 1, (int) apply_filters( 'autopotamus_tokens_per_word', 2 ) );
		$cap     = max( 400, (int) apply_filters( 'autopotamus_article_max_tokens_cap', 8000 ) );
		$reply   = Generator::complete(
			self::prompt(
				array(
					'title'   => $post->post_title,
					'keyword' => $keyword,
					'facts'   => $facts,
					'min'     => $min,
					'max'     => $max,
					'body'    => $post->post_content,
				)
			),
			min( $cap, max( 400, (int) ceil( $max * $ratio ) + 200 ) ),
			'content'
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$parts = Writer::split_draft( $reply['text'] );
		$body  = wp_kses( $parts['body'], self::allowed_html() );
		$words = count( ContentScore::words( $body ) );
		if ( '' === $parts['title'] || $words < 20 ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'The AI reply did not look like an article, so nothing was saved. The cost was still logged.', 'autopotamus' ), array( 'log' => $reply['log'] ) );
		}
		$title  = mb_substr( $parts['title'], 0, 200 );
		$args   = array(
			'keyword'  => $keyword,
			'word_min' => $min,
			'word_max' => $max,
			'similar'  => null,
		);
		$before = ContentScore::rate( $args + array( 'title' => $post->post_title, 'content' => $post->post_content ) );
		$after  = ContentScore::rate( $args + array( 'title' => $title, 'content' => $body ) );
		update_post_meta(
			$post->ID,
			self::META,
			wp_slash(
				wp_json_encode(
					array(
						'title'        => $title,
						'body'         => $body,
						'base_hash'    => Versions::post_hash( $post ),
						'created'      => time(),
						'user'         => get_current_user_id(),
						'words'        => $words,
						'score_before' => $before['rated'] ? (int) $before['score'] : null,
						'score_after'  => $after['rated'] ? (int) $after['score'] : null,
						'cost_micro'   => (int) $reply['log']['cost_micro'],
					)
				)
			)
		);
		return array(
			'post_id' => (int) $post->ID,
			/* translators: 1: post title, 2: word count. */
			'summary' => sprintf( __( 'Prepared a refresh proposal for "%1$s" (%2$d words). The post was not changed.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ), $words ),
			'log'     => $reply['log'],
		);
	}

	/**
	 * Tags a refreshed text may contain: the AI Writer's list plus links and images (they are kept, see prompt()).
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed_html(): array {
		return Writer::allowed_html() + array(
			'a'   => array(
				'href'  => true,
				'title' => true,
				'rel'   => true,
			),
			'img' => array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'title'  => true,
			),
		);
	}

	/**
	 * What a refresh would remove from a post. A refresh keeps headings, paragraphs, lists, bold, italic, quotes, links and images. Pure.
	 *
	 * @param string      $html     Current post content.
	 * @param string|null $proposed Proposed text; when given, links and images missing from it are counted too.
	 * @return array<string,int> Kind => count, only kinds that are present: links, images, embeds, tables, code, shortcodes, blocks.
	 */
	public static function lost_markup( string $html, ?string $proposed = null ): array {
		$plain  = (string) preg_replace( '/<!--(?!\s*\/?wp:).*?-->/s', '', $html );
		$blocks = 0;
		if ( preg_match_all( '/<!--\s*wp:([a-z0-9_\/-]+)/i', $plain, $m ) ) {
			$simple = array( 'paragraph', 'heading', 'list', 'list-item', 'quote', 'image' );
			foreach ( $m[1] as $name ) {
				$name = (string) preg_replace( '/^core\//', '', strtolower( $name ) );
				if ( ! in_array( $name, $simple, true ) ) {
					++$blocks;
				}
			}
		}
		$text   = (string) preg_replace( '/<!--.*?-->/s', '', $plain );
		$counts = array(
			'embeds'     => (int) preg_match_all( '/<(?:iframe|embed|object|video|audio)\b/i', $text ),
			'tables'     => (int) preg_match_all( '/<table\b/i', $text ),
			'code'       => (int) preg_match_all( '/<pre\b/i', $text ),
			'shortcodes' => self::count_shortcodes( $text ),
			'blocks'     => $blocks,
		);
		if ( null !== $proposed ) {
			$counts = array(
				'links'  => self::surplus( self::urls( $text, 'a' ), self::urls( $proposed, 'a' ) ),
				'images' => self::surplus( self::urls( $text, 'img' ), self::urls( $proposed, 'img' ) ),
			) + $counts;
		}
		return array_filter( $counts );
	}

	/**
	 * Links and images in the proposed text that the post does not have. Pure.
	 *
	 * @param string $html     Current post content.
	 * @param string $proposed Proposed text.
	 */
	public static function added_count( string $html, string $proposed ): int {
		return self::surplus( self::urls( $proposed, 'a' ), self::urls( $html, 'a' ) ) + self::surplus( self::urls( $proposed, 'img' ), self::urls( $html, 'img' ) );
	}

	/**
	 * Plain sentence part such as "removes 2 links; adds 1 link or image that is not in the post". Empty when nothing is at risk.
	 *
	 * @param array<string,int> $lost  Result of lost_markup().
	 * @param int               $added Result of added_count().
	 */
	public static function risk_text( array $lost, int $added ): string {
		$parts = array();
		if ( $lost ) {
			/* translators: %s: list such as "3 links, 2 images". */
			$parts[] = sprintf( __( 'removes %s', 'autopotamus' ), self::loss_text( $lost ) );
		}
		if ( $added > 0 ) {
			/* translators: %d: number. */
			$parts[] = sprintf( _n( 'adds %d link or image that is not in the post', 'adds %d links or images that are not in the post', $added, 'autopotamus' ), $added );
		}
		return implode( '; ', $parts );
	}

	/**
	 * The addresses in the href (links) or src (images) attributes of one tag kind, in order.
	 *
	 * @param string $html HTML.
	 * @param string $tag  a or img.
	 * @return string[]
	 */
	private static function urls( string $html, string $tag ): array {
		$attr = 'a' === $tag ? 'href' : 'src';
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		if ( ! preg_match_all( '/<' . $tag . '\b[^>]*?(?<![\w-])' . $attr . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		$out = array();
		foreach ( $m as $row ) {
			$url = trim( html_entity_decode( '' !== ( $row[1] ?? '' ) ? $row[1] : ( $row[2] ?? '' ), ENT_QUOTES ) );
			if ( '' !== $url ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * How many entries of the first list have no match in the second (each match is used once).
	 *
	 * @param string[] $from  Addresses.
	 * @param string[] $other Addresses.
	 */
	private static function surplus( array $from, array $other ): int {
		$have = array_count_values( $other );
		$n    = 0;
		foreach ( $from as $url ) {
			if ( ! empty( $have[ $url ] ) ) {
				--$have[ $url ];
			} else {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Count shortcodes in text, only those WordPress knows (so "[sic]" is not counted).
	 *
	 * @param string $text Post content without comments.
	 */
	private static function count_shortcodes( string $text ): int {
		if ( ! function_exists( 'shortcode_exists' ) || ! preg_match_all( '/\[([a-z][a-z0-9_-]*)(?:\s[^\[\]]*)?\]/i', $text, $m ) ) {
			return 0;
		}
		$n = 0;
		foreach ( $m[1] as $name ) {
			if ( shortcode_exists( $name ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Plain sentence part for lost_markup(), such as "3 links, 2 images".
	 *
	 * @param array<string,int> $lost Result of lost_markup().
	 */
	public static function loss_text( array $lost ): string {
		$parts = array();
		foreach ( $lost as $kind => $n ) {
			$n = (int) $n;
			switch ( $kind ) {
				case 'links':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d link', '%d links', $n, 'autopotamus' ), $n );
					break;
				case 'images':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d image', '%d images', $n, 'autopotamus' ), $n );
					break;
				case 'embeds':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d embed or media item', '%d embeds or media items', $n, 'autopotamus' ), $n );
					break;
				case 'tables':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d table', '%d tables', $n, 'autopotamus' ), $n );
					break;
				case 'code':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d code block', '%d code blocks', $n, 'autopotamus' ), $n );
					break;
				case 'shortcodes':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d shortcode', '%d shortcodes', $n, 'autopotamus' ), $n );
					break;
				case 'blocks':
					/* translators: %d: number. */
					$parts[] = sprintf( _n( '%d layout block', '%d layout blocks', $n, 'autopotamus' ), $n );
					break;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Short plain-text excerpt for the Approval Queue preview. Pure text handling.
	 *
	 * @param string $html HTML.
	 * @param int    $len  Most characters.
	 */
	public static function excerpt( string $html, int $len ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/<[^>]*>/', ' ', $html ) ) );
		return mb_strlen( $text ) > $len ? rtrim( mb_substr( $text, 0, $len ) ) . '...' : $text;
	}

	/**
	 * Before and after text for the Approval Queue when Apply is requested by REST, MCP or cron.
	 *
	 * @param array $input post_id.
	 * @return array{before:string,after:string}
	 */
	public static function preview_apply( array $input ): array {
		$post     = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		$proposal = $post ? self::proposal( (int) $post->ID ) : null;
		if ( ! $post || ! $proposal ) {
			return array( 'before' => '', 'after' => '' );
		}
		$after = $proposal['title'] . ': ' . self::excerpt( (string) $proposal['body'], 400 );
		$risk  = self::risk_text( self::lost_markup( (string) $post->post_content, (string) $proposal['body'] ), self::added_count( (string) $post->post_content, (string) $proposal['body'] ) );
		if ( '' !== $risk ) {
			/* translators: %s: such as "removes 2 links". */
			$after .= ' ' . sprintf( __( '(Applying this %s.)', 'autopotamus' ), $risk );
		}
		return array(
			'before' => $post->post_title . ': ' . self::excerpt( $post->post_content, 400 ),
			'after'  => $after,
		);
	}

	/**
	 * Ability refresh_apply: write the saved proposal to the published post, record the old text so Undo can put it back.
	 *
	 * @param array $input post_id, confirm_loss (needed when the post has links, images or other content a refresh does not keep).
	 * @return array|\WP_Error
	 */
	public static function ability_apply( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'Choose a published post first.', 'autopotamus' ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'You may not edit this post.', 'autopotamus' ) );
		}
		$proposal = self::proposal( (int) $post->ID );
		$state    = self::status( $proposal, Versions::post_hash( $post ) );
		if ( 'none' === $state || ! $proposal ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'There is no saved proposal for this post.', 'autopotamus' ) );
		}
		if ( 'ready' !== $state ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'The post was changed after the proposal was made, so nothing was applied. Prepare a new proposal.', 'autopotamus' ) );
		}
		$risk = self::risk_text( self::lost_markup( (string) $post->post_content, (string) $proposal['body'] ), self::added_count( (string) $post->post_content, (string) $proposal['body'] ) );
		if ( '' !== $risk && ! filter_var( $input['confirm_loss'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return new \WP_Error(
				'autopotamus_refresh',
				/* translators: %s: such as "removes 2 links". */
				sprintf( __( 'Applying this refresh %s, so nothing was applied. Turn on "Apply anyway" on the Refresh proposals tab to apply it.', 'autopotamus' ), $risk )
			);
		}
		$old_title   = $post->post_title;
		$old_content = $post->post_content;
		$done        = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_title'   => (string) $proposal['title'],
					'post_content' => (string) $proposal['body'],
				)
			),
			true
		);
		if ( is_wp_error( $done ) || ! $done ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'The post could not be updated, so it was left as it is.', 'autopotamus' ) );
		}
		$fresh   = get_post( $post->ID );
		$version = $fresh ? Versions::record_refresh( (int) $post->ID, $old_title, $old_content, $fresh ) : new \WP_Error( 'autopotamus_version_record', __( 'The change could not be recorded.', 'autopotamus' ) );
		if ( is_wp_error( $version ) ) {
			wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => $old_title, 'post_content' => $old_content ) ) );
			return new \WP_Error( $version->get_error_code(), __( 'The change could not be recorded, so the old text was put back.', 'autopotamus' ) );
		}
		delete_post_meta( $post->ID, self::META );
		return array(
			'post_id'  => (int) $post->ID,
			/* translators: %s: post title. */
			'summary'  => sprintf( __( 'Applied the refresh to "%s". The post stays published. You can undo it from the Activity Log.', 'autopotamus' ), mb_substr( (string) $proposal['title'], 0, 80 ) ),
			'versions' => array( $version ),
		);
	}

	/**
	 * Ability refresh_reject: throw away a saved proposal. The post is not touched.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_reject( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( ! $post || ! self::proposal( (int) $post->ID ) ) {
			return new \WP_Error( 'autopotamus_refresh', __( 'There is no saved proposal for this post.', 'autopotamus' ) );
		}
		delete_post_meta( $post->ID, self::META );
		return array(
			'post_id' => (int) $post->ID,
			/* translators: %s: post title. */
			'summary' => sprintf( __( 'Discarded the saved proposal for "%s". The post was not changed.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ),
		);
	}
}
