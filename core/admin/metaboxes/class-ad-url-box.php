<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * URL-specific section for ads.
 */
class Ad_URL_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getUrlSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_url';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Target URL', 'adpresso' );
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}
}
