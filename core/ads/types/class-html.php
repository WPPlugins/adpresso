<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Frontend\FrontendAttributes;
use AdPresso\Frontend\FrontendHooks;
use AdPresso\Infrastructure\LinkHandler;
use AdPresso\Infrastructure\ParamsHandler;
use AdPresso\Infrastructure\ParamsHelper;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Interfaces\AdTypeInterface;
use AdPresso\Modules\Privacy\PrivacyService;
use AdPresso\Placements\PlacementTypeRegistry;

/**
 * HTML ad type. Contains textarea, tinymce, and Gutenberg block editor.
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
		return __( 'HTML / Code', 'adpresso' );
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
		return 'admin/assets/img/ad-types/ap-ui-type-html.svg';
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
	 * @param Ad|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Ad $ad, array $context ): string {
		if ( ! $ad ) {
			return '';
		}

		$processed_content     = $ad->get_content();
		$custom_ad_code        = (string) $ad->get_meta( 'custom_ad_code', '' );
		$author_can_unfiltered = Util::can_author_unfiltered_html( $ad->get_post() );

		if ( ! $author_can_unfiltered ) {
			$processed_content = wp_kses_post( $processed_content );
			$custom_ad_code    = wp_kses_post( $custom_ad_code );
		}

		if ( ! empty( $context['is_raw_output'] ) ) {
			return apply_filters( 'adpresso.output.ad.wrapper', $processed_content . $custom_ad_code, $this );
		}

		// Fetch the item attributes.
		$item_attributes = FrontendAttributes::get_standard_item_attributes( $ad, $this->get_id(), $context );
		$enable_php      = (bool) $ad->get_meta( 'enable_php', false );

		// PHP is enabled for this ad specifically and in general from the constant.
		if ( $enable_php &&
		     ( defined( 'ADPRESSO_ALLOW_PHP_EVAL' ) && ADPRESSO_ALLOW_PHP_EVAL === true )
		) {
			// Only allow PHP for authors that can use unfiltered HTML.
			if ( $author_can_unfiltered ) {
				ob_start();
				// phpcs:ignore Squiz.PHP.Eval.Discouraged - Explicitly allowed from an admin for this ad.
				eval( '?>' . $processed_content );
				$processed_content = ob_get_clean();
			}
		}

		if ( ! is_string( $processed_content ) ) {
			return '';
		}

		// Process gutenberg blocks.
		if ( function_exists( 'has_blocks' ) && has_blocks( $processed_content ) ) {
			$processed_content = do_blocks( $processed_content );
		}

		// Process shortcodes.
		$allow_shortcodes = apply_filters( 'adpresso_html_ad_allow_shortcodes', true, $ad );
		if ( $allow_shortcodes ) {
			$processed_content = $this->do_shortcode_safe( $processed_content );
		}

		$wrapped_content = LinkHandler::wrap( $ad, $processed_content, $item_attributes, ! empty( $context['is_inline_output'] ) );
		$content         = $wrapped_content . $custom_ad_code;

		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
	}

	/**
	 * Processes do_shortcode safe by removing the ad shortcodes temporarily to prevent unfinite loops.
	 *
	 * @param string $content
	 *
	 * @return string
	 */
	protected function do_shortcode_safe( string $content ): string {
		remove_shortcode( 'adpresso-ad' );
		remove_shortcode( 'adpresso-group' );
		remove_shortcode( 'adpresso-placement' );

		$content = do_shortcode( $content );

		if ( class_exists( 'FrontendHooks' ) ) {
			( new FrontendHooks() )->hooks();
		}

		return $content;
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
		if ( ! Util::can_author_unfiltered_html( $ad->get_post() ) ) {
			$content = wp_kses_post( $content );
		}

		$config = [
			'type'        => $this->get_id(),
			'adId'        => $ad->get_id(),
			'htmlContent' => $content,
		];

		// Hand handled URL replacement to the frontend.
		$url = LinkHandler::get_final_url( $ad );
		if ( ! empty( $url ) ) {
			if ( str_contains( $content, '%link%' ) ) {
				$config['linkUrl'] = esc_url( $url );
				if ( str_contains( $content, '%link_attributes%' ) ) {
					$config['linkAttributes'] = LinkHandler::get_link_attributes( $ad );
				}
			} else {
				// No placeholder in the content, add a link around the ad.
				$config['wrapLinkUrl']    = esc_url( $url );
				$config['wrapLinkTarget'] = LinkHandler::get_target( $ad );
				$config['wrapLinkRel']    = LinkHandler::get_rel( $ad );
			}
		}

		/**
		 * Filter to change the frontend configuration for HTML ads
		 *
		 * @param array $config The configuration array.
		 * @param Ad    $ad     The ad object.
		 */
		return apply_filters( 'adpresso_ad_type_html_frontend_config', $config, $ad );
	}

	/**
	 * Register HTML ad type specific fields.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		$privacy              = Settings::get_setting( 'enable_module_privacy', false );
		$method               = Settings::get_setting( 'privacy_consent_method', '' );
		$tcf                  = false;
		$plugin_mode          = false;
		$show_premium_upsells = true;
		if ( adpresso_fs()->can_use_premium_code() ) {
			$show_premium_upsells = false;
		}
		$fields = [
			[
				'id'      => 'content',
				'type'    => 'html-editor',
				'label'   => __( 'Ad Content', 'adpresso' ),
				'default' => '',
			],
		];
		if ( $privacy ) {
			if ( $method === 'automatic' ) {
				$tcf         = true;
				$plugin_mode = true;
			} elseif ( $method === 'tcf' ) {
				$tcf = true;
			} elseif ( $method === 'plugin_mode' ) {
				$plugin_mode = true;
			}
			$fields[] = [
				'id'            => 'show_privacy_options',
				'label'         => __( 'Show privacy options', 'adpresso' ),
				'type'          => 'toggle',
				'sanitize_type' => 'uint',
				'default'       => '0',
			];
			$fields[] = [
				'id'          => 'privacy_status',
				'type'        => 'html-content',
				'label'       => __( 'Selected mode', 'adpresso' ),
				'description' => '',
				'html'        => $this->render_privacy_status( $privacy, $method ),
				'depends_on'  => [
					[ 'field_id' => 'show_privacy_options', 'operator' => 'is', 'value' => '1' ],
				],
			];
			$fields[] = [
				'id'               => 'privacy_tcf_vendor',
				'type'             => 'token_select',
				'label'            => __( 'TCF Vendor', 'adpresso' ),
				'description'      => __( 'Select the IAB Vendor required for this ad to run.', 'adpresso' ),
				'options_callback' => [ PrivacyService::class, 'get_tcf_vendor_list_options' ],
				'default'          => '0',
				'isSingle'         => true,
				'disabled'         => $show_premium_upsells || ! $tcf,
				'depends_on'       => [
					[ 'field_id' => 'show_privacy_options', 'operator' => 'is', 'value' => '1' ],
				],
			];

			$fields[] = [
				'id'          => 'privacy_custom_service_id',
				'type'        => 'text',
				'label'       => __( 'CMP Service ID', 'adpresso' ),
				'placeholder' => 'z.B. google-adsense',
				'description' => __( 'Enter the specific ID/Slug from your CMP (Borlabs, RCB, etc.) that needs consent for this ad to run.', 'adpresso' ),
				'section'     => 'content',
				'default'     => '',
				'disabled'    => $show_premium_upsells || ! $plugin_mode,
				'depends_on'  => [
					[ 'field_id' => 'show_privacy_options', 'operator' => 'is', 'value' => '1' ],
				],
			];

			// Only show if the TCF Vendor select is actually usable.
			if ( $tcf && ! $show_premium_upsells ) {
				foreach ( $fields as &$field ) {
					if ( ( $field['id'] ?? '' ) === 'content' ) {
						$field['vendor_detection'] = [
							'target_field' => 'privacy_tcf_vendor',
							'patterns'     => PrivacyService::get_vendor_detection_patterns(),
						];
						break;
					}
				}
				unset( $field );
			}
		}

		AdFieldRegistry::get()->register_type_fields( $this->get_id(), $fields );
	}

	/**
	 * Save the fields of this ad type.
	 *
	 * @param int           $post_id
	 * @param ParamsHandler $params_handler
	 *
	 * @return void
	 * @internal   This method should not be called directly. Security checks (nonce verification,
	 *             capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 */
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		$field_registry = AdFieldRegistry::get();
		$type_fields    = $field_registry->get_fields_for_type( $this->get_id() );

		foreach ( $type_fields as $field ) {
			$id = $field['id'] ?? '';
			if ( ! $id || ( $field['type'] ?? '' ) === 'html-editor' ) {
				continue;
			}

			$sanitized_value = ParamsHelper::sanitize_type_field( $field, $params_handler );

			if ( $sanitized_value !== null ) {
				update_post_meta( $post_id, Constants::META_PREFIX . $id, $sanitized_value );
			}
		}
	}

	/**
	 * Renders the privacy status box.
	 *
	 * @param $privacy
	 * @param $method
	 *
	 * @return string
	 */
	private function render_privacy_status( $privacy, $method ): string {
		if ( ! $privacy ) {
			return '';
		}

		$content = match ( $method ) {
			'automatic' => [
				'title' => __( 'Automatic detection', 'adpresso' ),
				'text'  => __( 'AdPresso automatically detects TCF or consent plugins. You can optionally set a specific Vendor or Service ID here.', 'adpresso' ),
			],
			'tcf' => [
				'title' => __( 'IAB TCF', 'adpresso' ),
				'text'  => __( 'In TCF mode you can optionally select a specific IAB Vendor. The Service ID field is disabled because TCF uses standardized vendor IDs.', 'adpresso' ),
			],
			'plugin_mode' => [
				'title' => __( 'Consent Plugins (Borlabs, etc.)', 'adpresso' ),
				'text'  => __( 'In Consent plugin mode you can optionally select a specific Service ID or slug. The TCF Vendor field is disabled as plugins use custom identifiers.', 'adpresso' ),
			],
			'custom_cookie' => [
				'title' => __( 'Cookie', 'adpresso' ),
				'text'  => __( 'Both ID fields are disabled because the Cookie method does not require ad-specific identifiers.', 'adpresso' ),
			],
			default => null,
		};

		if ( ! $content ) {
			return '';
		}

		$settings_url = admin_url( 'admin.php?page=adpresso&tab=privacy' );
		$link_text    = __( 'Change global privacy settings', 'adpresso' );

		return sprintf(
			'<div class="adpresso-notification-box">
						<div>
						<strong>%1$s:</strong>
						%2$s
						<a href="%3$s" target="_blank">%4$s</a>
						</div>
					</div>',
			esc_html( $content['title'] ),
			esc_html( $content['text'] ),
			esc_url( $settings_url ),
			esc_html( $link_text )
		);
	}
}
