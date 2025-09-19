<?php

namespace AdPresso\Ads;

use WP_Query;
use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Factories\AdFactory;

/**
 *
 */
class AdRepository {

	/** @var array<int, Ad|null> Request-Cache für Group-Instanzen. */
	private static array $request_cache = [];

	/**
	 * Gets an ad by its ID.
	 * Everytime an ad is requested, it is processed and stored in the request cache.
	 *
	 * @param int $id
	 *
	 * @return Ad|null
	 */
	public function get( int $id ): ?Ad {
		if ( array_key_exists( $id, self::$request_cache ) ) {
			return self::$request_cache[ $id ];
		}

		$ad = AdFactory::make( $id );

		if ( $ad instanceof Ad ) {
			$ad->processBackendData();
			self::$request_cache[ $id ] = $ad;
			return $ad;
		} else {
			self::$request_cache[ $id ] = null;
			return null;
		}
	}

	/**
	 * Get all published ads. If ad is not cached yet, it will be processed and cached.
	 *
	 * @return Ad[]
	 */
	public function get_all( $post_status = [ 'publish', 'draft' ] ): array {
		$posts = get_posts( [
			'post_type'      => Constants::POST_TYPE_AD,
			'post_status'    => $post_status,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
		] );

		if ( empty( $posts ) ) {
			return [];
		}

		$ads = array_map( [ $this, 'get' ], $posts );

		return array_filter( $ads );
	}

	/**
	 * Empty the request cache.
	 * TODO: Never used. When is this needed?
	 */
	public static function clear_request_cache(): void {
		self::$request_cache = [];
	}

	/**
	 * Get all ads by type. If ad is not cached yet, it will be processed and cached.
	 *
	 * @param string|string[] $types
	 *
	 * @return Ad[]
	 */
	public function get_by_type( string|array $types ): array {
		$query = new WP_Query( [
			'post_type'      => Constants::POST_TYPE_AD,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => [
				[
					'key'     => Constants::META_PREFIX . 'ad_type',
					'value'   => (array) $types,
					'compare' => 'IN',
				],
			],
		] );

		if ( empty( $query->posts ) ) {
			return [];
		}

		$ads = array_map( [ $this, 'get' ], $query->posts );

		return array_filter( $ads );
	}

	/**
	 * Count ads for multiple ad_types in one query.
	 *
	 * @return array<string,int> Map: ad_type => count
	 */
	public function counts_by_type( array $types, string $status = 'publish' ): array {
		global $wpdb;

		$types = array_values( array_unique( array_map( 'strval', array_filter( $types, 'strlen' ) ) ) );
		if ( empty( $types ) ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$params       = array_merge( [ Constants::META_PREFIX . 'ad_type', Constants::POST_TYPE_AD, $status ], $types );

		$sql = $wpdb->prepare(
			"
		SELECT pm.meta_value AS type, COUNT(DISTINCT p.ID) AS cnt
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} pm
			ON pm.post_id = p.ID
		   AND pm.meta_key = %s
		WHERE p.post_type  = %s
		  AND p.post_status = %s
		  AND pm.meta_value IN ($placeholders)
		GROUP BY pm.meta_value
		",
			...$params
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A );

		$out = array_fill_keys( $types, 0 );
		foreach ( $rows as $r ) {
			$out[ (string) $r['type'] ] = (int) $r['cnt'];
		}
		return $out;
	}

}
