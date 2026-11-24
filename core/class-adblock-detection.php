<?php
/**
 * Ad blocker detection: the detector script and its bait files.
 *
 * @package AdPresso
 */

namespace AdPresso\Core;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues adblocker-check.js and tells it where the bait scripts are.
 *
 * Every blocker built on EasyList (uBlock Origin, Adblock Plus, AdGuard, Brave, Safari blockers) stops them.
 * They are loaded by URL on purpose so the Asset Masking module doesn't rename them.
 */
class AdblockDetection {

	public const HANDLE = 'adblocker-check';

	/** Bait scripts, each matching a generic EasyList rule. */
	public const BAIT_FILES = [ 'ads.bundle.js', 'ad_header.js', 'ads-common.js' ];

	/** Neutral name: a failed load means a broken network, not a filter. */
	public const CONTROL_FILE = 'control.js';

	private const BAIT_DIR = 'frontend/assets/js/bait/';

	/**
	 * Enqueued this request.
	 *
	 * @var bool
	 */
	private static bool $enqueued = false;

	/**
	 * Enqueues the detector once, with the bait URLs.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		Assets::get()->enqueue_script( self::HANDLE );
		wp_localize_script( 'adpresso-' . self::HANDLE, 'adpressoAdblockConfig', self::get_config() );
	}

	/**
	 * The detector's config: bait and control URLs, and the path part of HTML5 ad frames.
	 *
	 * @return array{probes: string[], control: string, html5Path: string}
	 */
	public static function get_config(): array {
		$base = plugin_dir_url( ADPRESSO_FILE ) . self::BAIT_DIR;

		return [
			'probes'    => array_map( static fn( string $file ) => $base . $file, self::BAIT_FILES ),
			'control'   => $base . self::CONTROL_FILE,
			'html5Path' => '/' . Constants::HTML5_DIR . '/',
		];
	}

	/**
	 * Whether the detector was enqueued this request.
	 *
	 * @return bool
	 */
	public static function is_enqueued(): bool {
		return self::$enqueued;
	}

	/**
	 * Forgets the request state (tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$enqueued = false;
	}
}
