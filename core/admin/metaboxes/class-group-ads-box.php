<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;
use AdPresso\Infrastructure\ParamsHandler;

/**
 *
 */
class Group_Ads_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getGroupAssignmentSummary';

	public function get_box_id(): string {
		return 'adpresso_group_ads';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_group_ads';
	}

	public function get_box_title(): string {
		return __( 'Assignment', 'adpresso' );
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
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		$id    = 'ads_with_weights';
		$items = $params_handler->getArray( $id );

		if ( empty( $items ) ) {
			delete_post_meta( $post_id, Constants::META_PREFIX . $id );
			return;
		}

		$ads = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$ad_id  = absint( $item['ad_id'] ?? $item['id'] ?? 0 );
			$weight = isset( $item['weight'] ) ? absint( $item['weight'] ) : 10;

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
