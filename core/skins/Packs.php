<?php
/**
 * Skin packs. A pack is a folder: manifest.json, tokens.json, optional layouts/<slot>.json, optional images. One format for the built-in skin and for
 * skins that the Pro add-on registers. No code is allowed in a pack: only JSON, images and text files are read.
 *
 * Ported from DocuKnow core/Packs.php (plan 4I), with layouts (P133); no series or licence checks (the free build has none).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Skins;

use Autopotamus\Core\Layout\Tree;

defined( 'ABSPATH' ) || exit;

final class Packs {

	public const API       = 1;
	public const DEFAULT   = 'mint';
	private const MAX_JSON = 524288;
	private const ALLOWED  = array( 'json', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'md', 'txt' );

	/** @var array<string,array> */
	private static array $packs = array();

	/** @var array<string,string[]> */
	private static array $errors = array();

	/** @var bool */
	private static bool $loaded = false;

	/**
	 * Load and validate one pack folder.
	 *
	 * @param string $dir Pack directory.
	 * @return array{ok:bool,errors:string[],pack:?array}
	 */
	public static function load_dir( string $dir ): array {
		$dir    = rtrim( $dir, '/\\' );
		$errors = array();

		$manifest = self::read_json( $dir . '/manifest.json', $errors );
		if ( null === $manifest ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
				'pack'   => null,
			);
		}
		$id = isset( $manifest['id'] ) && is_string( $manifest['id'] ) ? $manifest['id'] : '';
		if ( ! preg_match( '/^[a-z0-9-]{2,40}$/', $id ) ) {
			$errors[] = 'manifest.id must be 2-40 characters: a-z, 0-9, dash';
		}
		if ( empty( $manifest['name'] ) || ! is_string( $manifest['name'] ) || strlen( $manifest['name'] ) > 60 ) {
			$errors[] = 'manifest.name is required (60 characters at most)';
		}
		$version = isset( $manifest['version'] ) && is_string( $manifest['version'] ) ? $manifest['version'] : '';
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			$errors[] = 'manifest.version must look like 1.0.0';
		}
		$api = $manifest['api'] ?? null;
		if ( ! is_int( $api ) || $api < 1 ) {
			$errors[] = 'manifest.api must be a whole number';
		} elseif ( $api > self::API ) {
			$errors[] = 'pack needs a newer Autopotamus (api ' . $api . ')';
		}

		$structure = isset( $manifest['structure'] ) && is_string( $manifest['structure'] ) ? $manifest['structure'] : Structures::DEFAULT;
		if ( ! Structures::has( $structure ) ) {
			$errors[] = 'manifest.structure is not a known page structure';
		}

		foreach ( self::forbidden_files( $dir ) as $file ) {
			$errors[] = 'file type not allowed in a pack: ' . $file;
		}

		$tokens     = Tokens::empty_set();
		$tokens_raw = self::read_json( $dir . '/tokens.json', $errors );
		if ( null !== $tokens_raw ) {
			$result = Tokens::sanitize_set( $tokens_raw );
			$tokens = $result['set'];
			$errors = array_merge( $errors, $result['errors'] );
		}

		// Layouts (P133): layouts/<slot>.json, one tree per slot, checked by Tree::validate; unknown slots and invalid trees are refused.
		$layouts = array();
		$files   = glob( $dir . '/layouts/*.json' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$slot = basename( $file, '.json' );
			if ( ! Tree::is_slot( $slot ) ) {
				$errors[] = 'layouts/' . basename( $file ) . ': unknown slot';
				continue;
			}
			$tree = self::read_json( $file, $errors );
			if ( null === $tree ) {
				continue;
			}
			$check = Tree::validate( $tree );
			if ( ! $check['ok'] ) {
				foreach ( $check['errors'] as $message ) {
					$errors[] = 'layouts/' . $slot . '.json: ' . $message;
				}
				continue;
			}
			$layouts[ $slot ] = $tree;
		}

		// Contrast gate (plan 4I): the foundation defaults plus this pack must pass, in light and in dark.
		if ( ! $errors ) {
			$layers = array( Tokens::defaults(), $tokens );
			$errors = Contrast::failures( Tokens::resolve( $layers, 'light' ), Tokens::resolve( $layers, 'dark' ) );
		}

		if ( $errors ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
				'pack'   => null,
			);
		}
		return array(
			'ok'     => true,
			'errors' => array(),
			'pack'   => array(
				'id'          => $id,
				'name'        => (string) $manifest['name'],
				'version'     => $version,
				'description' => isset( $manifest['description'] ) && is_string( $manifest['description'] ) ? $manifest['description'] : '',
				'tokens'      => $tokens,
				'layouts'     => $layouts,
				'structure'   => $structure,
				'dir'         => $dir,
			),
		);
	}

	/**
	 * Check a pack given as data (a custom skin) with the same rules as a skin folder: manifest, tokens, layouts and the contrast gate.
	 *
	 * @param array $data id, name, description, tokens, layouts (slot => tree).
	 * @return array{ok:bool,errors:string[],pack:?array}
	 */
	public static function from_data( array $data ): array {
		$errors = array();
		$id     = isset( $data['id'] ) && is_string( $data['id'] ) ? $data['id'] : '';
		if ( ! preg_match( '/^[a-z0-9-]{2,40}$/', $id ) ) {
			$errors[] = 'id must be 2-40 characters: a-z, 0-9, dash';
		}
		$name = isset( $data['name'] ) && is_string( $data['name'] ) ? $data['name'] : '';
		if ( '' === $name || strlen( $name ) > 60 ) {
			$errors[] = 'name is required (60 characters at most)';
		}
		$result = Tokens::sanitize_set( $data['tokens'] ?? array() );
		$tokens = $result['set'];
		$errors = array_merge( $errors, $result['errors'] );

		$layouts = array();
		foreach ( is_array( $data['layouts'] ?? null ) ? $data['layouts'] : array() as $slot => $tree ) {
			$slot = (string) $slot;
			if ( ! Tree::is_slot( $slot ) || ! is_array( $tree ) ) {
				$errors[] = 'layouts/' . $slot . ': unknown slot';
				continue;
			}
			$check = Tree::validate( $tree );
			if ( ! $check['ok'] ) {
				foreach ( $check['errors'] as $message ) {
					$errors[] = 'layouts/' . $slot . ': ' . $message;
				}
				continue;
			}
			$layouts[ $slot ] = $tree;
		}
		if ( ! $errors ) {
			$layers = array( Tokens::defaults(), $tokens );
			$errors = Contrast::failures( Tokens::resolve( $layers, 'light' ), Tokens::resolve( $layers, 'dark' ) );
		}
		if ( $errors ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
				'pack'   => null,
			);
		}
		return array(
			'ok'     => true,
			'errors' => array(),
			'pack'   => array(
				'id'          => $id,
				'name'        => $name,
				'version'     => '1.0.0',
				'description' => isset( $data['description'] ) && is_string( $data['description'] ) ? $data['description'] : '',
				'tokens'      => $tokens,
				'layouts'     => $layouts,
				'structure'   => isset( $data['structure'] ) && is_string( $data['structure'] ) && Structures::has( $data['structure'] ) ? $data['structure'] : Structures::DEFAULT,
				'dir'         => '',
			),
		);
	}

	/**
	 * Add a checked pack. A pack never replaces one that another source already registered.
	 *
	 * @param array  $pack   Pack from load_dir or from_data.
	 * @param string $source 'core', 'pro' or 'custom'.
	 */
	public static function add( array $pack, string $source ): bool {
		if ( isset( self::$packs[ $pack['id'] ] ) && self::$packs[ $pack['id'] ]['source'] !== $source ) {
			self::$errors[ (string) $pack['id'] ] = array( 'The skin id "' . $pack['id'] . '" is already used by a ' . self::$packs[ $pack['id'] ]['source'] . ' skin.' );
			return false;
		}
		$pack['source']             = $source;
		self::$packs[ $pack['id'] ] = $pack;
		return true;
	}

	/**
	 * Keep refusal messages for a pack that could not be loaded.
	 *
	 * @param string   $key    Folder or name.
	 * @param string[] $errors Messages.
	 */
	public static function note_errors( string $key, array $errors ): void {
		self::$errors[ $key ] = $errors;
	}

	/**
	 * Read a JSON file into an array. Adds to $errors and returns null on failure.
	 *
	 * @param string $file   Path.
	 * @param array  $errors Errors.
	 */
	private static function read_json( string $file, array &$errors ): ?array {
		$name = basename( $file );
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			$errors[] = $name . ': missing';
			return null;
		}
		if ( filesize( $file ) > self::MAX_JSON ) {
			$errors[] = $name . ': larger than 512 KB';
			return null;
		}
		$data = json_decode( (string) file_get_contents( $file ), true, 32 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled pack file.
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			$errors[] = $name . ': not valid JSON';
			return null;
		}
		return $data;
	}

	/**
	 * Files in a pack that are not on the allow-list (code, scripts, svg, hidden files).
	 *
	 * @param string $dir Pack directory.
	 * @return string[] Relative paths.
	 */
	private static function forbidden_files( string $dir ): array {
		$bad = array();
		if ( ! is_dir( $dir ) ) {
			return $bad;
		}
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || '.DS_Store' === $file->getFilename() ) {
				continue;
			}
			$ext = strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) );
			if ( 0 === strpos( $file->getFilename(), '.' ) || ! in_array( $ext, self::ALLOWED, true ) ) {
				$bad[] = ltrim( substr( $file->getPathname(), strlen( $dir ) ), '/\\' );
			}
		}
		return $bad;
	}

	/**
	 * Register one pack folder. Returns false and keeps the errors if it fails validation.
	 *
	 * @param string $dir    Pack directory.
	 * @param string $source 'core' or 'pro'.
	 */
	public static function register_dir( string $dir, string $source = 'core' ): bool {
		$result = self::load_dir( $dir );
		if ( ! $result['ok'] ) {
			self::$errors[ $dir ] = $result['errors'];
			return false;
		}
		$pack = $result['pack'];
		// A pack never replaces one that another source already registered (a Pro pack cannot take over the built-in "mint").
		if ( isset( self::$packs[ $pack['id'] ] ) && self::$packs[ $pack['id'] ]['source'] !== $source ) {
			self::$errors[ $dir ] = array( 'The skin id "' . $pack['id'] . '" is already used by a ' . self::$packs[ $pack['id'] ]['source'] . ' skin.' );
			return false;
		}
		$pack['source']             = $source;
		self::$packs[ $pack['id'] ] = $pack;
		return true;
	}

	/**
	 * Register every pack folder inside a root folder.
	 *
	 * @param string $root   Folder that holds pack folders.
	 * @param string $source Source label.
	 * @return int Number registered.
	 */
	public static function register_tree( string $root, string $source = 'core' ): int {
		$count = 0;
		$dirs  = glob( rtrim( $root, '/\\' ) . '/*', GLOB_ONLYDIR );
		foreach ( is_array( $dirs ) ? $dirs : array() as $dir ) {
			if ( is_file( $dir . '/manifest.json' ) && self::register_dir( $dir, $source ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Load the built-in packs once, then let the Pro add-on register its own.
	 */
	private static function ensure_loaded(): void {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;
		if ( defined( 'AUTOPOTAMUS_DIR' ) ) {
			self::register_tree( AUTOPOTAMUS_DIR . 'skins', 'core' );
		}
		do_action( 'autopotamus_register_skins' );
		UserSkins::register();
	}

	/**
	 * All registered packs.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		self::ensure_loaded();
		return self::$packs;
	}

	/**
	 * One pack by id.
	 *
	 * @param string $id Pack id.
	 */
	public static function get( string $id ): ?array {
		self::ensure_loaded();
		return self::$packs[ $id ] ?? null;
	}

	/**
	 * Id of the active pack. The skin screen will set it through the filter.
	 */
	public static function active_id(): string {
		return sanitize_key( (string) apply_filters( 'autopotamus_active_skin', self::DEFAULT ) );
	}

	/**
	 * The active pack, else the default pack, else the first one, else null (the defaults then apply).
	 */
	public static function active(): ?array {
		$all = self::all();
		$id  = self::active_id();
		if ( isset( $all[ $id ] ) ) {
			return $all[ $id ];
		}
		if ( isset( $all[ self::DEFAULT ] ) ) {
			return $all[ self::DEFAULT ];
		}
		$first = reset( $all );
		return false === $first ? null : $first;
	}

	/**
	 * Page structure of the active skin (classic, rail or right); the page frame prints it so core CSS can follow it.
	 */
	public static function structure(): string {
		$pack = self::active();
		return null !== $pack && ! empty( $pack['structure'] ) && Structures::has( (string) $pack['structure'] ) ? (string) $pack['structure'] : Structures::DEFAULT;
	}

	/**
	 * Layout tree for a slot (for example "frame"): the active skin's, else the default skin's, else the built-in one.
	 *
	 * @param string $slot Slot id.
	 */
	public static function layout_for( string $slot ): array {
		$pack = self::active();
		if ( null !== $pack && isset( $pack['layouts'][ $slot ] ) ) {
			return $pack['layouts'][ $slot ];
		}
		$base = self::get( self::DEFAULT );
		if ( null !== $base && isset( $base['layouts'][ $slot ] ) ) {
			return $base['layouts'][ $slot ];
		}
		return Tree::fallback( $slot );
	}

	/**
	 * Validation errors by pack folder.
	 *
	 * @return array<string,string[]>
	 */
	public static function errors(): array {
		self::ensure_loaded();
		return self::$errors;
	}

	/**
	 * Forget everything (used by tests).
	 */
	public static function reset(): void {
		self::$packs  = array();
		self::$errors = array();
		self::$loaded = false;
	}
}
