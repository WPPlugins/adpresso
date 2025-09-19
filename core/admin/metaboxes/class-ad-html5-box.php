<?php

namespace AdPresso\Admin\Metaboxes;

use WP_Post;
use AdPresso\Constants;
use AdPresso\Admin\AbstractMetaboxHandler;

/**
 *
 */
class Html5_Box extends AbstractMetaboxHandler {

	/**
	 * Gibt die ID der Box zurück.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_html5';
	}

	/**
	 * @return string
	 */
	public static function get_box_id_static(): string {
		return 'adpresso_ad_html5';
	}

	/**
	 * @param object $entity
	 *
	 * @return string|null
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * Gibt den Titel der Metabox zurück.
	 */
	public function get_box_title(): string {
		return __( 'HTML5 ZIP Upload', 'adpresso' );
	}

	/**
	 * Gibt den Screen zurück, auf dem die Box angezeigt werden soll.
	 */
	public function get_screen(): string {
		return Constants::POST_TYPE_AD;
	}
}
