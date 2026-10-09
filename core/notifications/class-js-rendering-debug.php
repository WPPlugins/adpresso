<?php
/**
 * AdPresso JS-Rendering Debugging.
 */

namespace AdPresso\Notifications;

use AdPresso\RuntimeDebugger;

defined( 'ABSPATH' ) || exit;

/**
 * Class JsRendering_Debug
 *
 * Surfaces, in the Admin Bar, which *global* switches force JS-mode rendering for every ad/placement on this request
 */
class JsRendering_Debug {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		// RuntimeDebugger::is_active(3) is only true for a valid support token.
		if ( ! current_user_can( adpresso_get_capability( 'manage_settings' ) ) && ! RuntimeDebugger::is_active( 3 ) ) {
			return;
		}

		add_action( 'admin_bar_menu', [ $this, 'register_debug_info' ], 99 );
	}

	/**
	 * Registers the "JS Rendering" admin bar section with all reasons collected so far
	 *
	 * @return void
	 */
	public function register_debug_info(): void {
		$reasons = RuntimeDebugger::get_js_forcing_reasons();

		NotificationManager::get()->register(
			'adpresso-js-rendering-root',
			__( 'JS Rendering', 'adpresso' ) . ( empty( $reasons ) ? '' : sprintf( ' (%d)', count( $reasons ) ) ),
			[
				'location' => 'admin_bar',
				'context'  => null,
				'type'     => empty( $reasons ) ? 'success' : 'info',
			]
		);

		if ( empty( $reasons ) ) {
			NotificationManager::get()->register(
				'adpresso-js-rendering-none',
				__( 'No global reason found - JS mode (if any) is decided per placement/ad only.', 'adpresso' ),
				[
					'location' => 'admin_bar',
					'context'  => 'adpresso-js-rendering-root',
					'type'     => 'success',
				]
			);
			return;
		}

		foreach ( $reasons as $key => $label ) {
			NotificationManager::get()->register(
				'adpresso-js-rendering-' . $key,
				esc_html( $label ),
				[
					'location' => 'admin_bar',
					'context'  => 'adpresso-js-rendering-root',
					'type'     => 'info',
				]
			);
		}
	}
}
