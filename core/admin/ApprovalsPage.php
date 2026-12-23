<?php
/**
 * Approval Queue: requests waiting for a person to Approve or Reject them, and what was decided.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\Approvals;
use Autopotamus\Core\Caps;
use Autopotamus\Core\ContentScore;
use Autopotamus\Core\Drafts;
use Autopotamus\Core\Budget;
use Autopotamus\Core\Images;
use Autopotamus\Core\Refresh;
use Autopotamus\Core\SeoAdapters;
use Autopotamus\Core\Versions;
use Autopotamus\Core\Writer;

defined( 'ABSPATH' ) || exit;

final class ApprovalsPage {

	public const ACTION = 'autopotamus_approval';

	private const PER_PAGE = 20;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Approve or reject one request, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( in_array( $op, array( 'refresh_apply', 'refresh_reject' ), true ) ) {
			$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
			$input   = array( 'post_id' => $post_id );
			if ( 'refresh_apply' === $op ) {
				$input['confirm_loss'] = ! empty( $_POST[ 'confirm_loss_' . $post_id ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ 'confirm_loss_' . $post_id ] ) );
			}
			$result  = Abilities::run( $op, $input, 'admin' );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', (string) ( $result['summary'] ?? '' ) );
			}
			wp_safe_redirect( add_query_arg( 'view', 'refreshes', Menu::url( 'approvals' ) ) );
			exit;
		}
		if ( in_array( $op, array( 'approve_draft', 'reject_draft', 'reopen_draft', 'fetch_image' ), true ) ) {
			$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
			$result   = Abilities::run( $op, array( 'post_id' => $post_id ), 'admin' );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				Notices::flash( 'success', (string) ( $result['summary'] ?? '' ) );
			}
			$d_status = isset( $_POST['d_status'] ) ? sanitize_key( wp_unslash( $_POST['d_status'] ) ) : '';
			$d_status = isset( Drafts::labels()[ $d_status ] ) ? $d_status : '';
			wp_safe_redirect( self::drafts_url( $d_status, isset( $_POST['d_kw'] ) ? absint( $_POST['d_kw'] ) : 0, isset( $_POST['d_min'] ) ? min( 100, absint( $_POST['d_min'] ) ) : 0 ) );
			exit;
		}
		if ( 'approve' === $op ) {
			$result = Approvals::approve( $id );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				/* translators: %d: request number. */
				Notices::flash( 'success', sprintf( __( 'Approved request %d.', 'autopotamus' ), $id ) );
			}
		} elseif ( 'reject' === $op ) {
			$result = Approvals::reject( $id );
			if ( is_wp_error( $result ) ) {
				Notices::flash( 'error', $result->get_error_message() );
			} else {
				/* translators: %d: request number. */
				Notices::flash( 'success', sprintf( __( 'Rejected request %d.', 'autopotamus' ), $id ) );
			}
		}
		wp_safe_redirect( Menu::url( 'approvals' ) );
		exit;
	}

	/**
	 * Link to the Drafts view with its filters.
	 *
	 * @param string $status State filter.
	 * @param int    $kw     Keyword id filter.
	 * @param int    $min    Minimum score filter.
	 */
	private static function drafts_url( string $status, int $kw, int $min ): string {
		$args = array( 'view' => 'drafts' );
		if ( '' !== $status ) {
			$args['status'] = $status;
		}
		if ( $kw > 0 ) {
			$args['keyword_id'] = $kw;
		}
		if ( $min > 0 ) {
			$args['min_score'] = $min;
		}
		return add_query_arg( $args, Menu::url( 'approvals' ) );
	}

	/**
	 * One small form with one button for a draft.
	 *
	 * @param string $op      Ability id.
	 * @param string $text    Button text.
	 * @param int    $post_id Post id.
	 * @param bool   $primary Highlight the button.
	 * @param string $status  Current state filter.
	 * @param int    $kw      Current keyword filter.
	 * @param int    $min     Current minimum score filter.
	 */
	private static function draft_button( string $op, string $text, int $post_id, bool $primary, string $status, int $kw, int $min ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
		echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '" />';
		echo '<input type="hidden" name="d_status" value="' . esc_attr( $status ) . '" /><input type="hidden" name="d_kw" value="' . esc_attr( (string) $kw ) . '" /><input type="hidden" name="d_min" value="' . esc_attr( (string) $min ) . '" />';
		echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $text ) . '</button></form> ';
	}

	/**
	 * Render the page: Requests (abilities waiting for a decision) or Drafts (AI drafts waiting for review).
	 */
	public static function render(): void {
		Notices::show();
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
		$view = in_array( $view, array( 'drafts', 'refreshes' ), true ) ? $view : 'requests';
		if ( 'refreshes' === $view ) {
			self::render_refreshes();
		} elseif ( 'drafts' === $view ) {
			self::render_drafts();
		} else {
			self::render_requests();
		}
	}

	/**
	 * The Refresh proposals view: old and new text side by side, with Apply and Reject.
	 */
	private static function render_refreshes(): void {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_key'       => Refresh::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small result set, admin view only.
				'meta_compare'   => 'EXISTS',
			)
		);
		$shown = 0;
		foreach ( $posts as $post ) {
			$p = Refresh::proposal( (int) $post->ID );
			if ( ! $p ) {
				continue;
			}
			++$shown;
			$state = Refresh::status( $p, Versions::post_hash( $post ) );
			$edit  = get_edit_post_link( (int) $post->ID, 'raw' );
			echo '<div class="ap-card">';
			Ui::card_head( $post->post_title, '', 'info', (string) $edit );
			$old_words = count( ContentScore::words( $post->post_content ) );
			$score_a   = isset( $p['score_before'] ) && null !== $p['score_before'] ? (string) (int) $p['score_before'] : __( 'not rated', 'autopotamus' );
			$score_b   = isset( $p['score_after'] ) && null !== $p['score_after'] ? (string) (int) $p['score_after'] : __( 'not rated', 'autopotamus' );
			echo '<p class="ap-muted">' . esc_html(
				sprintf(
					/* translators: 1: date, 2: score before, 3: score after, 4: words before, 5: words after, 6: AI cost. */
					__( 'Prepared %1$s. Content Score: %2$s before, %3$s after (an estimate). Words: %4$d before, %5$d after. AI cost: $%6$s.', 'autopotamus' ),
					wp_date( 'Y-m-d H:i', (int) ( $p['created'] ?? 0 ) ),
					$score_a,
					$score_b,
					$old_words,
					(int) ( $p['words'] ?? 0 ),
					Budget::format( (int) ( $p['cost_micro'] ?? 0 ) )
				)
			) . '</p>';
			if ( 'outdated' === $state ) {
				echo '<p class="notice notice-warning inline"><span>' . esc_html__( 'The post was changed after this proposal was made, so it cannot be applied. Reject it and prepare a new one from Content Health.', 'autopotamus' ) . '</span></p>';
			}
			$risk = Refresh::risk_text( Refresh::lost_markup( (string) $post->post_content, (string) $p['body'] ), Refresh::added_count( (string) $post->post_content, (string) $p['body'] ) );
			if ( '' !== $risk ) {
				/* translators: %s: such as "removes 2 links". */
				echo '<p class="notice notice-warning inline"><span>' . esc_html( sprintf( __( 'Applying this %s. A refresh keeps headings, paragraphs, lists, bold, italic, quotes, links and images. Turn on "Apply anyway" to continue.', 'autopotamus' ), $risk ) ) . '</span></p>';
			}
			echo '<div class="ap-compare"><div class="ap-compare__col"><h3>' . esc_html__( 'Now', 'autopotamus' ) . '</h3><p><strong>' . esc_html( $post->post_title ) . '</strong></p>' . wp_kses( $post->post_content, Refresh::allowed_html() ) . '</div>';
			echo '<div class="ap-compare__col"><h3>' . esc_html__( 'Proposed', 'autopotamus' ) . '</h3><p><strong>' . esc_html( (string) $p['title'] ) . '</strong></p>' . wp_kses( (string) $p['body'], Refresh::allowed_html() ) . '</div></div>';
			echo '<p>';
			if ( 'ready' === $state ) {
				self::refresh_button( 'refresh_apply', __( 'Apply', 'autopotamus' ), (int) $post->ID, true, $risk );
			}
			self::refresh_button( 'refresh_reject', __( 'Reject', 'autopotamus' ), (int) $post->ID, false );
			echo '</p>';
			if ( 'ready' === $state ) {
				echo '<p class="ap-muted">' . esc_html__( 'Apply replaces the title and text of the published post. It stays published and its web address does not change. You can undo it from the Activity Log until the post is edited again.', 'autopotamus' ) . '</p>';
			}
			echo '</div>';
		}
		if ( 0 === $shown ) {
			echo '<p class="ap-muted">' . esc_html__( 'No refresh proposals yet.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'content_health' ) ) . '">' . esc_html__( 'Open Content Health', 'autopotamus' ) . '</a></p>';
		}
	}

	/**
	 * One small form with one button for a refresh proposal.
	 *
	 * @param string $op      Ability id.
	 * @param string $text    Button text.
	 * @param int    $post_id Post id.
	 * @param bool   $primary Highlight the button.
	 * @param string $risk    What applying would remove or add (Refresh::risk_text); when not empty an "Apply anyway" switch is shown.
	 */
	private static function refresh_button( string $op, string $text, int $post_id, bool $primary, string $risk = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
		echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '" />';
		if ( '' !== $risk ) {
			/* translators: %s: such as "removes 2 links". */
			Ui::toggle( 'confirm_loss_' . $post_id, false, __( 'Apply anyway', 'autopotamus' ), sprintf( __( 'This %s. You can still undo it from the Activity Log.', 'autopotamus' ), $risk ) );
		}
		echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $text ) . '</button></form> ';
	}

	/**
	 * The Content Score of a draft with the list of checks behind it.
	 *
	 * @param array $score Result of ContentScore::for_post().
	 */
	private static function score_checks( array $score ): void {
		if ( ! $score['rated'] ) {
			echo esc_html__( 'Not rated', 'autopotamus' );
			return;
		}
		echo '<details><summary><span class="ap-badge ' . ( $score['good'] ? 'ap-badge--ok' : 'ap-badge--bad' ) . '">' . esc_html( (string) $score['score'] ) . '</span> ' . esc_html__( 'estimate', 'autopotamus' ) . '</summary><ul>';
		foreach ( $score['checks'] as $c ) {
			if ( ! $c['applies'] ) {
				$verdict = __( 'Not checked', 'autopotamus' );
			} elseif ( $c['points'] >= $c['max'] ) {
				$verdict = __( 'Met', 'autopotamus' );
			} else {
				$verdict = $c['points'] > 0 ? __( 'Partly met', 'autopotamus' ) : __( 'Missed', 'autopotamus' );
			}
			echo '<li>' . esc_html( $c['label'] . ': ' . $verdict . ( $c['applies'] ? ' (' . $c['points'] . '/' . $c['max'] . ')' : '' ) . ( '' !== $c['note'] ? '. ' . $c['note'] : '' ) ) . '</li>';
		}
		echo '</ul></details>';
	}

	/**
	 * The buttons that fit a draft's state: Add image, Approve, Reject, Return to review.
	 *
	 * @param \WP_Post $post   Draft.
	 * @param string   $state  Drafts::state().
	 * @param string   $status Current state filter.
	 * @param int      $kw     Current keyword filter.
	 * @param int      $min    Current minimum score filter.
	 */
	private static function draft_actions( \WP_Post $post, string $state, string $status, int $kw, int $min ): void {
		$id = (int) $post->ID;
		if ( ( 'review' === $state || 'edited' === $state ) && Images::ready() && ! has_post_thumbnail( $id ) ) {
			self::draft_button( 'fetch_image', __( 'Add image', 'autopotamus' ), $id, false, $status, $kw, $min );
		}
		if ( 'review' === $state || 'edited' === $state ) {
			self::draft_button( 'approve_draft', __( 'Approve', 'autopotamus' ), $id, true, $status, $kw, $min );
			self::draft_button( 'reject_draft', __( 'Reject', 'autopotamus' ), $id, false, $status, $kw, $min );
		} elseif ( 'approved' === $state ) {
			self::draft_button( 'reopen_draft', __( 'Return to review', 'autopotamus' ), $id, false, $status, $kw, $min );
			self::draft_button( 'reject_draft', __( 'Reject', 'autopotamus' ), $id, false, $status, $kw, $min );
		}
	}

	/**
	 * Preview of one draft: the whole article as it will read, its search fields and score, with the decision buttons.
	 *
	 * @param \WP_Post $post   Draft.
	 * @param string   $status Current state filter.
	 * @param int      $kw     Current keyword filter.
	 * @param int      $min    Current minimum score filter.
	 */
	private static function render_preview( \WP_Post $post, string $status, int $kw, int $min ): void {
		$labels  = Drafts::labels();
		$state   = Drafts::state( $post );
		$score   = ContentScore::for_post( $post );
		$title   = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'autopotamus' );
		$edit    = 'rejected' === $state ? '' : (string) get_edit_post_link( $post->ID, 'raw' );
		$variant = 'rejected' === $state ? 'bad' : ( 'approved' === $state ? 'ok' : 'info' );
		echo '<p><a href="' . esc_url( self::drafts_url( $status, $kw, $min ) ) . '">&larr; ' . esc_html__( 'Back to drafts', 'autopotamus' ) . '</a></p>';
		echo '<div class="ap-card">';
		Ui::card_head( $title, $labels[ $state ], $variant );
		echo '<p class="ap-actions">';
		self::draft_actions( $post, $state, $status, $kw, $min );
		if ( '' !== $edit ) {
			echo '<a class="button" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit in WordPress', 'autopotamus' ) . '</a>';
		}
		echo '</p>';
		$rows = array(
			__( 'Keyword', 'autopotamus' )          => (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true ),
			__( 'Words', 'autopotamus' )            => number_format_i18n( (int) $score['words'] ),
			__( 'Meta description', 'autopotamus' ) => SeoAdapters::read( (int) $post->ID, 'desc' ),
			__( 'Focus keyword', 'autopotamus' )    => SeoAdapters::read( (int) $post->ID, 'focus' ),
			__( 'Excerpt', 'autopotamus' )          => (string) $post->post_excerpt,
		);
		echo '<table class="ap-table"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . ( '' !== $value ? esc_html( $value ) : '<span class="ap-muted">' . esc_html__( 'Not set', 'autopotamus' ) . '</span>' ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Content Score', 'autopotamus' ) . '</th><td>';
		self::score_checks( $score );
		echo '</td></tr></tbody></table></div>';
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Article', 'autopotamus' ) );
		echo '<div class="ap-article">';
		if ( has_post_thumbnail( $post->ID ) ) {
			echo '<p>' . wp_kses_post( (string) get_the_post_thumbnail( $post->ID, 'large' ) ) . wp_kses_post( Images::credit_html( (int) $post->ID ) ) . '</p>';
		}
		echo wp_kses_post( apply_filters( 'the_content', (string) $post->post_content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
		echo '</div></div>';
		echo '<p class="ap-muted">' . esc_html__( 'This is the text as saved. Your theme may style it differently. Nothing is published until you publish it yourself.', 'autopotamus' ) . '</p>';
	}

	/**
	 * The Drafts view: AI drafts with their Content Score, filters and Approve, Reject, Return to review.
	 */
	private static function render_drafts(): void {
		$labels = Drafts::labels();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = isset( $labels[ $status ] ) ? $status : '';
		$kw     = isset( $_GET['keyword_id'] ) ? absint( $_GET['keyword_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$min    = isset( $_GET['min_score'] ) ? min( 100, absint( $_GET['min_score'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$posts  = Drafts::all();
		$open   = isset( $_GET['draft'] ) ? absint( $_GET['draft'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview.
		if ( $open > 0 ) {
			foreach ( $posts as $post ) {
				if ( (int) $post->ID === $open ) {
					self::render_preview( $post, $status, $kw, $min );
					return;
				}
			}
		}
		if ( ! $posts ) {
			echo '<p class="ap-muted">' . esc_html__( 'No AI drafts yet.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'writer' ) ) . '">' . esc_html__( 'Open the AI Writer', 'autopotamus' ) . '</a></p>';
			return;
		}
		$counts   = Drafts::counts( $posts );
		$keywords = array();
		foreach ( $posts as $post ) {
			$id = (int) get_post_meta( $post->ID, Writer::META_KW_ID, true );
			if ( $id > 0 ) {
				$keywords[ $id ] = (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true );
			}
		}
		asort( $keywords );

		echo '<p class="ap-filters">';
		foreach ( array( '' => __( 'All', 'autopotamus' ) ) + $labels as $key => $label ) {
			$count = '' === $key ? count( $posts ) : $counts[ $key ];
			echo '<a href="' . esc_url( self::drafts_url( (string) $key, $kw, $min ) ) . '"' . ( (string) $key === $status ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . ' (' . esc_html( (string) $count ) . ')</a> ';
		}
		echo '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ap-toolbar">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Menu::page_slug( 'approvals' ) ) . '" /><input type="hidden" name="view" value="drafts" /><input type="hidden" name="status" value="' . esc_attr( $status ) . '" />';
		echo '<label for="ap-draft-kw">' . esc_html__( 'Keyword', 'autopotamus' ) . '</label> <select id="ap-draft-kw" name="keyword_id"><option value="0">' . esc_html__( 'All keywords', 'autopotamus' ) . '</option>';
		foreach ( $keywords as $id => $text ) {
			echo '<option value="' . esc_attr( (string) $id ) . '"' . ( $id === $kw ? ' selected="selected"' : '' ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select> <label for="ap-draft-min">' . esc_html__( 'Minimum score', 'autopotamus' ) . '</label> <input type="number" id="ap-draft-min" name="min_score" min="0" max="100" value="' . esc_attr( $min > 0 ? (string) $min : '' ) . '" /> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Apply filters', 'autopotamus' ) . '</button></form>';

		$rows = array();
		foreach ( $posts as $post ) {
			if ( '' !== $status && Drafts::state( $post ) !== $status ) {
				continue;
			}
			if ( $kw > 0 && (int) get_post_meta( $post->ID, Writer::META_KW_ID, true ) !== $kw ) {
				continue;
			}
			if ( $min > 0 && ContentScore::for_post( $post )['score'] < $min ) {
				continue;
			}
			$rows[] = $post;
		}
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No drafts match these filters.', 'autopotamus' ) . '</p>';
			return;
		}
		$total = count( $rows );
		$rows  = array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );

		echo '<div class="ap-card">';
		Ui::card_head( __( 'Drafts', 'autopotamus' ), number_format_i18n( $total ) );
		echo '<table class="ap-table"><thead><tr>';
		$heads = array( __( 'Draft', 'autopotamus' ), __( 'Content Score', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Decision', 'autopotamus' ) );
		foreach ( $heads as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $post ) {
			$state    = Drafts::state( $post );
			$score    = ContentScore::for_post( $post );
			$title    = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'autopotamus' );
			$view_url = add_query_arg( 'draft', (int) $post->ID, self::drafts_url( $status, $kw, $min ) );
			echo '<tr><td class="ap-draft"><a class="ap-draft__title" href="' . esc_url( $view_url ) . '">' . esc_html( $title ) . '</a><span class="ap-muted ap-draft__meta">';
			/* translators: 1: target keyword, 2: number of words. */
			echo esc_html( sprintf( __( '%1$s, %2$s words', 'autopotamus' ), (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true ), number_format_i18n( (int) $score['words'] ) ) );
			echo '</span>' . wp_kses_post( Images::credit_html( (int) $post->ID ) ) . '</td><td>';
			self::score_checks( $score );
			echo '</td><td>' . esc_html( $labels[ $state ] ) . '</td><td class="ap-actions"><a class="button" href="' . esc_url( $view_url ) . '">' . esc_html__( 'Preview', 'autopotamus' ) . '</a> ';
			self::draft_actions( $post, $state, $status, $kw, $min );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="ap-muted">' . esc_html__( 'The Content Score is an estimate from simple rules. It is not a ranking guarantee. Approve marks a draft as approved; nothing is published.', 'autopotamus' ) . '</p>';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', self::drafts_url( $status, $kw, $min ) ),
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
		do_action( 'autopotamus_drafts_view' );
	}

	/**
	 * Plain-words origin of a request, for the Requests view.
	 *
	 * @param string $source One of Runs::SOURCES.
	 */
	private static function origin( string $source ): string {
		$map = array(
			'admin' => __( 'sent from a screen in this dashboard', 'autopotamus' ),
			'rest'  => __( 'sent by an outside tool through the REST address, not from a screen', 'autopotamus' ),
			'mcp'   => __( 'sent by an AI tool through MCP', 'autopotamus' ),
			'cron'  => __( 'sent by a scheduled job', 'autopotamus' ),
			'bulk'  => __( 'sent by a bulk action', 'autopotamus' ),
		);
		return $map[ $source ] ?? $source;
	}

	/**
	 * The Requests view: abilities waiting for a decision.
	 */
	private static function render_requests(): void {
		$labels = array(
			''         => __( 'All', 'autopotamus' ),
			'pending'  => __( 'Pending', 'autopotamus' ),
			'approved' => __( 'Approved', 'autopotamus' ),
			'rejected' => __( 'Rejected', 'autopotamus' ),
			'failed'   => __( 'Failed', 'autopotamus' ),
		);
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = isset( $labels[ $status ] ) ? $status : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.

		echo '<p class="ap-filters">';
		foreach ( $labels as $key => $label ) {
			$url   = '' === $key ? Menu::url( 'approvals' ) : add_query_arg( 'status', $key, Menu::url( 'approvals' ) );
			$count = Approvals::total( $key );
			echo '<a href="' . esc_url( $url ) . '"' . ( $key === $status ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . ' (' . esc_html( (string) $count ) . ')</a> ';
		}
		echo '</p>';

		$rows = Approvals::page( $status, $page, self::PER_PAGE );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing is waiting for approval.', 'autopotamus' ) . '</p>';
			return;
		}
		$abilities = Abilities::all();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Requests', 'autopotamus' ), number_format_i18n( Approvals::total( $status ) ) );
		echo '<table class="ap-table"><thead><tr>';
		foreach ( array( __( 'Request', 'autopotamus' ), __( 'Status', 'autopotamus' ), __( 'Change', 'autopotamus' ), __( 'Decision', 'autopotamus' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$user  = (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : false;
			$label = isset( $abilities[ $row['ability'] ] ) ? $abilities[ $row['ability'] ]['label'] : $row['ability'];
			$input = json_decode( (string) $row['input'], true );
			$input = is_array( $input ) ? $input : array();
			$hint  = apply_filters( 'autopotamus_approval_hint', '', (string) $row['ability'], $input );
			echo '<tr><td><strong>' . esc_html( $label ) . '</strong> (#' . esc_html( $row['id'] ) . ')<span class="ap-muted ap-draft__meta">' . esc_html( get_date_from_gmt( $row['created_at'], 'Y-m-d H:i' ) . ', ' . self::origin( (string) $row['source'] ) . ( $user ? ', ' . sprintf( /* translators: %s: WordPress user name. */ __( 'as user %s', 'autopotamus' ), $user->display_name ) : '' ) ) . '</span>';
			if ( ! empty( $input['note'] ) && is_scalar( $input['note'] ) ) {
				/* translators: %s: note typed by the sender. */
				echo '<span class="ap-muted ap-draft__meta">' . esc_html( sprintf( __( 'Sender note: %s', 'autopotamus' ), wp_html_excerpt( (string) $input['note'], 120, '...' ) ) ) . '</span>';
			}
			if ( is_string( $hint ) && '' !== $hint ) {
				echo '<span class="ap-muted ap-draft__meta">' . esc_html( $hint ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . esc_html( $labels[ $row['status'] ] ?? $row['status'] ) . '</td><td class="ap-change">';
			if ( '' !== $row['preview_before'] || '' !== $row['preview_after'] ) {
				$short = '' !== $row['preview_after'] ? $row['preview_after'] : $row['preview_before'];
				echo '<span class="ap-change__sum">' . esc_html( wp_html_excerpt( $short, 140, '...' ) ) . '</span>';
				echo '<details><summary>' . esc_html__( 'Show details', 'autopotamus' ) . '</summary>' . esc_html__( 'Now:', 'autopotamus' ) . ' <code>' . esc_html( $row['preview_before'] ) . '</code>' . esc_html__( 'After:', 'autopotamus' ) . ' <code>' . esc_html( $row['preview_after'] ) . '</code></details>';
			}
			echo '</td><td class="ap-actions">';
			if ( 'pending' === $row['status'] ) {
				foreach ( array(
					'approve' => __( 'Approve', 'autopotamus' ),
					'reject'  => __( 'Reject', 'autopotamus' ),
				) as $op => $text ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
					echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
					echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
					echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ) . '" />';
					echo '<button type="submit" class="button' . ( 'approve' === $op ? ' button-primary' : '' ) . '" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $text ) . '</button></form> ';
				}
			} else {
				$decider = (int) $row['decided_by'] ? get_userdata( (int) $row['decided_by'] ) : false;
				echo esc_html( $decider ? $decider->display_name : '' );
				if ( '' !== $row['note'] ) {
					echo '<span class="ap-muted ap-draft__meta">' . esc_html( $row['note'] ) . '</span>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', '' === $status ? Menu::url( 'approvals' ) : add_query_arg( 'status', $status, Menu::url( 'approvals' ) ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => (int) ceil( Approvals::total( $status ) / self::PER_PAGE ),
				'type'      => 'plain',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		if ( $links ) {
			echo '<p class="ap-pagination">' . wp_kses_post( $links ) . '</p>';
		}
	}
}
