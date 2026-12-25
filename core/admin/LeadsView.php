<?php
/**
 * Leads inside the Lists screen: each list is a row that opens to show its leads; one popup views, adds, changes and deletes a lead.
 * Forms post to admin-post.php with a nonce and the admin capability. A lead added here has no consent time and starts as Pending. Nothing is sent.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\LeadFields;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Offers;
use Autopotamus\Core\Terms;

defined( 'ABSPATH' ) || exit;

final class LeadsView {

	public const ACTION   = 'autopotamus_contact';
	public const PER_PAGE = 25;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_menu', array( self::class, 'redirect_old' ), 99 );
	}

	/**
	 * Saved links to the removed Lead Inbox and Contacts screens open Lists. Runs before WordPress checks the page address.
	 */
	public static function redirect_old(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		if ( in_array( $page, array( Menu::page_slug( 'leads_inbox' ), Menu::page_slug( 'leads_contacts' ) ), true ) && Caps::can( 'admin' ) ) {
			wp_safe_redirect( self::url( 'all' ) );
			exit;
		}
	}

	/**
	 * Address of the Lists screen with one row open.
	 *
	 * @param string $open    all, none, a list or tag id, or empty.
	 * @param array  $filters q, sub, status.
	 */
	public static function url( string $open = '', array $filters = array() ): string {
		$args = array_filter( array( 'open' => $open ) + $filters );
		return ( $args ? add_query_arg( $args, Menu::url( 'leads_lists' ) ) : Menu::url( 'leads_lists' ) );
	}

	/**
	 * The open row and the filters from a request.
	 *
	 * @param array $from $_GET or $_POST.
	 * @return array{0:string,1:array}
	 */
	private static function state( array $from ): array {
		$open = isset( $from['open'] ) ? sanitize_key( wp_unslash( $from['open'] ) ) : '';
		$open = 'all' === $open || 'none' === $open || ( ctype_digit( $open ) && (int) $open > 0 ) ? $open : '';
		$sub  = isset( $from['sub'] ) ? sanitize_key( wp_unslash( $from['sub'] ) ) : '';
		$st   = isset( $from['status'] ) ? sanitize_key( wp_unslash( $from['status'] ) ) : '';
		return array(
			$open,
			array(
				'q'      => isset( $from['q'] ) ? sanitize_text_field( wp_unslash( $from['q'] ) ) : '',
				'sub'    => isset( Leads::sub_statuses()[ $sub ] ) ? $sub : '',
				'status' => isset( Leads::statuses()[ $st ] ) ? $st : '',
			),
		);
	}

	/**
	 * Add or change a lead, or delete one, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		// The open row and filters travel as hidden fields so the person comes back to the same place.
		$back = isset( $_POST['back'] ) && is_array( $_POST['back'] ) ? self::url( ...self::state( $_POST['back'] ) ) : self::url(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in state().
		if ( 'delete' === $op ) {
			$gone = Leads::delete( $id );
			Notices::flash( $gone ? 'success' : 'error', $gone ? __( 'Lead deleted.', 'autopotamus' ) : __( 'That lead no longer exists.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$sub    = isset( $_POST['sub_status'] ) ? sanitize_key( wp_unslash( $_POST['sub_status'] ) ) : '';
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new';
		$notes  = isset( $_POST['notes'] ) ? (string) wp_unslash( $_POST['notes'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Leads::save.
		$lists  = isset( $_POST['lists'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lists'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to a whole number.
		$tags   = isset( $_POST['tags'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['tags'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to a whole number.
		$fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in LeadFields::clean_values.
		if ( 0 === $id ) {
			$added = Leads::add(
				array(
					'email'        => isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '',
					'name'         => $name,
					'sub_status'   => isset( Leads::sub_statuses()[ $sub ] ) ? $sub : 'pending',
					'owner'        => true,
					'consent_text' => __( 'Added by the site owner (no sign-up form).', 'autopotamus' ),
				)
			);
			if ( is_wp_error( $added ) ) {
				Notices::flash( 'error', $added->get_error_message() );
				wp_safe_redirect( $back );
				exit;
			}
			$id = (int) $added;
		} elseif ( ! Leads::update_contact( $id, $name, $sub ) ) {
			Notices::flash( 'error', __( 'The lead could not be saved. Check that it still exists.', 'autopotamus' ) );
			wp_safe_redirect( $back );
			exit;
		}
		Leads::save( $id, $status, $notes );
		Terms::set_for_lead( $id, 'list', $lists );
		Terms::set_for_lead( $id, 'tag', $tags );
		Leads::set_fields( $id, LeadFields::clean_values( is_array( $fields ) ? $fields : array() ) );
		Notices::flash( 'success', __( 'Lead saved.', 'autopotamus' ) );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The Lists screen.
	 */
	public static function render(): void {
		list( $open, $filters ) = self::state( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		if ( '' === $open && array_filter( $filters ) ) {
			$open = 'all';
		}
		$lists = Terms::all( 'list' );
		$tag   = ctype_digit( $open ) ? Terms::get( (int) $open ) : null;
		$tag   = $tag && 'tag' === $tag['kind'] ? $tag : null;

		echo '<p class="ap-muted">' . esc_html__( 'A list groups leads by purpose, for example "Weekly tips". Click a row to see its leads.', 'autopotamus' ) . '</p>';
		self::search( $open, $filters );

		echo '<div class="ap-card">';
		Ui::card_head(
			__( 'Lists', 'autopotamus' ),
			'',
			'info',
			'',
			TermsPage::opener( 'ap-lead-add', __( 'Add lead', 'autopotamus' ), 'button button-primary' ) . TermsPage::opener( 'ap-list-add', __( 'Add list', 'autopotamus' ) )
		);
		echo '<div class="ap-rows">';
		if ( $tag ) {
			/* translators: %s: tag name. */
			self::row( $open, $open, sprintf( __( 'Tag: %s', 'autopotamus' ), $tag['name'] ), '', array( 'term' => (int) $open ), $filters );
		}
		self::row( 'all', $open, __( 'All leads', 'autopotamus' ), '', array(), $filters );
		foreach ( $lists as $list ) {
			self::row( (string) $list['id'], $open, (string) $list['name'], (string) $list['description'], array( 'term' => (int) $list['id'] ), $filters, (int) $list['id'] );
		}
		self::row( 'none', $open, __( 'Not on a list', 'autopotamus' ), '', array( 'nolist' => 1 ), $filters );
		echo '</div></div>';

		self::dialog( null, $open, $filters );
		TermsPage::term_dialog( 'list', 'ap-list-add', __( 'Add list', 'autopotamus' ), __( 'Add list', 'autopotamus' ) );
		foreach ( $lists as $list ) {
			TermsPage::term_dialog( 'list', 'ap-list-edit-' . (int) $list['id'], __( 'Edit list', 'autopotamus' ), __( 'Save', 'autopotamus' ), $list );
		}
	}

	/**
	 * The search box and the two status filters (a GET form, so the address can be shared).
	 *
	 * @param string $open    Open row.
	 * @param array  $filters q, sub, status.
	 */
	private static function search( string $open, array $filters ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-card ap-fieldrow">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'leads_lists' ) ) . '" />';
		if ( '' !== $open ) {
			echo '<input type="hidden" name="open" value="' . esc_attr( $open ) . '" />';
		}
		echo '<p><label for="ap-lead-q">' . esc_html__( 'Search by email or name', 'autopotamus' ) . '</label><br /><input type="search" id="ap-lead-q" name="q" value="' . esc_attr( $filters['q'] ) . '" /></p>';
		self::select( 'ap-filter-sub', 'sub', __( 'Email status', 'autopotamus' ), array( '' => __( 'Any email status', 'autopotamus' ) ) + Leads::sub_statuses(), $filters['sub'] );
		self::select( 'ap-filter-status', 'status', __( 'Follow-up', 'autopotamus' ), array( '' => __( 'Any follow-up', 'autopotamus' ) ) + Leads::statuses(), $filters['status'] );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Search', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * A labelled drop-down.
	 *
	 * @param string $id      Element id.
	 * @param string $name    Field name.
	 * @param string $label   Label.
	 * @param array  $options value => text.
	 * @param string $current Chosen value.
	 */
	private static function select( string $id, string $name, string $label, array $options, string $current ): void {
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br /><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( (string) $text ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * One row, with its leads below when it is open.
	 *
	 * @param string $key         Row key: all, none or a term id.
	 * @param string $open        Open row.
	 * @param string $name        Row name.
	 * @param string $description Row description.
	 * @param array  $scope       Which leads belong to the row.
	 * @param array  $filters     q, sub, status.
	 * @param int    $list_id     A real list gets Edit and Delete.
	 */
	private static function row( string $key, string $open, string $name, string $description, array $scope, array $filters, int $list_id = 0 ): void {
		$is_open = $key === $open;
		$query   = $scope + array_filter( $filters );
		$total   = Leads::total( $query );
		echo '<div class="ap-row" data-ap-row="1"><div class="ap-row__head">';
		echo '<a class="ap-row__name" data-ap-row-link="1" aria-expanded="' . ( $is_open ? 'true' : 'false' ) . '" href="' . esc_url( self::url( $is_open ? '' : $key, $is_open ? array() : $filters ) ) . '">';
		echo '<span class="dashicons dashicons-arrow-' . ( $is_open ? 'down' : 'right' ) . '-alt2" aria-hidden="true"></span>' . esc_html( $name ) . '</a>';
		if ( '' !== $description ) {
			echo '<span class="ap-muted">' . esc_html( $description ) . '</span>';
		}
		echo '<span class="ap-row__count">' . esc_html( number_format_i18n( $total ) ) . '</span>';
		if ( $list_id > 0 ) {
			echo '<div class="ap-btnrow">' . TermsPage::opener( 'ap-list-edit-' . $list_id, __( 'Edit', 'autopotamus' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in opener().
			TermsPage::delete_form( 'list', $list_id );
			echo '</div>';
		}
		echo '</div>';
		if ( $is_open ) {
			echo '<div class="ap-row__body">';
			self::table( $key, $query, $total, $filters );
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * The leads of the open row, their popups and the page links.
	 *
	 * @param string $open    Open row.
	 * @param array  $query   Filters for Leads.
	 * @param int    $total   Number of matching leads.
	 * @param array  $filters q, sub, status.
	 */
	private static function table( string $open, array $query, int $total, array $filters ): void {
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = isset( $_GET['paged'] ) ? max( 1, min( $pages, absint( wp_unslash( $_GET['paged'] ) ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$rows  = Leads::page( $query, $page, self::PER_PAGE );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No leads here.', 'autopotamus' ) . '</p>';
			return;
		}
		$badge = array( 'subscribed' => 'ok', 'pending' => 'warn', 'unsubscribed' => 'info', 'bounced' => 'bad', 'complained' => 'bad' );
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Lead', 'autopotamus' ), __( 'Email status', 'autopotamus' ), __( 'Follow-up', 'autopotamus' ), __( 'Added', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$sub = (string) $row['sub_status'];
			echo '<tr><td>' . esc_html( (string) $row['email'] ) . ( '' !== (string) $row['name'] ? '<br /><span class="ap-muted">' . esc_html( (string) $row['name'] ) . '</span>' : '' ) . '</td>';
			echo '<td><span class="ap-badge ap-badge--' . esc_attr( $badge[ $sub ] ?? 'info' ) . '">' . esc_html( (string) ( Leads::sub_statuses()[ $sub ] ?? $sub ) ) . '</span></td>';
			echo '<td>' . esc_html( (string) ( Leads::statuses()[ $row['status'] ] ?? $row['status'] ) ) . '</td>';
			echo '<td class="ap-nowrap">' . esc_html( mysql2date( get_option( 'date_format' ), get_date_from_gmt( (string) $row['created_at'] ) ) ) . '</td>';
			echo '<td>' . TermsPage::opener( 'ap-lead-' . (int) $row['id'], __( 'Open', 'autopotamus' ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in opener().
		}
		echo '</tbody></table>';
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', self::url( $open, $filters ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $pages,
					'type'      => 'plain',
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				)
			);
			echo '<p class="ap-pagination">' . wp_kses_post( (string) $links ) . '</p>';
		}
		foreach ( $rows as $row ) {
			self::dialog( $row, $open, $filters );
		}
	}

	/**
	 * The popup that adds a lead, or shows and changes one.
	 *
	 * @param array|null $row     Lead row, or null for a new lead.
	 * @param string     $open    Open row.
	 * @param array      $filters q, sub, status.
	 */
	private static function dialog( ?array $row, string $open, array $filters ): void {
		$id  = $row ? (int) $row['id'] : 0;
		$box = $row ? 'ap-lead-' . $id : 'ap-lead-add';
		TermsPage::dialog_open( $box, $row ? (string) $row['email'] : __( 'Add lead', 'autopotamus' ), self::ACTION );
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		foreach ( array( 'open' => $open ) + $filters as $key => $value ) {
			echo '<input type="hidden" name="back[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $value ) . '" />';
		}
		if ( ! $row ) {
			echo '<p><label for="' . esc_attr( $box ) . '-email">' . esc_html__( 'Email', 'autopotamus' ) . '</label><br /><input type="email" class="regular-text" id="' . esc_attr( $box ) . '-email" name="email" maxlength="' . esc_attr( (string) Leads::EMAIL_MAX ) . '" required autofocus /></p>';
		}
		echo '<p><label for="' . esc_attr( $box ) . '-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="' . esc_attr( $box ) . '-name" name="name" maxlength="' . esc_attr( (string) Leads::NAME_MAX ) . '" value="' . esc_attr( $row ? (string) $row['name'] : '' ) . '" /></p>';
		self::select( $box . '-sub', 'sub_status', __( 'Email status', 'autopotamus' ), Leads::sub_statuses(), $row ? (string) $row['sub_status'] : 'pending' );
		if ( ! $row ) {
			echo '<p class="ap-muted">' . esc_html__( 'Only set Subscribed when the person has agreed to get your emails.', 'autopotamus' ) . '</p>';
		}
		self::select( $box . '-status', 'status', __( 'Follow-up', 'autopotamus' ), Leads::statuses(), $row ? (string) $row['status'] : 'new' );
		foreach ( array( 'list' => array( 'lists', __( 'Lists', 'autopotamus' ) ), 'tag' => array( 'tags', __( 'Tags', 'autopotamus' ) ) ) as $kind => $info ) {
			$items = Terms::all( $kind );
			if ( ! $items ) {
				continue;
			}
			// A new lead starts on the list whose row is open.
			$chosen = $row ? Terms::ids_for_lead( $id, $kind ) : array( (int) $open );
			echo '<p><label for="' . esc_attr( $box . '-' . $info[0] ) . '">' . esc_html( $info[1] ) . '</label><br /><select id="' . esc_attr( $box . '-' . $info[0] ) . '" name="' . esc_attr( $info[0] ) . '[]" multiple="multiple" size="' . esc_attr( (string) min( 6, count( $items ) + 1 ) ) . '">';
			foreach ( $items as $item ) {
				echo '<option value="' . esc_attr( (string) $item['id'] ) . '"' . selected( in_array( (int) $item['id'], $chosen, true ), true, false ) . '>' . esc_html( $item['name'] ) . '</option>';
			}
			echo '</select></p>';
		}
		$values = $row ? Leads::fields( $row ) : array();
		foreach ( LeadFields::all() as $slug => $def ) {
			self::field_input( $box . '-field-' . $slug, $slug, $def, (string) ( $values[ $slug ] ?? '' ) );
		}
		echo '<p><label for="' . esc_attr( $box ) . '-notes">' . esc_html__( 'Notes for yourself', 'autopotamus' ) . '</label><br /><textarea id="' . esc_attr( $box ) . '-notes" name="notes" rows="3" maxlength="' . esc_attr( (string) Leads::NOTES_MAX ) . '" class="large-text">' . esc_textarea( $row ? (string) $row['notes'] : '' ) . '</textarea></p>';
		if ( $row ) {
			self::facts( $row );
		}
		// Delete comes after Save in the page, so the Enter key saves; the style puts it on the left.
		$delete = $row ? '<button type="submit" class="button ap-start" name="op" value="delete" formnovalidate onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this lead for good? This cannot be undone.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete lead', 'autopotamus' ) . '</button>' : '';
		TermsPage::dialog_close( 'save', $row ? __( 'Save', 'autopotamus' ) : __( 'Add lead', 'autopotamus' ), $delete );
	}

	/**
	 * Where a lead came from and what they agreed to.
	 *
	 * @param array $row Lead row.
	 */
	private static function facts( array $row ): void {
		$offer = (int) $row['offer_id'] > 0 ? Offers::get( (int) $row['offer_id'] ) : null;
		$facts = array(
			__( 'Added (your time)', 'autopotamus' )         => self::when( (string) $row['created_at'] ),
			__( 'Device', 'autopotamus' )                    => (string) $row['device'],
			__( 'Keyword', 'autopotamus' )                   => (string) $row['keyword'],
			__( 'Campaign', 'autopotamus' )                  => implode( ' / ', array_filter( array( (string) $row['utm_source'], (string) $row['utm_medium'], (string) $row['utm_campaign'] ) ) ),
			__( 'Offer', 'autopotamus' )                     => $offer ? (string) $offer['name'] : '',
			__( 'Consent wording', 'autopotamus' )           => (string) $row['consent_text'],
			__( 'Consent given (your time)', 'autopotamus' ) => self::when( (string) $row['consent_at'] ),
		);
		echo '<table class="ap-table ap-table--plain"><tbody>';
		foreach ( $facts as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . ( '' !== $value ? esc_html( $value ) : '<span class="ap-muted">-</span>' ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Article', 'autopotamus' ) . '</th><td>' . self::article( (int) $row['post_id'] ) . '</td></tr></tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside article().
	}

	/**
	 * The source article as a link, or a dash.
	 *
	 * @param int $post_id Post id.
	 */
	private static function article( int $post_id ): string {
		if ( $post_id <= 0 ) {
			return '<span class="ap-muted">-</span>';
		}
		if ( null === get_post( $post_id ) ) {
			return '<span class="ap-muted">' . esc_html__( '(deleted post)', 'autopotamus' ) . '</span>';
		}
		$title = get_the_title( $post_id );
		$title = '' !== $title ? $title : __( '(no title)', 'autopotamus' );
		$link  = get_edit_post_link( $post_id, 'raw' );
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	/**
	 * A stored UTC time shown in the site's time zone.
	 *
	 * @param string $utc Stored date-time.
	 */
	private static function when( string $utc ): string {
		$time = '' !== $utc ? strtotime( $utc . ' UTC' ) : false;
		return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '';
	}

	/**
	 * One custom field input.
	 *
	 * @param string $id    Element id, different in every popup.
	 * @param string $slug  Field slug.
	 * @param array  $def   Definition.
	 * @param string $value Saved value.
	 */
	private static function field_input( string $id, string $slug, array $def, string $value ): void {
		$name = 'fields[' . $slug . ']';
		if ( 'select' === $def['type'] ) {
			self::select( $id, $name, (string) $def['label'], array( '' => '' ) + array_combine( $def['options'], $def['options'] ), $value );
			return;
		}
		if ( 'radio' === $def['type'] ) {
			echo '<fieldset><legend>' . esc_html( $def['label'] ) . '</legend>';
			foreach ( $def['options'] as $option ) {
				echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $option ) . '"' . checked( $value, $option, false ) . ' /> ' . esc_html( $option ) . '</label> ';
			}
			echo '</fieldset>';
			return;
		}
		$type = 'number' === $def['type'] ? 'number' : ( 'date' === $def['type'] ? 'date' : 'text' );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $def['label'] ) . '</label><br /><input type="' . esc_attr( $type ) . '"' . ( 'number' === $type ? ' step="any"' : '' ) . ' class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" maxlength="' . esc_attr( (string) LeadFields::VALUE_MAX ) . '" value="' . esc_attr( $value ) . '" /></p>';
	}
}
