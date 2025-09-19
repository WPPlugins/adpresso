<?php

namespace AdPresso\Infrastructure;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Centralised service for accessing all plugin settings.
 * Provides a single `get()` method and abstracts the location (which option in the database).
 * The map of options is populated by SettingsPage::register_tab().
 */
final class Settings {

	/**
	 * @var Settings|null The singleton instance of the Settings class.
	 */
	private static ?self $instance = null;

	/**
	 * The 'map' that assigns each setting ID to the correct WordPress option.
	 * Format: [ “option_key” => “option_name” ]
	 * e.g.: [ “ad_label_text” => “adpresso_settings_general” ]
	 * @var array<string, string>
	 */
	private array $map = [];

	/**
	 * Request-Cache for already loaded WordPress options.
	 * @var array<string, array>
	 */
	private array $cache = [];

	/**
	 * Prevents direct instantiation of the Settings class.
	 */
	private function __construct() {
	}

	/**
	 * Get the singleton instance of the Settings class.
	 */
	public static function get_instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Returns the whole map of settings.
	 *
	 * @return string[]
	 */
	public static function get_map(): array {
		return self::get_instance()->map;
	}

	/**
	 * Get called from SettingsPage::register_tab , to fill the map with options from a specific tab.
	 *
	 * @param string $tab_id  Die ID des Tabs (z.B. 'general').
	 * @param array  $options Das Array der Optionsdefinitionen vom Tab.
	 */
	public function register_options_from_tab( string $tab_id, array $options ): void {
		$option_group_name = 'adpresso_settings_' . $tab_id;

		foreach ( array_keys( $options ) as $option_key ) {
			if ( isset( $this->map[ $option_key ] ) ) {
				_doing_it_wrong(
					__METHOD__,
					sprintf( 'AdPresso Settings Warning: Option key "%s" is registered in multiple tabs. The value will be read from the last registered tab\'s option group ("%s").', esc_html( $option_key ), esc_html( $option_group_name ) ),
					'0.5.0'
				);
			}
			$this->map[ $option_key ] = $option_group_name;
		}
	}

	/**
	 * Public method to retrieve a setting value.
	 *
	 * @param string $key     Unique key for the setting, e.g. 'ad_label_text'.
	 * @param mixed  $default The default value to return if the setting is not found.
	 *
	 * @return mixed Value of the setting if found, otherwise the default value.
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$option_group_name = $this->map[ $key ] ?? null;

		if ( $option_group_name === null ) {
			return $default;
		}

		if ( ! isset( $this->cache[ $option_group_name ] ) ) {
			$this->cache[ $option_group_name ] = get_option( $option_group_name, [] );
		}

		if ( isset( $this->cache[ $option_group_name ][ $key ] ) ) {
			return $this->cache[ $option_group_name ][ $key ];
		}

		return $default;
	}

	/**
	 * Provides a static wrapper function for easy access.
	 */
	public static function get_setting( string $key, mixed $default = null ): mixed {
		return self::get_instance()->get( $key, $default );
	}

	/**
	 * Retrieves a standalone WordPress option that is not part of a settings tab.
	 * Uses the internal cache to ensure the option is fetched only once per request.
	 * Prefixes the option name with the plugin's constant.
	 *
	 * @param string $option_name The name of the WordPress option (e.g., 'adblocker_count').
	 * @param mixed  $default     The default value to return if the option does not exist.
	 * @return mixed
	 */
	public static function get_direct_option( string $option_name, mixed $default = null ): mixed {
		$option_name = Constants::OPTION_PREFIX . $option_name;
		$instance = self::get_instance();

		if ( isset( $instance->cache[ $option_name ] ) ) {
			return $instance->cache[ $option_name ];
		}

		$value = get_option( $option_name, $default );
		$instance->cache[ $option_name ] = $value;

		return $value;
	}

	/**
	 * Updates a standalone WordPress option with built-in sanitization.
	 * Prefixes the option name with the plugin's constant.
	 *
	 * @param string          $option_name The name of the WordPress option.
	 * @param mixed           $raw_value   The raw, untrusted value to be saved.
	 * @param callable|string $sanitizer   Optional. A specific sanitization function or callable.
	 * Defaults to 'sanitize_text_field'.
	 * Examples: 'absint', 'sanitize_email', [MyClass::class, 'my_sanitizer'].
	 *
	 * @return bool True if the value was updated, false otherwise.
	 */
	public static function update_direct_option( string $option_name, mixed $raw_value, callable|string $sanitizer = 'sanitize_text_field' ): bool {
		$instance = self::get_instance();
		$option_name = Constants::OPTION_PREFIX . $option_name;
		$sanitized_value = is_callable( $sanitizer ) ? call_user_func( $sanitizer, $raw_value ) : sanitize_text_field( $raw_value );

		// Get the current value from the database to check if an update is needed.
		// This prevents unnecessary database writes.
		$old_value = get_option( $option_name );
		if ( $old_value === $sanitized_value ) {
			$instance->cache[ $option_name ] = $sanitized_value;
			return true;
		}

		$success = update_option( $option_name, $sanitized_value );

		if ( $success ) {
			$instance->cache[ $option_name ] = $sanitized_value;
		}

		return $success;
	}
}
