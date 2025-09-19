<?php

namespace AdPresso\Ads\Types;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Entity;
use AdPresso\Interfaces\AdTypeInterface;

/**
 * Dummy ad type.
 */
class Dummy implements AdTypeInterface {

	/**
	 * Get the ID of the ad type.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'dummy';
	}

	/**
	 * Get the visible title of the ad type.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Dummy Ad', 'adpresso' );
	}

	/**
	 * Get the public description of the ad type.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Displays a placeholder image for testing.', 'adpresso' );
	}

	/**
	 * Get the image or icon URL of the ad type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/ad-types/ap-ui-type-dummy-PRE1.svg';
		return 'https://dummyimage.com/300x250/cccccc/000000.png&text=Dummy+Ad';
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
	 * Mark, if the ad type is coming from a premium plugin.
	 *
	 * @return bool
	 */
	public function is_premium(): bool {
		return false;
	}

	/**
	 * Returns the frontend config for the ad type to be used for rendering in the frontend.
	 *
	 * @param Ad $ad
	 *
	 * @return array
	 */
	public function get_frontend_config( Ad $ad ): array {
		$config = [
			'type'         => $this->get_id(),
			'adId'         => $ad->get_id(),
			'imageUrl'     => $this->get_image(),
			'targetUrl'    => $ad->get_meta( 'target_url', '' ),
			'altText'      => 'Dummy Ad',
			];

		return apply_filters( 'adpresso_ad_type_dummy_frontend_config', $config, $ad );
	}

	/**
	 * Render the ad output.
	 *
	 * @param Entity|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Entity $ad ): string {
		return sprintf(
			'<div class="adpresso-dummy-ad"><img src="%s" alt="%s" /></div>',
			esc_url( $this->get_image() ),
			esc_attr__( 'Dummy Ad', 'adpresso' )
		);
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {

	}
}
