<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Core\PerformanceOptimizer;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Placement;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Frontend\FrontendAttributes;
use AdPresso\Infrastructure\ParamsHandler;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Interfaces\AdTypeInterface;

/**
 *
 */
class Image implements AdTypeInterface {

	/**
	 * Get the ID of the ad type.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'image';
	}

	/**
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Image Ad', 'adpresso' );
	}

	/**
	 * Get the image or icon URL of the ad type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/ad-types/ap-ui-type-image.svg';
	}

	/**
	 * @return bool
	 */
	public function is_premium(): bool {
		return false;
	}

	/**
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Simple image banner ad.', 'adpresso' );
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
	 * @return void
	 */
	public function register_fields(): void {
		AdFieldRegistry::get()->register_type_fields( $this->get_id(), [
			[
				'id'          => 'image_id',
				'type'        => 'image_upload',
				'label'       => __( 'Select Image', 'adpresso' ),
				'description' => __( 'Choose an image from your media library.', 'adpresso' ),
			],
			[
				'id'      => 'image_size',
				'type'    => 'select',
				'label'   => __( 'Image Size', 'adpresso' ),
				'options' => Util::get_image_sizes(),
				'default' => 'full',
			],
		] );
	}

	/**
	 * Returns the frontend config for the ad type to be used for rendering in the frontend.
	 *
	 * @param Ad $ad
	 *
	 * @return array
	 */
	public function get_frontend_config( Ad $ad ): array {
		$image_id   = $ad->get_meta( 'image_id', null );
		$target_url = $ad->get_meta( 'link_url', '#' );

		// Get alt text for the image.
		$alt_text = '';
		if ( $image_id ) {
			if ( wp_attachment_is_image( $image_id ) ) {
				$alt_text = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			}
		}
		// If alt text is empty, use the ad title as fallback.
		if ( empty( $alt_text ) ) {
			$alt_text = $ad->get_title();
		}

		$ad_target_blank    = $ad->get_meta( 'target_blank', false );
		$click_tracking_url = $ad->get_meta( 'click_tracking_url', null );
		$target_blank       = (bool) ( $ad_target_blank === 'default' ? Settings::get_setting( 'target_blank' ) : $ad_target_blank );

		// Generate image url.
		$image_url_large  = null;
		$image_url_full   = null;
		$image_url_medium = null;

		if ( $image_id && wp_attachment_is_image( $image_id ) ) {
			$image_url_large  = wp_get_attachment_image_url( $image_id, 'large' ) ?: null;
			$image_url_full   = wp_get_attachment_image_url( $image_id, 'full' ) ?: null;
			$image_url_medium = wp_get_attachment_image_url( $image_id, 'medium' ) ?: null;
		}

		$main_image_url = $image_url_large ?: $image_url_full;
		if ( empty( $main_image_url ) ) {
			// Cannot create a frontend config for an image ad without a valid image URL.
			return [];
		}

		$config = [
			'type'         => $this->get_id(),
			'adId'         => $ad->get_id(),
			'imageUrl'     => $main_image_url,
			'targetUrl'    => $target_url,
			'altText'      => $alt_text,
			'openInNewTab' => $target_blank,
			'trackingUrl'  => $click_tracking_url,

			/**
			 * @var array|null Optional map of additional image sizes for responsive images.
			 * Example: ['medium' => 'url_medium', 'large' => 'url_large']
			 */
			'imageSizes'   => array_filter( [
				'medium' => $image_url_medium,
				'large'  => $image_url_large,
				'full'   => $image_url_full,
			], fn( $value ) => ! empty( $value ) ),
		];

		// Remove 'imageSizes', when empty
		if ( empty( $config['imageSizes'] ) ) {
			unset( $config['imageSizes'] );
		}

		/**
		 * Filter to change frontend configuration for this ad type.
		 *
		 * @param array $config The configuration array.
		 * @param Ad    $ad     The ad object.
		 */
		return apply_filters( 'adpresso_ad_type_image_frontend_config', $config, $ad );
	}

	/**
	 * Render the ad output.
	 *
	 * @param Ad|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Ad $ad, array $context ): string {
		$image_id = $ad->get_meta( 'image_id' );

		if ( ! $image_id ) {
			return '';
		}

		$size       = $ad->get_meta( 'image_size', 'full' );
		$image_data = wp_get_attachment_image_src( $image_id, $size );
		if ( ! $image_data ) {
			return '';
		}

		$is_atf = false;
		if ( adpresso_fs()->is_premium() && isset( $context['placement'] ) && $context['placement'] instanceof Placement ) {
			$is_atf = (bool) $context['placement']->get_meta( 'optimize_for_lcp', false );
		}

		$src    = esc_url( $image_data[0] );
		$alt    = esc_attr( get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
		$width  = (int) $image_data[1];
		$height = (int) $image_data[2];

		if ( adpresso_fs()->is_premium() && $is_atf ) {
			PerformanceOptimizer::add_preload_url( $src );
		}

		$link = trim( $ad->get_meta( 'link_url', '' ) );

		// Responsive support.
		$srcset = wp_get_attachment_image_srcset( $image_id, 'full' );
		$sizes  = wp_get_attachment_image_sizes( $image_id, 'full' );

		$is_raw_output   = ! empty( $context['is_raw_output'] );
		$item_attributes = $is_raw_output ? '' : FrontendAttributes::get_standard_item_attributes( $ad, $this->get_id(), $context );

		$attributes = sprintf(
			'src="%s" alt="%s" width="%d" height="%d" srcset="%s" sizes="%s"',
			$src,
			$alt,
			$width,
			$height,
			esc_attr( $srcset ),
			esc_attr( $sizes )
		);

		$loading_attributes = 'loading="lazy"';
		if ( adpresso_fs()->is_premium() && $is_atf ) {
			$loading_attributes = 'fetchpriority="high"';
		}

		// If there is no link, put the tracking attributes to the <img tag.
		if ( empty( $link ) ) {
			$content = sprintf( '<img %s %s %s/>', $attributes, $loading_attributes, $item_attributes );
			return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
		}

		$img_tag = sprintf( '<img %s %s/>', $attributes, $loading_attributes );

		$target                = Util::get_effective_setting( $ad, 'target_blank' ) ? '_blank' : '_self';
		$sponsored             = Util::get_effective_setting( $ad, 'add_sponsored', 'add_link_attributes' ) ? ' sponsored' : '';
		$nofollow              = Util::get_effective_setting( $ad, 'add_nofollow', 'add_link_attributes' ) ? ' nofollow' : '';
		$custom_ad_code        = (string) $ad->get_meta( 'custom_ad_code', '' );
		$author_can_unfiltered = Util::can_author_unfiltered_html( $ad->get_post() );
		if ( ! $author_can_unfiltered ) {
			$custom_ad_code = wp_kses_post( $custom_ad_code );
		}

		$content = sprintf(
			'<a href="%s" target="%s" rel="noopener noreferrer%s%s" %s>%s</a>',
			esc_url( $link ),
			$target,
			$sponsored,
			$nofollow,
			$item_attributes,
			$img_tag
		);
		$content .= $custom_ad_code;

		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
	}

	/**
	 * Save the fields of this ad type.
	 *
	 * @param int           $post_id
	 * @param ParamsHandler $params_handler
	 *
	 * @return void
	 *
	 * @internal This method should not be called directly. Security checks (nonce verification,
	 * capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 */
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		$image_id   = $params_handler->getId( 'image_id' );
		$image_size = $params_handler->getString( 'image_size', 'full' );
		if ( $image_id > 0 ) {
			update_post_meta( $post_id, Constants::META_PREFIX . 'image_id', $image_id );
		} else {
			delete_post_meta( $post_id, Constants::META_PREFIX . 'image_id' );
		}
		if ( array_key_exists( $image_size, Util::get_image_sizes() ) ) {
			update_post_meta( $post_id, Constants::META_PREFIX . 'image_size', $image_size );
		}
	}
}
