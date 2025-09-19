<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Entity;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\ParamsHelper;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Interfaces\AdTypeInterface;

/**
 * HTML ad type. Contains textarea, tinymce and Gutenberg block editor.
 */
class Html implements AdTypeInterface {

	/**
	 * Get the ID of the ad type.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'html';
	}

	/**
	 * Get the visible title of the ad type.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'HTML / Code / Rich Content', 'adpresso' );
	}

	/**
	 * Get the public description of the ad type.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Insert HTML, JavaScript, shortcodes or other ad code. Rich Editor and Block Editor coming soon.', 'adpresso' );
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
	 * Get the image or icon URL of the ad type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/ad-types/ap-ui-type-text-PRE1.svg';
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
	 * Render the ad output.
	 *
	 * @param Entity|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Entity $ad ): string {
		if ( ! $ad ) {
			return '';
		}
		$frontend_prefix = sanitize_html_class( Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ) );
		$type_class      = sprintf( '%s-ad-type-' . sanitize_html_class( $this->get_id() ), $frontend_prefix );
		$custom_classes  = sanitize_html_class( $ad->get_meta( 'custom_classes', '' ) );
		$ad_id           = $ad->get_id();
		$html_id         = $ad->get_meta( 'custom_id', '' ) ?? sprintf( '%s-ad-' . $ad_id, $frontend_prefix );
		$css_classes     = sprintf( '%s-ad %s %s-ad-%d %s', $frontend_prefix, $type_class, $frontend_prefix, $ad_id, $custom_classes );
		$inline_css      = safecss_filter_attr( $ad->get_meta( 'inline_css', '' ) );
		$alignment       = safecss_filter_attr( $ad->get_layout_styles_string() );

		$content = sprintf(
			'<div id="%s" class="%s" style="%s">%s</div>%s',
			esc_attr( $html_id ),
			esc_attr( $css_classes ),
			esc_attr( $inline_css . $alignment ),
			$ad->get_content(), // returns pre-escaped, safe HTML. phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			wp_kses_post( $ad->get_meta( 'custom_ad_code', '' ) )
		);
		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
		// ToDo: Handle shortcodes and PHP here - extend later
	}

	/**
	 * Prepares the configuration data for the frontend. This data is needed,
	 * for the frontend JavaScript to render the ad.
	 *
	 * @param Ad $ad The ad object.
	 *
	 * @return array An associative array containing the configuration data.
	 */
	public function get_frontend_config( Ad $ad ): array {
		$content = trim( $ad->get_content() );

		// If the site or the author is not allowed to have unfiltered HTML, we need to sanitize the inner content, regardless of how it was saved.
		if ( Util::can_author_unfiltered_html( $ad->get_post() ) ) {
			$content = wp_kses_post( $content );
		}

		$config = [
			'type'        => $this->get_id(),
			'adId'        => $ad->get_id(),
			'htmlContent' => $content,
		];

		/**
		 * Filter to change the frontend configuration for HTML ads
		 *
		 * @param array $config The configuration array.
		 * @param Ad    $ad     The ad object.
		 */
		return apply_filters( 'adpresso_ad_type_html_frontend_config', $config, $ad );
	}

	/**
	 * @return void
	 */
	public function register_fields(): void {
		AdFieldRegistry::get()->register_type_fields( $this->get_id(), [
			[
				'id'      => 'editor_type',
				'type'    => 'hidden',
				'default' => 'text',
			],
			[
				'id'      => 'content',
				'type'    => 'html-editor',
				'label'   => __( 'Ad Content', 'adpresso' ),
				'default' => '',
			],
		] );
	}

	/**
	 * Save the fields of this ad type.
	 *
	 * @param int $post_id
	 *
	 * @return void
	 * @internal   This method should not be called directly. Security checks (nonce verification,
	 *             capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 *
	 */
	public function save( int $post_id ): void {

		$type    = Params::post()->getKey( 'editor_type', 'text' );
		$ad_data = Params::post()->getArray( 'adpresso_ad' );
		$content = match ( $type ) {
			'classic' => $ad_data['content_classic'] ?? '',
			'gutenberg' => $ad_data['content_gutenberg'] ?? '',
			default => $ad_data['content_text'] ?? '',
		};

		// Sanitize content if the user is not allowed to use unfiltered HTML.
		if ( ! Util::can_user_unfiltered_html() ) {
			$content = wp_kses_post( $content );
		}

		if ( get_post_field( 'post_content', $post_id ) !== $content ) {
			wp_update_post( [
				'ID'           => $post_id,
				'post_content' => $content,
			] );
		}

		$field_registry = AdFieldRegistry::get();
		$type_fields    = $field_registry->get_fields_for_type( $this->get_id() );
		$post_handler   = Params::post();

		foreach ( $type_fields as $field ) {
			$id = $field['id'] ?? '';
			if ( ! $id || ( $field['type'] ?? '' ) === 'html-editor' ) {
				continue;
			}

			$sanitized_value = ParamsHelper::sanitize_type_field( $field, $post_handler );

			if ( $sanitized_value !== null ) {
				update_post_meta( $post_id, Constants::META_PREFIX . $id, $sanitized_value );
			}
		}
	}
}
