<?php
/**
 * Abstract Screen base class for admin pages.
 *
 * @package AdPresso
 */

namespace AdPresso\Admin\Screens;

use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract Screen class to be extended by admin pages.
 */
abstract class Screen {

	protected string  $hook                 = '';
	protected array   $tabs                 = [];
	protected ?string $associated_post_type = null;

	/**
	 * Get screen unique ID.
	 */
	abstract public function get_id(): string;

	/**
	 * Register a screen in the WordPress admin area.
	 */
	abstract public function register_screen(): void;

	/**
	 * Enqueue scripts and styles if needed.
	 */
	public function enqueue_assets( ?WP_Screen $current_screen = null ): void {
	}

	/**
	 * Enqueue scripts and styles if needed.
	 */
	public function hooks(): void {

	}

	/**
	 * Tab menu ordering.
	 */
	public function get_order(): int {
		return 10;
	}

	/**
	 * Print page header.
	 */
	public function get_header( array $args = [] ): void {
		$args = wp_parse_args(
			$args,
			[
				'manual_url' => '',
				'screen'     => get_current_screen(),
			]
		);

		extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		include ADPRESSO_PATH . 'views/admin/ui/header.php';
	}

	/**
	 * Check if the current screen is relevant for this screen.
	 *
	 * @param WP_Screen $current_screen
	 *
	 * @return bool
	 */
	public function is_relevant_for( \WP_Screen $current_screen ): bool {
		// Checks if the screen is registered for a specific post type and the current screen matches.
		if ( $this->associated_post_type && isset( $current_screen->post_type ) && $current_screen->post_type === $this->associated_post_type ) {
			return true;
		}
		// Checks if the screen is registered for a specific hook, e.g. settings page.
		if ( ! $this->associated_post_type && $this->hook && isset( $current_screen->id ) && $current_screen->id === $this->hook ) {
			return true;
		}

		return false;
	}
}
