<?php

namespace AdPresso\Pipeline;

use AdPresso\Constants;
use AdPresso\RuntimeDebugger;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Persistent cache for the raw post/meta rows AdPipelineProcessor::process_context() reads on every request.
 *
 * On a hit, that data is seeded straight into WordPress's own 'posts'/'post_meta' object-cache
 * groups, so the get_post()/get_post_meta() calls the pipeline was always going to make resolve without a query.
 * Entity, MetaHandler and the condition classes need no changes at all and have no idea this cache exists; a hit and a miss run byte-identical pipeline logic.
 */
class SnapshotCache {

	private const CACHE_GROUP   = 'adpresso';
	private const TRANSIENT_TTL = HOUR_IN_SECONDS;

	/**
	 * Test-only kill switch - see disable_for_tests()/enable_for_tests().
	 *
	 * @var bool
	 */
	private static bool $disabled_for_tests = false;

	/**
	 * Keeps this cache out of the pipeline for every test that doesn't specifically exercise it.
	 *
	 * @return void
	 */
	public static function disable_for_tests(): void {
		self::$disabled_for_tests = true;
	}

	/**
	 * Re-enables the cache after disable_for_tests() - see its docblock.
	 *
	 * @return void
	 */
	public static function enable_for_tests(): void {
		self::$disabled_for_tests = false;
	}

	/**
	 * Whether the cache should be consulted/written at all this request. False during preview (must always reflect unsaved changes) and while the debugger is active.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return ! self::$disabled_for_tests && ! is_preview() && ! RuntimeDebugger::is_active( 1 );
	}

	/**
	 * On a hit: seeds WordPress's own post/meta object-cache groups from the persisted data and returns the Placement ID list.
	 *
	 * @return int[]|null
	 */
	public static function get(): ?array {
		if ( ! self::is_available() ) {
			return null;
		}

		$data = self::read( self::build_key() );
		if ( ! is_array( $data ) || ! isset( $data['placement_ids'], $data['posts'], $data['meta'] ) ) {
			return null;
		}

		self::seed( $data['posts'], $data['meta'] );

		return $data['placement_ids'];
	}

	/**
	 * Queries and primes every published Placement/Ad and published-or-draft Group in one pass.
	 *
	 * @return int[] The published Placement IDs, for the caller to continue with immediately.
	 */
	public static function build_and_store(): array {
		if ( ! self::is_available() ) {
			return [];
		}

		$placement_ids = get_posts(
			[
				'post_type'      => Constants::POST_TYPE_PLACEMENT,
				'post_status'    => [ 'publish' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'cache_results'  => false,
			]
		);

		$ad_ids = get_posts(
			[
				'post_type'      => Constants::POST_TYPE_AD,
				'post_status'    => [ 'publish' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'cache_results'  => false,
			]
		);

		$group_ids = get_posts(
			[
				'post_type'      => Constants::POST_TYPE_GROUP,
				'post_status'    => [ 'publish', 'draft' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'cache_results'  => false,
			]
		);

		$all_ids = array_values( array_unique( array_merge( $placement_ids, $ad_ids, $group_ids ) ) );
		if ( empty( $all_ids ) ) {
			self::store( [], [], [] );
			return [];
		}

		[ $posts, $meta ] = self::fetch_raw_rows( $all_ids );

		// Image attachments referenced by any ad among $ad_ids - a second pass
		$attachment_ids = [];
		foreach ( $ad_ids as $ad_id ) {
			$image_id = isset( $meta[ $ad_id ][ Constants::META_PREFIX . 'image_id' ][0] )
				? (int) maybe_unserialize( $meta[ $ad_id ][ Constants::META_PREFIX . 'image_id' ][0] )
				: 0;
			if ( $image_id > 0 ) {
				$attachment_ids[] = $image_id;
			}
		}
		$attachment_ids = array_values( array_unique( $attachment_ids ) );
		if ( ! empty( $attachment_ids ) ) {
			[ $attachment_posts, $attachment_meta ] = self::fetch_raw_rows( $attachment_ids );
			$posts                                 += $attachment_posts;
			$meta                                  += $attachment_meta;
		}

		self::store( $placement_ids, $posts, $meta );

		// Feed WP's own cache too, so the pipeline about to run on this same request doesn't re-query what was just fetched here.
		self::seed( $posts, $meta );

		return $placement_ids;
	}

	/**
	 * Raw, unserialized post rows + raw (still-serialized) meta rows for the given IDs.
	 *
	 * @param int[] $ids Post IDs to fetch raw rows for.
	 *
	 * @return array{0: array<int, WP_Post>, 1: array<int, array<string, array<int, mixed>>>}
	 */
	private static function fetch_raw_rows( array $ids ): array {
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// {$placeholders} is a run-time-built '%d,%d,...' list, one per $ids entry, filled in by prepare()'s own $ids argument below.
		$posts_sql = "SELECT * FROM {$wpdb->posts} WHERE ID IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$post_rows = $wpdb->get_results( $wpdb->prepare( $posts_sql, $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$posts     = [];
		foreach ( $post_rows as $row ) {
			$posts[ (int) $row->ID ] = new WP_Post( $row );
		}

		$meta      = array_fill_keys( $ids, [] );
		$meta_sql  = "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$placeholders})"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$meta_rows = $wpdb->get_results( $wpdb->prepare( $meta_sql, $ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $meta_rows as $row ) {
			$meta[ (int) $row['post_id'] ][ $row['meta_key'] ][] = $row['meta_value'];
		}

		return [ $posts, $meta ];
	}

	/**
	 * Seeds WordPress's own 'posts'/'post_meta' object-cache groups from persisted rows.
	 *
	 * @param array<int, WP_Post>                          $posts Raw post rows, keyed by ID.
	 * @param array<int, array<string, array<int, mixed>>> $meta  Raw meta rows, keyed by post ID.
	 *
	 * @return void
	 */
	private static function seed( array $posts, array $meta ): void {
		if ( ! empty( $posts ) ) {
			update_post_cache( $posts );
		}
		foreach ( $meta as $post_id => $post_meta ) {
			wp_cache_add( $post_id, $post_meta, 'post_meta' );
		}
	}

	/**
	 * Persists a snapshot payload.
	 *
	 * @param int[]                                        $placement_ids Published Placement IDs.
	 * @param array<int, WP_Post>                          $posts         Raw post rows, keyed by ID.
	 * @param array<int, array<string, array<int, mixed>>> $meta          Raw meta rows, keyed by post ID.
	 *
	 * @return void
	 */
	private static function store( array $placement_ids, array $posts, array $meta ): void {
		self::write(
			self::build_key(),
			[
				'placement_ids' => $placement_ids,
				'posts'         => $posts,
				'meta'          => $meta,
			]
		);
	}

	/**
	 * The generation-suffixed cache key - see CacheGeneration's docblock.
	 *
	 * @return string
	 */
	private static function build_key(): string {
		return 'adpresso_snapshot_' . CacheGeneration::get();
	}

	/**
	 * Object cache when available, transient otherwise.
	 *
	 * @param string $key Cache key.
	 *
	 * @return mixed Null on a miss.
	 */
	private static function read( string $key ) {
		if ( wp_using_ext_object_cache() ) {
			$found = false;
			$value = wp_cache_get( $key, self::CACHE_GROUP, false, $found );
			return $found ? $value : null;
		}

		$value = get_transient( $key );
		return false === $value ? null : $value;
	}

	/**
	 * Object cache when available, transient otherwise.
	 *
	 * @param string $key  Cache key.
	 * @param mixed  $data Data to persist.
	 *
	 * @return void
	 */
	private static function write( string $key, $data ): void {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $data, self::CACHE_GROUP, self::TRANSIENT_TTL );
			return;
		}

		set_transient( $key, $data, self::TRANSIENT_TTL );
	}
}
