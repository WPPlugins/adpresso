<?php
// File: /core/rest/handlers/class-metaqueryhandler.php
namespace AdPresso\Core\Rest\Handlers;

use AdPresso\Constants;

/**
 * Class MetaQueryHandler
 *
 * A generic handler for filters that map to a simple meta query.
 * It's configured with a map of [entity_type => [filter_key => meta_key]].
 */
final class MetaQueryHandler implements QueryHandlerInterface {

	/**
	 * The map that defines which filter key corresponds to which meta key for each entity type.
	 * e.g., ['ads']['type'] => '_adpresso_ad_type'
	 * @var array
	 */
	private array $map;

	/**
	 * Constructor.
	 *
	 * @param array $map The mapping configuration.
	 */
	public function __construct( array $map ) {
		$this->map = $map;
	}

	/**
	 * Checks if this handler supports a given filter key for a specific entity type
	 * by looking it up in its configuration map.
	 *
	 * @param string $key         The filter key from the REST request (e.g., 'type').
	 * @param string $entity_type The entity type being queried ('ads', 'groups', 'placements').
	 *
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return isset( $this->map[ $entity_type ][ $key ] );
	}

	/**
	 * Applies the meta query to the WP_Query arguments.
	 *
	 * @param array  $query_args  The current array of WP_Query arguments.
	 * @param mixed  $value       The value from the REST request (can be a string or an array).
	 * @param string $entity_type The entity type being queried.
	 *
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) ) {
			return $query_args;
		}

		// Get the correct database meta key from our map
		$meta_key = $this->map[ $entity_type ][ array_search( $value, $query_args['filters'], true ) ] ?? null;
		if ( empty( $meta_key ) ) {
			// Fallback, find the key for which the value is present in the filters array
			foreach ( $this->map[ $entity_type ] as $filter_key => $mk ) {
				if ( isset( $query_args['filters'][ $filter_key ] ) && $query_args['filters'][ $filter_key ] === $value ) {
					$meta_key = $mk;
					break;
				}
			}
		}

		if ( ! $meta_key ) {
			// This should not happen if supports() worked correctly, but as a safeguard.
			return $query_args;
		}

		// Sanitize the value(s)
		$sanitized_values = is_array( $value )
			? array_map( 'sanitize_text_field', $value )
			: sanitize_text_field( $value );

		// Determine the correct comparison operator
		$compare_operator = is_array( $sanitized_values ) ? 'IN' : '=';

		// Ensure meta_query is initialized and has a relation
		if ( ! isset( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = [];
		}
		if ( count( $query_args['meta_query'] ) > 0 && ! isset( $query_args['meta_query']['relation'] ) ) {
			$query_args['meta_query']['relation'] = 'AND';
		}

		// Add our new clause
		$query_args['meta_query'][] = [
			'key'     => $meta_key,
			'value'   => $sanitized_values,
			'compare' => $compare_operator,
		];

		return $query_args;
	}
}
