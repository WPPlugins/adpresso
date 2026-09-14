<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Entity;
use AdPresso\Entities\Placement;
use AdPresso\Frontend\FrontendAttributes;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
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
		return 'admin/assets/img/ad-types/ap-ui-type-dummy.svg';
	}

	/**
	 * Get the frontend image
	 *
	 * @return string
	 */
	public function get_frontend_image_url(): string {
		return 'https://placehold.co/300x250?text=Dummy+Ad';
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
			'type'      => $this->get_id(),
			'adId'      => $ad->get_id(),
			'imageUrl'  => $this->get_frontend_image_url(),
			'width'     => 300,
			'height'    => 250,
			'targetUrl' => $ad->get_meta( 'target_url', '' ),
			'altText'   => 'Dummy Ad',
		];

		return apply_filters( 'adpresso_ad_type_dummy_frontend_config', $config, $ad );
	}

	/**
	 * Render the ad output.
	 *
	 * @param Ad|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Entity $ad, array $context ): string {
		$is_raw_output   = ! empty( $context['is_raw_output'] );
		$frontend_prefix = sanitize_html_class( Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ) );

		$placement_ctx = ( isset( $context['placement'] ) && $context['placement'] instanceof Placement ) ? $context['placement'] : null;
		$is_atf        = (bool) apply_filters( 'adpresso_placement_prioritise_lcp', false, $placement_ctx, $ad );

		$img_html = sprintf(
			'<img src="%s" alt="%s" width="300" height="250" %s/>',
			esc_url( $this->get_frontend_image_url() ),
			esc_attr__( 'Dummy Ad', 'adpresso' ),
			$is_atf ? 'fetchpriority="high" ' : 'loading="lazy" '
		);

		if ( $is_raw_output ) {
			return apply_filters( 'adpresso.output.ad.wrapper', $img_html, $this );
		}

		if ( ! $ad ) {
			$content = sprintf(
				'<div class="%s-dummy">%s</div>',
				$frontend_prefix,
				$img_html
			);
			return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
		}

		$item_attributes       = FrontendAttributes::get_standard_item_attributes( $ad, $this->get_id(), $context );
		$custom_ad_code        = (string) $ad->get_meta( 'custom_ad_code', '' );
		$author_can_unfiltered = Util::can_author_unfiltered_html( $ad->get_post() );
		if ( ! $author_can_unfiltered ) {
			$custom_ad_code = wp_kses_post( $custom_ad_code );
		}

		$content = sprintf(
			'<div %s>%s</div>',
			$item_attributes,
			$img_html
		);
		$content .= $custom_ad_code;

		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {

	}
}
