<?php
/**
 * Social Media: settings, Facebook Page accounts, posts and the publish queue. A post goes out only after the owner approved it on a confirm page.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Social {

	public const OPTION      = 'autopotamus_social';
	public const ACCOUNTS    = 'autopotamus_social_accounts';
	public const HOOK        = 'autopotamus_social_tick';
	public const LOCK        = 'autopotamus_social_lock';
	public const GRAPH       = 'https://graph.facebook.com/v26.0/';
	public const CONTENT_MAX = 2000;
	public const GRAPH_IG    = 'https://graph.instagram.com/v25.0/';
	public const X_API       = 'https://api.x.com/2/';
	public const X_URL_LEN   = 23;
	public const MAX_ACCOUNTS = 5;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'tick' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Statuses.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'draft'      => __( 'Draft', 'autopotamus' ),
			'approval'   => __( 'Approval Pending', 'autopotamus' ),
			'scheduled'  => __( 'Scheduled', 'autopotamus' ),
			'publishing' => __( 'Publishing', 'autopotamus' ),
			'published'  => __( 'Published', 'autopotamus' ),
			'failed'     => __( 'Failed', 'autopotamus' ),
		);
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array{hashtags:string,auto_hashtags:int,approval:int,utm:int}
	 */
	public static function settings(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'hashtags'      => isset( $raw['hashtags'] ) ? (string) $raw['hashtags'] : '',
			'auto_hashtags' => empty( $raw['auto_hashtags'] ) ? 0 : 1,
			'approval'      => array_key_exists( 'approval', $raw ) && empty( $raw['approval'] ) ? 0 : 1,
			'utm'           => array_key_exists( 'utm', $raw ) && empty( $raw['utm'] ) ? 0 : 1,
		);
	}

	/**
	 * Save settings.
	 *
	 * @param string $hashtags      Default hashtags.
	 * @param bool   $auto_hashtags Add them to every new post.
	 * @param bool   $approval      Approval workflow.
	 * @param bool   $utm           Add link tags.
	 */
	public static function save_settings( string $hashtags, bool $auto_hashtags, bool $approval, bool $utm ): void {
		update_option(
			self::OPTION,
			array(
				'hashtags'      => self::clean_hashtags( $hashtags ),
				'auto_hashtags' => $auto_hashtags ? 1 : 0,
				'approval'      => $approval ? 1 : 0,
				'utm'           => $utm ? 1 : 0,
			),
			false
		);
	}

	/**
	 * Keep only words that start with # (letters, digits, underscore), at most 30.
	 *
	 * @param string $text Raw text.
	 */
	public static function clean_hashtags( string $text ): string {
		preg_match_all( '/#?([\p{L}\p{N}_]{1,50})/u', $text, $m );
		$tags = array();
		foreach ( $m[1] as $word ) {
			$tags[ '#' . $word ] = true;
		}
		return implode( ' ', array_slice( array_keys( $tags ), 0, 30 ) );
	}

	/**
	 * Connected accounts.
	 *
	 * @return array<string,array{id:string,network:string,name:string,page_id:string}>
	 */
	public static function accounts(): array {
		$raw = get_option( self::ACCOUNTS, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Secret id of an account's token.
	 *
	 * @param string $id Account id.
	 */
	public static function secret_id( string $id ): string {
		return 'social_' . $id;
	}

	/**
	 * Add a Facebook Page account. The token is stored encrypted and never shown again.
	 *
	 * @param string $name    Name for the owner.
	 * @param string $page_id Facebook Page ID.
	 * @param string $token   Page access token.
	 * @return string|\WP_Error Account id.
	 */
	public static function add_account( string $name, string $page_id, string $token ) {
		$name    = Leads::cut( trim( sanitize_text_field( $name ) ), 80 );
		$page_id = trim( $page_id );
		$token   = trim( $token );
		$all     = self::accounts();
		if ( '' === $name ) {
			return new \WP_Error( 'name', __( 'Please type a name for this Page.', 'autopotamus' ) );
		}
		if ( ! preg_match( '/^\d{5,25}$/', $page_id ) ) {
			return new \WP_Error( 'page', __( 'The Page ID is only digits.', 'autopotamus' ) );
		}
		if ( strlen( $token ) < 20 || strlen( $token ) > 1000 || preg_match( '/\s/', $token ) ) {
			return new \WP_Error( 'token', __( 'The access token looks wrong. Paste it again without spaces.', 'autopotamus' ) );
		}
		$id = 'fb' . substr( md5( $page_id ), 0, 8 );
		if ( isset( $all[ $id ] ) ) {
			return new \WP_Error( 'exists', __( 'This Page is already connected. Remove it first to replace the token.', 'autopotamus' ) );
		}
		if ( count( $all ) >= self::MAX_ACCOUNTS ) {
			return new \WP_Error( 'limit', __( 'The limit of 5 accounts is reached.', 'autopotamus' ) );
		}
		if ( ! Secrets::set( self::secret_id( $id ), $token ) ) {
			return new \WP_Error( 'secret', __( 'The token could not be saved (encryption is not available).', 'autopotamus' ) );
		}
		$all[ $id ] = array( 'id' => $id, 'network' => 'facebook', 'name' => $name, 'page_id' => $page_id );
		update_option( self::ACCOUNTS, $all, false );
		return $id;
	}

	/**
	 * Remove an account and its token. Refused while a post for it waits for approval, a time or sending.
	 *
	 * @param string $id Account id.
	 * @return true|\WP_Error
	 */
	public static function remove_account( string $id ) {
		global $wpdb;
		$all = self::accounts();
		if ( ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'gone', __( 'That account no longer exists.', 'autopotamus' ) );
		}
		$open = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE account_id = %s AND status IN ('approval','scheduled','publishing')", Db::table( 'social' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( $open > 0 ) {
			return new \WP_Error( 'busy', __( 'Posts for this Page are waiting. Send them back to Draft or delete them first.', 'autopotamus' ) );
		}
		Secrets::delete( self::secret_id( $id ) );
		unset( $all[ $id ] );
		update_option( self::ACCOUNTS, $all, false );
		return true;
	}

	/**
	 * One call to the Graph API. The token goes in a header, never in the address.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after the version.
	 * @param string $id     Account id.
	 * @param array  $body   POST fields.
	 * @return array|\WP_Error Decoded JSON.
	 */
	private static function graph( string $method, string $path, string $id, array $body = array() ) {
		$token = Secrets::get( self::secret_id( $id ) );
		if ( null === $token ) {
			return new \WP_Error( 'token', __( 'The saved token cannot be read. Remove the account and add it again.', 'autopotamus' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( 'POST' === $method ) {
			$args['body'] = $body;
		}
		$res = wp_remote_request( self::host( $id ) . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'http', Leads::cut( $res->get_error_message(), 160 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'json', __( 'The network sent an answer that could not be read.', 'autopotamus' ) );
		}
		if ( isset( $data['error'] ) && is_array( $data['error'] ) ) {
			return new \WP_Error( 'api', Leads::cut( sanitize_text_field( (string) ( $data['error']['message'] ?? 'The network refused the request.' ) ), 180 ) );
		}
		return $data;
	}

	/**
	 * Ask Facebook for the Page name with the saved token.
	 *
	 * @param string $id Account id.
	 * @return string|\WP_Error The name Facebook knows the Page by.
	 */
	public static function test_account( string $id ) {
		$acc = self::accounts()[ $id ] ?? null;
		if ( null === $acc ) {
			return new \WP_Error( 'gone', __( 'That account no longer exists.', 'autopotamus' ) );
		}
		if ( 'x' === $acc['network'] ) {
			$data = self::x_request( 'GET', self::X_API . 'users/me', $id );
			$name = ! is_wp_error( $data ) && isset( $data['data']['username'] ) ? '@' . $data['data']['username'] : '';
		} else {
			$field = 'instagram' === $acc['network'] ? 'username' : 'name';
			$data  = self::graph( 'GET', $acc['page_id'] . '?fields=id,' . $field, $id );
			$name  = ! is_wp_error( $data ) && isset( $data[ $field ] ) ? (string) $data[ $field ] : '';
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return '' !== $name ? sanitize_text_field( $name ) : __( '(no name returned)', 'autopotamus' );
	}

	/**
	 * The tags a link gets when the setting is on.
	 *
	 * @param string $link Link.
	 */
	public static function tag_link( string $link, string $network = 'facebook' ): string {
		if ( '' === $link || 1 !== self::settings()['utm'] ) {
			return $link;
		}
		return add_query_arg( array( 'utm_source' => $network, 'utm_medium' => 'social', 'utm_campaign' => 'autopotamus' ), $link );
	}

	/**
	 * The text as it will be posted: the words, then the hashtags.
	 *
	 * @param array $post Post row.
	 */
	public static function message( array $post ): string {
		$text = trim( (string) $post['content'] );
		return '' !== trim( (string) $post['hashtags'] ) ? $text . "\n\n" . trim( (string) $post['hashtags'] ) : $text;
	}

	/**
	 * Save a draft (new or existing). Only drafts can be edited.
	 *
	 * @param int   $id   Post id or 0.
	 * @param array $data account, content, hashtags, link, scheduled_at (site time, Y-m-d\TH:i).
	 * @return int|\WP_Error
	 */
	public static function save_post( int $id, array $data ) {
		global $wpdb;
		$account = (string) ( $data['account'] ?? '' );
		$content = trim( wp_kses( (string) ( $data['content'] ?? '' ), array() ) );
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $content ) : strlen( $content );
		$link    = trim( (string) ( $data['link'] ?? '' ) );
		$acc = self::accounts()[ $account ] ?? null;
		if ( null === $acc ) {
			return new \WP_Error( 'account', __( 'Choose a connected account first.', 'autopotamus' ) );
		}
		$net   = (string) $acc['network'];
		$image = trim( (string) ( $data['image_url'] ?? '' ) );
		if ( '' === $content && '' === $link && '' === $image ) {
			return new \WP_Error( 'empty', __( 'Write some text or add a link.', 'autopotamus' ) );
		}
		$tags = self::clean_hashtags( (string) ( $data['hashtags'] ?? '' ) );
		$full = self::message( array( 'content' => $content, 'hashtags' => $tags ) );
		$len  = ( function_exists( 'mb_strlen' ) ? mb_strlen( $full ) : strlen( $full ) ) + ( 'x' === $net && '' !== $link ? 2 + self::X_URL_LEN : 0 );
		if ( $len > self::limit( $net ) ) {
			/* translators: 1: limit, 2: network. */
			return new \WP_Error( 'long', sprintf( __( 'The text (with hashtags) is longer than %1$d characters, the limit used for %2$s.', 'autopotamus' ), self::limit( $net ), self::network_label( $net ) ) );
		}
		if ( '' !== $link && ( ! preg_match( '#^https?://#i', $link ) || strlen( $link ) > 500 || false === wp_http_validate_url( $link ) ) ) {
			return new \WP_Error( 'link', __( 'The link must be a full address starting with http:// or https://.', 'autopotamus' ) );
		}
		if ( '' !== $image ) {
			if ( 'x' === $net ) {
				return new \WP_Error( 'image', __( 'X posts have no images yet. Remove the image address.', 'autopotamus' ) );
			}
			if ( ! preg_match( '#^https?://#i', $image ) || strlen( $image ) > 500 || false === wp_http_validate_url( $image ) ) {
				return new \WP_Error( 'image', __( 'The image address must be a full address starting with http:// or https://.', 'autopotamus' ) );
			}
			if ( 'instagram' === $net && ! preg_match( '/\.jpe?g$/i', (string) wp_parse_url( $image, PHP_URL_PATH ) ) ) {
				return new \WP_Error( 'image', __( 'Instagram accepts JPEG images only. The address must end in .jpg or .jpeg.', 'autopotamus' ) );
			}
		} elseif ( 'instagram' === $net ) {
			return new \WP_Error( 'image', __( 'Instagram posts need an image address (a public JPEG).', 'autopotamus' ) );
		}
		$when = null;
		$raw  = trim( (string) ( $data['scheduled_at'] ?? '' ) );
		if ( '' !== $raw ) {
			$dt = date_create_immutable_from_format( 'Y-m-d\TH:i', $raw, wp_timezone() );
			if ( false === $dt ) {
				return new \WP_Error( 'when', __( 'The date and time are not valid.', 'autopotamus' ) );
			}
			$when = gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() );
		}
		$fields = array(
			'account_id'   => $account,
			'content'      => $content,
			'hashtags'     => $tags,
			'link'         => esc_url_raw( $link ),
			'image_url'    => esc_url_raw( $image ),
			'scheduled_at' => $when,
			'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
		);
		$table = Db::table( 'social' );
		if ( $id > 0 ) {
			$cur = self::get( $id );
			if ( null === $cur || 'draft' !== $cur['status'] ) {
				return new \WP_Error( 'locked', __( 'Only a draft can be changed. Send it back to Draft first.', 'autopotamus' ) );
			}
			$wpdb->update( $table, $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return $id;
		}
		$fields['created_at'] = $fields['updated_at'];
		$fields['status']     = 'draft';
		$ok                   = $wpdb->insert( $table, $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'db', __( 'The post could not be saved.', 'autopotamus' ) );
	}

	/**
	 * One post or null.
	 *
	 * @param int $id Post id.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'social' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Posts, newest first, optionally of one status.
	 *
	 * @param string $status Status or empty.
	 * @param int    $limit  Most rows.
	 * @return array<int,array>
	 */
	public static function posts( string $status = '', int $limit = 100 ): array {
		global $wpdb;
		$table = Db::table( 'social' );
		if ( '' !== $status && isset( self::statuses()[ $status ] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d', $table, $status, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts by status.
	 *
	 * @return array<string,int>
	 */
	public static function counts(): array {
		global $wpdb;
		$out  = array_fill_keys( array_keys( self::statuses() ), 0 );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i GROUP BY status', Db::table( 'social' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Move a post from one of the allowed statuses to another. Returns false when its status was not one of them.
	 *
	 * @param int      $id   Post id.
	 * @param string[] $from Allowed current statuses.
	 * @param string   $to   New status.
	 * @param array    $more More columns to set.
	 */
	public static function move( int $id, array $from, string $to, array $more = array() ): bool {
		global $wpdb;
		$cur = self::get( $id );
		if ( null === $cur || ! in_array( $cur['status'], $from, true ) || ! isset( self::statuses()[ $to ] ) ) {
			return false;
		}
		$wpdb->update( Db::table( 'social' ), array_merge( array( 'status' => $to, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), $more ), array( 'id' => $id, 'status' => $cur['status'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( 'failed' === $to ) {
			Log::add( 'error', 'social', 'Post ' . $id . ': ' . (string) ( $more['error'] ?? 'failed' ) );
		}
		return true;
	}

	/**
	 * Delete a post that is not being sent.
	 *
	 * @param int $id Post id.
	 */
	public static function delete_post( int $id ): bool {
		global $wpdb;
		$cur = self::get( $id );
		if ( null === $cur || 'publishing' === $cur['status'] ) {
			return false;
		}
		return false !== $wpdb->delete( Db::table( 'social' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
	}

	/**
	 * Run the minute check only while a post is scheduled.
	 */
	public static function schedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		$any  = ! empty( get_option( self::ACCOUNTS, array() ) ) && self::counts()['scheduled'] > 0;
		if ( $any && ! $next ) {
			wp_schedule_event( time() + 30, 'autopotamus_minute', self::HOOK );
		} elseif ( ! $any && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Send the posts that are due (up to 3 a run). Each one was approved by the owner on the confirm page.
	 */
	public static function tick(): void {
		global $wpdb;
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 120 );
		$due = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'scheduled' AND scheduled_at <= %s ORDER BY scheduled_at ASC LIMIT 3", Db::table( 'social' ), gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		foreach ( is_array( $due ) ? $due : array() as $row ) {
			if ( self::move( (int) $row['id'], array( 'scheduled' ), 'publishing' ) ) {
				self::publish( (int) $row['id'] );
			}
		}
		delete_transient( self::LOCK );
		self::schedule();
	}

	/**
	 * Publish one post that is in the Publishing status.
	 *
	 * @param int $id Post id.
	 */
	public static function publish( int $id ): void {
		$post = self::get( $id );
		if ( null === $post || 'publishing' !== $post['status'] ) {
			return;
		}
		$acc = self::accounts()[ $post['account_id'] ] ?? null;
		if ( null === $acc ) {
			self::move( $id, array( 'publishing' ), 'failed', array( 'error' => __( 'The Page is no longer connected.', 'autopotamus' ) ) );
			return;
		}
		$res = self::send( $post, $acc );
		if ( is_wp_error( $res ) ) {
			self::move( $id, array( 'publishing' ), 'failed', array( 'error' => Leads::cut( $res->get_error_message(), 190 ) ) );
			return;
		}
		self::move( $id, array( 'publishing' ), 'published', array( 'published_at' => gmdate( 'Y-m-d H:i:s' ), 'remote_id' => Leads::cut( sanitize_text_field( (string) ( $res['id'] ?? '' ) ), 80 ), 'error' => '' ) );
	}

	/**
	 * The networks Autopotamus can post to.
	 *
	 * @return array<string,string>
	 */
	public static function networks(): array {
		return array( 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X' );
	}

	/**
	 * Display name of a network.
	 *
	 * @param string $network Network key.
	 */
	public static function network_label( string $network ): string {
		return self::networks()[ $network ] ?? ucfirst( $network );
	}

	/**
	 * Most characters a post may have on a network (Facebook as before, Instagram's caption limit, X without Premium).
	 *
	 * @param string $network Network key.
	 */
	public static function limit( string $network ): int {
		$limits = array( 'facebook' => self::CONTENT_MAX, 'instagram' => 2200, 'x' => 280 );
		return $limits[ $network ] ?? self::CONTENT_MAX;
	}

	/**
	 * Graph host for an account (Instagram has its own).
	 *
	 * @param string $id Account id.
	 */
	private static function host( string $id ): string {
		$acc = self::accounts()[ $id ] ?? array();
		return 'instagram' === ( $acc['network'] ?? '' ) ? self::GRAPH_IG : self::GRAPH;
	}

	/**
	 * Save an account row and its secret, with the checks every network shares.
	 *
	 * @param string $id     Account id.
	 * @param array  $row    Account row.
	 * @param string $secret Secret value.
	 * @return string|\WP_Error
	 */
	private static function store_account( string $id, array $row, string $secret ) {
		$all = self::accounts();
		if ( isset( $all[ $id ] ) ) {
			return new \WP_Error( 'exists', __( 'This account is already connected. Remove it first to replace the token.', 'autopotamus' ) );
		}
		if ( count( $all ) >= self::MAX_ACCOUNTS ) {
			return new \WP_Error( 'limit', __( 'The limit of 5 accounts is reached.', 'autopotamus' ) );
		}
		if ( ! Secrets::set( self::secret_id( $id ), $secret ) ) {
			return new \WP_Error( 'secret', __( 'The token could not be saved (encryption is not available).', 'autopotamus' ) );
		}
		$all[ $id ] = $row;
		update_option( self::ACCOUNTS, $all, false );
		return $id;
	}

	/**
	 * Add an Instagram professional account (Instagram API with Instagram Login). The token is stored encrypted and never shown again.
	 *
	 * @param string $name  Name for the owner.
	 * @param string $ig_id Instagram account ID.
	 * @param string $token Instagram User access token.
	 * @return string|\WP_Error Account id.
	 */
	public static function add_instagram( string $name, string $ig_id, string $token ) {
		$name  = Leads::cut( trim( sanitize_text_field( $name ) ), 80 );
		$ig_id = trim( $ig_id );
		$token = trim( $token );
		if ( '' === $name ) {
			return new \WP_Error( 'name', __( 'Please type a name for this account.', 'autopotamus' ) );
		}
		if ( ! preg_match( '/^\d{5,25}$/', $ig_id ) ) {
			return new \WP_Error( 'page', __( 'The Instagram account ID is only digits.', 'autopotamus' ) );
		}
		if ( strlen( $token ) < 20 || strlen( $token ) > 1000 || preg_match( '/\s/', $token ) ) {
			return new \WP_Error( 'token', __( 'The access token looks wrong. Paste it again without spaces.', 'autopotamus' ) );
		}
		$id = 'ig' . substr( md5( $ig_id ), 0, 8 );
		return self::store_account( $id, array( 'id' => $id, 'network' => 'instagram', 'name' => $name, 'page_id' => $ig_id ), $token );
	}

	/**
	 * Add an X account with the four keys from the owner's own X developer app. They are stored together, encrypted, and never shown again.
	 *
	 * @param string $name         Name for the owner.
	 * @param string $key          API key.
	 * @param string $secret       API key secret.
	 * @param string $token        Access token.
	 * @param string $token_secret Access token secret.
	 * @return string|\WP_Error Account id.
	 */
	public static function add_x( string $name, string $key, string $secret, string $token, string $token_secret ) {
		$name = Leads::cut( trim( sanitize_text_field( $name ) ), 80 );
		$keys = array( trim( $key ), trim( $secret ), trim( $token ), trim( $token_secret ) );
		if ( '' === $name ) {
			return new \WP_Error( 'name', __( 'Please type a name for this account.', 'autopotamus' ) );
		}
		foreach ( $keys as $k ) {
			if ( ! preg_match( '/^\S{10,200}$/', $k ) ) {
				return new \WP_Error( 'token', __( 'One of the four keys looks wrong. Paste each one again without spaces.', 'autopotamus' ) );
			}
		}
		$id = 'x' . substr( md5( $keys[0] ), 0, 8 );
		return self::store_account( $id, array( 'id' => $id, 'network' => 'x', 'name' => $name, 'page_id' => '' ), (string) wp_json_encode( array( 'ck' => $keys[0], 'cs' => $keys[1], 'at' => $keys[2], 'ts' => $keys[3] ) ) );
	}

	/**
	 * Add an X account connected with one click (OAuth 2.0). The token pair is stored together, encrypted, and never shown again.
	 *
	 * @param string $name    Name for the owner.
	 * @param string $user_id X user ID.
	 * @param string $secret  JSON with the access token, refresh token and expiry.
	 * @return string|\WP_Error Account id.
	 */
	public static function add_x_oauth( string $name, string $user_id, string $secret ) {
		$name = Leads::cut( trim( sanitize_text_field( $name ) ), 80 );
		if ( '' === $name || ! preg_match( '/^\d{1,25}$/', $user_id ) ) {
			return new \WP_Error( 'name', __( 'X did not say which account this is.', 'autopotamus' ) );
		}
		$id = 'x' . substr( md5( 'o2:' . $user_id ), 0, 8 );
		return self::store_account( $id, array( 'id' => $id, 'network' => 'x', 'name' => $name, 'page_id' => $user_id ), $secret );
	}

	/**
	 * Send one post to its network.
	 *
	 * @param array $post Post row.
	 * @param array $acc  Account row.
	 * @return array|\WP_Error Array with the new post id under "id".
	 */
	private static function send( array $post, array $acc ) {
		$id    = (string) $post['account_id'];
		$link  = '' !== (string) $post['link'] ? self::tag_link( (string) $post['link'], (string) $acc['network'] ) : '';
		$text  = self::message( $post );
		$full  = '' !== $link ? $text . "\n\n" . $link : $text;
		$image = (string) ( $post['image_url'] ?? '' );
		if ( 'x' === $acc['network'] ) {
			$res = self::x_request( 'POST', self::X_API . 'tweets', $id, array( 'text' => $full ) );
			return is_wp_error( $res ) ? $res : array( 'id' => (string) ( $res['data']['id'] ?? '' ) );
		}
		if ( 'instagram' === $acc['network'] ) {
			return self::send_instagram( $acc, $id, $full, $image );
		}
		if ( '' !== $image ) {
			$res = self::graph( 'POST', $acc['page_id'] . '/photos', $id, array( 'url' => $image, 'caption' => $full ) );
			return is_wp_error( $res ) ? $res : array( 'id' => (string) ( $res['post_id'] ?? $res['id'] ?? '' ) );
		}
		$body = array( 'message' => $text );
		if ( '' !== $link ) {
			$body['link'] = $link;
		}
		return self::graph( 'POST', $acc['page_id'] . '/feed', $id, $body );
	}

	/**
	 * Instagram posts in two steps: make a media container from a public JPEG, wait until it is ready, then publish it.
	 *
	 * @param array  $acc     Account row.
	 * @param string $id      Account id.
	 * @param string $caption Caption.
	 * @param string $image   Public JPEG address.
	 * @return array|\WP_Error
	 */
	private static function send_instagram( array $acc, string $id, string $caption, string $image ) {
		if ( '' === $image ) {
			return new \WP_Error( 'image', __( 'Instagram posts need an image address.', 'autopotamus' ) );
		}
		$box = self::graph( 'POST', $acc['page_id'] . '/media', $id, array( 'image_url' => $image, 'caption' => $caption ) );
		if ( is_wp_error( $box ) ) {
			return $box;
		}
		$cid = (string) ( $box['id'] ?? '' );
		if ( '' === $cid ) {
			return new \WP_Error( 'container', __( 'Instagram did not return a media container.', 'autopotamus' ) );
		}
		$state = '';
		for ( $i = 0; $i < 3; $i++ ) {
			$st = self::graph( 'GET', $cid . '?fields=status_code', $id );
			if ( is_wp_error( $st ) ) {
				return $st;
			}
			$state = (string) ( $st['status_code'] ?? '' );
			if ( 'FINISHED' === $state ) {
				break;
			}
			if ( in_array( $state, array( 'ERROR', 'EXPIRED' ), true ) ) {
				/* translators: %s: status from Instagram. */
				return new \WP_Error( 'container', sprintf( __( 'Instagram could not use the image (%s).', 'autopotamus' ), $state ) );
			}
			if ( $i < 2 ) {
				sleep( 2 );
			}
		}
		if ( 'FINISHED' !== $state ) {
			return new \WP_Error( 'busy', __( 'Instagram was still processing the image. Send the post back to Draft and approve it again in a few minutes.', 'autopotamus' ) );
		}
		$pub = self::graph( 'POST', $acc['page_id'] . '/media_publish', $id, array( 'creation_id' => $cid ) );
		return is_wp_error( $pub ) ? $pub : array( 'id' => (string) ( $pub['id'] ?? '' ) );
	}

	/**
	 * The four X keys of an account, or null.
	 *
	 * @param string $id Account id.
	 */
	private static function x_creds( string $id ): ?array {
		$raw = Secrets::get( self::secret_id( $id ) );
		$c   = null === $raw ? null : json_decode( $raw, true );
		return is_array( $c ) && isset( $c['ck'], $c['cs'], $c['at'], $c['ts'] ) ? $c : null;
	}

	/**
	 * The OAuth 1.0a Authorization header for an X request (HMAC-SHA1). A JSON body is not part of the signature. Only the signature leaves the site, never the secrets.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    Address without a query.
	 * @param array  $c      Keys: ck, cs, at, ts.
	 * @param array  $extra  Form or query parameters that must be signed.
	 * @param string $nonce  Fixed nonce (tests only).
	 * @param int    $time   Fixed time (tests only).
	 */
	public static function oauth_header( string $method, string $url, array $c, array $extra = array(), string $nonce = '', int $time = 0 ): string {
		$oauth = array(
			'oauth_consumer_key'     => (string) $c['ck'],
			'oauth_nonce'            => '' !== $nonce ? $nonce : wp_generate_password( 32, false ),
			'oauth_signature_method' => 'HMAC-SHA1',
			'oauth_timestamp'        => (string) ( $time > 0 ? $time : time() ),
			'oauth_token'            => (string) $c['at'],
			'oauth_version'          => '1.0',
		);
		$all = array();
		foreach ( array_merge( $extra, $oauth ) as $k => $v ) {
			$all[ rawurlencode( (string) $k ) ] = rawurlencode( (string) $v );
		}
		ksort( $all );
		$pairs = array();
		foreach ( $all as $k => $v ) {
			$pairs[] = $k . '=' . $v;
		}
		$base                     = strtoupper( $method ) . '&' . rawurlencode( $url ) . '&' . rawurlencode( implode( '&', $pairs ) );
		$key                      = rawurlencode( (string) $c['cs'] ) . '&' . rawurlencode( (string) $c['ts'] );
		$oauth['oauth_signature'] = base64_encode( hash_hmac( 'sha1', $base, $key, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- OAuth 1.0a signature encoding, not obfuscation.
		ksort( $oauth );
		$parts = array();
		foreach ( $oauth as $k => $v ) {
			$parts[] = rawurlencode( $k ) . '="' . rawurlencode( (string) $v ) . '"';
		}
		return 'OAuth ' . implode( ', ', $parts );
	}

	/**
	 * One signed call to the X API.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $url    Full address.
	 * @param string     $id     Account id.
	 * @param array|null $json   JSON body for a POST.
	 * @return array|\WP_Error Decoded JSON that holds "data".
	 */
	private static function x_request( string $method, string $url, string $id, ?array $json = null ) {
		$raw = Secrets::get( self::secret_id( $id ) );
		$j   = null === $raw ? null : json_decode( $raw, true );
		if ( is_array( $j ) && 2 === (int) ( $j['v'] ?? 0 ) ) {
			$bearer = SocialConnect::x_access_token( $id );
			if ( is_wp_error( $bearer ) ) {
				return $bearer;
			}
			$auth = 'Bearer ' . $bearer;
		} else {
			$c = self::x_creds( $id );
			if ( null === $c ) {
				return new \WP_Error( 'token', __( 'The saved keys cannot be read. Remove the account and add it again.', 'autopotamus' ) );
			}
			$auth = self::oauth_header( $method, $url, $c );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array( 'Authorization' => $auth ),
		);
		if ( null !== $json ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $json );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'http', Leads::cut( $res->get_error_message(), 160 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'json', __( 'X sent an answer that could not be read.', 'autopotamus' ) );
		}
		if ( ! isset( $data['data'] ) ) {
			return new \WP_Error( 'api', Leads::cut( sanitize_text_field( (string) ( $data['detail'] ?? $data['title'] ?? 'X refused the request.' ) ), 180 ) );
		}
		return $data;
	}

	/**
	 * Posts that fall in a month: published ones by their published time, the others by the time they are planned for. Times are UTC.
	 *
	 * @param string $from First moment (UTC, Y-m-d H:i:s).
	 * @param string $to   First moment after the month.
	 * @return array<int,array>
	 */
	public static function month_posts( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, account_id, content, status, scheduled_at, published_at FROM %i WHERE (status = 'published' AND published_at >= %s AND published_at < %s) OR (status <> 'published' AND scheduled_at >= %s AND scheduled_at < %s) ORDER BY COALESCE(published_at, scheduled_at) ASC LIMIT 500", Db::table( 'social' ), $from, $to, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Posts published and posts that failed in the last N days, for each account.
	 *
	 * @param int $days Period.
	 * @return array<string,array{published:int,failed:int}> Account id => counts.
	 */
	public static function stats( int $days ): array {
		global $wpdb;
		$since = Leads::since( $days );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT account_id, status, COUNT(*) AS c FROM %i WHERE (status = 'published' AND published_at >= %s) OR (status = 'failed' AND updated_at >= %s) GROUP BY account_id, status", Db::table( 'social' ), $since, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$acc = (string) $row['account_id'];
			if ( ! isset( $out[ $acc ] ) ) {
				$out[ $acc ] = array( 'published' => 0, 'failed' => 0 );
			}
			$out[ $acc ][ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Sign-ups in the last N days whose first visit carried the link tags Autopotamus adds to social posts.
	 *
	 * @param int $days Period.
	 * @return array<string,int> Network key => sign-ups.
	 */
	public static function visitor_leads( int $days ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT utm_source, COUNT(*) AS c FROM %i WHERE created_at >= %s AND utm_medium = 'social' AND utm_source IN ('facebook','instagram','x') GROUP BY utm_source", Db::table( 'leads' ), Leads::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['utm_source'] ] = (int) $row['c'];
		}
		return $out;
	}
}
