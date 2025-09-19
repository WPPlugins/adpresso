<?php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class AuthorQueryHandler
 *
 * Handles filtering the entity query by post author.
 */
final class AuthorQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'author' filter key.
	 * It applies to all entity types.
	 *
	 * @param string $key The filter or orderby key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		return $key === 'author';
	}

	/**
	 * Applies the author__in argument to the WP_Query args.
	 *
	 * @param array  $query_args The current array of WP_Query arguments.
	 * @param mixed  $value The value from the REST request (expects an array of author IDs).
	 * @param string $entity_type The entity type being queried.
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) || ! is_array( $value ) ) {
			return $query_args;
		}

		// Sanitize the input to ensure we only have positive integers.
		$author_ids = array_values( array_filter( array_map( 'absint', $value ) ) );

		if ( ! empty( $author_ids ) ) {
			// Use 'author__in' for querying multiple authors.
			$query_args['author__in'] = $author_ids;
		}

		return $query_args;
	}
}
