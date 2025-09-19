<?php

namespace AdPresso\Rest;

use WP_REST_Request;
use WP_REST_Response;
use AdPresso\Admin\Modals\Rest_Form_Renderer;
use AdPresso\Constants;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Placements\PlacementTypeRegistry;

/**
 * REST Controller for Placements.
 */
class Placement_Rest_Controller {

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ self::class, 'register' ] );
	}

	/**
	 * @return void
	 */
	public static function register(): void {
		self::register_default_fields();
		self::register_type_fields();
		self::register_routes();
	}

	/**
	 * @return void
	 */
	protected static function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/placements/(?P<id>\d+)/form', [
			'methods'             => 'GET',
			'callback'            => function( WP_REST_Request $request ) {
				$post_id = (int) $request['id'];
				$post    = get_post( $post_id );
				if ( ! $post || $post->post_type !== 'adpresso_placement' ) {
					return new WP_REST_Response( [ 'error' => 'Not found' ], 404 );
				}

				$form_html = Rest_Form_Renderer::render_form( $post );

				return new WP_REST_Response( [ 'form' => $form_html ] );
			},
			'permission_callback' => function( WP_REST_Request $request ) {
				$post_id = (int) $request['id'];
				return current_user_can( 'edit_posts', $post_id );
			},
		] );
	}

	/**
	 * Register a specific REST field in WordPress.
	 *
	 * @param array $field
	 *
	 * @return void
	 */
	protected static function register_rest_field( array $field ): void {

		$field['id'] = Constants::META_PREFIX . $field['id'];

		register_rest_field(
			'adpresso_placement',
			$field['id'],
			[
				'get_callback'    => fn( $object ) => get_post_meta( $object['id'], $field['id'], true ),
				'update_callback' => fn( $value, $post ) => update_post_meta( $post->ID, $field['id'], $value ),
				'schema'          => self::build_schema( $field ),
			]
		);
	}

	/**
	 * Registers the default fields for placements.
	 */
	protected static function register_default_fields(): void {
		$registry       = PlacementFieldRegistry::get();
		$default_fields = $registry->get_base_fields();

		foreach ( $default_fields as $field ) {
			if ( empty( $field['id'] ) ) {
				continue;
			}

			self::register_rest_field( $field );
		}
	}

	/**
	 * Registers the fields for all placement types.
	 *
	 * @return void
	 */
	protected static function register_type_fields(): void {
		foreach ( PlacementTypeRegistry::get()->get_all_types() as $type ) {

			$fields = PlacementFieldRegistry::get()->get_fields_for_type( $type->get_id() );

			foreach ( $fields as $field ) {
				if ( empty( $field['id'] ) ) {
					continue;
				}

				self::register_rest_field( $field );
			}
		}
	}

	/**
	 * Converts our field definitions into a REST API compatible schema.
	 *
	 * @param array $field
	 *
	 * @return array
	 */
	protected static function build_schema( array $field ): array {
		$schema = [
			'type'        => $field['type'] ?? 'string',
			'description' => $field['description'] ?? '',
			'default'     => $field['default'] ?? '',
		];

		if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
			$schema['enum'] = array_keys( $field['options'] );
		}

		return $schema;
	}
}
