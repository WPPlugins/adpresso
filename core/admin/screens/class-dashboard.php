<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;

/**
 * Dashboard Screen class.
 */
class Dashboard extends Screen {
	public function get_id(): string {
		return 'dashboard';
	}

	public function get_order(): int {
		return 0;
	}

	public function register_screen(): void {
		add_menu_page(
			__( 'AdPresso Dashboard', 'adpresso' ),
			__( 'AdPresso', 'adpresso' ),
			adpresso_get_capability( 'edit_ad' ),
			Constants::ADPRESSO_SLUG,
			[ $this, 'render' ],
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iLTAuMjA1IDAgMjAgMjAiIG92ZXJmbG93PSJ2aXNpYmxlIj48cGF0aCBmaWxsPSJjdXJyZW50Q29sb3IiIGQ9Ik0xOS41OSAyMEwxMi44MTggMEg2Ljc3MUwwIDIwaDQuODY2di0zLjMwN2EuNDcuNDcgMCAwIDEgLjQ3My0uNDczaDIuNjI1Yy4yNjEgMCAuNDcyLS4yMTIuNDcyLS40NzN2LTIuOTNjMC0uMjYtLjIxMS0uNDcyLS40NzItLjQ3MmgtLjU2M2MtLjI2MSAwLS40NzItLjIxMi0uNDcyLS40NzNWOS4wNGMwLTEuNTgzIDEuMjgzLTIuODY2IDIuODY2LTIuODY2czIuODY3IDEuMjgzIDIuODY3IDIuODY2djIuODM0YzAgLjI2MS0uMjEzLjQ3My0uNDczLjQ3M2gtLjU2MmMtLjI2IDAtLjQ3My4yMTItLjQ3My40NzJ2Mi45M2MwIC4yNjEuMjEzLjQ3My40NzMuNDczaDIuNjI1Yy4yNjEgMCAuNDczLjIxMS40NzMuNDczVjIwaDQuODY1eiIvPjwvc3ZnPgo=',
			56
		);

//		add_submenu_page(
//			Constants::ADPRESSO_SLUG,
//			__( 'Dashboard', 'adpresso' ),
//			__( 'Dashboard', 'adpresso' ),
//			'manage_options',
//			Constants::ADPRESSO_SLUG,
//			[ $this, 'render' ]
//		);
	}

	public function render(): void {
//		require_once ADPRESSO_ABSPATH . 'views/admin/screens/dashboard.php';
	}
}
