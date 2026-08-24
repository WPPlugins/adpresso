<?php

namespace AdPresso\Modules\Tracking;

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
		return TrackingStorage::record_batch(
			$events,
			adpresso_fs()->can_use_premium_code(),
			wp_salt()
		);
	}
}
