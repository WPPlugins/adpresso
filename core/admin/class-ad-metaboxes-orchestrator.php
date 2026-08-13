<?php

namespace AdPresso\Admin;

use AdPresso\Admin\Metaboxes\Ad_Assignment_Box;
use AdPresso\Admin\Metaboxes\Ad_Content_Box;
use AdPresso\Admin\Metaboxes\Ad_URL_Box;
use AdPresso\Admin\Metaboxes\Layout_Box;
use AdPresso\Admin\Metaboxes\Scheduling_Frequency_Box;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Infrastructure\ParamsHandler;
use AdPresso\Admin\Metaboxes\Ad_Type_Box;
use AdPresso\Admin\Metaboxes\Conditions_Box;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages metaboxes for the Ad post type.
 */
class Ad_Metaboxes_Orchestrator {

	/**
	 * @return void
	 */
	public function hooks(): void {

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
			Scheduling_Frequency_Box::class,
			Conditions_Box::class,
		];

		/**
		 * Filter to add or modify the metabox classes for the Ad post type.
		 *
		 * @param array $default_boxes The default metabox classes.
		 */
		return apply_filters( 'adpresso_ad_metabox_classes', $default_boxes );
	}
}
