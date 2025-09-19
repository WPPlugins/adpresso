<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;

/**
 *
 */
class Html_Box extends AbstractMetaboxHandler {

	public function get_box_id(): string {
		return 'adpresso_ad_html';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_ad_html';
	}

	public function get_box_title(): string {
		return __( 'HTML Ad Code', 'adpresso' );
	}

	public function get_screen(): string {
		return Constants::POST_TYPE_AD;
	}

	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}
}
