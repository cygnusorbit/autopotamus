<?php
/**
 * AI drafts waiting for a person: state, and the abilities approve_draft, reject_draft, reopen_draft.
 * Approve only marks a draft as approved (with a hash of the text). It never publishes. Editing the draft afterwards shows "Edited since approval".
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Drafts {

	public const META_APPROVED = '_autopotamus_approved';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Add the abilities. Approve and reject are high risk: an admin click runs them, REST, MCP and cron requests wait in the Requests view for a person.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'approve_draft' => array(
				'label'    => __( 'Approve an AI draft', 'autopotamus' ),
				'callback' => array( self::class, 'ability_approve' ),
				'preview'  => array( self::class, 'preview_approve' ),
				'risk'     => 'high',
			),
			'reject_draft'  => array(
				'label'    => __( 'Reject an AI draft', 'autopotamus' ),
				'callback' => array( self::class, 'ability_reject' ),
				'preview'  => array( self::class, 'preview_reject' ),
				'risk'     => 'high',
			),
			'reopen_draft'  => array(
				'label'    => __( 'Return an AI draft to review', 'autopotamus' ),
				'callback' => array( self::class, 'ability_reopen' ),
				'risk'     => 'low',
			),
		);
	}

	/**
	 * State labels, in the order the screen shows them.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			'review'   => __( 'Needs review', 'autopotamus' ),
			'edited'   => __( 'Edited since approval', 'autopotamus' ),
			'approved' => __( 'Approved draft', 'autopotamus' ),
			'moved'    => __( 'No longer a draft', 'autopotamus' ),
			'rejected' => __( 'Rejected (in the Trash)', 'autopotamus' ),
		);
	}

	/**
	 * State of an AI draft.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function state( \WP_Post $post ): string {
		if ( 'trash' === $post->post_status ) {
			return 'rejected';
		}
		if ( 'draft' !== $post->post_status ) {
			return 'moved';
		}
		$meta = json_decode( (string) get_post_meta( $post->ID, self::META_APPROVED, true ), true );
		if ( ! is_array( $meta ) || empty( $meta['hash'] ) ) {
			return 'review';
		}
		return Versions::post_hash( $post ) === $meta['hash'] ? 'approved' : 'edited';
	}

	/**
	 * AI drafts and what became of them, newest first (up to a cap, filter autopotamus_draft_list_cap).
	 *
	 * @return \WP_Post[]
	 */
	public static function all(): array {
		$cap = max( 1, (int) apply_filters( 'autopotamus_draft_list_cap', 200 ) );
		return get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'draft', 'pending', 'publish', 'future', 'private', 'trash' ),
				'posts_per_page'   => $cap,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'meta_key'         => Writer::META_AI, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- capped list, admin screen only.
				'meta_value'       => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- capped list, admin screen only.
				'no_found_rows'    => true,
			)
		);
	}

	/**
	 * Number of posts in each state.
	 *
	 * @param \WP_Post[] $posts Posts from all().
	 * @return array<string,int>
	 */
	public static function counts( array $posts ): array {
		$counts = array_fill_keys( array_keys( self::labels() ), 0 );
		foreach ( $posts as $post ) {
			++$counts[ self::state( $post ) ];
		}
		return $counts;
	}

	/**
	 * A post this plugin wrote.
	 *
	 * @param int $id Post id.
	 * @return \WP_Post|\WP_Error
	 */
	private static function ai_post( int $id ) {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'post' !== $post->post_type || '1' !== (string) get_post_meta( $post->ID, Writer::META_AI, true ) ) {
			return new \WP_Error( 'autopotamus_draft', __( 'That is not a draft written by the AI Writer.', 'autopotamus' ) );
		}
		return $post;
	}

	/**
	 * Before and after text for the Requests view.
	 *
	 * @param array $input post_id.
	 */
	public static function preview_approve( array $input ): array {
		$post = self::ai_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		return array(
			'before' => is_wp_error( $post ) ? '' : self::labels()[ self::state( $post ) ],
			/* translators: %s: article title. */
			'after'  => is_wp_error( $post ) ? '' : sprintf( __( 'Approved draft "%s" (not published)', 'autopotamus' ), $post->post_title ),
		);
	}

	/**
	 * Before and after text for the Requests view.
	 *
	 * @param array $input post_id.
	 */
	public static function preview_reject( array $input ): array {
		$post = self::ai_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		return array(
			'before' => is_wp_error( $post ) ? '' : self::labels()[ self::state( $post ) ],
			/* translators: %s: article title. */
			'after'  => is_wp_error( $post ) ? '' : sprintf( __( 'Move "%s" to the Trash', 'autopotamus' ), $post->post_title ),
		);
	}

	/**
	 * Mark a draft as approved. It stays a draft.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_approve( array $input ) {
		$post = self::ai_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'draft' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_draft', __( 'Only a draft can be approved. This post is no longer a draft.', 'autopotamus' ) );
		}
		if ( 'approved' === self::state( $post ) ) {
			return new \WP_Error( 'autopotamus_draft', __( 'This draft is already approved.', 'autopotamus' ) );
		}
		update_post_meta(
			$post->ID,
			self::META_APPROVED,
			wp_slash(
				wp_json_encode(
					array(
						'user' => get_current_user_id(),
						'at'   => gmdate( 'Y-m-d H:i:s' ),
						'hash' => Versions::post_hash( $post ),
					)
				)
			)
		);
		return array(
			/* translators: %s: article title. */
			'summary' => sprintf( __( 'Approved the draft "%s". It is still a draft and is not published.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ),
		);
	}

	/**
	 * Reject a draft: move it to the Trash (WordPress keeps it there until it is emptied).
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_reject( array $input ) {
		$post = self::ai_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'draft' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_draft', __( 'Only a draft can be rejected. This post is no longer a draft, so it was left as it is.', 'autopotamus' ) );
		}
		if ( ! wp_trash_post( $post->ID ) ) {
			return new \WP_Error( 'autopotamus_draft', __( 'The draft could not be moved to the Trash.', 'autopotamus' ) );
		}
		return array(
			/* translators: %s: article title. */
			'summary' => sprintf( __( 'Rejected the draft "%s". It is in the Trash.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ),
		);
	}

	/**
	 * Take the approval back so the draft needs review again.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_reopen( array $input ) {
		$post = self::ai_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'draft' !== $post->post_status || '' === (string) get_post_meta( $post->ID, self::META_APPROVED, true ) ) {
			return new \WP_Error( 'autopotamus_draft', __( 'This draft is not approved, so there is nothing to take back.', 'autopotamus' ) );
		}
		delete_post_meta( $post->ID, self::META_APPROVED );
		return array(
			/* translators: %s: article title. */
			'summary' => sprintf( __( 'Returned the draft "%s" to review.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ),
		);
	}
}
