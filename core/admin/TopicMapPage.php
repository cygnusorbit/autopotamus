<?php
/**
 * Topic Map screen: clusters of keywords, with covered and gap states. Read-only; "Write it" opens AI Writer with the keyword chosen.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Keywords;
use Autopotamus\Core\TopicMap;

defined( 'ABSPATH' ) || exit;

final class TopicMapPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$keywords = Keywords::page( 'active', 1, TopicMap::MAX );
		if ( ! $keywords ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Topic Map', 'autopotamus' ) );
			echo '<p class="ap-muted">' . esc_html__( 'Add keywords first. The map groups your keywords into topics.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'keywords' ) ) . '">' . esc_html__( 'Open Keyword Research', 'autopotamus' ) . '</a></p></div>';
			return;
		}
		$posts  = TopicMap::posts();
		$map    = TopicMap::clusters( $keywords );
		$groups = $map['clusters'];
		if ( $map['standalone'] ) {
			$groups[] = array(
				'label'  => '',
				'pillar' => null,
				'items'  => $map['standalone'],
			);
		}
		$gaps = 0;
		foreach ( $groups as $gi => $group ) {
			$all                     = $group['pillar'] ? array_merge( array( $group['pillar'] ), $group['items'] ) : $group['items'];
			$groups[ $gi ]['rows']   = array();
			foreach ( $all as $row ) {
				$cover                    = TopicMap::cover( $row, $posts );
				$groups[ $gi ]['rows'][]  = array( $row, $cover );
				$gaps                    += $cover ? 0 : 1;
			}
		}
		$view = isset( $_GET['view'] ) && 'gaps' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'gaps' : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of what to show.
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Topic Map', 'autopotamus' ), sprintf( /* translators: 1: keywords, 2: gaps. */ __( '%1$d keywords, %2$d gaps', 'autopotamus' ), count( $keywords ), $gaps ), $gaps ? 'warn' : 'ok' );
		echo '<p class="ap-muted">' . esc_html__( 'Your active keywords, grouped by the words they share. No AI is used and nothing is sent anywhere. A keyword is covered when a post has it in the title, or AI Writer made a draft for it. A gap has no post yet.', 'autopotamus' ) . '</p></div>';
		Ui::sub_tabs(
			array(
				'all'  => array( __( 'All keywords', 'autopotamus' ), add_query_arg( 'view', 'all', Menu::url( 'seo_topic_map' ) ) ),
				'gaps' => array( __( 'Gaps only', 'autopotamus' ), add_query_arg( 'view', 'gaps', Menu::url( 'seo_topic_map' ) ) ),
			),
			$view,
			static function () use ( $groups, $view ): void {
				foreach ( $groups as $group ) {
					self::group( $group, 'gaps' === $view );
				}
			},
			__( 'Topic Map views', 'autopotamus' )
		);
	}

	/**
	 * One cluster as a card.
	 *
	 * @param array $group     label, pillar, rows (keyword row and cover).
	 * @param bool  $gaps_only Show only keywords without a post.
	 */
	private static function group( array $group, bool $gaps_only ): void {
		$rows = $group['rows'] ?? array();
		if ( $gaps_only ) {
			$rows = array_values( array_filter( $rows, static function ( array $r ): bool { return null === $r[1]; } ) );
		}
		if ( ! $rows ) {
			return;
		}
		$covered = count( array_filter( $group['rows'], static function ( array $r ): bool { return null !== $r[1]; } ) );
		if ( '' === $group['label'] ) {
			$title = __( 'Not grouped', 'autopotamus' );
		} elseif ( $group['pillar'] ) {
			/* translators: %s: pillar keyword. */
			$title = sprintf( __( 'Pillar: %s', 'autopotamus' ), $group['label'] );
		} else {
			/* translators: %s: shared word. */
			$title = sprintf( __( 'Topic: %s', 'autopotamus' ), $group['label'] );
		}
		echo '<div class="ap-card">';
		Ui::card_head( $title, sprintf( /* translators: 1: covered, 2: all. */ __( '%1$d of %2$d covered', 'autopotamus' ), $covered, count( $group['rows'] ) ) );
		echo '<table class="ap-table ap-topic-table"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Intent', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'State', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		$intents = Keywords::intents();
		foreach ( $rows as $r ) {
			$row   = $r[0];
			$cover = $r[1];
			echo '<tr><td>' . esc_html( (string) $row['keyword'] ) . ( $group['pillar'] && (int) $group['pillar']['id'] === (int) $row['id'] ? ' <span class="ap-badge ap-badge--info">' . esc_html__( 'Pillar', 'autopotamus' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $intents[ $row['intent'] ] ?? '' ) . '</td><td>';
			if ( $cover ) {
				$link = get_edit_post_link( $cover['id'], 'raw' );
				echo '<span class="ap-badge ap-badge--ok">' . esc_html__( 'Covered', 'autopotamus' ) . '</span></td><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $cover['title'] ) . '</a>' : esc_html( $cover['title'] ) );
			} else {
				echo '<span class="ap-badge ap-badge--warn">' . esc_html__( 'Gap', 'autopotamus' ) . '</span></td><td><a class="button" href="' . esc_url( add_query_arg( 'keyword_id', (int) $row['id'], Menu::url( 'writer' ) ) ) . '">' . esc_html__( 'Write it', 'autopotamus' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
