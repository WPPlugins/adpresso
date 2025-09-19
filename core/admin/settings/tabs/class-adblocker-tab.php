<?php

namespace AdPresso\Modules\AdblockerCounter;

use AdPresso\Admin\Settings\Tabs\AbstractSettingsTab;

/**
 * Adblocker tab for the AdBlocker modules.
 */
class AdblockerTab extends AbstractSettingsTab {

	/**
	 * @return string
	 */
	public function get_id(): string {
		return 'adblocker';
	}

	/**
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AdBlocker', 'adpresso' );
	}

	/**
	 * Define the sections for this settings tab.
	 *
	 * @return string[] section_id => title
	 */
	public function get_sections(): array {
		return apply_filters( 'adpresso_adblocker_tab_sections', [] );
	}

	/**
	 * Define the options for this settings tab.
	 *
	 * @return array
	 */
	protected function define_options(): array {
		return apply_filters( 'adpresso_adblocker_tab_options', [] );
	}
}
