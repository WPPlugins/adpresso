<?php

namespace AdPresso\Admin;

use AdPresso\Admin\Metaboxes\Layout_Box;
use AdPresso\Admin\Metaboxes\Scheduling_Frequency_Box;
use AdPresso\Admin\Metaboxes\Placement_General_Box;
use AdPresso\Infrastructure\ParamsHandler;
use AdPresso\Admin\Metaboxes\Conditions_Box;
use AdPresso\Admin\Metaboxes\Fallback_Box;
use AdPresso\Admin\Metaboxes\Placement_Type_Box;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the placement metaboxes in the admin area.
 */
class Placement_Metaboxes_Orchestrator {

	/**
	 * Initializes the metabox placement handler and registers the necessary hooks.
	 *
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
		foreach ( $this->get_metabox_classes() as $class ) {
			$instance = new $class();
			if ( method_exists( $instance, 'save' ) ) {
				$instance->save( $post_id, $params_handler );
			}
		}
	}

	/**
	 * Returns an array of metabox classes to be registered for the Placement post type.
	 *
	 * @return string[]
	 */
	public function get_metabox_classes(): array {
		$default_boxes = [
			Placement_Type_Box::class,
			Placement_General_Box::class,
			Scheduling_Frequency_Box::class,
			Conditions_Box::class,
			Fallback_Box::class,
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
