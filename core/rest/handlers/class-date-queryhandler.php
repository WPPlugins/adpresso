<?php
namespace AdPresso\Core\Rest\Handlers;

/**
 * Class DateQueryHandler
 *
 * Handles filtering by date ranges using WP_Query's 'date_query'.
 * Supports both 'post_date' (published date) and 'post_modified' (last modified date).
 */
final class DateQueryHandler implements QueryHandlerInterface {

	/**
	 * Maps filter keys to database columns.
	 * e.g. 'date' => 'post_date', 'last_modified' => 'post_modified'
	 */
	private array $column_map = [
		'date'          => 'post_date',
		'last_modified' => 'post_modified',
		'published'     => 'post_date',
		'date_modified' => 'post_modified',
	];

	/**
	 * Checks if this handler supports the given filter key.
	 */
	public function supports( string $key, string $entity_type ): bool {
		return isset( $this->column_map[ $key ] );
	}

	/**
	 * Applies the date query to the WP_Query arguments.
	 *
	 * @param array  $query_args  The current WP_Query args.
	 * @param mixed  $value       The filter value. Can be an array of range objects or a single range object.
	 * React sends: [{ start: '2023-01-01', end: '2023-01-31', ... }]
	 * @param string $entity_type The entity type.
	 *
	 * @return array Modified query args.
	 */
	public function apply( array $query_args, mixed $value, string $entity_type ): array {
		if ( empty( $value ) ) {
			return $query_args;
		}

		// 1. Normalisiere den Input. React sendet oft ein Array, auch wenn es nur ein Range ist.
		// Wir nehmen den ersten Eintrag, da wir (aktuell) nur eine Range unterstützen.
		$range = is_array( $value ) && isset( $value[0] ) ? $value[0] : $value;

		// Sicherheitscheck: Ist es ein gültiges Range-Objekt?
		if ( ! is_array( $range ) || empty( $range['start'] ) || empty( $range['end'] ) ) {
			return $query_args;
		}

		// 2. Bestimme die Spalte (post_date oder post_modified)
		// Wir finden den Schlüssel, indem wir schauen, welcher Key in $query_args['filters']
		// zu diesem Wert passt (ähnlich wie im MetaQueryHandler Fix).
		$filter_key = null;
		if ( ! empty( $query_args['filters'] ) ) {
			foreach ( $query_args['filters'] as $k => $v ) {
				if ( $v === $value ) {
					$filter_key = $k;
					break;
				}
			}
		}

		$column = $this->column_map[ $filter_key ] ?? 'post_date';

		// 3. Baue die date_query
		// WP_Query date_query Dokumentation: https://developer.wordpress.org/reference/classes/wp_query/#date-parameters
		$date_query = [
			'column'    => $column,
			'after'     => sanitize_text_field( $range['start'] ) . ' 00:00:00',
			'before'    => sanitize_text_field( $range['end'] ) . ' 23:59:59',
			'inclusive' => true,
		];

		// 4. Füge zur bestehenden date_query hinzu (falls vorhanden)
		if ( ! isset( $query_args['date_query'] ) ) {
			$query_args['date_query'] = [];
		}

		$query_args['date_query'][] = $date_query;

		return $query_args;
	}
}
