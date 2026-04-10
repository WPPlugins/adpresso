<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * Handles the "Ad Type" section for ads.
 */
class Ad_Type_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getAdTypeSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_type';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Ad Type', 'adpresso' );
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * If the section controls dependencies.
	 *
	 * @return bool
	 */
	public function controls_dependencies(  ): bool {
		return true;
	}
}
