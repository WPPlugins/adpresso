<?php

namespace AdPresso\Placements\Types;

use AdPresso\Interfaces\PlacementTypeInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Injects ads manually via shortcode or PHP.
 */
class Manual implements PlacementTypeInterface {

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'manual';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Manual Placement', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Use this placement via shortcode or PHP to place it manually anywhere in your theme or content.', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-manual.svg';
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
	 * Mark, if the ad type needs to be rendered in the Frontend or backend.
	 *
	 * @return bool
	 */
	public function requires_js_rendering(): bool {
		return false;
	}

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {

	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(): string {
		return '';
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {

	}

	/**
	 * Registers the placement shortcode.
	 *
	 * @return void
	 */
	public function register_misc(): void {
		add_shortcode( 'adpresso_placement', function( $attributes ) {
			$atts = is_array( $attributes ) ? $attributes : [];
			$id   = absint( $atts['id'] ?? 0 );
			return adpresso_the_placement( $id, true, $atts );
		} );
	}
}
