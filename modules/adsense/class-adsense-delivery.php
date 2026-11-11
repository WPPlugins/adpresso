<?php
/**
 * Did Google deliver ads?
 *
 * @package AdPresso
 */

namespace AdPresso\Modules\Adsense;

use AdPresso\Infrastructure\DeliveryCounters;

defined( 'ABSPATH' ) || exit;

/**
 * Page-level delivery counters of the AdSense code: on how many page views it was requested, loaded and showed an ad.
 * Stored in DeliveryCounters under the "adsense_" metrics.
 */
class AdSenseDelivery {

	public const METRICS = [ 'requested', 'loaded', 'delivered', 'blocked' ];

	/** "Silent": loaded at least this often in the last SILENCE_DAYS without a single delivered ad. */
	public const SILENCE_DAYS         = 7;
	public const SILENCE_MIN_REQUESTS = 50;

	private const PREFIX = 'adsense_';

	/**
	 * Adds one page view: every truthy known metric counts one hit for today.
	 *
	 * @param array<string, bool> $metrics Metric => hit.
	 *
	 * @return void
	 */
	public static function record( array $metrics ): void {
		$hits = [];
		foreach ( self::METRICS as $metric ) {
			if ( ! empty( $metrics[ $metric ] ) ) {
				$hits[ self::PREFIX . $metric ] = 1;
			}
		}
		if ( ! empty( $hits ) ) {
			DeliveryCounters::record( $hits, 0 );
		}
	}

	/**
	 * Hits per metric over the last days, today included.
	 *
	 * @param int $days Number of days.
	 *
	 * @return array<string, int>
	 */
	public static function get_summary( int $days = self::SILENCE_DAYS ): array {
		$stored  = array_map( static fn( string $metric ): string => self::PREFIX . $metric, self::METRICS );
		$totals  = DeliveryCounters::totals( DeliveryCounters::since( $days ), current_time( 'Y-m-d' ), $stored, 0 );
		$summary = [];
		foreach ( self::METRICS as $metric ) {
			$summary[ $metric ] = (int) ( $totals[ self::PREFIX . $metric ] ?? 0 );
		}

		return $summary;
	}

	/**
	 * AdSense loaded often enough but never showed an ad: the site or account is not approved yet.
	 *
	 * @param array<string, int> $summary Result of get_summary().
	 *
	 * @return bool
	 */
	public static function is_silent( array $summary ): bool {
		return ( $summary['loaded'] ?? 0 ) >= self::SILENCE_MIN_REQUESTS && 0 === ( $summary['delivered'] ?? 0 );
	}
}
