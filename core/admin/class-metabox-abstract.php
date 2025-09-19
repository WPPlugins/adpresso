<?php

namespace AdPresso\Admin;

use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Groups\GroupFieldRegistry;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\ParamsHelper;
use WP_Post;
use AdPresso\Constants;
use AdPresso\Fields\AbstractFieldRegistry;
use AdPresso\Fields\FieldRenderer;

/**
 * Abstract class for handling metaboxes in the AdPresso plugin.
 */
abstract class AbstractMetaboxHandler {

	public array $hidden_fields = [];

	/**
	 * Returns the ID of the metabox.
	 */
	abstract public function get_box_id(): string;

	/**
	 * Gets the title of the metabox.
	 */
	abstract public function get_box_title(): string;

	/**
	 * Get the screen(s) where this metabox should be displayed.
	 */
	abstract public function get_screen(): string|array;

	/**
	 * Get the field registry based on the post type.
	 * TODO: This should be moved to a more generic place, as it is used in multiple places.
	 */
	protected function get_field_registry( WP_Post $post ): ?AbstractFieldRegistry {
		if ( $post->post_type === Constants::POST_TYPE_AD ) {
			return AdFieldRegistry::get();
		} elseif ( $post->post_type === Constants::POST_TYPE_PLACEMENT ) {
			return PlacementFieldRegistry::get();
		} elseif ( $post->post_type === Constants::POST_TYPE_GROUP ) {
			return GroupFieldRegistry::get();
		}

		return null;
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	abstract protected function get_entity_type( object $entity ): ?string;

	/**
	 * Makes an entity object based on the post.
	 * TODO: This should be moved to a more generic place, as it is used in multiple places.
	 */
	protected function make_entity( WP_Post $post ): ?object {
		if ( $post->post_type === Constants::POST_TYPE_AD ) {
			return adpresso_get_ad_repository()->get( $post->ID );
		} elseif ( $post->post_type === Constants::POST_TYPE_GROUP ) {
			return adpresso_get_group_repository()->get( $post->ID );
		}

		return adpresso_get_placement_repository()->get( $post->ID );
	}

	/**
	 * Registers the metabox with WordPress.
	 */
	public function register( object $context ): void {
		add_meta_box(
			$this->get_box_id(),
			$this->get_box_title(),
			[ $context, 'display' ],
			$this->get_screen(),
			'normal',
			'high'
		);
	}

	/**
	 * Get all fields for the entity type that are relevant for this metabox.
	 */
	protected function get_fields( object $entity ): array {
		$registry   = $this->get_field_registry( $entity->get_post() );
		$type_id    = $this->get_entity_type( $entity );
		$all_fields = array_merge(
			$registry->get_base_fields(),
			$registry->get_fields_for_type( $type_id )
		);
		$relevant   = [];

		foreach ( $all_fields as $field ) {
			if ( isset( $field['box'] ) && $field['box'] === static::class ) {
				$relevant[] = $field;
			}
		}

		return $relevant;
	}

	/**
	 * Displays the metabox content.
	 */
	public function display( WP_Post $post, array $box ): void {
		$entity = $this->make_entity( $post );

		if ( ! $entity ) {
			return;
		}

		foreach ( $this->get_fields( $entity ) as $field ) {
			if ( in_array( $field['id'] ?? '', $this->hidden_fields, true ) ) {
				continue;
			}
			if ( $field['type'] === 'html-editor' ) {
				$field['value'] = $entity->get_content();
			} else {
				$field['value'] = $entity->get_meta( $field['id'] ?? '', $field['default'] ?? '' );
			}
			FieldRenderer::render( $field );
		}
	}

	/**
	 * Saves the metabox data when the post is saved.
	 *
	 * @param int $post_id
	 *
	 * @return void
	 *
	 * @internal  This method should not be called directly. Security checks (nonce verification,
	 *            capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 */
	public function save( int $post_id ): void {
		$post   = get_post( $post_id );
		$entity = $this->make_entity( $post );
		if ( ! $entity ) {
			return;
		}
		$fields       = $this->get_fields( $entity );
		$post_handler = Params::post();

		foreach ( $fields as $field ) {
			$id = $field['id'] ?? null;

			if ( ! $id ) {
				continue;
			}

			$sanitized_value = ParamsHelper::sanitize_type_field( $field, $post_handler );

			if ( $sanitized_value !== null ) {
				update_post_meta( $post_id, Constants::META_PREFIX . $id, $sanitized_value );
			}
		}
	}
}
