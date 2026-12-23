<?php
/**
 * The named blocks of the page frame (plan 4I): the header bar, the module column, the title and the screen. The frame layout of the active skin
 * (skins/<id>/layouts/frame.json, see core/layout) places them; the markup is the same whichever skin places them.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Layout\Components;
use Autopotamus\Core\Layout\Screens;

defined( 'ABSPATH' ) || exit;

final class FrameParts {

	/**
	 * Register the four blocks (safe to call more than once).
	 */
	public static function register(): void {
		Components::register( 'shell.bar', array( __CLASS__, 'bar' ) );
		Components::register( 'shell.nav', array( __CLASS__, 'nav' ) );
		Components::register( 'shell.title', array( __CLASS__, 'title' ) );
		Components::register( 'shell.screen', array( __CLASS__, 'screen' ) );
	}

	/**
	 * The header bar with the name, version, screen name and help links. Outside a module only; inside a module the column carries the name.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Frame context: group, current, bar_label, title, body.
	 */
	public static function bar( array $props, array $ctx ): void {
		if ( '' !== (string) ( $ctx['group'] ?? '' ) ) {
			return;
		}
		echo '<header class="ap-bar"><img class="ap-bar__logo" src="' . esc_url( AUTOPOTAMUS_URL . 'assets/img/autopotamus-logo.png' ) . '" alt="" width="28" height="28" /><span class="ap-bar__name">' . esc_html__( 'Autopotamus', 'autopotamus' ) . '</span>';
		echo '<span class="ap-bar__version">' . esc_html( AUTOPOTAMUS_VERSION ) . '</span><span class="ap-bar__sep" aria-hidden="true">/</span>';
		echo '<span class="ap-bar__screen">' . esc_html( (string) ( $ctx['bar_label'] ?? '' ) ) . '</span>';
		Shell::links();
		echo '</header>';
	}

	/**
	 * The module column (inside a module only).
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Frame context.
	 */
	public static function nav( array $props, array $ctx ): void {
		$group = (string) ( $ctx['group'] ?? '' );
		if ( '' === $group ) {
			return;
		}
		Ui::column( Menu::column( $group ), (string) ( $ctx['bar_label'] ?? '' ) );
	}

	/**
	 * The help links (inside a module) and the screen title.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Frame context.
	 */
	public static function title( array $props, array $ctx ): void {
		if ( '' !== (string) ( $ctx['group'] ?? '' ) ) {
			echo '<div class="ap-linkbar">';
			Shell::links();
			echo '</div>';
		}
		echo '<h1 class="ap-main__title">' . esc_html( (string) ( $ctx['title'] ?? '' ) ) . '</h1><hr class="wp-header-end" />';
	}

	/**
	 * The screen itself.
	 *
	 * @param array $props Props from the layout (none).
	 * @param array $ctx   Frame context.
	 */
	public static function screen( array $props, array $ctx ): void {
		if ( ! isset( $ctx['body'] ) || ! is_callable( $ctx['body'] ) ) {
			return;
		}
		$id = strtolower( (string) preg_replace( '/[^a-z0-9_]+/i', '_', (string) ( $ctx['screen'] ?? '' ) ) );
		if ( '' === $id ) {
			call_user_func( $ctx['body'] );
			return;
		}
		$before = Screens::drawn();
		ob_start();
		call_user_func( $ctx['body'] );
		$html = (string) ob_get_clean();
		if ( Screens::drawn() !== $before ) {
			// The screen built its own blocks and drew its own slot.
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the screen's own escaped output.
			return;
		}
		// Any other screen is one block, "body": the whole screen as it always was.
		Screens::render(
			$id,
			array(
				'body' => static function () use ( $html ): void {
					echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the screen's own escaped output.
				},
			)
		);
	}
}
