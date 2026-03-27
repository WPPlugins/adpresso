<?php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class TitleQueryHandler
 *
 * Handles filtering the entity query by post_title using the 's' parameter.
 */
final class TitleQueryHandler implements QueryHandlerInterface {

	/**
	 * This handler is responsible for the 'title' filter key.
	 * In WP_Query, this maps to the 's' parameter.
	 *
	 * @param string $key The filter or orderby key from the REST request.
	 * @param string $entity_type The entity type being queried.
	 * @return bool
	 */
	public function supports( string $key, string $entity_type ): bool {
		// Meldet sich für den 'title'-Filter an
		return $key === 'title';
	}

	/**
	 * Applies the 's' (search) argument to the WP_Query args.
	 *
	 * @param array  $query_args The current array of WP_Query arguments.
	 * @param mixed  $value The value from the REST request (expects a string).
	 * @param string $entity_type The entity type being queried.
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) || ! is_string( $value ) ) {
			return $query_args;
		}

		$search_term = sanitize_text_field( $value );

		if ( ! empty( $search_term ) ) {
			$query_args['s'] = $search_term;
		}

		return $query_args;
	}
}
