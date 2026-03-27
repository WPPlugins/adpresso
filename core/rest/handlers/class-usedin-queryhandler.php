<?php

namespace AdPresso\Core\Rest\Handlers;

use AdPresso\Constants;
use AdPresso\Entities\Group;

/**
 * Class UsedInQueryHandler
 *
 * Handles filtering Ads based on their usage context (Placement or Group).
 * Performs a reverse lookup to find Ads associated with the selected Placements or Groups.
 */
final class UsedInQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'used_in' filter key.
	 * It currently only supports filtering the 'ads' entity type.
	 *
	 * @param string $key The filter key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return $key === 'used_in' && $entity_type === 'ads';
	}

	/**
	 * Resolves the Placement/Group IDs to Ad IDs and modifies the query.
	 *
	 * @param array  $query_args  The current array of WP_Query arguments.
	 * @param mixed  $value       The value from the REST request (array of strings like 'placement_123', 'group_456').
	 * @param string $entity_type The entity type being queried.
	 *
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) ) {
			return $query_args;
		}

		// Sanitize values
		$raw_values = is_array( $value ) ? $value : [ $value ];
		$ad_ids_to_include = [];

		$placement_repo = adpresso_get_placement_repository();
		$group_repo     = adpresso_get_group_repository();

		foreach ( $raw_values as $item_string ) {
			// Parse 'placement_123' or 'group_456'
			$parts = explode( '_', sanitize_text_field( $item_string ) );
			if ( count( $parts ) < 2 ) {
				continue;
			}

			$id   = (int) array_pop( $parts );
			$type = implode( '_', $parts ); // 'placement' or 'group'

			if ( $type === 'group' ) {
				// Fall 1: Filter nach Gruppe
				// Finde alle Anzeigen, die in dieser Gruppe sind.
				$group = $group_repo->get( $id );
				if ( $group instanceof Group ) {
					// get_raw_ad_data returns [ ad_id => weight ]
					$ad_ids = array_keys( $group->get_raw_ad_data() );
					$ad_ids_to_include = array_merge( $ad_ids_to_include, $ad_ids );
				}

			} elseif ( $type === 'placement' ) {
				// Fall 2: Filter nach Placement
				// Finde das Item im Placement. Ist es eine Ad? Nimm sie. Ist es eine Gruppe? Nimm deren Ads.
				$placement = $placement_repo->get( $id );
				if ( $placement ) {
					$item = $placement->get_item();

					if ( $item instanceof \AdPresso\Entities\Ad ) {
						$ad_ids_to_include[] = $item->get_id();
					} elseif ( $item instanceof Group ) {
						$ad_ids = array_keys( $item->get_raw_ad_data() );
						$ad_ids_to_include = array_merge( $ad_ids_to_include, $ad_ids );
					}
				}
			}
		}

		// Bereinigen und Duplikate entfernen
		$ad_ids_to_include = array_unique( array_map( 'absint', $ad_ids_to_include ) );

		// --- WICHTIG: Query Modifikation ---

		if ( empty( $ad_ids_to_include ) ) {
			// Wenn der Filter aktiv ist, aber keine Anzeigen gefunden wurden (z.B. leere Gruppe),
			// müssen wir sicherstellen, dass die Query KEINE Ergebnisse liefert.
			// post__in = [0] ist der Standard-Weg in WP, um "nichts" zu finden.
			$query_args['post__in'] = [ 0 ];
		} else {
			// Wenn bereits ein post__in existiert (z.B. durch ID-Filter), müssen wir schneiden (intersect),
			// um die Filter-Logik "AND" beizubehalten.
			if ( ! empty( $query_args['post__in'] ) ) {
				$query_args['post__in'] = array_intersect( $query_args['post__in'], $ad_ids_to_include );

				if ( empty( $query_args['post__in'] ) ) {
					$query_args['post__in'] = [ 0 ]; // Schnittmenge ist leer
				}
			} else {
				$query_args['post__in'] = $ad_ids_to_include;
			}
		}

		return $query_args;
	}
}
