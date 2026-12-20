<?php
/**
 * Revenue Manager > Affigato Offers: Creatives of the Affigato plugin on this site, copied into Offers on request.
 * Only the stored data of the creatives is read (post type affigato_creative); no Affigato class is called.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Offers;

defined( 'ABSPATH' ) || exit;

final class AffigatoPage {

	public const ACTION    = 'autopotamus_affigato_add';
	public const POST_TYPE = 'affigato_creative';
	public const NOTE      = 'Affigato creative #';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Whether Affigato's creatives exist on this site.
	 */
	public static function available(): bool {
		return post_type_exists( self::POST_TYPE );
	}

	/**
	 * Published creatives, newest first (up to 100).
	 *
	 * @return \WP_Post[]
	 */
	private static function creatives(): array {
		if ( ! self::available() ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'numberposts'      => 100,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * Creative ids that were already copied, found by the note stored with each Own offer.
	 *
	 * @return int[]
	 */
	private static function added(): array {
		$ids = array();
		foreach ( array( 'active', 'archived' ) as $status ) {
			foreach ( Offers::page( $status, 1, Offers::MAX ) as $row ) {
				if ( isset( $row['note'] ) && 0 === strpos( (string) $row['note'], self::NOTE ) ) {
					$ids[] = (int) substr( (string) $row['note'], strlen( self::NOTE ) );
				}
			}
		}
		return $ids;
	}

	/**
	 * Copy one creative into Offers.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['creative'] ) ? absint( wp_unslash( $_POST['creative'] ) ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			Notices::flash( 'error', __( 'That creative was not found.', 'autopotamus' ) );
		} elseif ( in_array( $id, self::added(), true ) ) {
			Notices::flash( 'error', __( 'That creative is already in your Offers.', 'autopotamus' ) );
		} else {
			$dest  = (string) get_post_meta( $id, '_affigato_dest', true );
			$saved = Offers::save(
				0,
				array(
					'name' => get_the_title( $post ),
					'kind' => 'own',
					'url'  => $dest,
					'note' => self::NOTE . $id,
				)
			);
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
			} else {
				Notices::flash( 'success', __( 'Added to your Offers as an Own offer.', 'autopotamus' ) );
			}
		}
		wp_safe_redirect( Menu::url( 'rev_affigato' ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		if ( ! self::available() ) {
			echo '<div class="ap-card">';
			Ui::card_head( __( 'Affigato Offers', 'autopotamus' ), __( 'Not active', 'autopotamus' ), 'warn' );
			echo '<p>' . esc_html__( 'The Affigato plugin is not active on this site, so there are no creatives to show. Activate Affigato and add banners or text links under its Creatives, and they will appear here.', 'autopotamus' ) . '</p></div>';
			return;
		}
		$rows  = self::creatives();
		$added = self::added();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Affigato Creatives', 'autopotamus' ), (string) count( $rows ), 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'These are the published creatives of your Affigato program. Adding one copies its title and destination address, unchanged, into your Offers as an Own offer. Affigato keeps tracking its own referral links; a link copied from here carries no referral code unless the destination address already has one.', 'autopotamus' ) . '</p>';
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No published creatives yet.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Title', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Type', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Destination', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Action', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$type = 'text' === (string) get_post_meta( $p->ID, '_affigato_type', true ) ? __( 'Text link', 'autopotamus' ) : __( 'Banner', 'autopotamus' );
			$dest = (string) get_post_meta( $p->ID, '_affigato_dest', true );
			echo '<tr><th scope="row">' . esc_html( get_the_title( $p ) ) . '</th><td>' . esc_html( $type ) . '</td><td>' . esc_html( $dest ) . '</td><td>';
			if ( in_array( (int) $p->ID, $added, true ) ) {
				echo '<span class="ap-badge ap-badge--ok">' . esc_html__( 'In Offers', 'autopotamus' ) . '</span>';
			} elseif ( '' === $dest ) {
				echo '<span class="ap-badge ap-badge--warn">' . esc_html__( 'No destination', 'autopotamus' ) . '</span>';
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="creative" value="' . esc_attr( (string) $p->ID ) . '" />';
				wp_nonce_field( self::ACTION );
				echo '<button type="submit" class="button">' . esc_html__( 'Add to Offers', 'autopotamus' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
