<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Entities\Entity;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;

/**
 * Fallback box for the fallbacks of a placement or a group.
 */
class Fallback_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getFallbackSummary';

	public function get_box_id(): string {
		return 'adpresso_fallback';
	}

	public function get_box_title(): string {
		return __( 'Fallback', 'adpresso' );
	}

	protected function get_entity_type( object $entity ): ?string {
		return $entity instanceof Placement ? 'placement' : null;
	}

	/**
	 * Get all fields for the entity type that are relevant for this metabox.
	 *
	 * @param Entity $entity
	 *
	 * @return array
	 */
	public function get_fields( Entity $entity ): array {
		if ( ! $entity instanceof Placement && ! $entity instanceof Group ) {
			return [];
		}

		return parent::get_fields( $entity );
	}
}
