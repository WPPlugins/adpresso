<?php

namespace AdPresso\Settings;

/**
 * Every settings tab needs to implement this interface.
 * TODO: Check which methods can be pulled up by the abstract SettingsTab class.
 */
interface SettingsTabInterface {
	/**
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * @return string[] Array von section-id => title.
	 */
	public function get_sections(): array;

	/**
	 * @return array Array von Option-Key => Option-Definition.
	 */
	public function get_options(): array;

	public function get_order(): int;
}
