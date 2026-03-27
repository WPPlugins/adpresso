<?php

namespace AdPresso\Admin;

use AdPresso\Entities\Entity;
use AdPresso\Infrastructure\ParamsHandler;
use AdPresso\Infrastructure\ParamsHelper;
use AdPresso\Infrastructure\Util;
use Exception;
use WP_Post;
use AdPresso\Constants;
use AdPresso\Fields\FieldRenderer;

/**
 * Abstract class for handling metaboxes in the AdPresso plugin.
 * Metaboxes act as sections for the modals.
 */
abstract class AbstractMetaboxHandler {

	public array $hidden_fields = [];

	public string $summary_callback = '';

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
	 * Get the entity type based on the entity object.
	 */
	abstract protected function get_entity_type( object $entity ): ?string;

	/**
	 * Get the summary callback for the entity.
	 *
	 * @return string|null
	 */
	public function get_summary_callback(): ?string {
		return $this->summary_callback;
	}

	/**
	 * Registers the metabox with WordPress.
	 *
	 * @param object $context
	 *
	 * @return void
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
	 *
	 * @param Entity $entity
	 *
	 * @return array
	 */
	public function get_fields( Entity $entity ): array {
		$registry   = Util::get_field_registry( $entity );

//		echo '<pre>' . var_dump( $registry ) . '</pre>';
//		ob_start();
//		debug_print_backtrace();
//		echo '<pre>' . print_r( str_replace( '# ', '</br>', ob_get_clean() ), 1 ) . '</pre>';exit;
		$type_id    = $this->get_entity_type( $entity );
		$all_fields = array_merge(
			$registry->get_base_fields(),
			$registry->get_fields_for_type( $type_id )
		);
		$relevant   = [];

		foreach ( $all_fields as $field ) {
			if ( isset( $field['box'] ) && $field['box'] === static::class ) {
				if ( ! empty( $field['options_callback'] ) && is_callable( $field['options_callback'] ) ) {
					$field['options'] = call_user_func( $field['options_callback'] );
					unset( $field['options_callback'] );
				}
				$relevant[] = $field;
			}
		}

		return $relevant;
	}

	/**
	 * If the section controls dependencies.
	 *
	 * @return bool
	 */
	public function controls_dependencies(): bool {
		return false;
	}

	/**
	 * If the section receives dependencies.
	 *
	 * @return bool
	 */
	public function receives_dependencies(): bool {
		return false;
	}

	/**
	 * Displays the metabox content.
	 */
	public function display( WP_Post $post, array $box ): void {
		$entity = Util::get_entity_from_post( $post );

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
	 * @param int           $post_id
	 * @param ParamsHandler $params_handler
	 *
	 * @return void
	 *
	 * @throws Exception
	 * @internal  This method should not be called directly. Security checks (nonce verification,
	 *            capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 */
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		$post   = get_post( $post_id );
		$entity = Util::get_entity_from_post( $post );
		if ( ! $entity ) {
			return;
		}
		$fields = $this->get_fields( $entity );
		$queue  = $fields;
		$fields = [];

		while ( ! empty( $queue ) ) {
			$field = array_shift( $queue );

			$id = $field['id'] ?? null;
			if ( ! $id ) {
				continue;
			}

			$sanitized_value = ParamsHelper::sanitize_type_field( $field, $params_handler );

			if (
				$field['controls_dependencies'] ?? false
												   && $sanitized_value !== null
												   && ! is_array( $sanitized_value )
												   && isset( $field['options'][ $sanitized_value ]['dependent_fields'] )
			) {
				$dependent_fields = $field['options'][ $sanitized_value ]['dependent_fields'];

				// One field.
				if ( isset( $dependent_fields['id'] ) ) {
					$queue[] = $dependent_fields;
				} // Multiple fields.
				else {
					foreach ( $dependent_fields as $dependent_field ) {
						$queue[] = $dependent_field;
					}
				}
			}

			if ( $sanitized_value !== null ) {
				update_post_meta(
					$post_id,
					Constants::META_PREFIX . $id,
					$sanitized_value
				);
			}

			$fields[] = $field;
		}
	}
}
