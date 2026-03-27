<?php

namespace AdPresso\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Gathers performance optimisations.
 */
class PerformanceOptimizer {

	/** @var array URLs, that should be loaded with rel="preload" */
	private static array $preload_urls = [];

	/**
	 *
	 *
	 * @return void
	 */
	public static function hooks(): void {
		// Outputs the gathered preloads into the wp_head hook.
		add_action( 'wp_head', [ self::class, 'render_preload_links' ], 5 );
	}

	/**
	 * Adds a URL to the list of URLs to preload.
	 *
	 * @param string $url The image URL to preload.
	 */
	public static function add_preload_url( string $url ): void {
		if ( ! empty( $url ) && ! in_array( $url, self::$preload_urls, true ) ) {
			self::$preload_urls[] = $url;
		}
	}

	/**
	 * Outputs the <link rel="preload"> tag in <head>
	 */
	public static function render_preload_links(): void {
		if ( empty( self::$preload_urls ) ) {
			return;
		}

		foreach ( self::$preload_urls as $url ) {
			printf(
				'<link rel="preload" as="image" href="%s" fetchpriority="high" />' . "\n",
				esc_url( $url )
			);
		}
	}
}
