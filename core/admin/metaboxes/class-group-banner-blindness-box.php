<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;

/**
 *
 */
class Group_Banner_Blindness_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getGroupBannerBlindnessSummary';

	public function get_box_id(): string {
		return 'adpresso_group_banner_blindness';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_group_banner_blindness';
	}

	public function get_box_title(): string {
		return __( 'Rotation Mode', 'adpresso' );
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
