<?php

namespace AdPresso\Placements\Types;

use AdPresso\Admin\Metaboxes\Placement_Type_Box;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Interfaces\PlacementTypeInterface;

/**
 * Injects ads into the content of a post or page.
 */
class Content implements PlacementTypeInterface {

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'content';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'In Content', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Inject your ads into post content at flexible positions such as after a specific paragraph, at the top or bottom of the post.', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/placement-types/ap-ui-placement-Content.svg';
	}

	/**
	 * Returns the placement type order.
	 * @return int
	 */
	public function get_order(): int {
		return 20;
	}

	/**
	 * True if the placement type should be wrapped in a container.
	 * @return bool
	 */
	public function should_wrap(): bool {
		return true;
	}

	/**
	 * True if the placement type is premium.
	 * @return bool
	 */
	public function is_premium(): bool {
		return false;
	}

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(  ): void {

	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(  ): string {
		return '';
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		PlacementFieldRegistry::get()->register_type_fields( $this->get_id(), [

			[
				'id'          => 'position_after',
				'type'        => 'text',
				'sanitize_callback' => 'absint',
				'label'       => __( 'Insert after element #', 'adpresso' ),
				'default'     => '1',
				'description' => __( 'Enter the number of the HTML element after which the ad should be inserted.', 'adpresso' ),
				'box' => Placement_Type_Box::class
			],

			[
				'id'      => 'position_element',
				'type'    => 'select',
				'sanitize_callback' => 'sanitize_key',
				'label'   => __( 'HTML Element', 'adpresso' ),
				'options' => [
					'p'      => __( 'Paragraph (<p>)', 'adpresso' ),
					'h2'     => __( 'Heading 2 (<h2>)', 'adpresso' ),
					'h3'     => __( 'Heading 3 (<h3>)', 'adpresso' ),
					'img'    => __( 'Image (<img>)', 'adpresso' ),
					'div'    => __( 'Container (<div>)', 'adpresso' ),
					'*'      => __( 'Every Element (*)', 'adpresso' ),
				],
				'default'     => 'p',
				'description' => __( 'Choose the element to target for injection.', 'adpresso' ),
				'box' => Placement_Type_Box::class
			],

		] );
	}
}
