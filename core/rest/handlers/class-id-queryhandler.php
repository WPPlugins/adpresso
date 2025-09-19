<?php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class IdQueryHandler
 *
 * Handles filtering the entity query by one or more Post IDs.
 */
final class IdQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'id' filter key.
	 * It applies to all entity types.
	 *
	 * @param string $key The filter or orderby key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return $key === 'id';
	}

	/**
	 * Applies the post__in argument to the WP_Query args.
	 *
	 * @param array  $query_args The current array of WP_Query arguments.
	 * @param mixed  $value The value from the REST request (expects a single ID or an array of IDs).
	 * @param string $entity_type The entity type being queried.
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) ) {
			return $query_args;
		}

		// Sanitize the input to ensure we only have positive integers.
		$post_ids = array_values( array_filter( array_map( 'absint', (array) $value ) ) );

		if ( ! empty( $post_ids ) ) {
			// Use 'post__in' for querying multiple specific posts.
			$query_args['post__in'] = $post_ids;
			// When querying by post__in, it's often desired to keep the order.
			// $query_args['orderby'] = 'post__in';
		}

		return $query_args;
	}
}
