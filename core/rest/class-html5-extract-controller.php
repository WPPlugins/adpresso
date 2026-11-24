<?php

namespace AdPresso\Api;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_Error;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the REST API request for extracting HTML5 ZIP files from the Media Library.
 */
class Html5ExtractController {

	/**
	 * File types an HTML5 creative may contain; everything else is removed after extraction.
	 */
	public const ALLOWED_EXTENSIONS = [
		'html',
		'htm',
		'js',
		'mjs',
		'css',
		'json',
		'map',
		'txt',
		'xml',
		'svg',
		'png',
		'jpg',
		'jpeg',
		'gif',
		'webp',
		'avif',
		'bmp',
		'ico',
		'mp4',
		'webm',
		'ogv',
		'mp3',
		'ogg',
		'wav',
		'm4a',
		'woff',
		'woff2',
		'ttf',
		'otf',
		'eot',
	];

	/**
	 * Name parts ad blocker lists match in paths (e.g. "/ads/index.", "/advert."), besides sizes like 728x90.
	 */
	private const BLOCKED_WORDS = [
		'ad',
		'ads',
		'adv',
		'advert',
		'adverts',
		'advertisement',
		'advertisements',
		'advertising',
		'adbanner',
		'adframe',
		'adimage',
		'adimg',
		'adunit',
		'adserver',
		'banner',
		'banners',
		'sponsor',
		'sponsored',
		'werbung',
		'promo',
		'popup',
		'popunder',
	];

	/**
	 * Text files whose references to renamed files are rewritten.
	 */
	private const TEXT_EXTENSIONS = [ 'html', 'htm', 'js', 'mjs', 'css', 'json', 'svg', 'xml' ];

	/**
	 * Registers the WP hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the necessary REST routes.
	 */
	public function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/extract-html5', [
			'methods'             => WP_REST_Server::CREATABLE, // POST
			'callback'            => [ $this, 'extract_zip' ],
			'permission_callback' => [ $this, 'can_extract' ],
			'args'                => [
				'attachment_id' => [
					'required'          => true,
					'type'              => 'integer',
					'minimum'           => 1,
					'sanitize_callback' => 'absint',
				],
			],
		] );
	}

	/**
	 * The creative runs same-origin with scripts, so extracting it needs the same trust as unfiltered HTML.
	 *
	 * @param WP_REST_Request $request The extract request.
	 *
	 * @return bool
	 */
	public function can_extract( WP_REST_Request $request ): bool {
		$attachment_id = absint( $request->get_param( 'attachment_id' ) );

		return current_user_can( 'upload_files' )
			&& current_user_can( 'unfiltered_html' )
			&& ( ! $attachment_id || current_user_can( 'edit_post', $attachment_id ) );
	}

	/**
	 * Handles the extraction process.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function extract_zip( WP_REST_Request $request ): WP_Error|WP_REST_Response {
		$attachment_id = absint( $request->get_param( 'attachment_id' ) );

		if ( empty( $attachment_id ) ) {
			return new WP_Error( 'missing_id', __( 'Attachment ID is missing.', 'adpresso' ), [ 'status' => 400 ] );
		}

		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error( 'file_not_found', __( 'ZIP file not found on server.', 'adpresso' ), [ 'status' => 404 ] );
		}

		if ( strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) ) !== 'zip' ) {
			return new WP_Error( 'not_a_zip', __( 'The selected file is not a ZIP archive.', 'adpresso' ), [ 'status' => 400 ] );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return new WP_Error( 'upload_error', $upload_dir['error'], [ 'status' => 500 ] );
		}

		// Random suffix: the public folder name must not be guessable.
		$relative_base_dir = defined( 'AdPresso\Constants::HTML5_DIR' ) ? Constants::HTML5_DIR : 'adpresso-html5';
		$unique_dir_name   = 'ad_' . $attachment_id . '_' . time() . '_' . strtolower( wp_generate_password( 12, false, false ) );
		$relative_path     = trailingslashit( $relative_base_dir ) . $unique_dir_name;
		$absolute_dir      = trailingslashit( $upload_dir['basedir'] ) . $relative_path;

		// Extracted and filtered outside the uploads folder, so no disallowed file is ever publicly reachable.
		$temp_dir = trailingslashit( get_temp_dir() ) . 'adpresso-html5-' . wp_generate_password( 20, false, false );
		if ( ! $wp_filesystem->mkdir( $temp_dir, FS_CHMOD_DIR ) ) {
			return new WP_Error( 'mkdir_failed', __( 'Could not create target directory.', 'adpresso' ), [ 'status' => 500 ] );
		}
		// Windows' system temp folder lets PHP create folders but not list them: use wp-content/upgrade like core updates.
		$listing = is_dir( $temp_dir ) ? @opendir( $temp_dir ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a refused listing is the expected failure here.
		if ( false === $listing ) {
			$wp_filesystem->rmdir( $temp_dir );
			$temp_dir = trailingslashit( WP_CONTENT_DIR ) . 'upgrade/adpresso-html5-' . wp_generate_password( 20, false, false );
			if ( ! wp_mkdir_p( $temp_dir ) ) {
				return new WP_Error( 'mkdir_failed', __( 'Could not create target directory.', 'adpresso' ), [ 'status' => 500 ] );
			}
		} elseif ( $listing ) {
			closedir( $listing );
		}

		$result = unzip_file( $file_path, $temp_dir );

		if ( true !== $result ) {
			$wp_filesystem->rmdir( $temp_dir, true );
			$error_msg = is_wp_error( $result ) ? $result->get_error_message() : __( 'Failed to extract ZIP.', 'adpresso' );

			return new \WP_Error( 'extract_failed', $error_msg, [ 'status' => 500 ] );
		}

		self::remove_disallowed_files( $temp_dir );
		self::neutralize_names( $temp_dir );

		if ( ! self::move_dir( $temp_dir, $absolute_dir ) ) {
			$wp_filesystem->rmdir( $temp_dir, true );

			return new WP_Error( 'move_failed', __( 'Could not move the extracted files into the uploads folder.', 'adpresso' ), [ 'status' => 500 ] );
		}

		return new WP_REST_Response(
			[
				'directory'      => $relative_path,
				'external_hosts' => self::find_ad_server_hosts( $absolute_dir ),
			],
			200
		);
	}

	/**
	 * Moves the filtered folder into uploads; copies when a rename across filesystems fails.
	 *
	 * @param string $from Filtered temp folder.
	 * @param string $to   Target folder (must not exist yet).
	 *
	 * @return bool
	 */
	private static function move_dir( string $from, string $to ): bool {
		global $wp_filesystem;

		if ( ! wp_mkdir_p( dirname( $to ) ) ) {
			return false;
		}
		if ( $wp_filesystem->move( $from, $to ) ) {
			return true;
		}
		if ( ! $wp_filesystem->mkdir( $to, FS_CHMOD_DIR ) ) {
			return false;
		}
		if ( true !== copy_dir( $from, $to ) ) {
			$wp_filesystem->rmdir( $to, true );

			return false;
		}
		$wp_filesystem->rmdir( $from, true );

		return true;
	}

	/**
	 * Keeps only creative file types in the public uploads folder: no PHP, no .htaccess, no links.
	 *
	 * @param string $dir Extracted directory.
	 *
	 * @return string[] Removed paths.
	 */
	public static function remove_disallowed_files( string $dir ): array {
		if ( ! is_dir( $dir ) ) {
			return [];
		}

		$removed  = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $entry ) {
			$path = $entry->getPathname();
			if ( $entry->isLink() ) {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- inside our own fresh extraction dir.
				$removed[] = $path;
			} elseif ( $entry->isFile() ) {
				$name      = $entry->getFilename();
				$extension = strtolower( $entry->getExtension() );
				// Also "x.php.png": some server setups run any file with a .php part.
				$executable = (bool) preg_match( '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp)(\.|$)/i', $name );
				if ( str_starts_with( $name, '.' ) || $executable || ! in_array( $extension, self::ALLOWED_EXTENSIONS, true ) ) {
					wp_delete_file( $path );
					$removed[] = $path;
				}
			}
		}

		return $removed;
	}

	/**
	 * Renames what ad blocker lists catch by name (sizes like "_728x90.", "/ads/", "advert."): the entry file becomes
	 * index.html, folders on its path and referenced files get neutral names, references in text files follow.
	 * A file no text file names keeps its name, it may be built in a script.
	 *
	 * @param string $dir Extracted directory.
	 *
	 * @return array<string, string> Old relative path => new name.
	 */
	public static function neutralize_names( string $dir ): array {
		if ( ! is_dir( $dir ) ) {
			return [];
		}
		$dir = rtrim( str_replace( '\\', '/', $dir ), '/' );

		$entries  = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $iterator as $entry ) {
			$entries[ substr( str_replace( '\\', '/', $entry->getPathname() ), strlen( $dir ) + 1 ) ] = $entry->isDir();
		}

		$texts = [];
		foreach ( $entries as $rel => $is_dir ) {
			if ( ! $is_dir && in_array( strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) ), self::TEXT_EXTENSIONS, true ) ) {
				$texts[ $rel ] = (string) file_get_contents( $dir . '/' . $rel ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in our fresh extraction dir.
			}
		}

		$entry_file  = self::find_entry( array_keys( array_filter( $entries, static fn( bool $is_dir ) => ! $is_dir ) ) );
		$entry_path  = null === $entry_file ? [] : explode( '/', $entry_file );
		$entry_dirs  = [];
		$entry_trail = '';
		foreach ( array_slice( $entry_path, 0, -1 ) as $segment ) {
			$entry_trail                = ltrim( $entry_trail . '/' . $segment, '/' );
			$entry_dirs[ $entry_trail ] = true;
		}

		$taken   = array_fill_keys( array_keys( $entries ), true );
		$renames = [];
		$by_name = [];
		$counter = 0;
		foreach ( $entries as $rel => $is_dir ) {
			$name   = basename( $rel );
			$parent = dirname( $rel );
			$prefix = '.' === $parent ? '' : $parent . '/';

			if ( $rel === $entry_file ) {
				if ( 'index.html' !== strtolower( $name ) && 'index.htm' !== strtolower( $name ) && ! isset( $taken[ $prefix . 'index.html' ] ) ) {
					$renames[ $rel ]                 = 'index.html';
					$taken[ $prefix . 'index.html' ] = true;
				}
				continue;
			}
			if ( ! self::is_blocked_name( $name, $is_dir ) ) {
				continue;
			}
			if ( ! isset( $entry_dirs[ $rel ] ) && ! self::is_referenced( $name, $is_dir, $texts ) ) {
				continue;
			}
			// The same name in two folders gets the same new name, references are rewritten by name.
			if ( isset( $by_name[ $name ] ) ) {
				if ( ! isset( $taken[ $prefix . $by_name[ $name ] ] ) ) {
					$renames[ $rel ]                      = $by_name[ $name ];
					$taken[ $prefix . $by_name[ $name ] ] = true;
				}
				continue;
			}
			$extension = $is_dir ? '' : strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			do {
				$new = ( $is_dir ? 'd' : 'f' ) . ( ++$counter ) . ( '' !== $extension ? '.' . $extension : '' );
			} while ( isset( $taken[ $prefix . $new ] ) );
			$renames[ $rel ]         = $new;
			$taken[ $prefix . $new ] = true;
			$by_name[ $name ]        = $new;
		}

		if ( ! $renames ) {
			return [];
		}

		// References follow the names, by name, as the creative writes them relative to its own folder.
		$texts_before = $texts;
		foreach ( $renames as $rel => $new ) {
			foreach ( array_unique( [ basename( $rel ), rawurlencode( basename( $rel ) ) ] ) as $old ) {
				$pattern = self::reference_pattern( $old, $entries[ $rel ] );
				foreach ( $texts as $file => $content ) {
					$texts[ $file ] = (string) preg_replace( $pattern, $new, $content );
				}
			}
		}
		foreach ( $texts as $file => $content ) {
			if ( $content !== $texts_before[ $file ] ) {
				file_put_contents( $dir . '/' . $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- local file in our fresh extraction dir.
			}
		}

		// Deepest first, so a renamed folder never moves a path that is still to be renamed.
		$order = array_keys( $renames );
		usort( $order, static fn( string $a, string $b ) => substr_count( $b, '/' ) <=> substr_count( $a, '/' ) );
		foreach ( $order as $rel ) {
			rename( $dir . '/' . $rel, dirname( $dir . '/' . $rel ) . '/' . $renames[ $rel ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- inside our own fresh extraction dir.
		}

		return $renames;
	}

	/**
	 * Google ad server hosts the creative loads from (Google Web Designer's Ad Manager / DV360 environments).
	 * Ad blockers stop these requests whatever the files are called, so the admin gets a hint.
	 *
	 * @param string $dir Extracted directory.
	 *
	 * @return string[] Hosts found, e.g. "s0.2mdn.net".
	 */
	public static function find_ad_server_hosts( string $dir ): array {
		if ( ! is_dir( $dir ) ) {
			return [];
		}

		$hosts    = [];
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), self::TEXT_EXTENSIONS, true ) ) {
				continue;
			}
			$content = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file of the creative.
			if ( preg_match_all( '~(?<![\w.-])((?:[\w-]+\.)*(?:2mdn\.net|googlesyndication\.com|doubleclick\.net|googletagservices\.com))~i', $content, $matches ) ) {
				$hosts = array_merge( $hosts, array_map( 'strtolower', $matches[1] ) );
			}
		}
		$hosts = array_values( array_unique( $hosts ) );
		sort( $hosts );

		return $hosts;
	}

	/**
	 * The creative's start page: index.html (or .htm) before a named variant like index_728x90.html.
	 *
	 * @param string[] $files Relative file paths.
	 *
	 * @return string|null
	 */
	public static function find_entry( array $files ): ?string {
		$variant = null;
		foreach ( $files as $file ) {
			$name = basename( $file );
			if ( preg_match( '/^index\.html?$/i', $name ) ) {
				return $file;
			}
			if ( null === $variant && preg_match( '/^index(_[a-zA-Z0-9\-]+)?\.html?$/', $name ) ) {
				$variant = $file;
			}
		}

		return $variant;
	}

	/**
	 * Whether a file or folder name contains a size like 728x90 or a word ad blocker lists look for.
	 *
	 * @param string $name   File or folder name.
	 * @param bool   $is_dir Folder.
	 *
	 * @return bool
	 */
	private static function is_blocked_name( string $name, bool $is_dir ): bool {
		$stem = strtolower( $is_dir ? $name : pathinfo( $name, PATHINFO_FILENAME ) );
		if ( preg_match( '/\d{2,4}x\d{2,4}/', $stem ) ) {
			return true;
		}

		return (bool) array_intersect( preg_split( '/[^a-z0-9]+/', $stem, -1, PREG_SPLIT_NO_EMPTY ), self::BLOCKED_WORDS );
	}

	/**
	 * Whether a text file of the creative names this file or folder.
	 *
	 * @param string                $name   File or folder name.
	 * @param bool                  $is_dir Folder.
	 * @param array<string, string> $texts  Relative path => content.
	 *
	 * @return bool
	 */
	private static function is_referenced( string $name, bool $is_dir, array $texts ): bool {
		foreach ( array_unique( [ $name, rawurlencode( $name ) ] ) as $variant ) {
			$pattern = self::reference_pattern( $variant, $is_dir );
			foreach ( $texts as $content ) {
				if ( preg_match( $pattern, $content ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * A name as a whole path part: "ad.js" matches in "js/ad.js" but not in "load.js"; a folder only before a slash.
	 *
	 * @param string $name   File or folder name.
	 * @param bool   $is_dir Folder.
	 *
	 * @return string
	 */
	private static function reference_pattern( string $name, bool $is_dir ): string {
		return '~(?<![\w.%-])' . preg_quote( $name, '~' ) . ( $is_dir ? '(?=/)' : '(?![\w-])' ) . '~';
	}
}
