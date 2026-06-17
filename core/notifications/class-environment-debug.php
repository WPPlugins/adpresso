<?php

namespace AdPresso\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Environment Debug class.
 */
class Environments_Debug {

	/**
	 * @return void
	 */
	public function hooks(): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) && ! $this->is_debug_token_active() ) {
			return;
		}

		add_action( 'wp', [ $this, 'register_environment_info' ] );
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
	 * Registers environment information as Admin Bar Notifications.
	 *
	 * @return void
	 */
	public function register_environment_info(): void {

		NotificationManager::get()->register(
			'adpresso-env-root',
			'Environment',
			[
				'location' => 'admin_bar',
				'context'  => null,
			]
		);

		foreach ( $this->get_environment_data() as $key => $entry ) {

			NotificationManager::get()->register(
				'adpresso-env-' . sanitize_key( $key ),
				"{$key}: {$entry['value']}",
				[
					'location' => 'admin_bar',
					'context'  => 'adpresso-env-root',
					'type'     => $entry['warning'] ? 'warning' : 'info',
				]
			);
		}
	}

	/**
	 * Gets environment data to be displayed in the Admin Bar.
	 *
	 * @return array
	 */
	protected function get_environment_data(): array {
		$constants = [
			'WP_DEBUG',
			'WP_DEBUG_DISPLAY',
			'WP_DEBUG_LOG',
			'SCRIPT_DEBUG',
			'WP_CACHE',
			'CONCATENATE_SCRIPTS',
			'COMPRESS_SCRIPTS',
			'COMPRESS_CSS',
			'WP_ENVIRONMENT_TYPE',
			'WP_DEVELOPMENT_MODE',
		];

		$data = [];

		foreach ( $constants as $const ) {
			$value   = '(undefined)';
			$warning = false;

			if ( defined( $const ) ) {
				$val = constant( $const );
				if ( is_bool( $val ) ) {
					$value = $val ? 'true' : 'false';
				} elseif ( $val === '' ) {
					$value = '(empty string)';
				} else {
					$value = (string) $val;
				}
			}

			// Warning conditions for specific constants
			if (
				( $const === 'WP_DEBUG' && $value === 'true' ) ||
				( $const === 'WP_DEBUG_DISPLAY' && $value === 'true' ) ||
				( $const === 'SCRIPT_DEBUG' && $value === 'true' ) ||
				( $const === 'WP_ENVIRONMENT_TYPE' && $value !== 'production' ) ||
				( $const === 'WP_CACHE' && $value === 'false' )
			) {
				$warning = true;
			}

			$data[ $const ] = [
				'value'   => $value,
				'warning' => $warning,
			];
		}

		return $data;
	}
}
