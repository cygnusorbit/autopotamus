<?php
/**
 * ZapPopPop: reads its saved sign-ups and view counts, and counts popup views per article. Nothing of ZapPopPop's is changed.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ZapPopPop {

	/** What ZapPopPop saves about a sign-up (its keys carry a leading underscore) that an import brings along. */
	public const RECORD = array( 'post_id', 'utm_source', 'utm_medium', 'utm_campaign', 'device', 'consent_text', 'consent_at' );

	/**
	 * Count views per article. ZapPopPop fires this only for views its own tracking settings allow.
	 */
	public static function init(): void {
		add_action( 'zappoppop_impression_recorded', array( self::class, 'count_view' ), 10, 2 );
	}

	/**
	 * Whether ZapPopPop's tables exist here.
	 */
	public static function available(): bool {
		return self::has_table( 'zappoppop_submissions' ) && self::has_table( 'zappoppop_items' );
	}

	/**
	 * Whether a table with this short name exists.
	 *
	 * @param string $name Name without the site prefix.
	 */
	private static function has_table( string $name ): bool {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the table list.
	}

	/**
	 * Popups that are not in the bin, with the number of saved sign-ups.
	 *
	 * @return array<int,array{uid:string,title:string,views:int,signups:int}>
	 */
	public static function popups(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.uid, i.title, i.impressions, COUNT(s.id) AS c FROM %i i LEFT JOIN %i s ON s.popup_uid = i.uid WHERE i.status <> %s GROUP BY i.uid, i.title, i.impressions ORDER BY i.title ASC', $wpdb->prefix . 'zappoppop_items', $wpdb->prefix . 'zappoppop_submissions', 'trash' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array( 'uid' => (string) $row['uid'], 'title' => (string) $row['title'], 'views' => (int) $row['impressions'], 'signups' => (int) $row['c'] );
		}
		return $out;
	}

	/**
	 * Saved sign-ups as import rows, confirmed and newest first, at most Transfer::MAX_ROWS.
	 *
	 * @param string $uid    Popup, or '' for all.
	 * @param string $status confirmed, pending or '' for both.
	 * @return array{rows:array<int,array<string,string>>,anonymized:int,more:bool}
	 */
	public static function signup_rows( string $uid, string $status ): array {
		global $wpdb;
		$status = in_array( $status, array( 'confirmed', 'pending' ), true ) ? $status : '';
		$found  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
			$wpdb->prepare(
				'SELECT email, popup_uid, fields_data, status FROM %i WHERE ( %s = %s OR popup_uid = %s ) AND ( %s = %s OR status = %s ) ORDER BY ( status = %s ) DESC, id DESC LIMIT %d',
				$wpdb->prefix . 'zappoppop_submissions',
				$uid,
				'',
				$uid,
				$status,
				'',
				$status,
				'confirmed',
				Transfer::MAX_ROWS + 1
			),
			ARRAY_A
		);
		$found  = is_array( $found ) ? $found : array();
		$out    = array( 'rows' => array(), 'anonymized' => 0, 'more' => count( $found ) > Transfer::MAX_ROWS );
		$popups = array();
		foreach ( array_slice( $found, 0, Transfer::MAX_ROWS ) as $submission ) {
			$popup = (string) ( $submission['popup_uid'] ?? '' );
			if ( ! isset( $popups[ $popup ] ) ) {
				$form             = FormMatch::get( 'zappoppop:' . sanitize_key( $popup ) );
				$popups[ $popup ] = array( (array) ( $form['map'] ?? array() ), self::date_formats( $popup ) );
			}
			$row = self::to_row( $submission, $popups[ $popup ][0], $popups[ $popup ][1] );
			if ( null === $row ) {
				++$out['anonymized'];
				continue;
			}
			$out['rows'][] = $row;
		}
		return $out;
	}

	/**
	 * One saved sign-up as an import row, or null when it was anonymized. Of the keys starting with _ only those in RECORD come along; IP and other technical values and file paths stay behind.
	 *
	 * @param array $submission Columns email, status, fields_data.
	 * @param array $map        Form Matching of its popup: popup field key to name, a field slug or _skip. Fields not in it keep their own name.
	 * @param array $dates      Date fields of its popup: field key to display format.
	 * @return array<string,string>|null
	 */
	public static function to_row( array $submission, array $map = array(), array $dates = array() ): ?array {
		$email = (string) ( $submission['email'] ?? '' );
		if ( preg_match( '/^anonymized_\d+@privacy\.local$/', $email ) ) {
			return null;
		}
		$data = json_decode( (string) ( $submission['fields_data'] ?? '' ), true );
		$data = is_array( $data ) ? $data : array();
		$row     = array();
		$matched = array();
		$names   = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key || '_' === $key[0] || '_path' === substr( $key, -5 ) ) {
				continue;
			}
			$value = implode( ', ', array_filter( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), 'strlen' ) );
			$field = sanitize_key( $key );
			if ( isset( $dates[ $field ] ) ) {
				$value = self::iso_date( $value, $dates[ $field ] );
			}
			if ( ! isset( $map[ $field ] ) ) {
				$row[ Transfer::head( $key ) ] = $value;
			} elseif ( 'name' === $map[ $field ] ) {
				$names[] = $value;
			} elseif ( '_skip' !== $map[ $field ] ) {
				$matched[ $map[ $field ] ] = $value;
			}
		}
		// The owner's matching wins over a field that only happens to carry the same name.
		$row   = array_merge( $row, $matched );
		$names = array_unique( array_filter( $names, 'strlen' ) );
		if ( $names ) {
			$row['name'] = implode( ' ', $names );
		}
		foreach ( array( '_name' => 'name', '_phone' => 'phone' ) as $from => $to ) {
			if ( ! empty( $data[ $from ] ) && is_scalar( $data[ $from ] ) ) {
				$row[ $to ] = (string) $data[ $from ];
			}
		}
		foreach ( self::RECORD as $key ) {
			if ( ! empty( $data[ '_' . $key ] ) && is_scalar( $data[ '_' . $key ] ) ) {
				$row[ '_zpp_' . $key ] = (string) $data[ '_' . $key ];
			}
		}
		$row['email']       = $email;
		$row['_zpp_status'] = (string) ( $submission['status'] ?? '' );
		return $row;
	}

	/**
	 * The date fields of a saved popup with the format each one shows: field key to format.
	 *
	 * @param string $uid Popup.
	 * @return array<string,string>
	 */
	private static function date_formats( string $uid ): array {
		global $wpdb;
		$config = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM %i WHERE uid = %s', $wpdb->prefix . 'zappoppop_items', $uid ) ), true ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
		$out    = array();
		$walk   = static function ( $node ) use ( &$walk, &$out ): void {
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( isset( $node['type'] ) && is_string( $node['type'] ) && 'date' === strtolower( trim( $node['type'] ) ) ) {
				$name = ! empty( $node['fieldName'] ) ? $node['fieldName'] : ( ! empty( $node['token'] ) ? $node['token'] : 'date' );
				$out += array( sanitize_key( (string) $name ) => isset( $node['dateFormat'] ) && is_string( $node['dateFormat'] ) ? $node['dateFormat'] : 'YYYY-MM-DD' );
			}
			foreach ( $node as $child ) {
				$walk( $child );
			}
		};
		$walk( $config );
		return $out;
	}

	/**
	 * A date typed in the popup's format as YYYY-MM-DD. Anything else comes back unchanged.
	 *
	 * @param string $value  Typed text.
	 * @param string $format DD/MM/YYYY, MM/DD/YYYY or YYYY-MM-DD.
	 */
	public static function iso_date( string $value, string $format ): string {
		if ( ! in_array( $format, array( 'DD/MM/YYYY', 'MM/DD/YYYY' ), true ) || ! preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim( $value ), $m ) ) {
			return $value;
		}
		list( $day, $month ) = 'DD/MM/YYYY' === $format ? array( (int) $m[1], (int) $m[2] ) : array( (int) $m[2], (int) $m[1] );
		return checkdate( $month, $day, (int) $m[3] ) ? sprintf( '%04d-%02d-%02d', (int) $m[3], $month, $day ) : $value;
	}

	/**
	 * The published post a view happened on, or 0. A post ID sent by ZapPopPop wins; otherwise the referring page of this site.
	 *
	 * @param array  $context Second argument of the ZapPopPop action, empty in current versions.
	 * @param string $referer Referring address.
	 */
	public static function post_from( array $context, string $referer ): int {
		$id = absint( $context['post_id'] ?? 0 );
		if ( 0 === $id && '' !== $referer && wp_parse_url( $referer, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$id = (int) url_to_postid( $referer );
		}
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * Add one view to today's count. Only a day, a popup and a post are stored, nothing about the visitor.
	 *
	 * @param string $uid     Popup.
	 * @param mixed  $context Optional details from ZapPopPop.
	 */
	public static function count_view( $uid, $context = array() ): void {
		global $wpdb;
		$uid = sanitize_key( (string) $uid );
		if ( '' === $uid ) {
			return;
		}
		$post_id = self::post_from( is_array( $context ) ? $context : array(), (string) wp_get_referer() );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, popup_uid, post_id, views) VALUES (%s, %s, %d, 1) ON DUPLICATE KEY UPDATE views = views + 1', Db::table( 'popup_views' ), wp_date( 'Y-m-d' ), $uid, $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own counter table.
	}

	/**
	 * Sign-ups as a share of views in percent, or null without views.
	 *
	 * @param int $signups Sign-ups.
	 * @param int $views   Views.
	 */
	public static function rate( int $signups, int $views ): ?float {
		return $views > 0 ? round( 100 * $signups / $views, 1 ) : null;
	}

	/**
	 * Results for Leads Analytics. Views of a period come from ZapPopPop Pro's daily table; without it views and rate are all time.
	 *
	 * @param int $days 7, 30 or 90.
	 * @return array{by_day:bool,popups:array<int,array>,articles:array<int,array>}
	 */
	public static function results( int $days ): array {
		global $wpdb;
		$from   = wp_date( 'Y-m-d', time() - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS );
		$subs   = $wpdb->prefix . 'zappoppop_submissions';
		$by_day = self::has_table( 'zappoppop_daily' );
		$signed = $wpdb->get_results( $wpdb->prepare( 'SELECT popup_uid, COUNT(*) AS n, SUM(status = %s) AS ok FROM %i WHERE created_at >= %s GROUP BY popup_uid', 'confirmed', $subs, $from . ' 00:00:00' ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
		$viewed = $by_day ? $wpdb->get_results( $wpdb->prepare( 'SELECT popup_uid, SUM(impressions) AS n FROM %i WHERE stat_date >= %s GROUP BY popup_uid', $wpdb->prefix . 'zappoppop_daily', $from ), OBJECT_K ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
		$popups = array();
		foreach ( self::popups() as $popup ) {
			$signups = (int) ( $signed[ $popup['uid'] ]->n ?? 0 );
			$views   = $by_day ? (int) ( $viewed[ $popup['uid'] ]->n ?? 0 ) : $popup['views'];
			$popups[] = array(
				'title'     => $popup['title'],
				'views'     => $views,
				'signups'   => $signups,
				'confirmed' => (int) ( $signed[ $popup['uid'] ]->ok ?? 0 ),
				'rate'      => self::rate( $by_day ? $signups : $popup['signups'], $views ),
			);
		}
		return array( 'by_day' => $by_day, 'popups' => $popups, 'articles' => self::articles( $from ) );
	}

	/**
	 * Views and sign-ups per article since a day. Sign-ups are counted only when ZapPopPop saved the post ID (_post_id) with them, else null.
	 *
	 * @param string $from First day, Y-m-d.
	 * @return array<int,array{post_id:int,views:int,signups:int|null,rate:float|null}>
	 */
	private static function articles( string $from ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(views) AS n FROM %i WHERE day >= %s GROUP BY post_id ORDER BY n DESC LIMIT 10', Db::table( 'popup_views' ), $from ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$found = $wpdb->get_col( $wpdb->prepare( 'SELECT fields_data FROM %i WHERE created_at >= %s AND fields_data LIKE %s ORDER BY id DESC LIMIT %d', $wpdb->prefix . 'zappoppop_submissions', $from . ' 00:00:00', '%' . $wpdb->esc_like( '"_post_id"' ) . '%', Transfer::MAX_ROWS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read only, always current.
		$per = array();
		foreach ( is_array( $found ) ? $found : array() as $json ) {
			$data = json_decode( (string) $json, true );
			$id   = absint( is_array( $data ) ? ( $data['_post_id'] ?? 0 ) : 0 );
			$per[ $id ] = ( $per[ $id ] ?? 0 ) + 1;
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id      = (int) $row['post_id'];
			$signups = $per ? (int) ( $per[ $id ] ?? 0 ) : null;
			$out[]   = array( 'post_id' => $id, 'views' => (int) $row['n'], 'signups' => $signups, 'rate' => null === $signups ? null : self::rate( $signups, (int) $row['n'] ) );
		}
		return $out;
	}
}
