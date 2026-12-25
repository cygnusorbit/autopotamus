<?php
/**
 * Version store: every change an ability makes is saved as a before/after pair so it can be undone.
 * Plugin-owned options on an allowlist (filter autopotamus_version_options) and new AI drafts are handled here. Undoing a draft moves it to the Trash.
 * Undo is refused when the current value is no longer the value we wrote, so a later manual edit is never overwritten.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Versions {

	private const MAX_LENGTH = 100000;

	/**
	 * Hook registration: old versions are cleaned up by the same daily job as the Activity Log.
	 */
	public static function init(): void {
		add_action( Runs::CRON, array( self::class, 'prune' ) );
	}

	/**
	 * Options that may be changed through the version store.
	 *
	 * @return string[]
	 */
	public static function options(): array {
		$list = apply_filters( 'autopotamus_version_options', array( 'autopotamus_scratch' ) );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $name ) {
			if ( is_string( $name ) && preg_match( '/^autopotamus_[a-z0-9_]{1,60}$/', $name ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Change a text option and record the before and after values. Returns the version id.
	 *
	 * @param string $name  Option name (must be on the allowlist).
	 * @param string $value New text value.
	 * @return int|\WP_Error
	 */
	public static function change_option( string $name, string $value ) {
		global $wpdb;
		if ( ! in_array( $name, self::options(), true ) ) {
			return new \WP_Error( 'autopotamus_version_target', __( 'This setting cannot be changed here.', 'autopotamus' ) );
		}
		if ( mb_strlen( $value ) > self::MAX_LENGTH ) {
			return new \WP_Error( 'autopotamus_version_size', __( 'The value is too long.', 'autopotamus' ) );
		}
		$before = get_option( $name, '' );
		if ( ! is_string( $before ) ) {
			return new \WP_Error( 'autopotamus_version_type', __( 'The current value is not text, so it was left alone.', 'autopotamus' ) );
		}
		if ( $before === $value ) {
			return new \WP_Error( 'autopotamus_version_same', __( 'Nothing changed, because the value is the same.', 'autopotamus' ) );
		}
		update_option( $name, $value, false );
		if ( get_option( $name, '' ) !== $value ) {
			return new \WP_Error( 'autopotamus_version_write', __( 'The change could not be saved.', 'autopotamus' ) );
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'versions' ),
			array(
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'user_id'      => get_current_user_id(),
				'object_type'  => 'option',
				'object_id'    => $name,
				'field'        => '',
				'before_value' => $before,
				'after_value'  => $value,
				'status'       => 'applied',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			update_option( $name, $before, false );
			return new \WP_Error( 'autopotamus_version_record', __( 'The change could not be recorded, so it was put back.', 'autopotamus' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Hash of the parts of a post that Undo protects.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function post_hash( \WP_Post $post ): string {
		return sha1( $post->post_title . "\n" . $post->post_content );
	}

	/**
	 * Create a draft post and record it so it can be undone. Returns the post id and version id.
	 *
	 * @param string               $title   Post title.
	 * @param string               $content Post content (already cleaned).
	 * @param array<string,string> $meta    Post meta to add.
	 * @return array{post_id:int,version_id:int}|\WP_Error
	 */
	public static function create_draft( string $title, string $content, array $meta ) {
		global $wpdb;
		$args     = array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => $content,
			'post_author'  => get_current_user_id(),
		);
		$category = (int) Settings::get( 'content_category' );
		if ( $category > 0 && get_term( $category, 'category' ) instanceof \WP_Term ) {
			$args['post_category'] = array( $category );
		}
		if ( Settings::get( 'content_excerpt' ) ) {
			$args['post_excerpt'] = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $content ) ), 30, '…' );
		}
		$post_id = wp_insert_post( $args, true );
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return new \WP_Error( 'autopotamus_version_post', __( 'The draft could not be created.', 'autopotamus' ) );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, (string) $key, $value );
		}
		$post = get_post( $post_id );
		$ok   = $post ? $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'versions' ),
			array(
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'user_id'      => get_current_user_id(),
				'object_type'  => 'post',
				'object_id'    => (string) $post_id,
				'field'        => 'created',
				'before_value' => '',
				'after_value'  => self::post_hash( $post ),
				'status'       => 'applied',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		) : false;
		if ( ! $ok ) {
			wp_delete_post( $post_id, true );
			return new \WP_Error( 'autopotamus_version_record', __( 'The draft could not be recorded, so it was removed.', 'autopotamus' ) );
		}
		return array(
			'post_id'    => (int) $post_id,
			'version_id' => (int) $wpdb->insert_id,
		);
	}

	/**
	 * Record that an image became a post's featured image, so it can be undone.
	 *
	 * @param int $post_id     Post id.
	 * @param int $before_id   Featured image before (0 for none).
	 * @param int $attachment  Attachment id now used.
	 * @return int|\WP_Error Version id.
	 */
	public static function record_image( int $post_id, int $before_id, int $attachment ) {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'versions' ),
			array(
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'user_id'      => get_current_user_id(),
				'object_type'  => 'post',
				'object_id'    => (string) $post_id,
				'field'        => 'image',
				'before_value' => (string) $before_id,
				'after_value'  => (string) $attachment,
				'status'       => 'applied',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new \WP_Error( 'autopotamus_version_record', __( 'The image change could not be recorded, so it was removed.', 'autopotamus' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Undo an added image: put the old featured image back and delete the image we added, unless the featured image was changed since.
	 *
	 * @param int   $id  Version id.
	 * @param array $row Version row.
	 * @return true|\WP_Error
	 */
	private static function undo_image( int $id, array $row ) {
		global $wpdb;
		$post_id    = (int) $row['object_id'];
		$attachment = (int) $row['after_value'];
		$before     = (int) $row['before_value'];
		if ( ! get_post( $post_id ) || (int) get_post_thumbnail_id( $post_id ) !== $attachment ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The featured image was changed after it was added, so it was left as it is.', 'autopotamus' ) );
		}
		if ( $before > 0 ) {
			set_post_thumbnail( $post_id, $before );
		} else {
			delete_post_thumbnail( $post_id );
		}
		if ( (int) get_post_thumbnail_id( $post_id ) !== $before ) {
			return new \WP_Error( 'autopotamus_undo_write', __( 'The old featured image could not be put back.', 'autopotamus' ) );
		}
		wp_delete_attachment( $attachment, true );
		$wpdb->update( Db::table( 'versions' ), array( 'status' => 'undone', 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Undo a draft: move it to the Trash, unless it was published or edited since.
	 *
	 * @param int   $id  Version id.
	 * @param array $row Version row.
	 * @return true|\WP_Error
	 */
	private static function undo_post( int $id, array $row ) {
		global $wpdb;
		$post = get_post( (int) $row['object_id'] );
		if ( ! $post || 'trash' === $post->post_status ) {
			return new \WP_Error( 'autopotamus_undo_gone', __( 'That draft is already gone or in the Trash.', 'autopotamus' ) );
		}
		if ( 'draft' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The post is no longer a draft, so it was left as it is.', 'autopotamus' ) );
		}
		if ( self::post_hash( $post ) !== $row['after_value'] ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The post was edited after it was created, so it was left as it is.', 'autopotamus' ) );
		}
		if ( ! wp_trash_post( $post->ID ) ) {
			return new \WP_Error( 'autopotamus_undo_write', __( 'The draft could not be moved to the Trash.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'versions' ), array( 'status' => 'undone', 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Record that a refresh proposal was applied to a published post: the old title and content are kept so Undo can put them back.
	 *
	 * @param int      $post_id     Post id.
	 * @param string   $old_title   Title before.
	 * @param string   $old_content Content before.
	 * @param \WP_Post $new         Post after the change.
	 * @return int|\WP_Error Version id.
	 */
	public static function record_refresh( int $post_id, string $old_title, string $old_content, \WP_Post $new ) {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'versions' ),
			array(
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'user_id'      => get_current_user_id(),
				'object_type'  => 'post',
				'object_id'    => (string) $post_id,
				'field'        => 'refresh',
				'before_value' => (string) wp_json_encode(
					array(
						'title'   => $old_title,
						'content' => $old_content,
					)
				),
				'after_value'  => self::post_hash( $new ),
				'status'       => 'applied',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new \WP_Error( 'autopotamus_version_record', __( 'The change could not be recorded.', 'autopotamus' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Record that a draft was published, so it can be turned back into a draft.
	 *
	 * @param \WP_Post $post Post after publishing.
	 * @return int|\WP_Error Version id.
	 */
	public static function record_publish( \WP_Post $post ) {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			Db::table( 'versions' ),
			array(
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
				'user_id'      => get_current_user_id(),
				'object_type'  => 'post',
				'object_id'    => (string) $post->ID,
				'field'        => 'publish',
				'before_value' => 'draft',
				'after_value'  => self::post_hash( $post ),
				'status'       => 'applied',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new \WP_Error( 'autopotamus_version_record', __( 'The change could not be recorded, so Undo is not available for it.', 'autopotamus' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Undo a publish: back to draft, unless the post was edited since or is no longer published.
	 *
	 * @param int   $id  Version id.
	 * @param array $row Version row.
	 * @return true|\WP_Error
	 */
	private static function undo_publish( int $id, array $row ) {
		global $wpdb;
		$post = get_post( (int) $row['object_id'] );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_undo_gone', __( 'That post is no longer published.', 'autopotamus' ) );
		}
		if ( self::post_hash( $post ) !== $row['after_value'] ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The post was edited after it was published, so it was left as it is.', 'autopotamus' ) );
		}
		$done = wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'draft',
			),
			true
		);
		if ( is_wp_error( $done ) || ! $done ) {
			return new \WP_Error( 'autopotamus_undo_write', __( 'The post could not be turned back into a draft.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'versions' ), array( 'status' => 'undone', 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Undo an applied refresh: put the old title and content back, unless the post was edited since or is gone.
	 *
	 * @param int   $id  Version id.
	 * @param array $row Version row.
	 * @return true|\WP_Error
	 */
	private static function undo_refresh( int $id, array $row ) {
		global $wpdb;
		$post = get_post( (int) $row['object_id'] );
		if ( ! $post || 'trash' === $post->post_status ) {
			return new \WP_Error( 'autopotamus_undo_gone', __( 'That post is gone or in the Trash.', 'autopotamus' ) );
		}
		if ( self::post_hash( $post ) !== $row['after_value'] ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The post was edited after the refresh was applied, so it was left as it is.', 'autopotamus' ) );
		}
		$old = json_decode( (string) $row['before_value'], true );
		if ( ! is_array( $old ) || ! isset( $old['title'], $old['content'] ) ) {
			return new \WP_Error( 'autopotamus_undo_target', __( 'The old text was not saved, so this cannot be undone.', 'autopotamus' ) );
		}
		$done = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_title'   => (string) $old['title'],
					'post_content' => (string) $old['content'],
				)
			),
			true
		);
		if ( is_wp_error( $done ) || ! $done ) {
			return new \WP_Error( 'autopotamus_undo_write', __( 'The old text could not be put back.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'versions' ), array( 'status' => 'undone', 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Link versions to the run that made them.
	 *
	 * @param int[] $ids    Version ids.
	 * @param int   $run_id Run id.
	 */
	public static function attach( array $ids, int $run_id ): void {
		global $wpdb;
		foreach ( $ids as $id ) {
			$wpdb->update( Db::table( 'versions' ), array( 'run_id' => $run_id ), array( 'id' => absint( $id ) ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}
	}

	/**
	 * Version id and status for each run id that has one.
	 *
	 * @param array $run_ids Run ids.
	 * @return array<int,array{id:int,status:string}> Keyed by run id.
	 */
	public static function by_runs( array $run_ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $run_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, run_id, status FROM %i WHERE run_id IN ({$marks})", array_merge( array( Db::table( 'versions' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- own table; the placeholder list is built from integers only.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['run_id'] ] = array(
				'id'     => (int) $row['id'],
				'status' => (string) $row['status'],
			);
		}
		return $out;
	}

	/**
	 * Put the old value back, unless the value changed since we wrote it.
	 *
	 * @param int $id Version id.
	 * @return true|\WP_Error
	 */
	public static function undo( int $id ) {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'versions' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'autopotamus_undo_missing', __( 'That change was not found. It may be older than 90 days.', 'autopotamus' ) );
		}
		if ( 'applied' !== $row['status'] ) {
			return new \WP_Error( 'autopotamus_undo_done', __( 'That change was already undone.', 'autopotamus' ) );
		}
		if ( 'post' === $row['object_type'] && 'image' === $row['field'] ) {
			return self::undo_image( $id, $row );
		}
		if ( 'post' === $row['object_type'] && 'publish' === $row['field'] ) {
			return self::undo_publish( $id, $row );
		}
		if ( 'post' === $row['object_type'] && 'refresh' === $row['field'] ) {
			return self::undo_refresh( $id, $row );
		}
		if ( 'post' === $row['object_type'] ) {
			return self::undo_post( $id, $row );
		}
		if ( 'option' !== $row['object_type'] || ! in_array( $row['object_id'], self::options(), true ) ) {
			return new \WP_Error( 'autopotamus_undo_target', __( 'This change cannot be undone here.', 'autopotamus' ) );
		}
		if ( get_option( $row['object_id'], '' ) !== $row['after_value'] ) {
			return new \WP_Error( 'autopotamus_undo_conflict', __( 'The value was changed again after this change, so it was left as it is.', 'autopotamus' ) );
		}
		update_option( $row['object_id'], $row['before_value'], false );
		if ( get_option( $row['object_id'], '' ) !== $row['before_value'] ) {
			return new \WP_Error( 'autopotamus_undo_write', __( 'The old value could not be put back.', 'autopotamus' ) );
		}
		$wpdb->update( Db::table( 'versions' ), array( 'status' => 'undone', 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Delete versions older than the retention period (default 90 days; 0 or less keeps everything).
	 */
	public static function prune(): void {
		global $wpdb;
		$days = (int) apply_filters( 'autopotamus_versions_retention_days', 90 );
		if ( $days < 1 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Db::table( 'versions' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, retention clean-up.
	}
}
