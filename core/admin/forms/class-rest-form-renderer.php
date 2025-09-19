<?php

namespace AdPresso\Admin\Modals;

use WP_Post;
use AdPresso\Fields\FieldRenderer;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Placements\PlacementTypeRegistry;

/**
 * Renders the form for editing a placement for a REST API request.
 * TODO: Check if this is needed with the new React-based system.
 */
class Rest_Form_Renderer {

	/**
	 * Renders the form for a given placement post.
	 *
	 * @param WP_Post $post
	 *
	 * @return string
	 */
	public static function render_form( WP_Post $post ): string {
		$placement = adpresso_get_placement_repository()->get( $post->ID );
		if ( ! $placement ) {
			return '<p>Placement not found.</p>';
		}

		$type = $placement->get_type();

		$global_fields = PlacementFieldRegistry::get()->get_base_fields();
		$type_fields   = [];

		if ( $type && PlacementTypeRegistry::get()->get_by_id( $type ) ) {
			$type_fields = PlacementFieldRegistry::get()->get_fields_for_type( $type );
		}

		$all_fields = array_merge( $global_fields, $type_fields );

		ob_start();
		echo '<form id="edit-placement-form">';
		foreach ( $all_fields as $field ) {
			$field['value'] = $placement->get_meta( $field['id'], $field['default'] ?? '' );
			FieldRenderer::render( $field );
		}
		echo '</form>';

		return ob_get_clean();
	}
}
