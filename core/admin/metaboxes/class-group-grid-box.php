<?php

namespace AdPresso\Admin\Metaboxes;

use WP_Post;
use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;

/**
 *
 */
class Group_Grid_Box extends AbstractMetaboxHandler {

	public function get_box_id(): string {
		return 'adpresso_group_grid';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_group_grid';
	}

	public function get_box_title(): string {
		return __( 'Grid options for the group', 'adpresso' );
	}

	public function get_screen(): string {
		return Constants::POST_TYPE_GROUP;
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
