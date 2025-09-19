<?php

namespace AdPresso\Fields;

use AdPresso\Admin\Metaboxes\Placement_Type_Box;
use AdPresso\Placements\PlacementTypeRegistry;

/**
 * Registry for placement-related fields.
 */
class PlacementFieldRegistry extends AbstractFieldRegistry {

	protected static ?AbstractFieldRegistry $instance = null;

	/**
	 * Registers the default fields for placements.
	 *
	 * @return void
	 */
	protected function load_default_fields(): void {
		$this->base_fields = apply_filters( 'adpresso/placements/fields/base', [
			[
				'id'               => 'placement_type',
				'type'             => 'select',
				'sanitize_type'    => 'key',
				'label'            => __( 'Placement Type', 'adpresso' ),
				'description'      => __( 'Choose where this placement will be injected.', 'adpresso' ),
				'options_callback' => [ PlacementTypeRegistry::get(), 'get_all_types_for_select' ],
				'box'              => Placement_Type_Box::class,
			],
			[
				'id'          => 'placement_item_id',
				'type'        => 'placement-item-select',
				'label'       => __( 'Item (Ad/Group)', 'adpresso' ),
				'description' => __( 'Choose an ad or group to show in this placement.', 'adpresso' ),
				'box'         => Placement_Type_Box::class,
			],
			[
				'id'          => 'placement_type_options_container',
				'type'        => 'div',
				'html_id'     => 'adpresso-placement-type-options-container',
				'label'       => __( 'Placement Type Options', 'adpresso' ),
				'description' => __( 'Options for the selected placement type.', 'adpresso' ),
				'box'         => Placement_Type_Box::class,
			],
		] );
	}
}
