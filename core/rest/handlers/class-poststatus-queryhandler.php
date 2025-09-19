<?php

namespace AdPresso\Core\Rest\Handlers;

/**
 * Class PostStatusQueryHandler
 *
 * Handles filtering the entity query by post status.
 */
final class PostStatusQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'status' filter key.
	 * It applies to all entity types.
	 *
	 * @param string $key         The filter or orderby key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 *
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return $key === 'status';
	}

	/**
	 * Applies the post_status argument to the WP_Query args.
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

		// Sanitize the input. It can be a single status (string) or multiple (array).
		if ( is_array( $value ) ) {
			$sanitized_statuses = array_map( 'sanitize_key', $value );
			// Filter out any empty values after sanitization.
			$query_args['post_status'] = array_filter( $sanitized_statuses );
		} else {
			$query_args['post_status'] = sanitize_key( (string) $value );
		}

		return $query_args;
	}
}
