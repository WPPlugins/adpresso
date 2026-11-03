<?php

namespace AdPresso\Modules\Tracking;

use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\ModuleManager;

defined( 'ABSPATH' ) || exit;

/**
 * Stats manager.
 */
class StatsManager {

	private static ?self $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Handles a batch of tracking events from the REST API.
	 *
	 * @param array $events Ein Array von Event-Objekten.
	 *
	 * @return bool True bei Erfolg.
	 */
	public function record_batch( array $events ): bool {
		// Module or "Local" off: nothing goes into AdPresso's own statistics (REST, redirect and headless clicks alike).
		if ( ! ModuleManager::is_active( 'tracking' ) || ! TrackingStorage::is_local_tracking_enabled( Settings::get_setting( 'activate_tracking', [] ) ) ) {
			return true;
		}

		return TrackingStorage::record_batch(
			$events,
			Util::is_pro_active(),
			wp_salt()
		);
	}
}
