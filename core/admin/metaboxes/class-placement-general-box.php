<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * The placement item assignment box.
 */
class Placement_General_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getPlacementGeneralSummary';

	public function get_box_id(): string {
		return 'adpresso_placement_general';
	}

	public function get_box_title(): string {
		return __( 'Assignments', 'adpresso' );
	}

	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * If the section receives dependencies.
	 *
	 * @return bool
	 */
	public function receives_dependencies(): bool {
		return false;
	}
}
