<?php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Interface QueryHandlerInterface
 *
 * Defines the contract for a handler that can modify WP_Query arguments
 * based on a specific REST API parameter (filter or orderby).
 */
interface QueryHandlerInterface {
	/**
	 * Checks if this handler is responsible for the given key and entity type.
	 *
	 * @param string $key The filter or orderby key from the REST request (e.g., 'type', 'status', 'title').
	 * @param string $entity_type The entity type being queried ('ads', 'groups', 'placements').
	 * @return bool True if this handler should be used, false otherwise.
	 */
	public function supports( string $key, string $entity_type ): bool;

	/**
	 * Applies the logic to the WP_Query arguments.
	 *
	 * @param array  $query_args The current array of WP_Query arguments.
	 * @param mixed  $value The value passed in the REST request for the given key.
	 * @param string $entity_type The entity type being queried ('ads', 'groups', 'placements').
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array;
}
