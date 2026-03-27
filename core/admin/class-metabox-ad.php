<?php

namespace AdPresso\Admin;

use AdPresso\Admin\Metaboxes\Ad_Assignment_Box;
use AdPresso\Admin\Metaboxes\Ad_Content_Box;
use AdPresso\Admin\Metaboxes\Ad_Scheduling_Box;
use AdPresso\Admin\Metaboxes\Ad_URL_Box;
use AdPresso\Admin\Metaboxes\Layout_Box;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\ParamsHandler;
use WP_Post;
use AdPresso\Constants;
use AdPresso\Admin\Metaboxes\Ad_Type_Box;
use AdPresso\Admin\Metaboxes\Conditions_Box;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages metaboxes for the Ad post type.
 */
class Metabox_Ad {

	protected array $metabox_classes = [];

	/**
	 * Ensures the global nonce is printed only once per edit screen render.
	 */
	protected static bool $nonce_printed = false;

	/**
	 * @return void
	 */
	public function hooks(): void {
		$this->metabox_classes = $this->get_metabox_classes();

		add_action( 'add_meta_boxes_' . Constants::POST_TYPE_AD, [ $this, 'add_meta_boxes' ] );
		add_action( 'save_post_' . Constants::POST_TYPE_AD, [ $this, 'save_meta_boxes' ], 10, 2 );
	}

	/**
	 * Add all meta boxes for the Ad post type.
	 *
	 * @return void
	 */
	public function add_meta_boxes(): void {
		global $post;
		$ad = adpresso_get_ad( $post->ID );
		foreach ( $this->metabox_classes as $class ) {
			$instance = new $class();
			$instance->register( $this );
		}
	}

	/**
	 * Display the metabox content.
	 *
	 * @param WP_Post $post
	 * @param array   $box
	 *
	 * @return void
	 */
	public function display( WP_Post $post, array $box ): void {

		// Print global nonce once for all Ad metabox saves.
		if ( ! self::$nonce_printed && $post->post_type === Constants::POST_TYPE_AD ) {
			wp_nonce_field( 'adpresso_save_ad_meta', 'adpresso_ad_meta_nonce' );
			self::$nonce_printed = true;
		}

		// This method is called as a callback for add_meta_box
		foreach ( $this->metabox_classes as $class ) {
			if ( $class::get_box_id_static() === $box['id'] ) {
				$instance = new $class();
				$instance->display( $post, $box );

				return;
			}
		}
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

		// Save fields from the default boxes.
		foreach ( $this->get_metabox_classes() as $class ) {
			$instance = new $class();
			if ( method_exists( $instance, 'save' ) ) {
				$instance->save( $post_id, $params_handler );
			}
		}

		// Save fields from the dynamically selected ad type.
		$ad_type_id = $params_handler->getKey( 'ad_type' );
		if ( ! empty( $ad_type_id ) ) {
			$ad_type_object = AdTypeRegistry::get()->get_by_id( $ad_type_id );
			if ( $ad_type_object && method_exists( $ad_type_object, 'save' ) ) {
				$ad_type_object->save( $post_id, $params_handler );
			}
		}
	}

	/**
	 * Save all metaboxes for the Ad post type.
	 * This is the orchestrator for all metaboxes that handles security checks.
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function save_meta_boxes( int $post_id, WP_Post $post ): void {
		if ( $post->post_type !== Constants::POST_TYPE_AD ) {
			return;
		}

		$nonce_value = Params::post()->getString( 'adpresso_ad_meta_nonce' );
		if ( empty( $nonce_value ) || ! wp_verify_nonce( $nonce_value, 'adpresso_save_ad_meta' ) ) {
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
		 * Fires before AdPresso metaboxes are saved for an Ad.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_ad_before_save_metaboxes', $post_id, $post );

		$this->process_save( $post_id, $_POST );

		/**
		 * Fires after AdPresso metaboxes are saved for an Ad.
		 *
		 * @param int     $post_id The post ID.
		 * @param WP_Post $post    The post object.
		 */
		do_action( 'adpresso_ad_after_save_metaboxes', $post_id, $post );
	}

	/**
	 * Returns an array of metabox classes to be registered for the Ad post type.
	 *
	 * @return array
	 */
	public function get_metabox_classes(): array {
		$default_boxes = [
			Ad_Type_Box::class,
			Ad_Content_Box::class,
			Ad_URL_Box::class,
			Ad_Assignment_Box::class,
			Layout_Box::class,
			Conditions_Box::class,
			Ad_Scheduling_Box::class,
		];

		/**
		 * Filter to add or modify the metabox classes for the Ad post type.
		 *
		 * @param array $default_boxes The default metabox classes.
		 */
		return apply_filters( 'adpresso_ad_metabox_classes', $default_boxes );
	}
}
