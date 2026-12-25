<?php
/**
 * Import and export of contacts: reads a CSV file or the WordPress users, checks every row, keeps the checked rows for one hour for the confirm step, and adds them.
 * Nothing is added before the owner confirms.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Transfer {

	public const MAX_ROWS  = 5000;
	public const MAX_BYTES = 2097152;

	/**
	 * Read a CSV file. Returns rows keyed by the cleaned header names, or a WP_Error: open, empty, email, rows.
	 *
	 * @param string $path Path of the PHP temporary file.
	 * @return array<int,array<string,string>>|\WP_Error
	 */
	public static function read_csv( string $path ) {
		$text = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the PHP upload temp file, not a URL.
		if ( false === $text || '' === trim( $text ) ) {
			return new \WP_Error( 'empty', __( 'The file is empty or cannot be read.', 'autopotamus' ) );
		}
		return self::parse_csv( $text );
	}

	/**
	 * Parse CSV text. The separator (comma, semicolon or tab) is taken from the first line.
	 *
	 * @param string $text CSV text.
	 * @return array<int,array<string,string>>|\WP_Error
	 */
	public static function parse_csv( string $text ) {
		$text  = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$lines = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		$first = (string) ( $lines[0] ?? '' );
		$sep   = ',';
		foreach ( array( ';', "\t" ) as $try ) {
			if ( substr_count( $first, $try ) > substr_count( $first, $sep ) ) {
				$sep = $try;
			}
		}
		$table = array();
		foreach ( $lines as $line ) {
			if ( '' !== trim( $line ) ) {
				$table[] = str_getcsv( $line, $sep, '"', '' );
			}
		}
		if ( count( $table ) < 2 ) {
			return new \WP_Error( 'empty', __( 'The file needs a header line and at least one lead.', 'autopotamus' ) );
		}
		if ( count( $table ) - 1 > self::MAX_ROWS ) {
			/* translators: %s: number of rows. */
			return new \WP_Error( 'rows', sprintf( __( 'The file has more than %s leads. Split it into smaller files.', 'autopotamus' ), number_format_i18n( self::MAX_ROWS ) ) );
		}
		$heads = array_map( array( self::class, 'head' ), array_shift( $table ) );
		if ( ! in_array( 'email', $heads, true ) ) {
			return new \WP_Error( 'email', __( 'No column called "email" was found in the first line.', 'autopotamus' ) );
		}
		$rows = array();
		foreach ( $table as $cells ) {
			$row = array();
			foreach ( $heads as $i => $head ) {
				if ( '' !== $head && ! isset( $row[ $head ] ) ) {
					$row[ $head ] = isset( $cells[ $i ] ) ? trim( (string) $cells[ $i ] ) : '';
				}
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * A header name made simple: lower case, words joined by an underscore. "E-mail" and "email address" mean email.
	 *
	 * @param string $head Header cell.
	 */
	public static function head( string $head ): string {
		$head = trim( strtolower( preg_replace( '/[^a-z0-9]+/i', '_', trim( $head ) ) ), '_' );
		return in_array( $head, array( 'e_mail', 'email_address', 'mail' ), true ) ? 'email' : $head;
	}

	/**
	 * The WordPress users as rows (email and name), most recent first.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function wp_user_rows(): array {
		$users = get_users( array( 'number' => self::MAX_ROWS, 'orderby' => 'registered', 'order' => 'DESC', 'fields' => array( 'user_email', 'display_name' ) ) );
		$rows  = array();
		foreach ( $users as $user ) {
			$rows[] = array( 'email' => (string) $user->user_email, 'name' => (string) $user->display_name );
		}
		return $rows;
	}

	/**
	 * Is this a made-up address (example.com and friends, localhost, .test, .invalid)?
	 *
	 * @param string $email Cleaned address.
	 */
	public static function is_test_email( string $email ): bool {
		$domain = substr( strrchr( $email, '@' ) ?: '', 1 );
		if ( in_array( $domain, array( 'example.com', 'example.org', 'example.net', 'test.com', 'localhost' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/\.(test|invalid|localhost|example|local)$/', $domain );
	}

	/**
	 * Check rows. Returns the good rows and a count of each kind of skipped row.
	 *
	 * @param array<int,array<string,string>> $rows      Rows from read_csv or wp_user_rows.
	 * @param bool                            $skip_test Skip made-up addresses.
	 * @return array{valid:array<int,array>,counts:array<string,int>}
	 */
	public static function check( array $rows, bool $skip_test ): array {
		$counts = array( 'total' => count( $rows ), 'invalid' => 0, 'test' => 0, 'repeated' => 0, 'existing' => 0, 'valid' => 0 );
		$seen   = array();
		$clean  = array();
		$listed = array();
		$defs   = LeadFields::all();
		foreach ( $rows as $row ) {
			$email = Leads::clean_email( (string) ( $row['email'] ?? '' ) );
			if ( '' === $email ) {
				++$counts['invalid'];
				continue;
			}
			if ( $skip_test && self::is_test_email( $email ) ) {
				++$counts['test'];
				continue;
			}
			if ( isset( $seen[ $email ] ) ) {
				++$counts['repeated'];
				continue;
			}
			$seen[ $email ] = true;
			$name           = trim( (string) ( $row['name'] ?? '' ) );
			if ( '' === $name ) {
				$name = trim( (string) ( $row['first_name'] ?? '' ) . ' ' . (string) ( $row['last_name'] ?? '' ) );
			}
			$raw = array();
			foreach ( $defs as $slug => $def ) {
				foreach ( array( $slug, self::head( $def['label'] ) ) as $key ) {
					if ( isset( $row[ $key ] ) && '' !== $row[ $key ] ) {
						$raw[ $slug ] = $row[ $key ];
						break;
					}
				}
			}
			$item    = array( 'email' => $email, 'name' => Leads::cut( sanitize_text_field( $name ), Leads::NAME_MAX ), 'fields' => LeadFields::clean_values( $raw ), 'pending' => 'pending' === ( $row['_zpp_status'] ?? '' ) );
			foreach ( ZapPopPop::RECORD as $key ) {
				if ( isset( $row[ '_zpp_' . $key ] ) ) {
					$item['record'][ $key ] = $row[ '_zpp_' . $key ];
				}
			}
			$clean[] = $item;
		}
		$existing = Leads::existing_emails( wp_list_pluck( $clean, 'email' ) );
		$valid    = array();
		foreach ( $clean as $item ) {
			if ( isset( $existing[ $item['email'] ] ) ) {
				++$counts['existing'];
				$listed[] = $item;
			} else {
				$valid[] = $item;
			}
		}
		$counts['valid'] = count( $valid );
		return array( 'valid' => $valid, 'counts' => $counts, 'listed' => $listed );
	}

	/**
	 * Keep the checked rows for the confirm step (one hour, for this user only).
	 *
	 * @param array $valid  Good rows.
	 * @param array $counts Counts from check().
	 * @param string $source csv, users or zappoppop.
	 * @param array  $listed Rows whose address is on the list already.
	 */
	public static function stage( array $valid, array $counts, string $source, array $listed = array() ): void {
		set_transient( self::key(), array( 'valid' => $valid, 'counts' => $counts, 'source' => $source, 'listed' => $listed ), HOUR_IN_SECONDS );
	}

	/**
	 * The staged import, or null.
	 *
	 * @return array{valid:array,counts:array,source:string}|null
	 */
	public static function staged(): ?array {
		$data = get_transient( self::key() );
		return is_array( $data ) && isset( $data['valid'], $data['counts'] ) && is_array( $data['valid'] ) ? $data : null;
	}

	/**
	 * Forget the staged import.
	 */
	public static function clear(): void {
		delete_transient( self::key() );
	}

	/**
	 * Add the staged rows. Returns counts: added, skipped (appeared on the list since the check), failed, listed (known contacts put in the chosen list or tag; ZapPopPop only).
	 *
	 * @param string $sub_status Status for every imported contact (pending or subscribed).
	 * @param int    $list_id    List to put them in, or 0.
	 * @param int    $tag_id     Tag to put them in, or 0.
	 * @return array{added:int,skipped:int,failed:int,listed:int}
	 */
	public static function run( string $sub_status, int $list_id, int $tag_id ): array {
		$out    = array( 'added' => 0, 'skipped' => 0, 'failed' => 0, 'listed' => 0 );
		$staged = self::staged();
		if ( null === $staged ) {
			return $out;
		}
		$sub_status = in_array( $sub_status, array( 'pending', 'subscribed' ), true ) ? $sub_status : 'pending';
		$label      = sprintf(
			/* translators: 1: date, 2: where the contacts came from. */
			__( 'Imported by the site owner on %1$s (%2$s). No sign-up form.', 'autopotamus' ),
			gmdate( 'Y-m-d' ),
			'users' === $staged['source'] ? __( 'WordPress users', 'autopotamus' ) : ( 'zappoppop' === $staged['source'] ? __( 'ZapPopPop sign-ups', 'autopotamus' ) : __( 'CSV file', 'autopotamus' ) )
		);
		foreach ( $staged['valid'] as $item ) {
			$data   = array( 'email' => $item['email'], 'name' => $item['name'], 'sub_status' => empty( $item['pending'] ) ? $sub_status : 'pending', 'owner' => true, 'consent_text' => $label );
			$record = $item['record'] ?? array();
			if ( $record ) {
				$data = array_merge( $data, Leads::source_post( absint( $record['post_id'] ?? 0 ) ), array_intersect_key( $record, array_flip( array( 'utm_source', 'utm_medium', 'utm_campaign', 'device' ) ) ) );
			}
			// A consent counts only with both its wording and its time.
			if ( ! empty( $record['consent_text'] ) && '' !== Leads::utc_time( (string) ( $record['consent_at'] ?? '' ) ) ) {
				$data['consent_text'] = $record['consent_text'];
				$data['consent_at']   = $record['consent_at'];
			}
			$res = Leads::add( $data );
			if ( is_wp_error( $res ) ) {
				'exists' === $res->get_error_code() ? ++$out['skipped'] : ++$out['failed'];
				continue;
			}
			$id = (int) $res;
			if ( $list_id > 0 ) {
				Terms::set_for_lead( $id, 'list', array( $list_id ) );
			}
			if ( $tag_id > 0 ) {
				Terms::set_for_lead( $id, 'tag', array( $tag_id ) );
			}
			if ( ! empty( $item['fields'] ) ) {
				Leads::set_fields( $id, $item['fields'] );
			}
			++$out['added'];
		}
		if ( 'zappoppop' === $staged['source'] && ( $list_id > 0 || $tag_id > 0 ) ) {
			foreach ( $staged['listed'] ?? array() as $item ) {
				$lead = Leads::find_by_email( $item['email'] );
				if ( null === $lead ) {
					continue;
				}
				$id = (int) $lead['id'];
				if ( $list_id > 0 ) {
					Terms::set_for_lead( $id, 'list', array_merge( Terms::ids_for_lead( $id, 'list' ), array( $list_id ) ) );
				}
				if ( $tag_id > 0 ) {
					Terms::set_for_lead( $id, 'tag', array_merge( Terms::ids_for_lead( $id, 'tag' ), array( $tag_id ) ) );
				}
				++$out['listed'];
			}
		}
		self::clear();
		return $out;
	}

	/**
	 * Make a cell safe for spreadsheet programs: a cell that starts with = + - @ or a control character gets an apostrophe in front.
	 *
	 * @param string $value Cell text.
	 */
	public static function safe_cell( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * Header line of the export.
	 *
	 * @return string[]
	 */
	public static function export_head(): array {
		$head = array( 'email', 'name', 'status', 'lists', 'tags', 'added_utc', 'consent_text', 'consent_utc', 'source_post', 'keyword', 'utm_source', 'utm_medium', 'utm_campaign' );
		foreach ( LeadFields::all() as $def ) {
			$head[] = $def['label'];
		}
		return $head;
	}

	/**
	 * One export line for a contact row.
	 *
	 * @param array $row    Contact row.
	 * @param array $lists  List names.
	 * @param array $tags   Tag names.
	 * @return string[]
	 */
	public static function export_line( array $row, array $lists, array $tags ): array {
		$values = Leads::fields( $row );
		$line   = array( (string) $row['email'], (string) $row['name'], (string) $row['sub_status'], implode( '; ', $lists ), implode( '; ', $tags ), (string) $row['created_at'], (string) $row['consent_text'], (string) ( $row['consent_at'] ?? '' ), (string) $row['post_id'], (string) $row['keyword'], (string) $row['utm_source'], (string) $row['utm_medium'], (string) $row['utm_campaign'] );
		foreach ( array_keys( LeadFields::all() ) as $slug ) {
			$line[] = (string) ( $values[ $slug ] ?? '' );
		}
		return array_map( array( self::class, 'safe_cell' ), $line );
	}

	/**
	 * Transient name for this user.
	 */
	private static function key(): string {
		return 'autopotamus_import_' . get_current_user_id();
	}
}
