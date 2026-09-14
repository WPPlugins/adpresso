<?php

namespace AdPresso\Core;

use AdPresso\RuntimeDebugger;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a frontend JS source path to its minified build when one exists.
 *
 * The original source is served instead when SCRIPT_DEBUG is on, when the AdPresso
 * debugger runs at level 2+, or when a plugin opts out via filter - so anyone
 * debugging always gets readable code.
 *
 */
final class FrontendAssetOptimizer {

	/** Subdirectory (relative to a source file's own directory) that holds minified builds. */
	private const BUILD_SUBDIR = 'build/';

	/**
	 * Plugin-root-relative path that should actually be served for a given source path.
	 *
	 * @param string $relative_path e.g. 'frontend/assets/js/utils.js'
	 *
	 * @return string The minified build path if usable, otherwise the unchanged source path.
	 */
	public static function resolve( string $relative_path ): string {
		if ( ! str_ends_with( $relative_path, '.js' ) || self::should_serve_source( $relative_path ) ) {
			return $relative_path;
		}

		if ( str_contains( $relative_path, '/' . self::BUILD_SUBDIR ) ) {
			return $relative_path; // Already points at a build file.
		}

		$minified = self::minified_path( $relative_path );

		return is_file( plugin_dir_path( ADPRESSO_FILE ) . $minified ) ? $minified : $relative_path;
	}

	/**
	 * Full URL for a source path, resolved to the minified build when available.
	 */
	public static function url( string $relative_path ): string {
		return plugin_dir_url( ADPRESSO_FILE ) . self::resolve( $relative_path );
	}

	/**
	 * Maps 'a/b/c/file.js' to 'a/b/c/build/file.js'.
	 */
	public static function minified_path( string $relative_path ): string {
		$dir  = trim( str_replace( '\\', '/', dirname( $relative_path ) ), '/' );
		$dir  = ( $dir === '' || $dir === '.' ) ? '' : $dir . '/';

		return $dir . self::BUILD_SUBDIR . basename( $relative_path );
	}

	/**
	 * Global debug conditions that force original source - SCRIPT_DEBUG or the AdPresso debugger at level 2+.
	 */
	public static function debugging(): bool {
		return ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) || RuntimeDebugger::is_active( 2 );
	}

	/**
	 * Whether the unminified source should be served instead of the minified build.
	 *
	 * @param string $relative_path The source path being resolved, for per-file opt-out.
	 */
	private static function should_serve_source( string $relative_path ): bool {
		/**
		 * Filters whether unminified frontend JS is served for a specific source file.
		 *
		 * @param bool   $serve_source  True to serve original source instead of the minified build.
		 * @param string $relative_path Plugin-root-relative source path, e.g. 'frontend/assets/js/utils.js'.
		 */
		return (bool) apply_filters( 'adpresso_serve_unminified_frontend_js', self::debugging(), $relative_path );
	}
}
