<?php

namespace AdPresso\Modules\Tracking;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

class StatsManager {

	private static ?self $instance = null;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Verarbeitet einen Batch von Tracking-Events aus der REST-API.
	 *
	 * @param array $events Ein Array von Event-Objekten.
	 * @return bool True bei Erfolg.
	 */
	public function record_batch( array $events ): bool {
		global $wpdb;

		$stats_table = $wpdb->prefix . 'adpresso_stats';
		$clicks_log_table = $wpdb->prefix . 'adpresso_clicks_log';

		// 1. Gruppiere die Events, um die Anzahl der DB-Abfragen zu minimieren
		$grouped_stats = [];

		foreach ( $events as $event ) {
			// Validiere die Basis-Daten für jedes Event
			$placement_id = absint( $event['placementId'] ?? 0 );
			$group_id     = absint( $event['groupId'] ?? 0 );
			$ad_id        = absint( $event['adId'] ?? 0 );
			$event_type   = sanitize_key( $event['type'] ?? '' );

			if ( ! $ad_id ) {
				continue; // Ungültiges Event überspringen
			}

			// Erstelle einen einzigartigen Schlüssel für die Gruppierung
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

			// Inkrementiere die Zähler basierend auf dem Event-Typ
			switch ( $event_type ) {
				case 'impression':
					$grouped_stats[ $key ]['impressions']++;
					break;
				case 'impression_av':
					$grouped_stats[ $key ]['impressions_av']++;
					break;
				case 'click':
					$grouped_stats[ $key ]['clicks']++;
					// PRO-Feature: Detaillierten Klick-Log schreiben
					if ( adpresso_fs()->is_premium() ) {
						$this->log_click_details( $event, $clicks_log_table );
					}
					break;
			}
		}

		if ( empty( $grouped_stats ) ) {
			die("hier");
			return true; // Nichts zu tun
		}

		// 2. Baue eine einzige, hocheffiziente Query
		$date_utc = current_time( 'mysql', true );
		$date_only = substr($date_utc, 0, 10);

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

		$query = "INSERT INTO {$stats_table} (stat_date, placement_id, group_id, ad_id, impressions, clicks, impressions_av)
                  VALUES " . implode( ',', $values ) . "
                  ON DUPLICATE KEY UPDATE
                  impressions = impressions + VALUES(impressions),
                  clicks = clicks + VALUES(clicks),
                  impressions_av = impressions_av + VALUES(impressions_av)";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Bulk insert values are individually prepared above.
		$wpdb->query( $query );

		return true;
	}

	/**
	 * (Pro-Feature) Speichert detaillierte Informationen zu einem Klick.
	 *
	 * @param array $event Das Klick-Event.
	 * @param string $table_name Der Name der Log-Tabelle.
	 */
	private function log_click_details( array $event, string $table_name ): void {
		global $wpdb;

		// Anonymisiere die IP-Adresse vor dem Hashen (GDPR-freundlich)
		$ip = wp_privacy_anonymize_ip( $_SERVER['REMOTE_ADDR'] ?? '' );

		$wpdb->insert(
			$table_name,
			[
				'timestamp_utc' => current_time( 'mysql', true ),
				'placement_id'  => absint( $event['placementId'] ?? 0 ),
				'group_id'      => absint( $event['groupId'] ?? 0 ),
				'ad_id'         => absint( $event['adId'] ?? 0 ),
				'ip_hash'       => hash( 'sha256', $ip . wp_salt() ),
				'user_agent'    => sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ?? '' ),
				'target_url'    => esc_url_raw( $event['targetUrl'] ?? '' ),
				'referrer_url'  => esc_url_raw( $_SERVER['HTTP_REFERER'] ?? '' ),
			]
		);
	}
}
