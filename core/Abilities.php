<?php
/**
 * Abilities registry: every action is registered once and every caller (admin screen, REST, MCP, cron) runs it through run().
 * Permission, pause switch, risk tier and the audit entry live here, not in the transport (plan section 10).
 *
 * An ability definition (add yours with the autopotamus_abilities filter):
 *   label (string), callback (callable taking an input array, returning an array or WP_Error; an optional 'summary' key becomes the log line),
 *   risk ('low' runs now; 'medium' and 'high' run on click from the admin screens, but are queued in the Approval Queue when requested through REST, MCP or cron; missing means 'high'),
 *   ai (bool: true when the ability uses an AI provider, so "Pause all AI" stops it), area (capability area, default 'admin').
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;


defined( 'ABSPATH' ) || exit;

final class Abilities {

	/**
	 * Valid abilities keyed by id.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$raw = apply_filters( 'autopotamus_abilities', self::core() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $def ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_]{1,40}$/', $id ) || ! is_array( $def ) ) {
				continue;
			}
			if ( empty( $def['label'] ) || ! is_string( $def['label'] ) || empty( $def['callback'] ) || ! is_callable( $def['callback'] ) ) {
				continue;
			}
			$risk          = isset( $def['risk'] ) && in_array( $def['risk'], array( 'low', 'medium', 'high' ), true ) ? $def['risk'] : 'high';
			$out[ $id ]    = array(
				'label'    => $def['label'],
				'callback' => $def['callback'],
				'risk'     => $risk,
				'ai'       => ! empty( $def['ai'] ),
				'area'     => isset( $def['area'] ) && is_string( $def['area'] ) ? $def['area'] : 'admin',
				'preview'  => isset( $def['preview'] ) && is_callable( $def['preview'] ) ? $def['preview'] : null,
				'schema'   => isset( $def['schema'] ) && is_array( $def['schema'] ) ? $def['schema'] : null,
			);
		}
		return $out;
	}

	/**
	 * Abilities Core ships.
	 *
	 * @return array<string,array>
	 */
	private static function core(): array {
		return array(
			'ping' => array(
				'label'    => __( 'Test ability', 'autopotamus' ),
				'callback' => array( self::class, 'ping' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'generate_text' => array(
				'label'    => __( 'Generate test text', 'autopotamus' ),
				'callback' => array( self::class, 'generate_text' ),
				'risk'     => 'low',
				'ai'       => true,
			),
			'test_edit'     => array(
				'label'    => __( 'Make a test change', 'autopotamus' ),
				'callback' => array( self::class, 'test_edit' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'undo_change'   => array(
				'label'    => __( 'Undo a change', 'autopotamus' ),
				'callback' => array( self::class, 'undo_change' ),
				'risk'     => 'low',
				'ai'       => false,
			),
			'test_edit_queued' => array(
				'label'    => __( 'Make a test change that needs approval', 'autopotamus' ),
				'callback' => array( self::class, 'test_edit' ),
				'preview'  => array( self::class, 'test_edit_preview' ),
				'risk'     => 'medium',
				'ai'       => false,
			),
		);
	}

	/**
	 * The test ability: proves a call goes through permission, logging and the registry. It changes nothing and calls nothing outside.
	 *
	 * @param array $input Unused.
	 */
	public static function ping( array $input ): array {
		unset( $input );
		return array(
			'result'  => 'pong',
			'summary' => __( 'Test ability ran.', 'autopotamus' ),
		);
	}

	/**
	 * Test ability: change the scratch option through the version store, so the change can be undone. Touches no post and no real setting.
	 *
	 * @param array $input Key value (text).
	 * @return array|\WP_Error
	 */
	public static function test_edit( array $input ) {
		$version = Versions::change_option( 'autopotamus_scratch', isset( $input['value'] ) && is_scalar( $input['value'] ) ? (string) $input['value'] : '' );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		return array(
			'summary'  => __( 'Changed the scratch value.', 'autopotamus' ),
			'versions' => array( $version ),
		);
	}

	/**
	 * Put a changed value back, unless it was changed again since.
	 *
	 * @param array $input Key version_id.
	 * @return array|\WP_Error
	 */
	public static function undo_change( array $input ) {
		$id     = absint( $input['version_id'] ?? 0 );
		$result = Versions::undo( $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		/* translators: %d: change number. */
		return array( 'summary' => sprintf( __( 'Undid change %d.', 'autopotamus' ), $id ) );
	}

	/**
	 * Before and after text for the Approval Queue when test_edit_queued is requested.
	 *
	 * @param array $input Key value (text).
	 * @return array{before:string,after:string}
	 */
	public static function test_edit_preview( array $input ): array {
		$current = get_option( 'autopotamus_scratch', '' );
		return array(
			'before' => is_string( $current ) ? $current : '',
			'after'  => isset( $input['value'] ) && is_scalar( $input['value'] ) ? (string) $input['value'] : '',
		);
	}

	/**
	 * Send a prompt to the default provider and return the reply. Refuses unless a provider, key, model, prices and a monthly budget are all set,
	 * and while the month's recorded cost has reached the budget. Records tokens and cost through the 'log' key (see run()).
	 *
	 * @param array $input Key prompt (text, up to 2000 characters).
	 * @return array|\WP_Error
	 */
	public static function generate_text( array $input ) {
		$prompt = isset( $input['prompt'] ) ? trim( (string) $input['prompt'] ) : '';
		if ( '' === $prompt ) {
			return new \WP_Error( 'autopotamus_prompt', __( 'Type a prompt first.', 'autopotamus' ) );
		}
		if ( mb_strlen( $prompt ) > 2000 ) {
			return new \WP_Error( 'autopotamus_prompt', __( 'The prompt is longer than 2000 characters.', 'autopotamus' ) );
		}
		$reply = Generator::complete( $prompt, (int) apply_filters( 'autopotamus_test_max_tokens', 300 ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		return array(
			'text'    => $reply['text'],
			'summary' => $reply['summary'],
			'log'     => $reply['log'],
		);
	}

	/**
	 * Run an ability for the current user and write one log row. Medium and high risk requests from REST, MCP or cron are queued for approval instead.
	 *
	 * @param string $id     Ability id.
	 * @param array  $input  Input for the callback.
	 * @param string $source admin, rest, mcp or cron.
	 * @return array|\WP_Error
	 */
	public static function run( string $id, array $input = array(), string $source = 'admin' ) {
		return self::dispatch( $id, $input, $source, false );
	}

	/**
	 * Run a request a person approved in the Approval Queue. Permission and the pause switch are checked again.
	 *
	 * @param string $id    Ability id.
	 * @param array  $input Saved input.
	 * @return array|\WP_Error
	 */
	public static function run_approved( string $id, array $input ) {
		return self::dispatch( $id, $input, 'admin', true );
	}

	/**
	 * Run an ability for the current user and write one log row. Returns the result array or a WP_Error.
	 *
	 * @param string $id     Ability id.
	 * @param array  $input  Input for the callback.
	 * @param string $source admin, rest, mcp or cron.
	 * @param bool   $approved True only when the Approval Queue runs a request a person approved.
	 * @return array|\WP_Error
	 */
	private static function dispatch( string $id, array $input, string $source, bool $approved ) {
		$start = microtime( true );
		$defs  = self::all();
		$base  = array(
			'ability' => $id,
			'source'  => $source,
			'user_id' => get_current_user_id(),
		);
		if ( ! isset( $defs[ $id ] ) ) {
			Runs::record( $base + array( 'status' => 'error', 'error' => 'unknown ability' ) );
			return new \WP_Error( 'autopotamus_unknown', __( 'Unknown ability.', 'autopotamus' ) );
		}
		$def = $defs[ $id ];
		if ( ! Caps::can( $def['area'] ) ) {
			Runs::record( $base + array( 'status' => 'denied', 'summary' => 'no permission' ) );
			return new \WP_Error( 'autopotamus_forbidden', __( 'You do not have permission to run this.', 'autopotamus' ) );
		}
		if ( $def['ai'] && Settings::get( 'pause_ai' ) ) {
			Runs::record( $base + array( 'status' => 'denied', 'summary' => 'AI is paused' ) );
			return new \WP_Error( 'autopotamus_paused', __( 'AI is paused. Switch off "Pause all AI" in Settings to run this.', 'autopotamus' ) );
		}
		if ( 'low' !== $def['risk'] && ! $approved && 'admin' !== $source && ! Autopilot::runs_directly( $id, $source ) && ! AgentPublish::runs_directly( $id, $source ) ) {
			$preview = array();
			if ( $def['preview'] ) {
				try {
					$preview = (array) call_user_func( $def['preview'], $input );
				} catch ( \Throwable $e ) {
					$preview = array();
				}
			}
			$queued = Approvals::create( $id, $input, $source, get_current_user_id(), (string) ( $preview['before'] ?? '' ), (string) ( $preview['after'] ?? '' ) );
			if ( ! $queued ) {
				Runs::record( $base + array( 'status' => 'error', 'error' => 'could not queue the request' ) );
				return new \WP_Error( 'autopotamus_queue', __( 'The request could not be queued.', 'autopotamus' ) );
			}
			/* translators: %d: request number. */
			$text = sprintf( __( 'Queued for approval as request %d.', 'autopotamus' ), $queued );
			Runs::record( $base + array( 'status' => 'pending_approval', 'summary' => $text ) );
			return array(
				'queued'      => true,
				'approval_id' => $queued,
				'summary'     => $text,
			);
		}
		try {
			$result = call_user_func( $def['callback'], $input );
		} catch ( \Throwable $e ) {
			Runs::record( $base + array( 'status' => 'error', 'error' => $e->getMessage(), 'duration_ms' => (int) ( ( microtime( true ) - $start ) * 1000 ) ) );
			return new \WP_Error( 'autopotamus_failed', __( 'The ability failed. See the Activity Log.', 'autopotamus' ) );
		}
		$ms = (int) ( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$spent = is_array( $data ) && isset( $data['log'] ) && is_array( $data['log'] ) ? $data['log'] : array();
			Runs::record( $spent + $base + array( 'status' => 'error', 'error' => $result->get_error_message(), 'duration_ms' => $ms ) );
			return $result;
		}
		$result = is_array( $result ) ? $result : array();
		$extra = isset( $result['log'] ) && is_array( $result['log'] ) ? $result['log'] : array();
		unset( $result['log'] );
		$version_ids = isset( $result['versions'] ) && is_array( $result['versions'] ) ? array_map( 'absint', $result['versions'] ) : array();
		unset( $result['versions'] );
		$run_id = Runs::record( $extra + $base + array( 'status' => 'ok', 'summary' => (string) ( $result['summary'] ?? '' ), 'duration_ms' => $ms ) );
		if ( $version_ids && $run_id ) {
			Versions::attach( $version_ids, $run_id );
		}
		return $result;
	}
}
