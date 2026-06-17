<?php
/**
 * AdPresso Modules Debugging.
 */

namespace AdPresso\Notifications;

use AdPresso\Infrastructure\Settings;
use AdPresso\Modules\ModuleManager;

defined( 'ABSPATH' ) || exit;

/**
 * Class Modules_Debug
 *
 * Adds Module information and Settings to the AdPresso Admin Bar notifications.
 */
class Modules_Debug {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) && ! $this->is_debug_token_active() ) {
			return;
		}

		add_action( 'wp', [ $this, 'register_debug_info' ] );
	}

	/**
	 * Checks if a valid debug token is provided in the request.
	 *
	 * @return bool
	 */
	protected function is_debug_token_active(): bool {
		$token = $_GET['adpresso_token'] ?? '';
		if ( empty( $token ) ) {
			return false;
		}

		return \AdPresso\DebugTokenManager::validate_token( $token );
	}

	/**
	 * Registers module and settings information.
	 *
	 * @return void
	 */
	public function register_debug_info(): void {
		$this->register_modules();
		$this->register_settings();
	}

	/**
	 * Registers all modules.
	 *
	 * @return void
	 */
	protected function register_modules(): void {
		NotificationManager::get()->register(
			'adpresso-modules-root',
			__( 'Modules', 'adpresso' ),
			[
				'location' => 'admin_bar',
				'context'  => null,
			]
		);

		if ( class_exists( ModuleManager::class ) ) {
			$modules = ModuleManager::get_registered();
			foreach ( $modules as $id => $module ) {
				$is_active = ModuleManager::is_active( $id, $module['setting'] ?? '' );
				$status_text = $is_active ? ' [Active]' : ' [Inactive]';

				NotificationManager::get()->register(
					'adpresso-module-' . $id,
					esc_html( $module['label'] ) . $status_text,
					[
						'location' => 'admin_bar',
						'context'  => 'adpresso-modules-root',
						'type'     => $is_active ? 'success' : 'error',
						'link'     => admin_url( 'admin.php?page=adpresso-settings&tab=modules' ),
					]
				);
			}
		}
	}

	/**
	 * Registers key settings.
	 *
	 * @return void
	 */
	protected function register_settings(): void {
		NotificationManager::get()->register(
			'adpresso-settings-root',
			__( 'Settings', 'adpresso' ),
			[
				'location' => 'admin_bar',
				'context'  => null,
			]
		);

		$key_settings = [
			'target_blank'                => __( 'Open in New Tab', 'adpresso' ),
			'linkbase'                    => __( 'Link Masking', 'adpresso' ),
			'disable_admin_notifications' => __( 'No Notifications', 'adpresso' ),
		];

		foreach ( $key_settings as $key => $label ) {
			$value      = Settings::get_setting( $key );
			$is_enabled = ! empty( $value ) && $value !== '0';
			$status_text = $is_enabled ? ' [Enabled]' : ' [Disabled]';

			NotificationManager::get()->register(
				'adpresso-setting-' . $key,
				esc_html( $label ) . $status_text,
				[
					'location' => 'admin_bar',
					'context'  => 'adpresso-settings-root',
					'type'     => $is_enabled ? 'success' : 'info',
					'link'     => admin_url( 'admin.php?page=adpresso-settings' ),
				]
			);
		}
	}
}
