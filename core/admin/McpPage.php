<?php
/**
 * Settings > MCP and Abilities: what AI agents may ask this plugin to do. Toggle-Slide switch per action, all off by default.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Abilities;
use Autopotamus\Core\AgentPublish;
use Autopotamus\Core\Caps;
use Autopotamus\Core\Mcp;

defined( 'ABSPATH' ) || exit;

final class McpPage {

	public const ACTION = 'autopotamus_mcp';
	public const PUBLISH_ACTION = 'autopotamus_agent_publish';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::PUBLISH_ACTION, array( self::class, 'handle_publish' ) );
	}

	/**
	 * Save the switches.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$posted = isset( $_POST['ab'] ) && is_array( $_POST['ab'] ) ? wp_unslash( $_POST['ab'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the value 1 of known ids is read below.
		$on     = array();
		foreach ( array_keys( Abilities::all() ) as $id ) {
			if ( isset( $posted[ $id ] ) && '1' === (string) $posted[ $id ] ) {
				$on[] = $id;
			}
		}
		Mcp::save( $on );
		Notices::flash( 'success', __( 'Saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'set_mcp' ) );
		exit;
	}

	/**
	 * Save the publishing conditions.
	 */
	public static function handle_publish(): void {
		check_admin_referer( self::PUBLISH_ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$raw = array();
		foreach ( array_keys( AgentPublish::defaults() ) as $key ) {
			$raw[ $key ] = isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer() above.
		}
		update_option( AgentPublish::OPTION, AgentPublish::clean( $raw ), false );
		Notices::flash( 'success', __( 'Saved.', 'autopotamus' ) );
		wp_safe_redirect( Menu::url( 'set_mcp' ) );
		exit;
	}

	/**
	 * The card with the switch and the conditions.
	 */
	private static function publish_card(): void {
		$s = AgentPublish::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'Publishing by agents', 'autopotamus' ), $s['on'] ? __( 'On', 'autopotamus' ) : __( 'Off', 'autopotamus' ), $s['on'] ? 'warn' : 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::PUBLISH_ACTION ) . '" />';
		wp_nonce_field( self::PUBLISH_ACTION );
		Ui::toggle( 'on', $s['on'], __( 'Agent may approve and publish', 'autopotamus' ), __( 'Off by default. Your agent saves its article and publishes it without the Approval Queue when every condition below is met.', 'autopotamus' ) );
		echo '<p class="ap-muted">' . esc_html__( 'Articles go live before anyone reads them. The Content Score does not check facts, and publishing many unreviewed AI articles can break Google\'s spam policy. Autopilot publishing uses the same conditions and weekly limit, with its own switch on the Autopilot screen.', 'autopotamus' ) . '</p>';
		echo '<div class="ap-limit-fields"><p class="ap-limit-field"><label for="ap-agent-weekly">' . esc_html__( 'Most articles published in any 7 days (1 to 50)', 'autopotamus' ) . '</label>';
		echo '<input type="number" min="1" max="50" class="small-text" id="ap-agent-weekly" name="weekly" value="' . esc_attr( (string) $s['weekly'] ) . '" /></p>';
		echo '<p class="ap-limit-field"><label for="ap-agent-score">' . esc_html__( 'Lowest Content Score that may be published (50 to 100)', 'autopotamus' ) . '</label>';
		echo '<input type="number" min="50" max="100" class="small-text" id="ap-agent-score" name="min_score" value="' . esc_attr( (string) $s['min_score'] ) . '" /></p></div>';
		Ui::toggle( 'need_keyword', $s['need_keyword'], __( 'Needs a keyword from your list', 'autopotamus' ) );
		Ui::toggle( 'block_similar', $s['block_similar'], __( 'Refuse when a similar post exists', 'autopotamus' ) );
		Ui::toggle( 'need_length', $s['need_length'], __( 'Needs a length within your word range', 'autopotamus' ) );
		/* translators: 1: published by agents in the last 7 days, 2: weekly limit, 3: drafts an agent may save without the queue in 7 days. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Published by agents and Autopilot in the last 7 days: %1$d of %2$d. An agent may save up to %3$d drafts in 7 days without the Approval Queue. "Pause all AI" stops all of it.', 'autopotamus' ), count( AgentPublish::recent( 'published' ) ), $s['weekly'], AgentPublish::save_limit() ) ) . '</p>';
		if ( $s['on'] && array_diff( array( 'draft_save', 'draft_publish' ), Mcp::exposed() ) ) {
			echo '<p class="ap-muted">' . esc_html__( 'Agents that connect through MCP also need "Save a draft written by an AI agent" and "Approve and publish an AI agent draft" switched on below.', 'autopotamus' ) . '</p>';
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus' ) . '</button></p></form>';
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		$status = Mcp::status();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Connection', 'autopotamus' ), $status['api'] && $status['adapter'] ? __( 'Ready', 'autopotamus' ) : __( 'Not ready', 'autopotamus' ), $status['api'] && $status['adapter'] ? 'ok' : 'info' );
		if ( ! $status['api'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'This site does not have the WordPress Abilities API. Update WordPress to version 6.9 or newer to let AI agents use Autopotamus.', 'autopotamus' ) . '</p>';
		} elseif ( ! $status['adapter'] ) {
			echo '<p class="ap-muted">' . esc_html__( 'Agents connect through the free WordPress MCP Adapter plugin. It is not active on this site. Autopotamus does not install it for you.', 'autopotamus' ) . '</p>';
		} else {
			/* translators: %s: web address. */
			echo '<p class="ap-muted">' . esc_html( sprintf( __( 'The MCP Adapter is active. Its address is %s. An agent signs in as a WordPress user with an application password and can only do what that user may do.', 'autopotamus' ), $status['endpoint'] ) ) . '</p>';
		}
		echo '</div>';

		self::publish_card();

		$defs    = Abilities::all();
		$exposed = Mcp::exposed();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		Ui::card_head( __( 'What agents may ask for', 'autopotamus' ), (string) count( $exposed ) . ' / ' . count( $defs ), 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Everything is off until you switch it on. Medium and high risk requests from an agent wait in the Approval Queue until you approve them, except what you allow under Publishing by agents. Every request is written to the Activity Log.', 'autopotamus' ) . '</p>';
		foreach ( $defs as $id => $def ) {
			$parts = array();
			/* translators: %s: risk level (low, medium or high). */
			$parts[] = sprintf( __( 'Risk: %s', 'autopotamus' ), $def['risk'] );
			if ( $def['ai'] ) {
				$parts[] = __( 'Uses your AI provider', 'autopotamus' );
			}
			Ui::toggle( 'ab[' . $id . ']', in_array( $id, $exposed, true ), $def['label'], implode( '. ', $parts ) );
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus' ) . '</button></p></form>';
	}
}
