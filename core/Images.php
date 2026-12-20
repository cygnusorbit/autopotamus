<?php
/**
 * Images: ability fetch_image adds one licensed Pixabay image, or one AI-generated image (OpenAI), to an AI draft. Never publishes anything.
 * The image is downloaded to the Media Library (Pixabay forbids permanent hotlinking) and becomes the featured image.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Images {

	public const META_SOURCE = '_autopotamus_image_source';
	public const META_ID     = '_autopotamus_image_id';
	public const META_PAGE   = '_autopotamus_image_page';
	public const META_USER   = '_autopotamus_image_user';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
	}

	/**
	 * Add the ability. Medium risk: an admin click runs it, REST, MCP and cron requests wait in the Requests view.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'fetch_image' => array(
				'label'    => __( 'Add a licensed image to an AI draft', 'autopotamus' ),
				'callback' => array( self::class, 'ability_fetch' ),
				'preview'  => array( self::class, 'preview' ),
				'risk'     => 'medium',
			),
		);
	}

	/**
	 * Before and after text for the Requests view.
	 *
	 * @param array $input post_id.
	 * @return array{before:string,after:string}
	 */
	public static function preview( array $input ): array {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		return array(
			'before' => '',
			/* translators: %s: draft title. */
			'after'  => $post ? sprintf( __( 'Add an image to "%s"', 'autopotamus' ), $post->post_title ) : '',
		);
	}

	/**
	 * Is an image source chosen and its key saved?
	 */
	public static function ready(): bool {
		$id = (string) Settings::get( 'image_source' );
		if ( 'ai_openai' === $id ) {
			return null !== Secrets::get( ConnectionsPage::secret_id( 'openai' ) ) && '' !== (string) Settings::get( 'ai_image_model' ) && '' !== (string) Settings::get( 'ai_image_price' );
		}
		return 'pixabay' === $id && 'ok' === Secrets::status( ImageSources::secret_id( $id ) );
	}

	/**
	 * Only https addresses on pixabay.com or its subdomains are fetched or linked.
	 *
	 * @param string $url Address.
	 */
	public static function valid_host( string $url ): bool {
		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) && isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		return is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' ) && ( 'pixabay.com' === $host || ( strlen( $host ) > 12 && '.pixabay.com' === substr( $host, -12 ) ) );
	}

	/**
	 * Pick the first usable result: a Pixabay address for the image and its page, a known file type, not used before.
	 *
	 * @param array $json     Decoded Pixabay reply.
	 * @param array $used_ids Pixabay ids already used on this site.
	 * @return array{id:int,url:string,page:string,user:string,tags:string,ext:string}|null
	 */
	public static function pick( array $json, array $used_ids = array() ): ?array {
		foreach ( is_array( $json['hits'] ?? null ) ? $json['hits'] : array() as $hit ) {
			if ( ! is_array( $hit ) ) {
				continue;
			}
			$id   = isset( $hit['id'] ) ? (int) $hit['id'] : 0;
			$url  = isset( $hit['largeImageURL'] ) ? (string) $hit['largeImageURL'] : '';
			$page = isset( $hit['pageURL'] ) ? (string) $hit['pageURL'] : '';
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( $id < 1 || in_array( $id, $used_ids, true ) || ! self::valid_host( $url ) || ! self::valid_host( $page ) || ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) {
				continue;
			}
			return array(
				'id'   => $id,
				'url'  => $url,
				'page' => $page,
				'user' => isset( $hit['user'] ) ? (string) $hit['user'] : '',
				'tags' => isset( $hit['tags'] ) ? (string) $hit['tags'] : '',
				'ext'  => $ext,
			);
		}
		return null;
	}

	/**
	 * Alt text: up to five of Pixabay's tags for the picture, or the keyword when there are none.
	 *
	 * @param string $tags    Comma separated tags.
	 * @param string $keyword Draft keyword.
	 */
	public static function alt_text( string $tags, string $keyword ): string {
		$list = array_values( array_filter( array_map( 'trim', explode( ',', $tags ) ), 'strlen' ) );
		$alt  = implode( ', ', array_slice( $list, 0, 5 ) );
		return '' !== $alt ? $alt : $keyword;
	}

	/**
	 * Pixabay ids already used on this site (small list, admin click only).
	 *
	 * @return int[]
	 */
	private static function used_ids(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small result set, admin click only.
			)
		);
		$ids   = array();
		foreach ( $posts as $post_id ) {
			$ids[] = (int) get_post_meta( (int) $post_id, self::META_ID, true );
		}
		return $ids;
	}

	/**
	 * Search Pixabay for a keyword. Successful replies are cached for 24 hours, as Pixabay requires.
	 *
	 * @param string $keyword Search word.
	 * @param string $key     API key.
	 * @return array|\WP_Error Decoded reply.
	 */
	private static function search( string $keyword, string $key ) {
		$query = trim( mb_substr( $keyword, 0, 100 ) );
		$cache = 'autopotamus_px_' . md5( $query );
		$hit   = get_transient( $cache );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$response = wp_remote_get(
			add_query_arg(
				array(
					'key'         => rawurlencode( $key ),
					'q'           => rawurlencode( $query ),
					'image_type'  => 'photo',
					'orientation' => 'horizontal',
					'safesearch'  => 'true',
					'per_page'    => 10,
				),
				'https://pixabay.com/api/'
			),
			array(
				'timeout'     => 15,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error text from WordPress. */
			return new \WP_Error( 'autopotamus_image', sprintf( __( 'Could not reach Pixabay: %s', 'autopotamus' ), $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$test = ImageSources::interpret_test( 'Pixabay', $code, $body );
		if ( ! $test['ok'] ) {
			return new \WP_Error( 'autopotamus_image', $test['message'] );
		}
		$json = json_decode( $body, true );
		set_transient( $cache, $json, DAY_IN_SECONDS );
		return $json;
	}

	/**
	 * Convert to WebP only when switched on, the server can make WebP, and the file is not WebP already.
	 *
	 * @param string $ext       File extension.
	 * @param bool   $enabled   Setting image_webp.
	 * @param bool   $supported Server image editor supports WebP.
	 */
	public static function webp_wanted( string $ext, bool $enabled, bool $supported ): bool {
		return $enabled && $supported && 'webp' !== strtolower( $ext );
	}

	/**
	 * Try to make a WebP copy of a downloaded file. On success the original is removed and the new path returned; on any failure null (original kept).
	 *
	 * @param string $tmp Downloaded file.
	 * @param string $ext Its extension.
	 */
	private static function convert_webp( string $tmp, string $ext ): ?string {
		if ( ! self::webp_wanted( $ext, (bool) Settings::get( 'image_webp' ), (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) ) {
			return null;
		}
		$editor = wp_get_image_editor( $tmp );
		if ( is_wp_error( $editor ) ) {
			return null;
		}
		$out   = wp_tempnam( 'pixabay.webp' );
		$saved = $editor->save( $out, 'image/webp' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( (string) $saved['path'] ) || 0 === (int) filesize( (string) $saved['path'] ) ) {
			wp_delete_file( $out );
			return null;
		}
		if ( (string) $saved['path'] !== $out ) {
			wp_delete_file( $out );
		}
		wp_delete_file( $tmp );
		return (string) $saved['path'];
	}

	/**
	 * Ability fetch_image.
	 *
	 * @param array $input post_id.
	 * @return array|\WP_Error
	 */
	public static function ability_fetch( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
		if ( ! $post || 'post' !== $post->post_type || '1' !== (string) get_post_meta( $post->ID, Writer::META_AI, true ) ) {
			return new \WP_Error( 'autopotamus_image', __( 'That is not a draft written by the AI Writer.', 'autopotamus' ) );
		}
		if ( 'draft' !== $post->post_status ) {
			return new \WP_Error( 'autopotamus_image', __( 'Images are only added to drafts.', 'autopotamus' ) );
		}
		if ( has_post_thumbnail( $post->ID ) ) {
			return new \WP_Error( 'autopotamus_image', __( 'This draft already has a featured image.', 'autopotamus' ) );
		}
		if ( ! self::ready() ) {
			return new \WP_Error( 'autopotamus_image', __( 'Choose an image source and save its key on the Connections screen first.', 'autopotamus' ) );
		}
		if ( 'ai_openai' === (string) Settings::get( 'image_source' ) ) {
			return self::generate_ai( $post );
		}
		$keyword = (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true );
		$key     = Secrets::get( ImageSources::secret_id( 'pixabay' ) );
		if ( '' === $keyword || null === $key ) {
			return new \WP_Error( 'autopotamus_image', __( 'The keyword or the key could not be read.', 'autopotamus' ) );
		}
		$json = self::search( $keyword, $key );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$pick = self::pick( $json, self::used_ids() );
		if ( ! $pick ) {
			/* translators: %s: keyword. */
			return new \WP_Error( 'autopotamus_image', sprintf( __( 'Pixabay has no new usable image for "%s".', 'autopotamus' ), $keyword ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$tmp = download_url( $pick['url'], 30 );
		if ( is_wp_error( $tmp ) ) {
			/* translators: %s: error text from WordPress. */
			return new \WP_Error( 'autopotamus_image', sprintf( __( 'The image could not be downloaded: %s', 'autopotamus' ), $tmp->get_error_message() ) );
		}
		$attached = self::attach(
			$post,
			$tmp,
			$pick['ext'],
			'pixabay-' . $pick['id'],
			self::alt_text( $pick['tags'], $keyword ),
			array(
				self::META_SOURCE => 'pixabay',
				self::META_ID     => (string) $pick['id'],
				self::META_PAGE   => esc_url_raw( $pick['page'] ),
				self::META_USER   => sanitize_text_field( $pick['user'] ),
			)
		);
		if ( is_wp_error( $attached ) ) {
			return $attached;
		}
		return array(
			'post_id'  => $post->ID,
			/* translators: %s: draft title. */
			'summary'  => sprintf( __( 'Added a Pixabay image to "%s". It is the featured image.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ) . ( $attached['webp'] ? ' ' . __( 'Converted to WebP.', 'autopotamus' ) : '' ),
			'versions' => array( $attached['version'] ),
		);
	}

	/**
	 * Save a downloaded or generated file as the featured image of a draft, with its alt text and meta, and record the change so it can be undone.
	 * The temporary file is always used up (moved into the Media Library or deleted).
	 *
	 * @param \WP_Post $post      Draft.
	 * @param string   $tmp       Temporary file.
	 * @param string   $ext       File extension.
	 * @param string   $base      File name without extension.
	 * @param string   $alt       Alt text.
	 * @param array    $meta      Attachment meta, key => value.
	 * @return array{version:int,webp:bool}|\WP_Error
	 */
	private static function attach( \WP_Post $post, string $tmp, string $ext, string $base, string $alt, array $meta ) {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$webp = false;
		$conv = self::convert_webp( $tmp, $ext );
		if ( null !== $conv ) {
			$tmp  = $conv;
			$ext  = 'webp';
			$webp = true;
		}
		$attachment = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $base . '.' . $ext ),
				'tmp_name' => $tmp,
			),
			$post->ID
		);
		if ( is_wp_error( $attachment ) ) {
			wp_delete_file( $tmp );
			return new \WP_Error( 'autopotamus_image', $attachment->get_error_message() );
		}
		$attachment = (int) $attachment;
		update_post_meta( $attachment, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		foreach ( $meta as $meta_key => $meta_value ) {
			update_post_meta( $attachment, (string) $meta_key, $meta_value );
		}
		if ( ! set_post_thumbnail( $post->ID, $attachment ) ) {
			wp_delete_attachment( $attachment, true );
			return new \WP_Error( 'autopotamus_image', __( 'The image could not be set as the featured image, so it was removed.', 'autopotamus' ) );
		}
		$version = Versions::record_image( $post->ID, 0, $attachment );
		if ( is_wp_error( $version ) ) {
			delete_post_thumbnail( $post->ID );
			wp_delete_attachment( $attachment, true );
			return $version;
		}
		return array(
			'version' => (int) $version,
			'webp'    => $webp,
		);
	}

	/**
	 * Make one landscape image for a draft with OpenAI and save it as the featured image. Sends the article title to OpenAI. Costs the price per image the owner entered.
	 *
	 * @param \WP_Post $post Draft.
	 * @return array|\WP_Error
	 */
	private static function generate_ai( \WP_Post $post ) {
		$guard = Generator::check_budget( 'content' );
		if ( $guard ) {
			return $guard;
		}
		$key   = Secrets::get( ConnectionsPage::secret_id( 'openai' ) );
		$model = (string) Settings::get( 'ai_image_model' );
		$price = (string) Settings::get( 'ai_image_price' );
		if ( null === $key || '' === $model || '' === $price ) {
			return new \WP_Error( 'autopotamus_image', __( 'Save your OpenAI key on Connections and enter the image model and the price per image on the Images screen first.', 'autopotamus' ) );
		}
		$response = wp_remote_post(
			'https://api.openai.com/v1/images/generations',
			array(
				'timeout'     => max( 60, (int) Settings::get( 'ai_timeout' ) ),
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'model'  => $model,
						'prompt' => sprintf( 'A clean, realistic landscape featured image for a blog article titled "%s". No text, no watermarks, no logos.', mb_substr( wp_strip_all_tags( $post->post_title ), 0, 150 ) ),
						'n'      => 1,
						'size'   => '1536x1024',
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error text from WordPress. */
			return new \WP_Error( 'autopotamus_image', sprintf( __( 'Could not reach OpenAI: %s', 'autopotamus' ), $response->get_error_message() ) );
		}
		$picture = ImageSources::interpret_ai_image( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
		if ( ! $picture['ok'] ) {
			return new \WP_Error( 'autopotamus_image', $picture['message'] );
		}
		$cost = array(
			'provider'   => 'openai',
			'tokens_in'  => 0,
			'tokens_out' => 0,
			'cost_micro' => (int) round( (float) $price * 1000000 ),
		);
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}
		$tmp = wp_tempnam( 'ai-image.' . $picture['ext'] );
		if ( ! $wp_filesystem || ! $tmp || ! $wp_filesystem->put_contents( $tmp, $picture['data'] ) ) {
			return new \WP_Error( 'autopotamus_image', __( 'The picture could not be saved on this server. The image was still charged by OpenAI.', 'autopotamus' ), array( 'log' => $cost ) );
		}
		$keyword  = (string) get_post_meta( $post->ID, Writer::META_KEYWORD, true );
		$attached = self::attach( $post, $tmp, $picture['ext'], 'ai-' . $post->ID . '-' . time(), '' !== $keyword ? $keyword : $post->post_title, array( self::META_SOURCE => 'ai_openai' ) );
		if ( is_wp_error( $attached ) ) {
			return new \WP_Error( $attached->get_error_code(), $attached->get_error_message(), array( 'log' => $cost ) );
		}
		return array(
			'post_id'  => $post->ID,
			/* translators: %s: draft title. */
			'summary'  => sprintf( __( 'Made an AI image for "%s". It is the featured image.', 'autopotamus' ), mb_substr( $post->post_title, 0, 80 ) ) . ( $attached['webp'] ? ' ' . __( 'Converted to WebP.', 'autopotamus' ) : '' ),
			'versions' => array( $attached['version'] ),
			'log'      => $cost,
		);
	}

	/**
	 * Small image and credit for the Drafts view (already escaped), or an empty string.
	 *
	 * @param int $post_id Post id.
	 */
	public static function credit_html( int $post_id ): string {
		$thumb = (int) get_post_thumbnail_id( $post_id );
		$source = (string) get_post_meta( $thumb, self::META_SOURCE, true );
		if ( $thumb < 1 || ! in_array( $source, array( 'pixabay', 'ai_openai' ), true ) ) {
			return '';
		}
		$page = (string) get_post_meta( $thumb, self::META_PAGE, true );
		$user = (string) get_post_meta( $thumb, self::META_USER, true );
		$img  = (string) wp_get_attachment_image( $thumb, array( 64, 64 ), false, array( 'style' => 'display:block;margin-top:6px;height:auto;max-width:64px;' ) );
		if ( 'ai_openai' === $source ) {
			return $img . '<small>' . esc_html__( 'AI-generated image', 'autopotamus' ) . '</small>';
		}
		/* translators: %s: photographer name. */
		$text = '' !== $user ? sprintf( __( 'Image by %s on Pixabay', 'autopotamus' ), $user ) : __( 'Image from Pixabay', 'autopotamus' );
		return $img . '<small>' . ( self::valid_host( $page ) ? '<a href="' . esc_url( $page ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>' : esc_html( $text ) ) . '</small>';
	}
}
