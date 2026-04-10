<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * Displays the Group grid section.
 */
class Group_Grid_Box extends AbstractMetaboxHandler {

	public function get_box_id(): string {
		return 'adpresso_group_grid';
	}

	public function get_box_title(): string {
		return __( 'Grid options for the group', 'adpresso' );
	}

	/**
	 * Groups don't use an entity type.
	 *
	 * @param object $entity
	 *
	 * @return string|null
	 */
	protected function get_entity_type( object $entity ): ?string {
		return null;
	}
}
