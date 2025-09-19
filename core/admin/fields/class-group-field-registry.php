<?php

namespace AdPresso\Groups;

use AdPresso\Admin\Metaboxes\Group_Ads_Box;
use AdPresso\Admin\Metaboxes\Group_Output_Box;
use AdPresso\Fields\AbstractFieldRegistry;

/**
 * Registry for group-related fields.
 */
class GroupFieldRegistry extends AbstractFieldRegistry {

	protected static ?AbstractFieldRegistry $instance = null;

	/**
	 * Registers the default fields for groups.
	 *
	 * @return void
	 */
	protected function load_default_fields(): void {
		$this->base_fields = apply_filters( 'adpresso/groups/fields/base', [
			[
				'id'          => 'ads_with_weights',
				'type'        => 'group-ads',
				'label'       => __( 'Ads', 'adpresso' ),
				'description' => __( 'Select the ads and optionally set a weight for each.', 'adpresso' ),
				'multiple'    => true,
				'box'         => Group_Ads_Box::class,
			],
			[
				'id'            => 'visible_ads',
				'type'          => 'select',
				'sanitize_type' => 'uint',
				'label'         => __( 'Visible Ads at the same time', 'adpresso' ),
				'description'   => __( 'How many ads should be visible at the same time', 'adpresso' ),
				'box'           => Group_Output_Box::class,
				'options'       => array_combine( range( 1, 10 ), range( 1, 10 ) ) + [ 999 => __( 'all', 'adpresso' ) ],
			],
			[
				'id'            => 'output',
				'type'          => 'select',
				'sanitize_type' => 'key',
				'label'         => __( 'Output', 'adpresso' ),
				'description'   => __( 'Select the output type for your group. Sequence displays the ads a specific order.', 'adpresso' ),
				'options'       => [
					'default' => __( 'Sequence', 'adpresso' ),
					'grid'    => __( 'Grid/Raster', 'adpresso' ),
//					'slider'  => __( 'Slider', 'adpresso' ),
					//					'flex'    => __( 'Column/Row', 'adpresso' ),
				],
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'visible_ads',
						'operator' => 'greater_than',
						'value'    => '1',
					],
				],
			],
			[
				'id'            => 'columns',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Size: Columns', 'adpresso' ),
				'description'   => __( 'Columns', 'adpresso' ),
				'default'       => 3,
				'min'           => 1,
				'max'           => 100,
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'output',
						'operator' => 'is',
						'value'    => 'grid',
					],
				],
			],
			[
				'id'            => 'rows',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Size: rows', 'adpresso' ),
				'description'   => __( 'Rows', 'adpresso' ),
				'default'       => 2,
				'min'           => 1,
				'max'           => 100,
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'output',
						'operator' => 'is',
						'value'    => 'grid',
					],
				],
			],
			[
				'id'            => 'inner_margin',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Inner Margin', 'adpresso' ),
				'description'   => __( 'Inner margin in %', 'adpresso' ),
				'default'       => 3,
				'min'           => 0,
				'max'           => 50,
				'suffix'        => '',
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'output',
						'operator' => 'is',
						'value'    => 'grid',
					],
				],
			],
			[
				'id'            => 'min_width',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Min. width', 'adpresso' ),
				'description'   => __( 'Minimum width in px', 'adpresso' ),
				'min'           => 0,
				'max'           => 9999,
				'default'       => 250,
				'suffix'        => '',
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'output',
						'operator' => 'is',
						'value'    => 'grid',
					],
				],
			],
			[
				'id'          => 'banner_blindness',
				'type'        => 'heading',
				'label'       => __( 'Banner Blindness', 'adpresso' ),
				'description' => __( 'Banner Blindness is a technique to prevent users from ignoring ads by showing them in different places on the page.', 'adpresso' ),
				'box'         => Group_Output_Box::class,
			],
//			[
//				'id'            => 'refresh',
//				'type'          => 'checkbox',
//				'sanitize_type' => 'uint',
//				'label'         => __( 'Refresh', 'adpresso' ),
//				'description'   => __( 'Refresh ads on the same spot.', 'adpresso' ),
//				'box'           => Group_Output_Box::class,
//				'depends_on'    => [
//					[
//						'field_id' => 'output',
//						'operator' => 'is_not',
//						'value'    => 'slider',
//					],
//				],
//			],
//			[
//				'id'            => 'refresh_interval',
//				'type'          => 'number',
//				'sanitize_type' => 'uint',
//				'label'         => __( 'Refresh Interval', 'adpresso' ),
//				'description'   => __( 'Ad Refresh interval in ms', 'adpresso' ),
//				'box'           => Group_Output_Box::class,
//				'min'           => 0,
//				'max'           => 999999,
//				'default'       => 2000,
//				'depends_on'    => [
//					[
//						'field_id' => 'output',
//						'operator' => 'is_not',
//						'value'    => 'slider',
//					],
//				],
//			],
			[
				'id'            => 'random',
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'label'         => __( 'Random order', 'adpresso' ),
				'description'   => __( 'Chose between a random order based on weight instead of the order of the table.', 'adpresso' ),
				'box'           => Group_Output_Box::class,
			],
			[
				'id'            => 'full_width',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Full width in px', 'adpresso' ),
				'default'       => 0,
				'min'           => 0,
				'max'           => 9999,
				'suffix'        => '',
				'description'   => __( 'On browsers smaller than this, the columns show in full width below each other. Set to 0 to disable this feature.', 'adpresso' ),
				'box'           => Group_Output_Box::class,
				'depends_on'    => [
					[
						'field_id' => 'output',
						'operator' => 'is',
						'value'    => 'grid',
					],
				],
			],
		] );
	}
}
