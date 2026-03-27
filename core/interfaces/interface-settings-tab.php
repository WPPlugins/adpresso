<?php

namespace AdPresso\Settings;

/**
 * Every settings tab needs to implement this interface.
 */
interface SettingsTabInterface {
	/**
	 * Get the ID of the tab.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Returns the title for the tab in the settings navigation.
	 *
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * Get all registered sections for this tab.
	 *
	 * @return string[] Array with section-id => title.
	 */
	public function get_sections(): array;

	/**
	 * Get all the tab settings.
	 *
	 * @return array Array with Option-Key => Option-Definition.
	 */
	public function get_options(): array;

	/**
	 * Get the order of the tab.
	 *
	 * @return int
	 */
	public function get_order(): int;
}
