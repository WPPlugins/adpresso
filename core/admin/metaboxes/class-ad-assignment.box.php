<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * Handles the "Assignment" section for ads.
 */
class Ad_Assignment_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getAssignmentSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_assignment';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Assigned to', 'adpresso' );
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}
}
