<?php
/**
 * Email templates and campaigns (one table, kind template or campaign). Drafting only: nothing is sent from here.
 * Merge tags: {name} {first_name} {email} {unsubscribe_url}.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Mail {

	public const NAME_MAX    = 120;
	public const SUBJECT_MAX = 190;
	public const MAX_PER_KIND = 200;

	/**
	 * Template categories.
	 *
	 * @return array<string,string>
	 */
	public static function categories(): array {
		return array(
			'general'      => __( 'General', 'autopotamus' ),
			'welcome'      => __( 'Welcome', 'autopotamus' ),
			'newsletter'   => __( 'Newsletter', 'autopotamus' ),
			'promotional'  => __( 'Promotional', 'autopotamus' ),
			'followup'     => __( 'Follow-up', 'autopotamus' ),
			'announcement' => __( 'Announcement', 'autopotamus' ),
		);
	}

	/**
	 * Campaign statuses that exist before sending is built.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'draft'     => __( 'Draft', 'autopotamus' ),
			'ready'     => __( 'Ready', 'autopotamus' ),
			'sending'   => __( 'Sending', 'autopotamus' ),
			'paused'    => __( 'Paused', 'autopotamus' ),
			'sent'      => __( 'Sent', 'autopotamus' ),
			'cancelled' => __( 'Cancelled', 'autopotamus' ),
		);
	}

	/**
	 * Items of one kind, newest change first.
	 *
	 * @param string $kind   template or campaign.
	 * @param string $status Optional status filter (campaigns).
	 * @return array<int,array>
	 */
	public static function all( string $kind, string $status = '' ): array {
		global $wpdb;
		if ( ! in_array( $kind, array( 'template', 'campaign' ), true ) ) {
			return array();
		}
		if ( '' !== $status && isset( self::statuses()[ $status ] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s AND status = %s ORDER BY updated_at DESC, id DESC', Db::table( 'mail' ), $kind, $status ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s ORDER BY updated_at DESC, id DESC', Db::table( 'mail' ), $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of campaigns per status.
	 *
	 * @return array<string,int>
	 */
	public static function campaign_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i WHERE kind = %s GROUP BY status', Db::table( 'mail' ), 'campaign' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * One item, or null.
	 *
	 * @param int    $id   Item id.
	 * @param string $kind Optional kind it must have.
	 */
	public static function get( int $id, string $kind = '' ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'mail' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( ! is_array( $row ) || ( '' !== $kind && $row['kind'] !== $kind ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Add (id 0) or change a template or campaign. Returns the id or a WP_Error: name, subject, limit, db, locked.
	 * A campaign that is Ready is locked: send it back to Draft first.
	 *
	 * @param string $kind template or campaign.
	 * @param int    $id   Item id or 0.
	 * @param array  $data name, category, subject, preheader, body, audience.
	 * @return int|\WP_Error
	 */
	public static function save( string $kind, int $id, array $data ) {
		global $wpdb;
		$name = Leads::cut( trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) ), self::NAME_MAX );
		if ( '' === $name ) {
			return new \WP_Error( 'name', __( 'Please type a name.', 'autopotamus' ) );
		}
		$category = isset( self::categories()[ (string) ( $data['category'] ?? '' ) ] ) ? (string) $data['category'] : 'general';
		$fields   = array(
			'name'      => $name,
			'category'  => $category,
			'subject'   => Leads::cut( trim( sanitize_text_field( (string) ( $data['subject'] ?? '' ) ) ), self::SUBJECT_MAX ),
			'preheader' => Leads::cut( trim( sanitize_text_field( (string) ( $data['preheader'] ?? '' ) ) ), self::SUBJECT_MAX ),
			'body'      => wp_kses_post( (string) ( $data['body'] ?? '' ) ),
			'audience'  => self::clean_audience( (string) ( $data['audience'] ?? 'all' ) ),
		);
		$now   = gmdate( 'Y-m-d H:i:s' );
		$table = Db::table( 'mail' );
		if ( $id > 0 ) {
			$current = self::get( $id, $kind );
			if ( null === $current ) {
				return new \WP_Error( 'db', __( 'That item no longer exists.', 'autopotamus' ) );
			}
			if ( 'campaign' === $kind && 'draft' !== $current['status'] ) {
				return new \WP_Error( 'locked', __( 'Send the campaign back to Draft before changing it.', 'autopotamus' ) );
			}
			$wpdb->update( $table, array_merge( $fields, array( 'updated_at' => $now ) ), array( 'id' => $id ), array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $id;
		}
		$have = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s', $table, $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $have >= self::MAX_PER_KIND ) {
			return new \WP_Error( 'limit', __( 'The limit of 200 is reached. Delete one first.', 'autopotamus' ) );
		}
		$ok = $wpdb->insert( $table, array_merge( $fields, array( 'created_at' => $now, 'updated_at' => $now, 'kind' => $kind, 'status' => 'draft' ) ), array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'db', __( 'It could not be saved.', 'autopotamus' ) );
	}

	/**
	 * Move a campaign between Draft and Ready. Ready needs a subject, a body and at least one person in the audience.
	 *
	 * @param int    $id     Campaign id.
	 * @param string $status draft or ready.
	 * @return true|\WP_Error
	 */
	public static function set_status( int $id, string $status ) {
		global $wpdb;
		$row = self::get( $id, 'campaign' );
		if ( null === $row || ! in_array( $status, array( 'draft', 'ready' ), true ) ) {
			return new \WP_Error( 'db', __( 'That campaign no longer exists.', 'autopotamus' ) );
		}
		if ( ! in_array( $row['status'], array( 'draft', 'ready' ), true ) ) {
			return new \WP_Error( 'locked', __( 'This campaign has been started, so its status cannot be changed here.', 'autopotamus' ) );
		}
		if ( 'ready' === $status ) {
			if ( '' === (string) $row['subject'] || '' === trim( wp_strip_all_tags( (string) $row['body'] ) ) ) {
				return new \WP_Error( 'incomplete', __( 'Add a subject and some text before marking it Ready.', 'autopotamus' ) );
			}
			if ( 0 === self::audience_count( (string) $row['audience'] ) ) {
				return new \WP_Error( 'nobody', __( 'Nobody is subscribed in this audience yet.', 'autopotamus' ) );
			}
		}
		$wpdb->update( Db::table( 'mail' ), array( 'status' => $status, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * Copy an item. A copy of a campaign or template is a new Draft with "(copy)" after the name.
	 *
	 * @param int    $id   Item id.
	 * @param string $kind Kind of the copy.
	 * @return int|\WP_Error
	 */
	public static function duplicate( int $id, string $kind ) {
		$row = self::get( $id );
		if ( null === $row ) {
			return new \WP_Error( 'db', __( 'That item no longer exists.', 'autopotamus' ) );
		}
		$row['name'] = Leads::cut( (string) $row['name'], self::NAME_MAX - 7 ) . ( $row['kind'] === $kind ? ' (copy)' : '' );
		return self::save( $kind, 0, $row );
	}

	/**
	 * Delete an item.
	 *
	 * @param int    $id   Item id.
	 * @param string $kind Kind it must have.
	 */
	public static function delete( int $id, string $kind ): bool {
		global $wpdb;
		if ( null === self::get( $id, $kind ) ) {
			return false;
		}
		$row = self::get( $id, $kind );
		if ( 'campaign' === $kind && in_array( $row['status'] ?? '', array( 'sending', 'paused' ), true ) ) {
			return false;
		}
		$wpdb->delete( Db::table( 'sends' ), array( 'campaign_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$res = $wpdb->delete( Db::table( 'mail' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_int( $res ) && $res > 0;
	}

	/**
	 * Keep a valid audience code: all, list:ID, tag:ID or seg:ID.
	 *
	 * @param string $audience Raw code.
	 */
	public static function clean_audience( string $audience ): string {
		if ( 'all' === $audience ) {
			return 'all';
		}
		if ( preg_match( '/^(list|tag):(\d{1,18})$/', $audience, $m ) ) {
			$term = Terms::get( (int) $m[2] );
			return ( null !== $term && $term['kind'] === $m[1] ) ? $audience : 'all';
		}
		if ( preg_match( '/^seg:(s[a-f0-9]{8})$/', $audience, $m ) ) {
			return isset( Segments::all()[ $m[1] ] ) ? $audience : 'all';
		}
		return 'all';
	}

	/**
	 * Words for an audience code.
	 *
	 * @param string $audience Audience code.
	 */
	public static function audience_label( string $audience ): string {
		if ( preg_match( '/^(list|tag):(\d+)$/', $audience, $m ) ) {
			$term = Terms::get( (int) $m[2] );
			return $term ? ( 'list' === $m[1] ? __( 'List: ', 'autopotamus' ) : __( 'Tag: ', 'autopotamus' ) ) . $term['name'] : __( 'All subscribed contacts', 'autopotamus' );
		}
		if ( preg_match( '/^seg:(s[a-f0-9]{8})$/', $audience, $m ) && isset( Segments::all()[ $m[1] ] ) ) {
			return __( 'Segment: ', 'autopotamus' ) . Segments::all()[ $m[1] ]['name'];
		}
		return __( 'All subscribed contacts', 'autopotamus' );
	}

	/**
	 * How many contacts would get it: only people whose status is Subscribed count, whatever a segment says.
	 *
	 * @param string $audience Audience code.
	 */
	public static function audience_count( string $audience ): int {
		return Leads::total( self::audience_filters( $audience ) );
	}

	/**
	 * The contact filters of an audience: always only Subscribed people.
	 *
	 * @param string $audience Audience code.
	 * @return array<string,mixed>
	 */
	public static function audience_filters( string $audience ): array {
		$filters = array( 'sub' => 'subscribed' );
		if ( preg_match( '/^(list|tag):(\d+)$/', $audience, $m ) ) {
			$filters['term'] = (int) $m[2];
		} elseif ( preg_match( '/^seg:(s[a-f0-9]{8})$/', $audience, $m ) && isset( Segments::all()[ $m[1] ] ) ) {
			$seg             = Segments::all()[ $m[1] ];
			$filters['term'] = $seg['term'];
			$filters['q']    = $seg['q'];
		}
		return $filters;
	}

	/**
	 * Set a campaign status directly (used by the sender: sending, paused, sent, cancelled).
	 *
	 * @param int    $id     Campaign id.
	 * @param string $status New status.
	 */
	public static function force_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! isset( self::statuses()[ $status ] ) || null === self::get( $id, 'campaign' ) ) {
			return false;
		}
		return false !== $wpdb->update( Db::table( 'mail' ), array( 'status' => $status, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Put a contact into the merge tags. Text from the contact is escaped for HTML.
	 *
	 * @param string $text            Subject or body.
	 * @param array  $contact         email, name.
	 * @param string $unsubscribe_url Address for {unsubscribe_url}.
	 * @param bool   $html            True for the body (escape values), false for the subject.
	 */
	public static function merge( string $text, array $contact, string $unsubscribe_url, bool $html = true ): string {
		$name  = trim( (string) ( $contact['name'] ?? '' ) );
		$first = '' === $name ? '' : (string) strtok( $name, ' ' );
		$vals  = array(
			'{name}'            => $name,
			'{first_name}'      => $first,
			'{email}'           => (string) ( $contact['email'] ?? '' ),
			'{unsubscribe_url}' => $unsubscribe_url,
		);
		if ( $html ) {
			$vals = array_map( 'esc_html', $vals );
			$vals['{unsubscribe_url}'] = esc_url( $unsubscribe_url );
		}
		return strtr( $text, $vals );
	}

	/**
	 * The six ready templates. Plain, own wording.
	 *
	 * @return array<int,array{name:string,category:string,subject:string,body:string}>
	 */
	public static function defaults(): array {
		$p = static function ( string $text ): string {
			return '<p>' . $text . '</p>';
		};
		return array(
			array( 'name' => __( 'Welcome', 'autopotamus' ), 'category' => 'welcome', 'subject' => __( 'Welcome, {first_name}', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . $p( __( 'Thank you for joining. Here is what you can expect from us: useful articles, and nothing you did not ask for.', 'autopotamus' ) ) . $p( __( 'You can leave at any time with the link at the bottom of every email.', 'autopotamus' ) ) ),
			array( 'name' => __( 'Newsletter', 'autopotamus' ), 'category' => 'newsletter', 'subject' => __( 'New on the blog', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . '<h2>' . esc_html__( 'This week', 'autopotamus' ) . '</h2>' . $p( __( 'Write your main story here and link to the article.', 'autopotamus' ) ) . '<h3>' . esc_html__( 'Also worth reading', 'autopotamus' ) . '</h3><ul><li>' . esc_html__( 'First article', 'autopotamus' ) . '</li><li>' . esc_html__( 'Second article', 'autopotamus' ) . '</li></ul>' ),
			array( 'name' => __( 'Promotion', 'autopotamus' ), 'category' => 'promotional', 'subject' => __( 'Something for you, {first_name}', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . $p( __( 'Say what you are offering, why it helps, and until when. Keep it honest and clear.', 'autopotamus' ) ) . $p( '<a href="#">' . esc_html__( 'See the offer', 'autopotamus' ) . '</a>' ) ),
			array( 'name' => __( 'Announcement', 'autopotamus' ), 'category' => 'announcement', 'subject' => __( 'An update from us', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . $p( __( 'We have news. Explain what changed and what it means for the reader.', 'autopotamus' ) ) ),
			array( 'name' => __( 'Follow-up', 'autopotamus' ), 'category' => 'followup', 'subject' => __( 'Did you see this?', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . $p( __( 'A short reminder of what we sent before, with one clear next step.', 'autopotamus' ) ) ),
			array( 'name' => __( 'Plain note', 'autopotamus' ), 'category' => 'general', 'subject' => __( 'A quick note', 'autopotamus' ), 'body' => $p( __( 'Hi {first_name},', 'autopotamus' ) ) . $p( __( 'Write your message here.', 'autopotamus' ) ) ),
		);
	}

	/**
	 * Add the six ready templates that are not there yet (matched by name). Returns how many were added.
	 */
	public static function install_defaults(): int {
		$have  = wp_list_pluck( self::all( 'template' ), 'name' );
		$added = 0;
		foreach ( self::defaults() as $tpl ) {
			if ( ! in_array( $tpl['name'], $have, true ) && ! is_wp_error( self::save( 'template', 0, $tpl ) ) ) {
				++$added;
			}
		}
		return $added;
	}
}
