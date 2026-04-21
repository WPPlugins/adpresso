<?php

namespace AdPresso\Core\Scheduling;

use AdPresso\Entities\Ad;
use DateTime;
use DateTimeZone;
use Exception;

/**
 *
 */
class ScheduleValidator {

	private static ?self $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Checks whether an ad may be displayed NOW based on its schedules.
	 *
	 * @param Ad $ad The ad to check.
	 *
	 * @return bool True, if the ad may be displayed now.
	 */
	public function is_ad_active( Ad $ad ): bool {
		try {
			// Get the WP timezone of the user.
			$tz  = wp_timezone();
			$now = new DateTime( 'now', $tz );

			// 1. date check
			$start_date = $ad->get_meta( 'start_date' ); // expects Y-m-d H:i:s or Timestamp
			$end_date   = $ad->get_meta( 'end_date' );

			if ( ! empty( $start_date ) ) {
				$start = new DateTime( $start_date, $tz );
				if ( $now < $start ) {
					return false;
				} // not started yet.
			}

			if ( ! empty( $end_date ) ) {
				$end = new DateTime( $end_date, $tz );
				if ( $now > $end ) {
					return false;
				} // already ended.
			}
		} catch ( Exception ) {
			return false;
		}

		// 2. Weekday check.
		$allowed_days = $ad->get_meta( 'schedule_days', [] );
		// Wenn not set, we assume that all days are allowed.
		if ( ! empty( $allowed_days ) && is_array( $allowed_days ) ) {
			// Map the day format to our internal format.
			$day_map          = [ 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun' ];
			$current_day_code = $day_map[ (int) $now->format( 'N' ) ];

			if ( ! in_array( $current_day_code, $allowed_days, true ) ) {
				return false; // Wrong weekday.
			}
		}

		// 3. Last check = Time check.
		return $this->is_in_schedule_time( $ad, $now, $tz );
	}

	/**
	 * Checks the ads for hours scheduling.
	 *
	 * @param Ad           $ad
	 * @param DateTime     $now
	 * @param DateTimeZone $tz
	 *
	 * @return bool
	 */
	private function is_in_schedule_time( Ad $ad, DateTime $now, DateTimeZone $tz ): bool {
		$mode = $ad->get_meta( 'schedule_time_mode', 'all_day' );

		if ( $mode !== 'scheduled' ) {
			return true; // "All day" is always true
		}

		// 2. Get the expected times (expected Format "H:i", e.g. "14:30")
		$start_str = $ad->get_meta( 'schedule_time_start' );
		$end_str   = $ad->get_meta( 'schedule_time_end' );

		if ( empty( $start_str ) || empty( $end_str ) ) {
			return true; // Fallback: when not correctly configured.
		}

		try {
			// Comparing objects.
			$start_dt = DateTime::createFromFormat( 'Y-m-d H:i', $now->format( 'Y-m-d' ) . ' ' . $start_str, $tz );
			$end_dt   = DateTime::createFromFormat( 'Y-m-d H:i', $now->format( 'Y-m-d' ) . ' ' . $end_str, $tz );

			if ( ! $start_dt || ! $end_dt ) {
				return true;
			}

			$now_ts   = $now->getTimestamp();
			$start_ts = $start_dt->getTimestamp();
			$end_ts   = $end_dt->getTimestamp();

			if ( $start_ts < $end_ts ) {
				// Normal day.
				return ( $now_ts >= $start_ts && $now_ts < $end_ts );
			} elseif ( $start_ts > $end_ts ) {
				// Time defined over the night (e.g. 22:00 to 06:00).
				return ( $now_ts >= $start_ts || $now_ts < $end_ts );
			} else {
				// Start == End (no duration)
				return false;
			}
		} catch ( Exception ) {
			return true;
		}
	}
}
