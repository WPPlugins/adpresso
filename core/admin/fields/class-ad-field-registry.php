<?php

namespace AdPresso\Fields;

use AdPresso\Admin\Metaboxes\Ad_Type_Box;
use AdPresso\Admin\Metaboxes\Layout_Box;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Infrastructure\Settings;

/**
 * Registry for ad-related fields.
 */
class AdFieldRegistry extends AbstractFieldRegistry {

	/**
	 * Registers the default fields for ads.
	 *
	 * @return void
	 */
	protected function load_default_fields(): void {
		$target_blank      = (bool) Settings::get_setting( 'target_blank' );
		$add_nofollow      = (bool) Settings::get_setting( 'add_nofollow' );
		$add_sponsored     = (bool) Settings::get_setting( 'add_sponsored' );
		$this->base_fields = apply_filters( 'adpresso/ads/fields/base', [
			[
				'id'            => 'ad_type',
				'type'          => 'select',
				'sanitize_type' => 'key',
				'label'         => __( 'Ad Type', 'adpresso' ),
				'description'   => __( 'Choose the type of this ad.', 'adpresso' ),
				'default'       => 'dummy',
				'options'       => array_reduce(
					AdTypeRegistry::get()->get_all_types(),
					function( $carry, $type ) {
						$carry[ $type->get_id() ] = $type->get_title();
						return $carry;
					},
					[]
				),
				'box'           => Ad_Type_Box::class,
			],
			[
				'id'          => 'ad_type_options_container',
				'type'        => 'div',
				'html_id'     => 'adpresso-ad-type-options-container',
				'label'       => __( 'Ad Type Options', 'adpresso' ),
				'description' => __( 'Options for the selected ad type.', 'adpresso' ),
				'box'         => Ad_Type_Box::class,
			],
			[
				'id'            => 'target_url',
				'type'          => 'text',
				'sanitize_type' => 'url',
				'label'         => __( 'Target URL', 'adpresso' ),
				'description'   => __( 'The URL where the ad should link to.', 'adpresso' ),
				'box'           => Ad_Type_Box::class,
			],
			//			[
			//				'id'          => 'link_cloaking',
			//				'type'        => 'checkbox',
			//				'label'       => __( 'Link Cloaking', 'adpresso' ),
			//				'description' => __( 'Whether to cloak the ad link using a custom URL.', 'adpresso' ),
			//				'premium'     => true,
			//				'box'         => Ad_Type_Box::class,
			//			],
			[
				'id'            => 'target_blank',
				'type'          => 'select',
				'sanitize_type' => 'key',
				'label'         => __( 'Open in New Tab', 'adpresso' ),
				'description'   => __( 'Whether to open the ad link in a new tab.', 'adpresso' ),
				'options'       => [
					/* translators: %s is the default value for target_blank from the settings. */
					'default' => sprintf( __( 'Default (%s)', 'adpresso' ), $target_blank ? __( 'Yes', 'adpresso' ) : __( 'No', 'adpresso' ) ),
					'1'       => __( 'Yes', 'adpresso' ),
					'0'       => __( 'No', 'adpresso' ),
				],
				'default'       => 'default',
				'box'           => Ad_Type_Box::class,
			],
			[
				'id'            => 'add_nofollow',
				'type'          => 'select',
				'sanitize_type' => 'key',
				'label'         => __( 'Add nofollow', 'adpresso' ),
				'description'   => __( 'Whether to add the nofollow attribute to programmatically created links.', 'adpresso' ),
				'options'       => [
					/* translators: %s is the default value for adding nofollow from the settings. */
					'default' => sprintf( __( 'Default (%s)', 'adpresso' ), $add_nofollow ? __( 'Yes', 'adpresso' ) : __( 'No', 'adpresso' ) ),
					'1'       => __( 'Yes', 'adpresso' ),
					'0'       => __( 'No', 'adpresso' ),
				],
				'default'       => 'default',
				'box'           => Ad_Type_Box::class,
			],
			[
				'id'            => 'add_sponsored',
				'type'          => 'select',
				'sanitize_type' => 'key',
				'label'         => __( 'Add sponsored', 'adpresso' ),
				'description'   => __( 'Whether to add the sponsored attribute to programmatically created links.', 'adpresso' ),
				'options'       => [
					/* translators: %s is the default value for adding sponsored from the settings. */
					'default' => sprintf( __( 'Default (%s)', 'adpresso' ), $add_sponsored ? __( 'Yes', 'adpresso' ) : __( 'No', 'adpresso' ) ),
					'1'       => __( 'Yes', 'adpresso' ),
					'0'       => __( 'No', 'adpresso' ),
				],
				'default'       => 'default',
				'box'           => Ad_Type_Box::class,
			],
			[
				'id'            => 'custom_id',
				'type'          => 'text',
				'sanitize_type' => 'html_class',
				'label'         => __( 'Custom HTML ID', 'adpresso' ),
				'box'           => Layout_Box::class,
			],
			[
				'id'            => 'custom_classes',
				'type'          => 'text',
				'sanitize_type' => 'html_class',
				'label'         => __( 'Custom HTML Classes', 'adpresso' ),
				'box'           => Layout_Box::class,
			],
			[
				'id'            => 'inline_css',
				'type'          => 'text',
				'sanitize_type' => 'safe_css',
				'label'         => __( 'Inline CSS', 'adpresso' ),
				'box'           => Layout_Box::class,
			],
//			[
//				'id'            => 'custom_ad_code',
//				'type'          => 'textarea',
//				'sanitize_type' => 'kses_post',
//				'label'         => __( 'Custom Code', 'adpresso' ),
//				'box'           => Layout_Box::class,
//			],
		] );
	}
}
