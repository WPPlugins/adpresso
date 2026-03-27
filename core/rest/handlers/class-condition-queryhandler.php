<?php
namespace AdPresso\Core\Rest\Handlers;

use AdPresso\Constants;

/**
 * Class ConditionsQueryHandler
 *
 * Handles filtering entities based on the *content* of their condition JSON.
 * This uses a LIKE query, which is not highly performant but is the most
 * direct way to filter without a lookup table.
 */
final class ConditionsQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'conditions' filter key.
	 *
	 * @param string $key The filter key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return $key === 'conditions';
	}

	/**
	 * Applies a meta query using 'LIKE' to find the condition type
	 * within the 'adpresso_conditions_tree' JSON blob.
	 *
	 * @param array  $query_args  The current array of WP_Query arguments.
	 * @param mixed  $value       The value (array of condition types) from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) || ! is_array( $value ) ) {
			return $query_args;
		}

		// Sanitize the input values (z.B. ['general_page_type'])
		$sanitized_values = array_map( 'sanitize_key', $value );

		// Ensure meta_query is initialized
		if ( ! isset( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = [ 'relation' => 'AND' ];
		}

		// Wir brauchen eine 'OR'-Beziehung, falls nach mehreren Bedingungstypen
		// gefiltert wird (z.B. "Author" ODER "Page Type").
		$condition_query = [ 'relation' => 'OR' ];

		foreach ( $sanitized_values as $condition_type ) {
			if ( empty( $condition_type ) ) continue;

			// Wir müssen nach dem exakten JSON-Fragment suchen,
			// um Falsch-Positive (z.B. in einem 'value'-Feld) zu vermeiden.
			$condition_query[] = [
				'key'     => Constants::META_PREFIX . 'conditions_tree',
				'value'   => '"type":"' . esc_sql( $condition_type ) . '"',
				'compare' => 'LIKE',
			];
		}

		// Füge die (potenzielle) OR-Abfrage zur Haupt-AND-Abfrage hinzu
		if ( count( $condition_query ) > 1 ) {
			$query_args['meta_query'][] = $condition_query;
		}

		return $query_args;
	}
}
