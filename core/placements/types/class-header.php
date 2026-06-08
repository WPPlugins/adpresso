<?php

namespace AdPresso\Placements\Types;

use AdPresso\Interfaces\PlacementTypeInterface;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Notifications\NotificationManager;

defined( 'ABSPATH' ) || exit;

/**
 * Injects ads into the header of a site.
 */
class Header implements PlacementTypeInterface {

	/**
	 * @var string Needs to be a constant for the AdsenseService class.
	 */
	public const ID = 'header';

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Header Code', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Inject ads or code into the <head> section of your site.', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-header.svg';
	}

	/**
	 * Returns the placement type order.
	 *
	 * @return int
	 */
	public function get_order(): int {
		return 50;
	}

	/**
	 * True if the placement type is premium.
	 *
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
	 *
	 * @return bool
	 */
	public function should_wrap(): bool {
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
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {
		NotificationManager::get()->register(
			'adpresso-header-ad',
			__( 'There is a non-visible header placement', 'adpresso' ),
			[
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
			]
		);
		add_action( 'wp_head', function() {
			/*
			 * phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is pre-checked by the placement renderer.
			 * The output deliberately contains unfiltered HTML/JS for an advertisement.
			 * Security is ensured by the preceding check `author_can( $post, ‘unfiltered_html’ )`.
			 * This ensures that the code is only output raw if the author of the ad has the appropriate permission. When saving, entries from users without this permission are already rigorously cleaned up with `wp_kses_post()`.
			 */
			echo $this->render();
		}, 5 );
	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(): string {
		$renderer = PlacementRenderer::get_instance();
		return $renderer->render_placements_by_type( $this->get_id() );
	}
}
