<?php

namespace AdPresso\Admin\Metaboxes;

use WP_Post;
use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;
use AdPresso\Fields\AbstractFieldRegistry;
use AdPresso\Groups\GroupFieldRegistry;
use AdPresso\Factories\GroupFactory;

class Group_Output_Box extends AbstractMetaboxHandler {

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_group_output';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_group_output';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Output options for the group', 'adpresso' );
	}

	/**
	 * Get the screen(s) where this metabox should be displayed.
	 */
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
	 * Displays the metabox content.
	 */
	public function display( WP_Post $post, array $box ): void {
		$entity = $this->make_entity( $post );
		$output = $entity->get_meta( 'output', 'default' );
		if ( $output === 'slider' ) {
			$this->hidden_fields[] = 'refresh';
			$this->hidden_fields[] = 'visible_ads';
		}

		parent::display( $post, $box );
	}
}
