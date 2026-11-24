<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Frontend\FrontendAttributes;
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

	/** Config flag: htmlContent still has to be rendered (see render_pending_content()). */
	public const RENDER_PENDING = 'render_pending';

	/** @var array<int, true> Ads whose shortcodes are being run right now. */
	private static array $rendering_shortcodes = [];

	/** @var array<int, string> Rendered content per ad for shipped configs, once per request. */
	private static array $rendered_for_config = [];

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
		if ( ! $ad || isset( self::$rendering_shortcodes[ (int) $ad->get_id() ] ) ) {
			return '';
		}

		$processed_content = $this->render_content( $ad );
		$custom_ad_code    = Util::get_custom_code( $ad, 'custom_ad_code' );

		if ( ! empty( $context['is_raw_output'] ) ) {
			// Same %link% resolution as the JS path (resolveLinkPlaceholders), just without the item container.
			return apply_filters( 'adpresso.output.ad.wrapper', LinkHandler::resolve_placeholders( $ad, $processed_content, $context ) . $custom_ad_code, $this );
		}

		$item_attributes = FrontendAttributes::get_standard_item_attributes( $ad, $this->get_id(), $context );
		$wrapped_content = LinkHandler::wrap( $ad, $processed_content, $item_attributes, ! empty( $context['is_inline_output'] ), $context );
		$content         = $wrapped_content . $custom_ad_code;

		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
	}

	/**
	 * The ad content after kses, PHP, blocks and shortcodes. Shared by SSR (also raw output) and the JS/headless config.
	 *
	 * @param Ad $ad
	 *
	 * @return string
	 */
	protected function render_content( Ad $ad ): string {
		$processed_content     = $ad->get_content();
		$author_can_unfiltered = Util::can_author_unfiltered_html( $ad->get_post() );

		if ( ! $author_can_unfiltered ) {
			$processed_content = wp_kses_post( $processed_content );
		}

		// PHP is enabled for this ad specifically and in general from the constant.
		if ( $this->php_enabled( $ad ) ) {
			// Only for authors that can use unfiltered HTML and hold the PHP capability.
			if ( $author_can_unfiltered && author_can( $ad->get_post(), adpresso_get_capability( 'allow_php_execution' ) ) ) {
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
			$processed_content = $this->do_shortcode_safe( $processed_content, (int) $ad->get_id() );
		}

		return $processed_content;
	}

	/**
	 * Renders every pending HTML ad config (see get_frontend_config()) anywhere in $data. Call right before
	 * a config leaves PHP (JS localize, headless API); each ad is rendered at most once per request.
	 *
	 * @param array $data
	 *
	 * @return array
	 */
	public static function render_pending_content( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = self::render_pending_content( $value );
			}
		}

		if ( empty( $data[ self::RENDER_PENDING ] ) ) {
			return $data;
		}
		unset( $data[ self::RENDER_PENDING ] );

		$ad_id = (int) ( $data['adId'] ?? 0 );
		if ( ! isset( self::$rendered_for_config[ $ad_id ] ) ) {
			// Set first: the ad's own shortcodes can print its placeholder again, which renders this again.
			self::$rendered_for_config[ $ad_id ] = '';
			$ad = $ad_id > 0 ? adpresso_get_ad( $ad_id, false ) : null;

			self::$rendered_for_config[ $ad_id ] = $ad ? trim( ( new self() )->render_content( $ad ) ) : '';
		}
		$data['htmlContent'] = self::$rendered_for_config[ $ad_id ];

		return $data;
	}

	/**
	 * Forgets the per-request rendered content (Runtime::reset_request_state()).
	 *
	 * @return void
	 */
	public static function reset_rendered_content(): void {
		self::$rendered_for_config = [];
	}

	/**
	 * @param Ad $ad
	 *
	 * @return bool
	 */
	private function php_enabled( Ad $ad ): bool {
		return (bool) $ad->get_meta( 'enable_php', false ) && defined( 'ADPRESSO_ALLOW_PHP_EVAL' ) && ADPRESSO_ALLOW_PHP_EVAL === true;
	}

	/**
	 * Whether the content needs render_content() beyond kses: blocks, shortcodes or enabled PHP.
	 *
	 * @param Ad     $ad
	 * @param string $content Raw content.
	 *
	 * @return bool
	 */
	private function needs_rendering( Ad $ad, string $content ): bool {
		return str_contains( $content, '[' )
			|| ( function_exists( 'has_blocks' ) && has_blocks( $content ) )
			|| $this->php_enabled( $ad );
	}

	/**
	 * Runs shortcodes; an ad that (indirectly) embeds itself renders empty at the inner level instead of looping forever.
	 *
	 * @param string $content
	 * @param int    $ad_id
	 *
	 * @return string
	 */
	protected function do_shortcode_safe( string $content, int $ad_id = 0 ): string {
		if ( isset( self::$rendering_shortcodes[ $ad_id ] ) ) {
			return '';
		}

		self::$rendering_shortcodes[ $ad_id ] = true;
		try {
			return do_shortcode( $content );
		} finally {
			unset( self::$rendering_shortcodes[ $ad_id ] );
		}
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
		$pending = $this->needs_rendering( $ad, $content );

		$config = [
			'type'        => $this->get_id(),
			'adId'        => $ad->get_id(),
			// Never the raw source (unprocessed shortcodes, PHP): filled by render_pending_content() once the config is shipped.
			'htmlContent' => $pending ? '' : ( Util::can_author_unfiltered_html( $ad->get_post() ) ? $content : wp_kses_post( $content ) ),
		];
		if ( $pending ) {
			// Not rendered here: this runs on every processBackendData(), also for SSR ads and in admin/REST contexts.
			$config[ self::RENDER_PENDING ] = true;
		}

		// Hand handled URL replacement to the frontend.
		$url = LinkHandler::get_final_url( $ad );
		if ( ! empty( $url ) ) {
			$config['redirectTracked'] = LinkHandler::is_redirect_tracked( $ad, $url );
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
		$privacy = Settings::get_setting( 'enable_module_privacy', false );
		$method  = Settings::get_setting( 'privacy_consent_method', '' );
		$fields = [
			[
				'id'      => 'content',
				'type'    => 'html-editor',
				'label'   => __( 'Ad Content', 'adpresso' ),
				'default' => '',
			],
			[
				'id'            => 'ad_height',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Height (px)', 'adpresso' ),
				'description'   => __( 'Placements keep this much room free while the ad loads. Filled in from the code when it states a size.', 'adpresso' ),
				'min'           => 0,
				'default'       => '',
			],
		];


		// Add a field to enable the eval gate in output(). Only when the host opted in via the constant and the user may execute PHP.
		if ( defined( 'ADPRESSO_ALLOW_PHP_EVAL' ) && ADPRESSO_ALLOW_PHP_EVAL === true && current_user_can( adpresso_get_capability( 'allow_php_execution' ) ) ) {

			$fields[] = [
				'id'            => 'enable_php',
				'label'         => __( 'Allow PHP', 'adpresso' ),
				'type'          => 'toggle',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Execute PHP code in this ad\'s content. Only takes effect for authors who can use unfiltered HTML - use with content from trusted authors only.', 'adpresso' ),
			];
		}

		if ( $privacy ) {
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
				'description'      => __( 'Select the IAB Vendor required for this ad to run. Selecting "Google Advertising Products" also enables the Non-Personalized Ads (NPA) Fallback setting for this ad, if active.', 'adpresso' ),
				'options_callback' => [ PrivacyService::class, 'get_tcf_vendor_list_options' ],
				'default'          => '0',
				'isSingle'         => true,
				'disabled'         => true,
				'premium'          => true,
				'depends_on'       => [
					[ 'field_id' => 'show_privacy_options', 'operator' => 'is', 'value' => '1' ],
				],
			];

			$fields[] = [
				'id'          => 'privacy_custom_service_id',
				'type'        => 'text',
				'label'       => __( 'CMP Service ID', 'adpresso' ),
				'placeholder' => __( 'e.g. tiktok-pixel', 'adpresso' ),
				'description' => __( 'The ID or slug of the service in your consent banner. The ad then loads only with consent to exactly this service, also with "Ignore Privacy Settings". Works with Real Cookie Banner, Borlabs Cookie, Complianz and DSGVO Pixelmate; with other banners the general marketing consent applies.', 'adpresso' ),
				'section'     => 'content',
				'default'     => '',
				'disabled'    => true,
				'premium'     => true,
				'depends_on'  => [
					[ 'field_id' => 'show_privacy_options', 'operator' => 'is', 'value' => '1' ],
				],
			];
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

		$settings_url = Util::get_settings_url( 'privacy' );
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
