<?php
/**
 * Contacts: everyone who is on the list, by subscription status, with lists, tags and custom fields. Forms post to admin-post.php with a nonce and the admin capability.
 * A contact added here has no consent time and starts as Pending. Nothing is sent.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\LeadFields;
use Autopotamus\Core\Leads;
use Autopotamus\Core\Terms;

defined( 'ABSPATH' ) || exit;

final class ContactsPage {

	public const ACTION   = 'autopotamus_contact';
	public const PER_PAGE = 25;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Add or change a contact, or delete one, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( 'delete' === $op ) {
			$gone = Leads::delete( $id );
			Notices::flash( $gone ? 'success' : 'error', $gone ? __( 'Contact deleted.', 'autopotamus' ) : __( 'The contact could not be deleted.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'leads_contacts' ) );
			exit;
		}
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$sub    = isset( $_POST['sub_status'] ) ? sanitize_key( wp_unslash( $_POST['sub_status'] ) ) : '';
		$lists  = isset( $_POST['lists'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['lists'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to a whole number.
		$tags   = isset( $_POST['tags'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['tags'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to a whole number.
		$fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in LeadFields::clean_values.
		if ( 0 === $id ) {
			$email = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
			$added = Leads::add(
				array(
					'email'        => $email,
					'name'         => $name,
					'sub_status'   => isset( Leads::sub_statuses()[ $sub ] ) ? $sub : 'pending',
					'owner'        => true,
					'consent_text' => __( 'Added by the site owner (no sign-up form).', 'autopotamus' ),
				)
			);
			if ( is_wp_error( $added ) ) {
				Notices::flash( 'error', $added->get_error_message() );
				wp_safe_redirect( add_query_arg( 'add', '1', Menu::url( 'leads_contacts' ) ) );
				exit;
			}
			$id = (int) $added;
		} elseif ( ! Leads::update_contact( $id, $name, $sub ) ) {
			Notices::flash( 'error', __( 'The contact could not be saved. Check that it still exists.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'leads_contacts' ) );
			exit;
		}
		Terms::set_for_lead( $id, 'list', $lists );
		Terms::set_for_lead( $id, 'tag', $tags );
		Leads::set_fields( $id, LeadFields::clean_values( is_array( $fields ) ? $fields : array() ) );
		Notices::flash( 'success', __( 'Contact saved.', 'autopotamus' ) );
		wp_safe_redirect( add_query_arg( 'contact', (string) $id, Menu::url( 'leads_contacts' ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$id  = isset( $_GET['contact'] ) ? absint( wp_unslash( $_GET['contact'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row = $id > 0 ? Leads::get( $id ) : null;
		if ( $row ) {
			self::form( $row );
		} elseif ( isset( $_GET['add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
			self::form( null );
		} else {
			echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'add', '1', Menu::url( 'leads_contacts' ) ) ) . '">' . esc_html__( 'Add contact', 'autopotamus' ) . '</a></p>';
		}
		$sub  = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$sub  = isset( Leads::sub_statuses()[ $sub ] ) ? $sub : '';
		$term = isset( $_GET['term'] ) ? absint( wp_unslash( $_GET['term'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$counts = Leads::sub_counts();
		$keep   = array( 'term' => $term, 'q' => $q );
		/* translators: %s: number of contacts. */
		$tabs = array( '' => array( sprintf( __( 'All (%s)', 'autopotamus' ), number_format_i18n( array_sum( $counts ) ) ), add_query_arg( array_filter( $keep ), Menu::url( 'leads_contacts' ) ) ) );
		foreach ( Leads::sub_statuses() as $key => $label ) {
			/* translators: 1: status, 2: number of contacts. */
			$tabs[ $key ] = array( sprintf( __( '%1$s (%2$s)', 'autopotamus' ), $label, number_format_i18n( (int) ( $counts[ $key ] ?? 0 ) ) ), add_query_arg( array_filter( array_merge( $keep, array( 'sub' => $key ) ) ), Menu::url( 'leads_contacts' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			$sub,
			static function () use ( $sub, $term, $q ): void {
				self::search( $sub, $term, $q );
				self::table( $sub, $term, $q );
			},
			__( 'Subscription statuses', 'autopotamus' )
		);
	}

	/**
	 * The search box with a list or tag choice (a GET form).
	 *
	 * @param string $sub  Chosen status.
	 * @param int    $term Chosen list or tag.
	 * @param string $q    Search text.
	 */
	private static function search( string $sub, int $term, string $q ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-card">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'leads_contacts' ) ) . '" />';
		if ( '' !== $sub ) {
			echo '<input type="hidden" name="sub" value="' . esc_attr( $sub ) . '" />';
		}
		echo '<p><label for="ap-contact-q">' . esc_html__( 'Search by email or name', 'autopotamus' ) . '</label><br /><input type="search" class="regular-text" id="ap-contact-q" name="q" value="' . esc_attr( $q ) . '" /> ';
		echo '<label class="screen-reader-text" for="ap-contact-term">' . esc_html__( 'List or tag', 'autopotamus' ) . '</label><select id="ap-contact-term" name="term"><option value="0">' . esc_html__( 'Any list or tag', 'autopotamus' ) . '</option>';
		foreach ( array( 'list' => __( 'Lists', 'autopotamus' ), 'tag' => __( 'Tags', 'autopotamus' ) ) as $kind => $group ) {
			echo '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( Terms::all( $kind ) as $item ) {
				echo '<option value="' . esc_attr( (string) $item['id'] ) . '"' . selected( $term, $item['id'], false ) . '>' . esc_html( $item['name'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Search', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * The list of contacts.
	 *
	 * @param string $sub  Chosen status.
	 * @param int    $term Chosen list or tag.
	 * @param string $q    Search text.
	 */
	private static function table( string $sub, int $term, string $q ): void {
		$filters = array( 'sub' => $sub, 'term' => $term, 'q' => $q );
		$total   = Leads::total( $filters );
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$rows    = Leads::page( $filters, $page, self::PER_PAGE );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Contacts', 'autopotamus' ), number_format_i18n( $total ) );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No contacts here yet. People appear when they use your sign-up form, or you can add one.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$ids   = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$lists = Terms::names_for_leads( $ids, 'list' );
		$tags  = Terms::names_for_leads( $ids, 'tag' );
		$badge = array( 'subscribed' => 'ok', 'pending' => 'warn', 'unsubscribed' => 'info', 'bounced' => 'bad', 'complained' => 'bad' );
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Contact', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Lists', 'autopotamus' ), __( 'Tags', 'autopotamus' ), __( 'Added', 'autopotamus' ), __( 'Action', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$rid = (int) $row['id'];
			$st  = (string) $row['sub_status'];
			echo '<tr><td>' . esc_html( (string) $row['email'] ) . ( '' !== (string) $row['name'] ? '<br /><span class="ap-muted">' . esc_html( (string) $row['name'] ) . '</span>' : '' ) . '</td>';
			echo '<td><span class="ap-badge ap-badge--' . esc_attr( $badge[ $st ] ?? 'info' ) . '">' . esc_html( (string) ( Leads::sub_statuses()[ $st ] ?? $st ) ) . '</span></td>';
			echo '<td>' . esc_html( implode( ', ', $lists[ $rid ] ?? array() ) ) . '</td><td>' . esc_html( implode( ', ', $tags[ $rid ] ?? array() ) ) . '</td>';
			echo '<td class="ap-nowrap">' . esc_html( mysql2date( get_option( 'date_format' ), get_date_from_gmt( (string) $row['created_at'] ) ) ) . '</td>';
			echo '<td><a class="button" href="' . esc_url( add_query_arg( 'contact', (string) $rid, Menu::url( 'leads_contacts' ) ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a></td></tr>';
		}
		echo '</tbody></table></div>';
		$base  = add_query_arg( array_filter( $filters ), Menu::url( 'leads_contacts' ) );
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', $base ),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( $total / self::PER_PAGE ),
				'type'      => 'plain',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		if ( $links ) {
			echo '<p class="ap-pagination">' . wp_kses_post( $links ) . '</p>';
		}
	}

	/**
	 * The add or change form.
	 *
	 * @param array|null $row Contact row, or null for a new contact.
	 */
	private static function form( ?array $row ): void {
		$id = $row ? (int) $row['id'] : 0;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $row ? (string) $row['email'] : __( 'Add contact', 'autopotamus' ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		if ( ! $row ) {
			echo '<p><label for="ap-contact-email">' . esc_html__( 'Email', 'autopotamus' ) . '</label><br /><input type="email" class="regular-text" id="ap-contact-email" name="email" maxlength="' . esc_attr( (string) Leads::EMAIL_MAX ) . '" required /></p>';
		}
		echo '<p><label for="ap-contact-name">' . esc_html__( 'Name', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-contact-name" name="name" maxlength="' . esc_attr( (string) Leads::NAME_MAX ) . '" value="' . esc_attr( $row ? (string) $row['name'] : '' ) . '" /></p>';
		$current = $row ? (string) $row['sub_status'] : 'pending';
		echo '<p><label for="ap-contact-sub">' . esc_html__( 'Status', 'autopotamus' ) . '</label><br /><select id="ap-contact-sub" name="sub_status">';
		foreach ( Leads::sub_statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		if ( ! $row ) {
			echo '<p class="ap-muted">' . esc_html__( 'A contact you add yourself has no sign-up record, so it starts as Pending. Only set Subscribed when the person has agreed to get your emails.', 'autopotamus' ) . '</p>';
		}
		foreach ( array( 'list' => array( 'lists', __( 'Lists', 'autopotamus' ) ), 'tag' => array( 'tags', __( 'Tags', 'autopotamus' ) ) ) as $kind => $info ) {
			$items = Terms::all( $kind );
			if ( ! $items ) {
				continue;
			}
			$chosen = $row ? Terms::ids_for_lead( $id, $kind ) : array();
			echo '<p><label for="ap-contact-' . esc_attr( $info[0] ) . '">' . esc_html( $info[1] ) . '</label><br /><select id="ap-contact-' . esc_attr( $info[0] ) . '" name="' . esc_attr( $info[0] ) . '[]" multiple="multiple" size="' . esc_attr( (string) min( 6, count( $items ) ) ) . '">';
			foreach ( $items as $item ) {
				echo '<option value="' . esc_attr( (string) $item['id'] ) . '"' . selected( in_array( $item['id'], $chosen, true ), true, false ) . '>' . esc_html( $item['name'] ) . '</option>';
			}
			echo '</select></p>';
		}
		$values = $row ? Leads::fields( $row ) : array();
		foreach ( LeadFields::all() as $slug => $def ) {
			self::field_input( $slug, $def, $values[ $slug ] ?? '' );
		}
		if ( $row ) {
			echo '<p class="ap-muted">' . esc_html( sprintf( /* translators: 1: consent wording, 2: consent time. */ __( 'Consent: %1$s %2$s', 'autopotamus' ), '' !== (string) $row['consent_text'] ? (string) $row['consent_text'] : '-', ! empty( $row['consent_at'] ) ? '(' . get_date_from_gmt( (string) $row['consent_at'] ) . ')' : '' ) ) . '</p>';
		}
		echo '<p><button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save contact', 'autopotamus' ) . '</button> ';
		if ( $row ) {
			echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this contact for good? This cannot be undone.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete contact', 'autopotamus' ) . '</button> ';
		}
		echo '<a class="button" href="' . esc_url( Menu::url( 'leads_contacts' ) ) . '">' . esc_html__( 'Close', 'autopotamus' ) . '</a></p></form>';
	}

	/**
	 * One custom field input.
	 *
	 * @param string $slug  Field slug.
	 * @param array  $def   Definition.
	 * @param string $value Saved value.
	 */
	private static function field_input( string $slug, array $def, string $value ): void {
		$id   = 'ap-field-' . $slug;
		$name = 'fields[' . $slug . ']';
		if ( 'radio' === $def['type'] ) {
			echo '<fieldset><legend>' . esc_html( $def['label'] ) . '</legend>';
			foreach ( $def['options'] as $i => $option ) {
				echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $option ) . '"' . checked( $value, $option, false ) . ' /> ' . esc_html( $option ) . '</label> ';
			}
			echo '</fieldset>';
			return;
		}
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $def['label'] ) . '</label><br />';
		if ( 'select' === $def['type'] ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"><option value=""></option>';
			foreach ( $def['options'] as $option ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $option ) . '</option>';
			}
			echo '</select>';
		} else {
			$type = 'number' === $def['type'] ? 'number' : ( 'date' === $def['type'] ? 'date' : 'text' );
			echo '<input type="' . esc_attr( $type ) . '"' . ( 'number' === $type ? ' step="any"' : '' ) . ' class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" maxlength="' . esc_attr( (string) LeadFields::VALUE_MAX ) . '" value="' . esc_attr( $value ) . '" />';
		}
		echo '</p>';
	}
}
