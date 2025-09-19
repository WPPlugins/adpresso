<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;
use AdPresso\Infrastructure\Params;

/**
 *
 */
class Group_Ads_Box extends AbstractMetaboxHandler {

	public function get_box_id(): string {
		return 'adpresso_group_ads';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_group_ads';
	}

	public function get_box_title(): string {
		return __( 'Ads in the group', 'adpresso' );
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

	/**
	 * Saves the meta fields for this box.
	 *
	 * @param int $post_id The ID of the post being saved.
	 *
	 * @internal This method should not be called directly. Security checks (nonce verification,
	 *           capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 *
	 */
	public function save( int $post_id ): void {
		$id    = 'ads_with_weights';
		$items = isset( $_POST[ $id ] ) && is_array( $_POST[ $id ] ) ? wp_unslash( $_POST[ $id ] ) : null;

		if ( $items === null ) {
			delete_post_meta( $post_id, Constants::META_PREFIX . $id );
			return;
		}

		$ads = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$ad_id  = isset( $item['ad_id'] ) ? absint( $item['ad_id'] ) : 0;
			$weight = isset( $item['weight'] ) ? absint( $item['weight'] ) : 1; // Default to 1 if weight is not provided.

			if ( $ad_id > 0 ) {
				$ads[ $ad_id ] = $weight;
			}
		}

		if ( ! empty( $ads ) ) {
			update_post_meta( $post_id, Constants::META_PREFIX . $id, $ads );
		} else {
			delete_post_meta( $post_id, Constants::META_PREFIX . $id );
		}
	}
}
