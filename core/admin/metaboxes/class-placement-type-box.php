<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;
use AdPresso\Infrastructure\Params;

/**
 *
 */
class Placement_Type_Box extends AbstractMetaboxHandler {

	public function get_box_id(): string {
		return 'adpresso_placement_type';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_placement_type';
	}

	public function get_box_title(): string {
		return __( 'Placement Type', 'adpresso' );
	}

	public function get_screen(): string {
		return Constants::POST_TYPE_PLACEMENT;
	}

	/**
	 * Returns the entity type of the given entity.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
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
	public function save( int $post_id ): void {
		static $is_saving = false;

		if ( $is_saving ) {
			return;
		}
		$is_saving = true;
		// Save the generic meta fields.
		parent::save( $post_id );
		$is_saving = false;

		$selected_item = Params::post()->getString( 'adpresso_placement_item' );
		if ( ! empty( $selected_item ) && str_contains( $selected_item, '_' ) ) {
			list( $item_type_prefix, $item_id ) = explode( '_', $selected_item, 2 );
			$sanitized_type = sanitize_key( $item_type_prefix );
			$sanitized_id   = absint( $item_id );
			update_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_type', $sanitized_type );
			update_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_id', $sanitized_id );
		} else {
			delete_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_type' );
			delete_post_meta( $post_id, Constants::META_PREFIX . 'placement_item_id' );
		}

	}
}
