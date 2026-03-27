<?php

namespace AdPresso\Interfaces;

use AdPresso\Entities\Ad;

/**
 * Ad Type interface that needs to be implemented by every ad type.
 */
interface AdTypeInterface {
	/**
	 * Get the ID of the ad type.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Get the visible title of the ad type.
	 *
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * Get the public description of the ad type.
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * Get the image or icon URL of the ad type.
	 *
	 * @return string
	 */
	public function get_image(): string;

	/**
	 * Mark, if the ad type is coming from a premium plugin.
	 *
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
	 * Render the ad output.
	 *
	 * @param Ad $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( Ad $ad, array $context ): string;

	/**
	 * Returns the frontend config for the ad type to be used for rendering in the frontend.
	 *
	 * @param Ad $ad
	 *
	 * @return array
	 */
	public function get_frontend_config(Ad $ad): array;

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void;
}
