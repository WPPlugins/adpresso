<?php

namespace AdPresso\Placements\Types;

use AdPresso\Interfaces\PlacementTypeInterface;

/**
 * Injects ads manually via shortcode or PHP.
 */
class Manual implements PlacementTypeInterface {

	public function get_id(): string {
		return 'manual';
	}

	public function get_title(): string {
		return __( 'Manual Placement', 'adpresso' );
	}

	public function get_description(): string {
		return __( 'Use this placement via shortcode or PHP to place it manually anywhere in your theme or content.', 'adpresso' );
	}

	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/placement-types/ap-ui-placement-Manual.svg';
	}

	public function get_order(): int {
		return 20;
	}

	public function should_wrap(): bool {
		return true;
	}

	public function is_premium(): bool {
		return false;
	}

	public function hooks(): void {

	}

	public function render(): string {
		return '';
	}

	public function register_fields(): void {

	}

	/**
	 * @return void
	 */
	public function register_misc(): void {
		add_shortcode( 'adpresso_placement', function( $attributes ) {
			$attributes = shortcode_atts( [ 'id' => 0 ], $attributes );
			$id         = (int) $attributes['id'];

			if ( ! $id ) {
				return '';
			}

			return adpresso_the_placement( $id, true );
		} );
	}
}
