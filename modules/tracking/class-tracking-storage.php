<?php

namespace AdPresso\Modules\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Shared DB-write logic for impression/click tracking, used by both TrackingController (REST, full WP bootstrap) and fast-track.php (SHORTINIT)
 *
 * fast-track.php loads this via a direct require() (not the Composer autoloader, which isn't available under SHORTINIT), so this file must stay
 * self-contained - do not add a `use` for any other AdPresso class here.
 */
class TrackingStorage {

	/**
	 * Hard cap on events accepted per batch. A real page can plausibly generate a few dozen (many placements x impression + impression_av),
	 * but this endpoint is publicly reachable.
	 */
	public const MAX_EVENTS_PER_BATCH = 200;

	/**
	 * Length caps for the clicks-log table's user_agent/target_url/referrer_url columns
	 */
	private const USER_AGENT_MAX_LENGTH = 500;
	private const URL_MAX_LENGTH        = 2048;

	/**
	 * Groups a batch of impression/click events and writes them with a single multi-row upsert
	 *
	 * @param array  $events        Raw event objects from the client.
	 * @param bool   $is_premium    can_use_premium_code()
	 * @param string $ip_hash_salt  Salt for the click log's IP hash.
	 *
	 * @return bool True on success (including "nothing to do"). False only when the primary stats upsert itself fails
	 */
	public static function record_batch( array $events, bool $is_premium, string $ip_hash_salt ): bool {
		global $wpdb;

		if ( count( $events ) > self::MAX_EVENTS_PER_BATCH ) {
			$events = array_slice( $events, 0, self::MAX_EVENTS_PER_BATCH );
		}

		$stats_table      = $wpdb->prefix . 'adpresso_stats';
		$clicks_log_table = $wpdb->prefix . 'adpresso_clicks_log';

		$grouped_stats    = [];
		$clicks_to_log    = [];

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$event_type = sanitize_key( $event['type'] ?? '' );

			// Whitelisted, and impression_av gated, *before* a group entry is created to prevent empty (0/0/0) rows.
			if ( ! in_array( $event_type, [ 'impression', 'impression_av', 'click' ], true ) ) {
				continue;
			}
			if ( 'impression_av' === $event_type && ! $is_premium ) {
				continue;
			}

			$placement_id = absint( $event['placementId'] ?? 0 );
			$group_id     = absint( $event['groupId'] ?? 0 );
			$ad_id        = absint( $event['adId'] ?? 0 );

			if ( 0 === $ad_id ) {
				continue;
			}

			$key = "{$placement_id}-{$group_id}-{$ad_id}";

			if ( ! isset( $grouped_stats[ $key ] ) ) {
				$grouped_stats[ $key ] = [
					'placement_id'   => $placement_id,
					'group_id'       => $group_id,
					'ad_id'          => $ad_id,
					'impressions'    => 0,
					'impressions_av' => 0,
					'clicks'         => 0,
				];
			}

			switch ( $event_type ) {
				case 'impression':
					$grouped_stats[ $key ]['impressions'] ++;
					break;
				case 'impression_av':
					$grouped_stats[ $key ]['impressions_av'] ++;
					break;
				case 'click':
					$grouped_stats[ $key ]['clicks'] ++;
					if ( $is_premium ) {
						$clicks_to_log[] = $event;
					}
					break;
			}
		}

		if ( empty( $grouped_stats ) ) {
			return true;
		}

		$date_utc  = current_time( 'mysql', true );
		$date_only = substr( $date_utc, 0, 10 );

		$values = [];
		foreach ( $grouped_stats as $stat ) {
			$values[] = $wpdb->prepare(
				'(%s, %d, %d, %d, %d, %d, %d)',
				$date_only,
				$stat['placement_id'],
				$stat['group_id'],
				$stat['ad_id'],
				$stat['impressions'],
				$stat['clicks'],
				$stat['impressions_av']
			);
		}

		// %i alone (rather than wrapping the whole query) keeps the already individually-prepared values from being run through prepare() a second time.
		$quoted_stats_table = $wpdb->prepare( '%i', $stats_table );

		$query = "INSERT INTO {$quoted_stats_table} (stat_date, placement_id, group_id, ad_id, impressions, clicks, impressions_av)
			VALUES " . implode( ',', $values ) . "
			ON DUPLICATE KEY UPDATE
			impressions = impressions + VALUES(impressions),
			clicks = clicks + VALUES(clicks),
			impressions_av = impressions_av + VALUES(impressions_av)";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name is prepared via %i above; bulk insert values are individually prepared above too.
		$result = $wpdb->query( $query );

		if ( false === $result ) {
			return false;
		}

		foreach ( $clicks_to_log as $event ) {
			self::log_click_details( $event, $clicks_log_table, $ip_hash_salt, $date_utc );
		}

		return true;
	}

	/**
	 * @param array  $event
	 * @param string $table_name
	 * @param string $ip_hash_salt
	 * @param string $timestamp_utc
	 *
	 * @return void
	 */
	private static function log_click_details( array $event, string $table_name, string $ip_hash_salt, string $timestamp_utc ): void {
		global $wpdb;

		$ip = wp_privacy_anonymize_ip( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );

		$user_agent   = substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, self::USER_AGENT_MAX_LENGTH );
		$target_url   = substr( esc_url_raw( $event['targetUrl'] ?? '' ), 0, self::URL_MAX_LENGTH );
		$referrer_url = substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ), 0, self::URL_MAX_LENGTH );

		$wpdb->insert(
			$table_name,
			[
				'timestamp_utc' => $timestamp_utc,
				'placement_id'  => absint( $event['placementId'] ?? 0 ),
				'group_id'      => absint( $event['groupId'] ?? 0 ),
				'ad_id'         => absint( $event['adId'] ?? 0 ),
				'ip_hash'       => hash( 'sha256', $ip . $ip_hash_salt ),
				'user_agent'    => $user_agent,
				'target_url'    => $target_url,
				'referrer_url'  => $referrer_url,
			]
		);
	}
}
