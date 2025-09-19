<?php

namespace AdPresso\Modules\AdblockerCounter;

/**
 * Settings tab for the AdBlocker Counter module.
 */
class AdBlockerCounterAdmin {

	/**
	 * Singleton instance.
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get a singleton instance.
	 */
	public static function get_instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
			self::$instance->hooks();
		}

		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_filter( 'adpresso_adblocker_tab_sections', [ $this, 'add_section' ] );
		add_filter( 'adpresso_adblocker_tab_options', [ $this, 'add_options' ] );
	}

	/**
	 * Adds section to the Adblocker tab.
	 *
	 * @param $sections
	 *
	 * @return array
	 */
	public function add_section( $sections ): array {
		$sections['adblocker-counter'] = [
			'title'          => __( 'AdBlocker Counter', 'adpresso' ),
			'description'    => __( 'Make adjustments to your AdBlocker counter.', 'adpresso' ),
			'controlled_by'  => '',
			'initially_open' => true,
		];
		return $sections;
	}

	/**
	 * Adds options to the Adblocker tab.
	 *
	 * @param $options
	 *
	 * @return array
	 */
	public function add_options( $options ): array {
		$options['adblocker-counter'] = [
			'type'        => 'checkbox',
			'label'       => __( 'Enable AdBlocker counter', 'adpresso' ),
			'description' => __( 'Enables the Adblocker Counter', 'adpresso' ),
			'default'     => 0,
			'section'     => 'adblocker-counter',
		];

		return $options;
	}
}
