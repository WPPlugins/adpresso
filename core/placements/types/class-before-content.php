<?php

namespace AdPresso\Placements\Types;

use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Interfaces\PlacementTypeInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Injects ads before the main content of a post or page.
 */
class BeforeContent implements PlacementTypeInterface {

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'post_top';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Before Content', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Injects the ad before the post content.', 'adpresso' );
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
	 * True if the placement type should be wrapped in a container.
	 * @return bool
	 */
	public function should_wrap(): bool {
		return true;
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-beforecontent.svg';
	}

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(  ): void {
		add_filter('the_content', function($content) {
			// the_content can fire outside the real Loop - bail out instead of rendering.
			if ( ! in_the_loop() ) {
				return $content;
			}

			/*
			 * phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is pre-checked by the placement renderer.
			 * The output deliberately contains unfiltered HTML/JS for an advertisement.
			 * Security is ensured by the preceding check `author_can( $post, ‘unfiltered_html’ )`.
			 * This ensures that the code is only output raw if the author of the ad has the appropriate permission. When saving, entries from users without this permission are already rigorously cleaned up with `wp_kses_post()`.
			 */
			return $this->render() . $content;
		}, 20);
	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(  ): string {
		$renderer = PlacementRenderer::get_instance();
		return $renderer->render_placements_by_type( $this->get_id() );
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(  ): void {

	}

	/**
	 * Returns the placement type order.
	 * @return int
	 */
	public function get_order(): int {
		return 20;
	}
}
