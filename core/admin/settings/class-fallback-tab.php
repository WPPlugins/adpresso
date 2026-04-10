<?php

namespace AdPresso\Admin\Settings\Tabs;

defined( 'ABSPATH' ) || exit;

/**
 * Fallback Settings Tab for AdPresso.
 */
class FallbackTab extends AbstractSettingsTab {

	/**
	 * Get the ID of the tab.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'fallback';
	}

	/**
	 * Get the title of the tab.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Fallback', 'adpresso' );
	}

	/**
	 * Move the general tab to a higher order.
	 *
	 * @return int
	 */
	public function get_order(): int {
		return 19;
	}

	/**
	 * Define the sections for the tab.
	 *
	 * @return array[]
	 */
	public function get_sections(): array {
		return [
			'activate_fallback' => [
				'title'          => __( 'Activate Fallback Ads', 'adpresso' ),
				'description'    => 'Set placeholder items for unfilled ad slots.',
				'link'           => 'https://wpadpresso.com/docs/fallback-ads/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=fallback-ads&utm_content=settings-page',
				'controlled_by'  => '',
				'initially_open' => true,
			],
		];
	}

	/**
	 * All options for the General tab.
	 *
	 * @return array
	 */
	protected function define_options(): array {
		$options = [
			'general_fallback' => [
				'section'       => 'activate_fallback',
				'label'         => __( 'General fallback item', 'adpresso' ),
				'type'          => 'placement-item-select',
				'sanitize_type' => 'key',
				'default'       => '0',
				'description'   => __( 'Choose a fallback for slots where no ad is available due to configuration.', 'adpresso' ),
				'options'       => [
					'0' => __( 'No fallback item', 'adpresso' ),
				],
			],
		];

		return apply_filters( "adpresso_tab_{$this->get_id()}_options", $options, $this );
	}
}
