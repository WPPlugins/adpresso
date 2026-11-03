<?php

namespace AdPresso\Placements\Types;

use AdPresso\Interfaces\PlacementTypeInterface;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Notifications\NotificationManager;

defined( 'ABSPATH' ) || exit;

/**
 * Injects ads into the footer of a site.
 */
class Footer implements PlacementTypeInterface {

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'footer';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Footer Code', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Inject ads or code at the end of the page, right before the closing </body> tag.', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-footer.svg';
	}

	/**
	 * Returns the placement type order.
	 * @return int
	 */
	public function get_order(): int {
		return 60;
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
		return false;
	}

	/**
	 * No placement wrapper, but ads keep their item attributes so impressions and clicks are tracked.
	 *
	 * @return bool
	 */
	public function outputs_raw_items(): bool {
		return false;
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {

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
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {
		NotificationManager::get()->register(
			'adpresso-footer-ad',
			__('There is a non-visible footer placement', 'adpresso'),
			[
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
			]
		);
		add_action( 'wp_footer', function () {
			// The output deliberately contains unfiltered HTML/JS for an advertisement.
			// Security is ensured by the preceding check `author_can( $post, 'unfiltered_html' )`:
			// the code is only output raw if the author of the ad has that permission. When
			// saving, entries from users without this permission are already rigorously
			// cleaned up with `wp_kses_post()`.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is pre-sanitized by the placement renderer, see comment above.
			echo $this->render();
		}, 15 ); //needs to fire before runtime class wp_footer hook.
	}
}
