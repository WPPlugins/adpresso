<?php

namespace AdPresso\Admin\Metaboxes;

/**
 * Displays the group output section.
 */
class Group_Output_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getGroupOutputSummary';

	/**
	 * Returns the ID of the metabox.
	 *
	 * @return string
	 */
	public function get_box_id(): string {
		return 'adpresso_group_output';
	}

	/**
	 * Gets the title of the metabox.
	 *
	 * @return string
	 */
	public function get_box_title(): string {
		return __( 'Output Options', 'adpresso' );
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
