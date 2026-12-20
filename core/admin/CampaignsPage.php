<?php
/**
 * Campaigns: write, preview, choose the audience (with a live count) and mark Ready. Nothing is sent from here: sending arrives with the SMTP step.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Mail;
use Autopotamus\Core\Mailer;
use Autopotamus\Core\Sender;
use Autopotamus\Core\Segments;
use Autopotamus\Core\Terms;

defined( 'ABSPATH' ) || exit;

final class CampaignsPage {

	public const ACTION = 'autopotamus_campaign';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Create, save, change status, copy or delete a campaign, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$back = Menu::url( 'leads_campaigns' );
		if ( 'save' === $op ) {
			$res = Mail::save(
				'campaign',
				$id,
				array(
					'name'      => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
					'category'  => 'general',
					'subject'   => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
					'preheader' => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
					'body'      => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
					'audience'  => isset( $_POST['audience'] ) ? sanitize_text_field( wp_unslash( $_POST['audience'] ) ) : 'all',
				)
			);
			if ( is_wp_error( $res ) ) {
				Notices::flash( 'error', $res->get_error_message() );
				$back = add_query_arg( $id > 0 ? 'edit' : 'add', $id > 0 ? (string) $id : '1', $back );
			} else {
				Notices::flash( 'success', __( 'Campaign saved.', 'autopotamus' ) );
				$back = add_query_arg( 'edit', (string) $res, $back );
			}
		} elseif ( 'ready' === $op || 'draft' === $op ) {
			$res = Mail::set_status( $id, $op );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : ( 'ready' === $op ? __( 'Marked Ready. It cannot be sent yet: sending arrives with the SMTP step.', 'autopotamus' ) : __( 'Back to Draft.', 'autopotamus' ) ) );
			$back = add_query_arg( 'edit', (string) $id, $back );
		} elseif ( 'duplicate' === $op ) {
			$res = Mail::duplicate( $id, 'campaign' );
			Notices::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Campaign copied as a new draft.', 'autopotamus' ) );
		} elseif ( 'start' === $op ) {
			$shown = isset( $_POST['count'] ) ? absint( wp_unslash( $_POST['count'] ) ) : 0;
			$row   = Mail::get( $id, 'campaign' );
			if ( ! isset( $_POST['confirm_send'] ) || '1' !== sanitize_text_field( wp_unslash( $_POST['confirm_send'] ) ) ) {
				Notices::flash( 'error', __( 'Turn on the confirm switch first. Nothing was sent.', 'autopotamus' ) );
				$back = add_query_arg( 'confirm', (string) $id, $back );
			} elseif ( null === $row || Mail::audience_count( (string) $row['audience'] ) !== $shown ) {
				Notices::flash( 'error', __( 'The number of people changed since you looked. Check the new count and confirm again. Nothing was sent.', 'autopotamus' ) );
				$back = add_query_arg( 'confirm', (string) $id, $back );
			} else {
				$res = Sender::start( $id );
				if ( is_wp_error( $res ) ) {
					Notices::flash( 'error', $res->get_error_message() );
					$back = add_query_arg( 'edit', (string) $id, $back );
				} else {
					/* translators: %s: number of people. */
					Notices::flash( 'success', sprintf( _n( 'Sending started to %s person. It goes out in batches.', 'Sending started to %s people. It goes out in batches.', $res, 'autopotamus' ), number_format_i18n( $res ) ) );
					$back = add_query_arg( 'edit', (string) $id, $back );
				}
			}
		} elseif ( in_array( $op, array( 'pause', 'resume', 'cancel' ), true ) ) {
			$ok = Sender::control( $id, $op );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Done.', 'autopotamus' ) : __( 'That cannot be done in the campaign\'s current state.', 'autopotamus' ) );
			$back = add_query_arg( 'edit', (string) $id, $back );
		} elseif ( 'delete' === $op ) {
			$ok = Mail::delete( $id, 'campaign' );
			Notices::flash( $ok ? 'success' : 'error', $ok ? __( 'Campaign deleted.', 'autopotamus' ) : __( 'It could not be deleted.', 'autopotamus' ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$edit = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		$row  = $edit > 0 ? Mail::get( $edit, 'campaign' ) : null;
		$ask  = isset( $_GET['confirm'] ) ? absint( wp_unslash( $_GET['confirm'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		if ( $ask > 0 && null !== Mail::get( $ask, 'campaign' ) ) {
			self::confirm( (array) Mail::get( $ask, 'campaign' ) );
			return;
		}
		if ( $row || isset( $_GET['add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
			self::form( $row );
			return;
		}
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = isset( Mail::statuses()[ $status ] ) ? $status : '';
		$counts = Mail::campaign_counts();
		/* translators: %s: number of campaigns. */
		$tabs = array( '' => array( sprintf( __( 'All (%s)', 'autopotamus' ), number_format_i18n( array_sum( $counts ) ) ), Menu::url( 'leads_campaigns' ) ) );
		foreach ( Mail::statuses() as $key => $label ) {
			/* translators: 1: status, 2: number of campaigns. */
			$tabs[ $key ] = array( sprintf( __( '%1$s (%2$s)', 'autopotamus' ), $label, number_format_i18n( (int) ( $counts[ $key ] ?? 0 ) ) ), add_query_arg( 'status', $key, Menu::url( 'leads_campaigns' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			$status,
			static function () use ( $status ): void {
				self::table( $status );
			},
			__( 'Campaign statuses', 'autopotamus' )
		);
	}

	/**
	 * The list of campaigns.
	 *
	 * @param string $status Status filter.
	 */
	private static function table( string $status ): void {
		$items = Mail::all( 'campaign', $status );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Campaigns', 'autopotamus' ), number_format_i18n( count( $items ) ) );
		echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'add', '1', Menu::url( 'leads_campaigns' ) ) ) . '">' . esc_html__( 'New campaign', 'autopotamus' ) . '</a> <a class="button" href="' . esc_url( Menu::url( 'leads_templates' ) ) . '">' . esc_html__( 'Start from a template', 'autopotamus' ) . '</a></p>';
		if ( ! $items ) {
			echo '<p class="ap-muted">' . esc_html__( 'No campaigns yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Campaign', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Audience', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Status', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Changed', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $item ) {
			$id = (int) $item['id'];
			echo '<tr><td>' . esc_html( (string) $item['name'] ) . '<br /><span class="ap-muted">' . esc_html( (string) $item['subject'] ) . '</span></td><td>' . esc_html( Mail::audience_label( (string) $item['audience'] ) ) . '</td>';
			echo '<td><span class="ap-badge ap-badge--' . ( 'ready' === $item['status'] ? 'ok' : 'info' ) . '">' . esc_html( (string) ( Mail::statuses()[ $item['status'] ] ?? $item['status'] ) ) . '</span></td>';
			echo '<td class="ap-nowrap">' . esc_html( mysql2date( get_option( 'date_format' ), get_date_from_gmt( (string) $item['updated_at'] ) ) ) . '</td><td>';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $id, Menu::url( 'leads_campaigns' ) ) ) . '">' . esc_html__( 'Open', 'autopotamus' ) . '</a> ';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
			wp_nonce_field( self::ACTION );
			echo '<button type="submit" class="button" name="op" value="duplicate">' . esc_html__( 'Duplicate', 'autopotamus' ) . '</button> ';
			echo '<button type="submit" class="button" name="op" value="delete" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Delete this campaign for good?', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Delete', 'autopotamus' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The edit, review and preview screen.
	 *
	 * @param array|null $row Campaign row, or null for a new campaign.
	 */
	private static function form( ?array $row ): void {
		$id     = $row ? (int) $row['id'] : 0;
		$locked = $row && 'draft' !== $row['status'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( $row ? (string) $row['name'] : __( 'New campaign', 'autopotamus' ), $row ? (string) ( Mail::statuses()[ $row['status'] ] ?? '' ) : '', $locked ? 'ok' : 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" />';
		wp_nonce_field( self::ACTION );
		if ( $locked ) {
			echo '<p class="ap-muted">' . esc_html__( 'This campaign is Ready, so it is locked. Send it back to Draft to change it.', 'autopotamus' ) . '</p>';
		}
		$dis = $locked ? ' disabled="disabled"' : '';
		echo '<p><label for="ap-cmp-name">' . esc_html__( 'Name (only you see it)', 'autopotamus' ) . '</label><br /><input type="text" class="regular-text" id="ap-cmp-name" name="name" maxlength="' . esc_attr( (string) Mail::NAME_MAX ) . '" value="' . esc_attr( $row ? (string) $row['name'] : '' ) . '" required' . $dis . ' /></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute text.
		echo '<p><label for="ap-cmp-subject">' . esc_html__( 'Subject', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" id="ap-cmp-subject" name="subject" maxlength="' . esc_attr( (string) Mail::SUBJECT_MAX ) . '" value="' . esc_attr( $row ? (string) $row['subject'] : '' ) . '"' . $dis . ' /></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute text.
		echo '<p><label for="ap-cmp-pre">' . esc_html__( 'Preview text (the grey line after the subject)', 'autopotamus' ) . '</label><br /><input type="text" class="large-text" id="ap-cmp-pre" name="preheader" maxlength="' . esc_attr( (string) Mail::SUBJECT_MAX ) . '" value="' . esc_attr( $row ? (string) $row['preheader'] : '' ) . '"' . $dis . ' /></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute text.
		$audience = $row ? (string) $row['audience'] : 'all';
		echo '<p><label for="ap-cmp-aud">' . esc_html__( 'Who gets it (only people with the status Subscribed)', 'autopotamus' ) . '</label><br /><select id="ap-cmp-aud" name="audience"' . $dis . '><option value="all"' . selected( $audience, 'all', false ) . '>' . esc_html__( 'All subscribed contacts', 'autopotamus' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute text.
		foreach ( array( 'list' => __( 'Lists', 'autopotamus' ), 'tag' => __( 'Tags', 'autopotamus' ) ) as $kind => $group ) {
			$items = Terms::all( $kind );
			if ( $items ) {
				echo '<optgroup label="' . esc_attr( $group ) . '">';
				foreach ( $items as $item ) {
					$code = $kind . ':' . $item['id'];
					echo '<option value="' . esc_attr( $code ) . '"' . selected( $audience, $code, false ) . '>' . esc_html( $item['name'] ) . '</option>';
				}
				echo '</optgroup>';
			}
		}
		$segments = Segments::all();
		if ( $segments ) {
			echo '<optgroup label="' . esc_attr__( 'Segments', 'autopotamus' ) . '">';
			foreach ( $segments as $sid => $seg ) {
				$code = 'seg:' . $sid;
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $audience, $code, false ) . '>' . esc_html( $seg['name'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></p>';
		if ( $row ) {
			/* translators: %s: number of people. */
			echo '<p><strong>' . esc_html( sprintf( _n( 'This audience has %s subscribed person.', 'This audience has %s subscribed people.', Mail::audience_count( $audience ), 'autopotamus' ), number_format_i18n( Mail::audience_count( $audience ) ) ) ) . '</strong> <span class="ap-muted">' . esc_html__( 'Counted when you open this page. Save after changing the audience.', 'autopotamus' ) . '</span></p>';
		}
		echo '<p class="ap-muted">' . esc_html__( 'Merge tags you can type: {name} {first_name} {email} {unsubscribe_url}. An unsubscribe link and your address are always added at the bottom when email is sent and cannot be removed.', 'autopotamus' ) . '</p>';
		if ( $locked ) {
			echo '<div class="ap-card">' . wp_kses_post( (string) $row['body'] ) . '</div>';
		} else {
			wp_editor( $row ? (string) $row['body'] : '', 'ap_cmp_body', array( 'textarea_name' => 'body', 'media_buttons' => false, 'textarea_rows' => 14 ) );
		}
		echo '<p>';
		if ( ! $locked ) {
			echo '<button type="submit" class="button button-primary" name="op" value="save">' . esc_html__( 'Save draft', 'autopotamus' ) . '</button> ';
		}
		if ( $row && ! $locked ) {
			echo '<button type="submit" class="button" name="op" value="ready">' . esc_html__( 'Mark Ready', 'autopotamus' ) . '</button> ';
		}
		if ( $row && 'ready' === $row['status'] ) {
			echo '<button type="submit" class="button" name="op" value="draft">' . esc_html__( 'Back to Draft', 'autopotamus' ) . '</button> ';
		}
		if ( $row && 'ready' === $row['status'] ) {
			echo '<a class="button button-primary" href="' . esc_url( add_query_arg( 'confirm', (string) $id, Menu::url( 'leads_campaigns' ) ) ) . '">' . esc_html__( 'Send...', 'autopotamus' ) . '</a> ';
		}
		if ( $row && 'sending' === $row['status'] ) {
			echo '<button type="submit" class="button" name="op" value="pause">' . esc_html__( 'Pause', 'autopotamus' ) . '</button> ';
		}
		if ( $row && 'paused' === $row['status'] ) {
			echo '<button type="submit" class="button" name="op" value="resume">' . esc_html__( 'Resume', 'autopotamus' ) . '</button> ';
		}
		if ( $row && in_array( $row['status'], array( 'sending', 'paused' ), true ) ) {
			echo '<button type="submit" class="button" name="op" value="cancel" onclick="' . esc_attr( 'return confirm(' . wp_json_encode( __( 'Stop this campaign? People who have not got it yet will not get it.', 'autopotamus' ) ) . ');' ) . '">' . esc_html__( 'Cancel sending', 'autopotamus' ) . '</button> ';
		}
		echo '<a class="button" href="' . esc_url( Menu::url( 'leads_campaigns' ) ) . '">' . esc_html__( 'Close', 'autopotamus' ) . '</a></p></form>';
		if ( $row ) {
			self::stats( $row );
			self::preview( $row );
		}
	}

	/**
	 * Send progress for a campaign that has been started.
	 *
	 * @param array $row Campaign row.
	 */
	private static function stats( array $row ): void {
		if ( in_array( $row['status'], array( 'draft', 'ready' ), true ) ) {
			return;
		}
		$c = Sender::counts( (int) $row['id'] );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Sending progress', 'autopotamus' ), (string) ( Mail::statuses()[ $row['status'] ] ?? '' ), 'sent' === $row['status'] ? 'ok' : 'info' );
		echo '<table class="ap-table"><tbody>';
		foreach ( array( 'sent' => __( 'Sent', 'autopotamus' ), 'queued' => __( 'Waiting', 'autopotamus' ), 'failed' => __( 'Failed', 'autopotamus' ), 'skipped' => __( 'Skipped (unsubscribed or removed meanwhile)', 'autopotamus' ) ) as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td class="ap-num">' . esc_html( number_format_i18n( $c[ $key ] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $c['failed'] > 0 ) {
			echo '<p class="ap-muted">' . esc_html__( 'Reasons for failures are on the Sending (SMTP) screen under Recent sending errors.', 'autopotamus' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The confirm page before any send: exact count, sender and wording, and one switch.
	 *
	 * @param array $row Campaign row.
	 */
	private static function confirm( array $row ): void {
		$id    = (int) $row['id'];
		$count = Mail::audience_count( (string) $row['audience'] );
		$set   = Mailer::get();
		$miss  = Mailer::missing();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Confirm sending', 'autopotamus' ), number_format_i18n( $count ), $count > 0 ? 'warn' : 'bad' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '" /><input type="hidden" name="count" value="' . esc_attr( (string) $count ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="ap-table"><tbody>';
		foreach ( array(
			__( 'Campaign', 'autopotamus' )      => (string) $row['name'],
			__( 'Subject', 'autopotamus' )       => (string) $row['subject'],
			__( 'Goes to', 'autopotamus' )       => Mail::audience_label( (string) $row['audience'] ),
			__( 'People', 'autopotamus' )        => number_format_i18n( $count ),
			__( 'From', 'autopotamus' )          => (string) $set['from_name'] . ' <' . (string) $set['from_email'] . '>',
			__( 'Speed', 'autopotamus' )         => sprintf( /* translators: 1: emails, 2: minutes. */ __( '%1$s emails every %2$s minutes', 'autopotamus' ), (int) $set['batch_size'], (int) $set['batch_minutes'] ),
			__( 'Sent through', 'autopotamus' )  => 1 === (int) $set['smtp_on'] ? (string) $set['smtp_host'] : __( 'Your site\'s normal WordPress mail', 'autopotamus' ),
		) as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="ap-muted">' . esc_html__( 'Only people whose status is Subscribed get it. Anyone who unsubscribes before their turn is skipped. This cannot be recalled once an email has gone out.', 'autopotamus' ) . '</p>';
		if ( $miss ) {
			/* translators: %s: list. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Cannot send yet. Add: %s.', 'autopotamus' ), implode( ', ', $miss ) ) ) . '</strong> <a href="' . esc_url( Menu::url( 'leads_sending' ) ) . '">' . esc_html__( 'Open Sending (SMTP)', 'autopotamus' ) . '</a></p>';
		} elseif ( $count > 0 && 'ready' === $row['status'] ) {
			/* translators: %s: number of people. */
			Ui::toggle( 'confirm_send', false, sprintf( __( 'Yes, send this to %s people', 'autopotamus' ), number_format_i18n( $count ) ), __( 'Nothing goes out until you turn this on and click Start sending.', 'autopotamus' ) );
			echo '<p><button type="submit" class="button button-primary" name="op" value="start">' . esc_html__( 'Start sending', 'autopotamus' ) . '</button> ';
		} else {
			echo '<p>';
		}
		echo '<a class="button" href="' . esc_url( add_query_arg( 'edit', (string) $id, Menu::url( 'leads_campaigns' ) ) ) . '">' . esc_html__( 'Back', 'autopotamus' ) . '</a></p></form>';
	}

	/**
	 * A preview of the saved campaign for a made-up reader, with the footer that sending adds. Shown in a sandboxed frame.
	 *
	 * @param array $row Campaign row.
	 */
	private static function preview( array $row ): void {
		$sample = array( 'name' => 'Sam Reader', 'email' => 'sam@sample.invalid' );
		$unsub  = home_url( '/?autopotamus_unsubscribe=preview' );
		$html   = '<div style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:16px;">';
		$html  .= '<p style="color:#666;margin:0 0 4px;">' . esc_html( Mail::merge( (string) $row['subject'], $sample, $unsub, false ) ) . '</p>';
		if ( '' !== (string) $row['preheader'] ) {
			$html .= '<p style="color:#999;margin:0 0 16px;font-size:12px;">' . esc_html( Mail::merge( (string) $row['preheader'], $sample, $unsub, false ) ) . '</p>';
		}
		$html .= '<hr />' . wp_kses_post( Mail::merge( (string) $row['body'], $sample, $unsub ) );
		$html .= '<hr /><p style="color:#666;font-size:12px;">' . esc_html__( 'Your company name and address go here.', 'autopotamus' ) . ' <a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'autopotamus' ) . '</a></p></div>';
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Preview (for a made-up reader)', 'autopotamus' ) );
		echo '<iframe title="' . esc_attr__( 'Email preview', 'autopotamus' ) . '" sandbox="" style="width:100%;height:420px;border:1px solid currentColor;" srcdoc="' . esc_attr( $html ) . '"></iframe></div>';
	}
}
