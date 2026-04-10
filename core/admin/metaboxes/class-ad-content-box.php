<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * Handles the "Content" section for ads.
 */
class Ad_Content_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getContentAuthorSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_content';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Content', 'adpresso' );
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * If the section receives dependencies.
	 *
	 * @return bool
	 */
	public function receives_dependencies(): bool {
		return true;
	}
}
