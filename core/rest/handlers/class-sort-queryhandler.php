<?php
// File: /core/rest/handlers/class-sortqueryhandler.php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class SortQueryHandler
 *
 * Handles the 'orderby' and 'order' parameters, supporting both simple
 * column sorting and complex sorting by meta key existence.
 */
final class SortQueryHandler implements QueryHandlerInterface {

	/**
	 * A map of allowed orderby keys to their corresponding WP_Query arguments.
	 * @var array
	 */
	private array $map;

	/**
	 * Constructor.
	 * @param array $map The mapping of supported orderby keys.
	 */
	public function __construct( array $map ) {
		$this->map = $map;
	}

	/**
	 * This handler is responsible for the 'orderby' key.
	 * It supports any key that is present in its configuration map.
	 */
	public function supports( string $key, string $entity_type ): bool {
		// This handler is only for 'orderby', and it checks if the specific
		// orderby value (e.g., 'title', 'conditions') is in its map.
		// The check happens inside apply() for more flexibility.
		return $key === 'orderby';
	}

	/**
	 * Applies the 'orderby' and 'order' arguments to the WP_Query args.
	 *
	 * @param array  $query_args The current array of WP_Query arguments.
	 * @param mixed  $value The 'orderby' value from the REST request (e.g., 'title').
	 * @param string $entity_type The entity type being queried.
	 * @return array The modified array of WP_Query arguments.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		$orderby_key = sanitize_key( (string) $value );
		$mapped_config = $this->map[ $orderby_key ] ?? null;

		if ( ! $mapped_config ) {
			$query_args['orderby'] = 'date';
			return $query_args;
		}

		// Fall 1: Sortierung nach einem Meta-Feld
		if ( is_array( $mapped_config ) && isset( $mapped_config['meta_key'] ) ) {

			// Trick, um einen LEFT JOIN zu erzwingen und Filtern zu verhindern:
			// Füge eine meta_query mit OR hinzu, die immer alle Posts zurückgibt.
//			$query_args['meta_query']['relation'] = 'OR';
//			$query_args['meta_query'][] = [
//				'key'     => $mapped_config['meta_key'],
//				'compare' => 'EXISTS',
//			];
//			$query_args['meta_query'][] = [
//				'key'     => $mapped_config['meta_key'],
//				'compare' => 'NOT EXISTS',
//			];

			// Jetzt können wir sicher nach dem meta_key sortieren.
			// Posts ohne den Key werden (als NULL) korrekt mitsortiert.
			$query_args['meta_key'] = $mapped_config['meta_key'];
			$query_args['orderby']  = $mapped_config['orderby'] ?? 'meta_value'; // z.B. 'meta_value' oder 'meta_value_num'

		} else {
			// Fall 2: Einfache Sortierung (nach Titel, Datum etc.)
			$query_args['orderby'] = $mapped_config;
		}

//		echo '<pre>' . var_dump( $query_args ) . '</pre>';exit( 1 );

		return $query_args;
	}
}
