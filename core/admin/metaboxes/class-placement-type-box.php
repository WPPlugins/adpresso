<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Constants;
use AdPresso\Infrastructure\ParamsHandler;

/**
 * Displays the placement type section.
 */
class Placement_Type_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getPlacementTypeSummary';

	public function get_box_id(): string {
		return 'adpresso_placement_type';
	}

	public function get_box_title(): string {
		return __( 'Placement Type', 'adpresso' );
	}

	/**
	 * Returns the entity type of the given entity.
	 *
	 * @param object $entity
	 *
	 * @return string|null
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * If the section controls dependencies.
	 *
	 * @return bool
	 */
	public function controls_dependencies(): bool {
		return true;
	}

	/**
	 * If the section receives dependencies.
	 *
	 * @return bool
	 */
	public function receives_dependencies(): bool {
		return true;
	}

	/**
	 * Save the fields of this metabox.
	 *
	 * @param int $post_id The ID of the post being saved.
	 *
	 * @internal This method should not be called directly. Security checks (nonce verification,
	 *           capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 *
	 */
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		static $is_saving = false;

		if ( $is_saving ) {
			return;
		}
		$is_saving = true;

		// Release the guard even if saving throws.
		try {
			// Save the generic meta fields.
			parent::save( $post_id, $params_handler );

			$selected_item = $params_handler->getId( 'placement_item_id' );
			if ( $selected_item > 0 ) {
				update_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_id', $selected_item );
			} else {
				delete_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_id' );
			}
		} finally {
			$is_saving = false;
		}
	}
}
