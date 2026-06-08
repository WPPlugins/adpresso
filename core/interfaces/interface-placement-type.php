<?php

namespace AdPresso\Interfaces;

/**
 * Placement Type interface.
 */
interface PlacementTypeInterface {
	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * True if the placement type is premium.
	 * @return bool
	 */
	public function is_premium(): bool;

	/**
	 * Mark, if the ad type needs to be rendered in the Frontend or backend.
	 *
	 * @return bool
	 */
	public function requires_js_rendering(): bool;

	/**
	 * Returns the placement type order.
	 * @return int
	 */
	public function get_order(): int;

	/**
	 * True if the placement type should be wrapped in a container.
	 * @return bool
	 */
	public function should_wrap(): bool;

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string;

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void;

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(): string;

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void;
}
