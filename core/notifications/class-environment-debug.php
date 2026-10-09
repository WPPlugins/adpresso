<?php

namespace AdPresso\Notifications;

use AdPresso\RuntimeDebugger;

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

		// RuntimeDebugger::is_active(3) is only true for a valid support token.
		if ( ! current_user_can( adpresso_get_capability( 'manage_settings' ) ) && ! RuntimeDebugger::is_active( 3 ) ) {
			return;
		}

		add_action( 'wp', [ $this, 'register_environment_info' ] );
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
			'ADPRESSO_ALLOW_PHP_EVAL',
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
				( $const === 'WP_CACHE' && $value === 'false' ) ||
				( $const === 'ADPRESSO_ALLOW_PHP_EVAL' && $value === 'true' )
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
