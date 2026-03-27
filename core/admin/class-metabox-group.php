<?php

namespace AdPresso\Admin;

use AdPresso\Admin\Metaboxes\Group_Banner_Blindness_Box;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\ParamsHandler;
use WP_Post;
use AdPresso\Admin\Metaboxes\Conditions_Box;
use AdPresso\Admin\Metaboxes\Group_Ads_Box;
use AdPresso\Admin\Metaboxes\Group_Grid_Box;
use AdPresso\Admin\Metaboxes\Group_Output_Box;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages metaboxes for the Group post type.
 */
class Metabox_Group {

	/**
	 * Ensures the global nonce is printed only once per edit screen render.
	 */
	protected static bool $nonce_printed = false;

	/**
	 * @return void
	 */
	public function hooks(): void {

		add_action( 'add_meta_boxes_' . Constants::POST_TYPE_GROUP, [ $this, 'add_meta_boxes' ], 10, 1 );
		add_action( 'save_post_' . Constants::POST_TYPE_GROUP, [ $this, 'save_meta_boxes' ], 10, 2 );
	}

	/**
	 * @param WP_Post $post
	 * @param array   $box
	 *
	 * @return void
	 */
	public function display( WP_Post $post, array $box ): void {

		// Print global nonce once for all Group metabox saves.
		if ( ! self::$nonce_printed && $post->post_type === Constants::POST_TYPE_GROUP ) {
			wp_nonce_field( 'adpresso_save_group_meta', 'adpresso_group_meta_nonce' );
			self::$nonce_printed = true;
		}

		foreach ( $this->get_metabox_classes() as $class ) {
			if ( $class::get_box_id_static() === $box['id'] ) {
				$instance = new $class();
				$instance->display( $post, $box );

				return;
			}
		}
	}

	/**
	 * Save all metaboxes for the Group post type.
	 * This is the orchestrator for all metaboxes that handles security checks.
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function save_meta_boxes( int $post_id, WP_Post $post ): void {
		if ( $post->post_type !== Constants::POST_TYPE_GROUP ) {
			return;
		}

		$nonce_value = Params::post()->getString( 'adpresso_group_meta_nonce' );
		if ( empty( $nonce_value ) || ! wp_verify_nonce( $nonce_value, 'adpresso_save_group_meta' ) ) {
			return;
		}

		// Skip autosaves to prevent overwriting data.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Skip revisions to prevent saving meta data multiple times.
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Check capabilities to ensure the user has permission to edit this post.
		$post_type_object = get_post_type_object( $post->post_type );
		if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->edit_post, $post_id ) ) {
			return;
		}

		/**
		 * Fires before AdPresso metaboxes are saved for a Group.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_group_before_save_metaboxes', $post_id, $post );

		$this->process_save( $post_id, $_POST );

		/**
		 * Fires after AdPresso metaboxes are saved for a Placement.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_group_after_save_metaboxes', $post_id, $post );
	}

	/**
	 * Processes the saving of all metabox data from a given data source.
	 * This method contains the core save logic without the security checks,
	 * so it can be called safely from different contexts (e.g., REST API).
	 *
	 * @param int   $post_id The post ID to save data for.
	 * @param array $data    The data source (e.g., $_POST or data from a REST request).
	 */
	public function process_save( int $post_id, array $data ): void {
		// Create a ParamsHandler instance from the provided data array.
		$params_handler = new ParamsHandler( $data );
		foreach ( $this->get_metabox_classes() as $class ) {
			$instance = new $class();
			if ( method_exists( $instance, 'save' ) ) {
				$instance->save( $post_id, $params_handler );
			}
		}

		// TODO: save fields from the dynamically selected group fields, like Metabox_ad
	}

	/**
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function add_meta_boxes( WP_Post $post ): void {
		foreach ( $this->metabox_classes as $class ) {
			if ( $class === Group_Grid_Box::class ) {
				$output = get_post_meta( $post->ID, Constants::META_PREFIX . 'output', true );
				// TODO: remove this check, when the grid is available and make them available by JS.
				if ( $output !== 'grid' ) {
					continue;
				}
			}
			$instance = new $class();
			$instance->register( $this );
		}
	}

	/**
	 * @return string[]
	 */
	public function get_metabox_classes(): array {
		$default_boxes = [
			Group_Ads_Box::class,
			Group_Output_Box::class,
			Group_Banner_Blindness_Box::class,
			Conditions_Box::class,
		];

		/**
		 * Filter to modify the default metabox classes for the Group post type.
		 *
		 * @param array $default_boxes The default metabox classes.
		 */
		return apply_filters( 'adpresso_group_metabox_classes', $default_boxes );
	}
}
