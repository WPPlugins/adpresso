<?php

namespace AdPresso\Pipeline;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * A single counter that invalidates the pipeline snapshot cache (SnapshotCache) - bumping it makes every previously-cached key irrelevant without having to hunt down and delete individual cache entries.
 * Hooked at the WordPress CPT/option level (not inside the repositories' save()/delete() methods) so bulk actions, importers and any other code that calls wp_insert_post()/wp_trash_post()/wp_delete_post() directly can't bypass it.
 */
class CacheGeneration {

	private const OPTION = 'adpresso_pipeline_generation';

	/**
	 * Registers every hook that invalidates the pipeline snapshot cache.
	 *
	 * @return void
	 */
	public function hooks(): void {
		foreach ( [ Constants::POST_TYPE_AD, Constants::POST_TYPE_GROUP, Constants::POST_TYPE_PLACEMENT ] as $post_type ) {
			add_action( 'save_post_' . $post_type, [ $this, 'bump' ], 10, 0 );
		}

		add_action( 'before_delete_post', [ $this, 'maybe_bump_for_post' ], 10, 1 );
		add_action( 'wp_trash_post', [ $this, 'maybe_bump_for_post' ], 10, 1 );
		add_action( 'untrash_post', [ $this, 'maybe_bump_for_post' ], 10, 1 );

		// Settings tabs (Free and Pro alike, both go through SettingsTab::get_id()) register their own hook names only once created. The first save of a tab is an add_option.
		add_action(
			'adpresso_after_settings_tab_registered',
			function ( $tab ): void {
				add_action( 'add_option_adpresso_settings_' . $tab->get_id(), [ $this, 'bump' ], 10, 0 );
				add_action( 'update_option_adpresso_settings_' . $tab->get_id(), [ $this, 'bump' ], 10, 0 );
			}
		);

		// Public extension point
		add_action( 'adpresso_invalidate_pipeline_cache', [ $this, 'bump' ], 10, 0 );
	}

	/**
	 * Only bumps if the deleted/trashed/untrashed post is actually one of ours.
	 *
	 * @param int $post_id The post being deleted/trashed/untrashed.
	 *
	 * @return void
	 */
	public function maybe_bump_for_post( int $post_id ): void {
		$post_type = get_post_type( $post_id );
		if ( in_array( $post_type, [ Constants::POST_TYPE_AD, Constants::POST_TYPE_GROUP, Constants::POST_TYPE_PLACEMENT ], true ) ) {
			$this->bump();
		}
	}

	/**
	 * Current generation. 1 if nothing has bumped it yet this install.
	 *
	 * @return int
	 */
	public static function get(): int {
		return (int) get_option( self::OPTION, 1 );
	}

	/**
	 * Atomically increments the generation, making every cache key built from the previous value irrelevant.
	 *
	 * @return void
	 */
	public function bump(): void {
		global $wpdb;

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s",
				self::OPTION
			)
		);

		if ( ! $updated ) {
			add_option( self::OPTION, 2, '', 'yes' );
		}

		wp_cache_delete( self::OPTION, 'options' );
	}
}
