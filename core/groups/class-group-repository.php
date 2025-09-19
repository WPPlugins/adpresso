<?php

namespace AdPresso\Groups;

use WP_Query;
use AdPresso\Constants;
use AdPresso\Factories\GroupFactory;
use AdPresso\Entities\Group;

/**
 * Group repository class.
 */
class GroupRepository {

	/** @var array<int, Group|null> Request cache for group instances */
	private static array $request_cache = [];

	/**
	 * Gets a group instance by its ID.
	 * Uses a request cache and triggers backend processing.
	 *
	 * @param int $id The id of the group to retrieve.
	 *
	 * @return Group|null The processed Group object or null if not found.
	 */
	public function get( int $id ): ?Group {
		if ( array_key_exists( $id, self::$request_cache ) ) {
			return self::$request_cache[ $id ];
		}
		$group = GroupFactory::make( $id );

		if ( $group instanceof Group ) {
			$group->processBackendData();
			self::$request_cache[ $id ] = $group;
			return $group;
		} else {
			self::$request_cache[ $id ] = null;
			return null;
		}
	}

	/**
	 * Gets all groups.
	 *
	 * @return Group[] Array of Group objects, processed and cached.
	 */
	public function get_all($post_status = ['publish', 'draft']): array {
		$posts = get_posts( [
			'post_type'      => Constants::POST_TYPE_GROUP,
			'post_status'    => $post_status,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
		] );

		if ( empty( $posts ) ) {
			return [];
		}

		$groups = array_map( [ $this, 'get' ], $posts );

		// Remove null values.
		return array_filter( $groups );
	}

	/**
	 * Empty the request cache.
	 * TODO: Never used, when is this needed?
	 */
	public static function clear_request_cache(): void {
		self::$request_cache = [];
	}

	/**
	 * Gets all groups that contain a specific ad.
	 * TODO: Can be very slow with many groups. Consider refactoring.
	 *
	 * @param int   $ad_id       ID of the ad to search for.
	 * @param array $post_status Optional: Post-Statuses to filter groups by (default: ['publish', 'draft']).
	 *
	 * @return Group[] Array of Group objects that contain the ad.
	 */
	public function find_by_contained_ad( int $ad_id, array $post_status = [ 'publish', 'draft' ] ): array {
		if ( $ad_id <= 0 ) {
			return [];
		}

		$meta_key = Constants::META_PREFIX . 'ads_with_weights';
		$query_args = [
			'post_type'      => Constants::POST_TYPE_GROUP,
			'post_status'    => $post_status,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
			'meta_query'     => [
				[
					'key'     => $meta_key,
					'compare' => 'EXISTS',
				],
			],
		];

		$query     = new WP_Query( $query_args );
		$group_ids = $query->posts;

		if ( empty( $group_ids ) ) {
			return [];
		}

		$found_groups = [];
		foreach ( $group_ids as $group_id ) {
			$meta_value = get_post_meta( $group_id, $meta_key, true );

			if ( empty( $meta_value ) ) {
				continue;
			}

			$ad_data = null;
			if ( is_array( $meta_value ) ) {
				$ad_data = $meta_value;
			} elseif ( is_string( $meta_value ) ) {
				$ad_data = @unserialize( $meta_value );
				if ( ! is_array( $ad_data ) ) {
					// TODO: error_log("AdPresso GroupRepository: Failed to unserialize meta '{$meta_key}' for group ID {$group_id}");
					continue;
				}
			} else {
				// Not array nor string, skip this group.
				continue;
			}

			if ( is_array( $ad_data ) ) {
				if ( array_key_exists( $ad_id, $ad_data ) ) {
					$group_object = $this->get( $group_id );
					if ( $group_object instanceof Group ) {
						$found_groups[] = $group_object;
					}
				}
			} else {
				// Todo: error_log("AdPresso GroupRepository: Failed to unserialize meta '{$meta_key}' for group ID {$group_id}");
			}
		}

		return $found_groups;
	}
}
