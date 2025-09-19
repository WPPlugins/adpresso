<?php

namespace AdPresso\Placements;

use AdPresso\Constants;
use WP_Query;
use AdPresso\Entities\Placement;
use AdPresso\Factories\PlacementFactory;

/**
 * Placement Repository class.
 */
class PlacementRepository {

	/** @var array<int, Placement|null> Request-Cache for placement instances*/
	private static array $request_cache = [];

	/**
	 * Fetches a Placement instance by ID.
	 * Uses a request cache and triggers backend processing.
	 *
	 * @param int $id Post ID of the Placement to fetch.
	 *
	 * @return Placement|null The processed Placement instance, or null if not found.
	 */
	public function get( int $id ): ?Placement {
		if ( array_key_exists( $id, self::$request_cache ) ) {
			return self::$request_cache[ $id ];
		}
		$placement = PlacementFactory::make( $id );

		if ( $placement instanceof Placement ) {
			$placement->processBackendData();
			self::$request_cache[ $id ] = $placement;
			return $placement;
		} else {
			self::$request_cache[ $id ] = null;
			return null;
		}
	}

	/**
	 * Empties the request cache.
	 * TODO: Never used, when is this needed?
	 */
	public static function clear_request_cache(): void {
		self::$request_cache = [];
	}

	/**
	 * Get all Placements.
	 *
	 * @return Placement[] Array of processed Placement objects.
	 */
	public function get_all( $post_status = [ 'publish', 'draft' ] ): array {
		$posts = get_posts( [
			'post_type'      => Constants::POST_TYPE_PLACEMENT,
			'post_status'    => $post_status,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
		] );

		if ( empty( $posts ) ) {
			return [];
		}

		$placements = array_map( [ $this, 'get' ], $posts );

		// Removes null values from the array.
		return array_filter( $placements );
	}

	/**
	 * Returns a basic array with ID, name and type of all placements.
	 *
	 * @return array
	 */
	public function get_all_basic(): array {
		$placements = get_posts( [
			'post_type'   => Constants::POST_TYPE_PLACEMENT,
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		] );
		if ( empty( $placements ) ) {
			return [];
		}

		$info = [];
		foreach ( $placements as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				$info[] = [
					'id'   => $id,
					'name' => $post->post_title ?: __( '(No Title)', 'adpresso' ),
					'type' => get_post_meta( $id, Constants::META_PREFIX . 'placement_type', true ) ?: 'unknown',
				];
			}
		}

		return $info;
	}

	/**
	 * Get all placements by type.
	 *
	 * @param string|string[] $types One or multiple placement types to filter by.
	 *
	 * @return Placement[] Array of processed Placement objects that match the specified types.
	 */
	public function get_by_type( string|array $types ): array {
		$query = new WP_Query( [
			'post_type'      => Constants::POST_TYPE_PLACEMENT,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
			'meta_query'     => [
				[
					'key'     => Constants::META_PREFIX . 'placement_type',
					'value'   => $types,
					'compare' => 'IN',
				],
			],
		] );

		if ( empty( $query->posts ) ) {
			return [];
		}

		$placements = array_map( [ $this, 'get' ], $query->posts );

		return array_filter( $placements );
	}

	/**
	 * Find all placements that are using a specific ad.
	 *
	 * @param int $ad_id
	 *
	 * @return array
	 */
	public function get_by_using_ad( int $ad_id ): array {
		$query = new WP_Query( [
			'post_type'      => 'adpresso_placement',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'meta_query'     => [
				[
					'key'   => 'adpresso_placement_item_id',
					'value' => (string) $ad_id,
				],
				[
					'key'   => 'adpresso_placement_item_type',
					'value' => 'ad',
				],
			],
			'fields'         => 'ids',
		] );

		if ( empty( $query->posts ) ) {
			return [];
		}

		$placements = array_map( [ $this, 'get' ], $query->posts );

		return array_filter( $placements );
	}
}
