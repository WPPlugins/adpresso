<?php

namespace AdPresso\Modules\Tracking;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Utility-Klasse zum Generieren von Dummy-Tracking-Daten für Tests.
 */
class TrackingDataGenerator {

	/**
	 * Generiert und speichert Dummy-Tracking-Daten für existierende Entitäten.
	 *
	 * @param array $args {
	 * Optional. Konfigurations-Array.
	 *
	 * @type int $days_back           Anzahl der Tage, für die Daten generiert werden (default: 30).
	 * @type int $avg_impressions_per_day Durchschnittliche Impressions pro Kombination pro Tag (default: 1000).
	 * @type float $avg_ctr_percent   Durchschnittliche Click-Through-Rate in Prozent (default: 2.5).
	 * @type bool $include_active_view Ob Active View (Pro) Daten generiert werden sollen (default: adpresso_is_pro()).
	 * @type float $avg_viewability_percent Durchschnittliche Viewability-Rate in Prozent (default: 70).
	 *
	 * @return true|WP_Error True bei Erfolg, WP_Error bei Fehlschlag.
	 */
	public static function generate_data( array $args = [] ): bool|WP_Error {
		global $wpdb;

		// 1. Konfiguration festlegen
		$config = wp_parse_args( $args, [
			'days_back'             => 30,
			'avg_impressions_per_day' => 1000,
			'avg_ctr_percent'       => 2.5,
			'include_active_view'   => true,
			'avg_viewability_percent' => 70.0,
		] );

		// 2. Alle realen Zuweisungs-Kombinationen finden
		$combinations = [];
		$placement_repo = adpresso_get_placement_repository();
		$all_placements = $placement_repo->get_all();

		if ( empty( $all_placements ) ) {
			return new WP_Error( 'no_placements', 'Keine Placements gefunden, für die Daten generiert werden könnten.' );
		}

		foreach ( $all_placements as $placement ) {
			$item = $placement->get_item(); // Holt das zugewiesene Ad- or Group-Objekt

			if ( $item instanceof Ad ) {
				// Dies ist eine "Singular Ad"-Zuweisung
				$combinations[] = [
					'placement_id' => $placement->get_id(),
					'group_id'     => 0,
					'ad_id'        => $item->get_id(),
				];
			} elseif ( $item instanceof Group ) {
				// Dies ist eine "Group"-Zuweisung. Wir müssen alle Anzeigen in der Gruppe finden.
				$ad_data = $item->get_raw_ad_data(); // Holt [ ad_id => weight ]
				foreach ( array_keys( $ad_data ) as $ad_id ) {
					$combinations[] = [
						'placement_id' => $placement->get_id(),
						'group_id'     => $item->get_id(),
						'ad_id'        => $ad_id,
					];
				}
			}
		}

		if ( empty( $combinations ) ) {
			return new WP_Error( 'no_combinations', 'Keine gültigen Anzeigen-Zuweisungen gefunden.' );
		}

		// 3. Daten-Zeilen für jeden Tag und jede Kombination generieren
		$stats_table = $wpdb->prefix . 'adpresso_stats';
		$sql_values = [];
		$date_format = 'Y-m-d';
		$current_time = current_time( 'timestamp', true ); // Strikter UTC-Zeitstempel
		$variation_impressions = (int) $config['avg_impressions_per_day'] * 0.05;

		for ( $i = 0; $i < $config['days_back']; $i++ ) {
			$stat_date = gmdate( $date_format, strtotime( "-$i days", $current_time ) );

			foreach ( $combinations as $combo ) {
				// Erzeuge realistische, zufällige Schwankungen
				$impressions = max( 0, (int) $config['avg_impressions_per_day'] + wp_rand( $variation_impressions * -1, $variation_impressions ) );
				$clicks = (int) ( $impressions * ( ( $config['avg_ctr_percent'] + wp_rand( -100, 100 ) / 100 ) / 100 ) );

				$impressions_av = 0;
				if ( $config['include_active_view'] ) {
					$impressions_av = (int) ( $impressions * ( ( $config['avg_viewability_percent'] + wp_rand( -10, 10 ) ) / 100 ) );
				}

				$sql_values[] = $wpdb->prepare(
					'(%s, %d, %d, %d, %d, %d, %d)',
					$stat_date,
					$combo['placement_id'],
					$combo['group_id'],
					$combo['ad_id'],
					$impressions,
					$clicks,
					$impressions_av
				);
			}
		}

		if ( empty( $sql_values ) ) {
			return true; // Nichts zu tun
		}

		// 4. Alle Daten in einer einzigen, performanten Abfrage in die DB schreiben
		// ON DUPLICATE KEY UPDATE addiert die Werte, falls für einen Tag schon Daten existieren.
		$query = "INSERT INTO {$stats_table} (stat_date, placement_id, group_id, ad_id, impressions, clicks, impressions_av)
                  VALUES " . implode( ',', $sql_values ) . "
                  ON DUPLICATE KEY UPDATE
                  impressions = impressions + VALUES(impressions),
                  clicks = clicks + VALUES(clicks),
                  impressions_av = impressions_av + VALUES(impressions_av)";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- values prepared individually above.
		$result = $wpdb->query( $query );

		return $result !== false;
	}
}
