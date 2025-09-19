<?php

namespace AdPresso\Admin;

use AdPresso\Admin\Metaboxes\Layout_Box;
use AdPresso\Infrastructure\Params;
use WP_Post;
use AdPresso\Admin\Metaboxes\Conditions_Box;
use AdPresso\Admin\Metaboxes\Placement_Type_Box;
use AdPresso\Constants;

/**
 * Handles the placement metaboxes in the admin area.
 */
class Metabox_Placement {

	protected array $metabox_classes = [];

	/**
	 * Ensures the global nonce is printed only once per edit screen render.
	 */
	protected static bool $nonce_printed = false;

	/**
	 * Initializes the metabox placement handler and registers the necessary hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		$this->metabox_classes = $this->get_metabox_classes();

		add_action( 'add_meta_boxes_' . Constants::POST_TYPE_PLACEMENT, [ $this, 'add_meta_boxes' ] );
		add_action( 'save_post_' . Constants::POST_TYPE_PLACEMENT, [ $this, 'save_meta_boxes' ], 10, 2 );
	}

	/**
	 * @return void
	 */
	public function add_meta_boxes(): void {
		foreach ( $this->metabox_classes as $class ) {
			$instance = new $class();
			$instance->register( $this );
		}
	}

	/**
	 * @param WP_Post $post
	 * @param array   $box
	 *
	 * @return void
	 */
	public function display( WP_Post $post, array $box ): void {
		// Print global nonce once for all Placement metabox saves.
		if ( ! self::$nonce_printed && $post->post_type === Constants::POST_TYPE_PLACEMENT ) {
			wp_nonce_field( 'adpresso_save_placement_meta', 'adpresso_placement_meta_nonce' );
			self::$nonce_printed = true;
		}

		foreach ( $this->metabox_classes as $class ) {
			if ( $class::get_box_id_static() === $box['id'] ) {
				$instance = new $class();
				$instance->display( $post, $box );
				return;
			}
		}
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function save_meta_boxes( int $post_id, WP_Post $post ): void {
		if ( $post->post_type !== Constants::POST_TYPE_PLACEMENT ) {
			return;
		}

		$nonce_value = Params::post()->getString( 'adpresso_placement_meta_nonce' );
		if ( empty( $nonce_value ) || ! wp_verify_nonce( $nonce_value, 'adpresso_save_placement_meta' ) ) {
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
		 * Fires before AdPresso metaboxes are saved for a Placement.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_placement_before_save_metaboxes', $post_id, $post );

		foreach ( $this->metabox_classes as $class ) {
			$instance = new $class();
			if ( method_exists( $instance, 'save' ) ) {
				$instance->save( $post_id );
			}
		}

		/**
		 * Fires after AdPresso metaboxes are saved for a Placement.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_placement_after_save_metaboxes', $post_id, $post );
	}

	/**
	 *
	 *
	 * @return string[]
	 */
	protected function get_metabox_classes(): array {
		$default_boxes = [
			Placement_Type_Box::class,
			//			Placement_General_Box::class,
			Conditions_Box::class,
			Layout_Box::class,
		];

		/**
		 * Filter to modify the default metabox classes for placements.
		 *
		 * @param array $default_boxes The default metabox classes.
		 */
		return apply_filters( 'adpresso_placement_metabox_classes', $default_boxes );
	}
}
