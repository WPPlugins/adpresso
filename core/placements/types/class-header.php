<?php

namespace AdPresso\Placements\Types;

use AdPresso\Interfaces\PlacementTypeInterface;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Notifications\Notification_Center;

/**
 * Injects ads into the header of a site.
 */
class Header implements PlacementTypeInterface {

	public const ID = 'header';

	public function get_id(): string {
		return self::ID;
	}

	public function get_title(): string {
		return __( 'Header', 'adpresso' );
	}

	public function get_description(): string {
		return __( 'Inject ads or code into the <head> section of your site.', 'adpresso' );
	}

	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/placement-types/ap-ui-placement-Header.svg';
	}

	public function get_order(): int {
		return 50;
	}

	public function is_premium(): bool {
		return false;
	}

	public function should_wrap(): bool {
		return false;
	}

	public function register_fields(): void {

	}

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {
		Notification_Center::get()->register( [
			'slug'     => 'adpresso-header-ad',
			'message'  => 'There is a non-visible header placement',
			'location' => 'admin_bar',
			'context'  => 'adpresso-notifications',
		] );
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
