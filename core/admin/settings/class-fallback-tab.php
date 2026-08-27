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
				'title'          => __( 'Fallback Ads', 'adpresso' ),
				'description'    => '',
				'link'           => 'https://wpadpresso.com/docs/fallback-ads/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=fallback-ads&utm_content=settings-page',
				'controlled_by'  => 'enable_module_' . $this->get_id(),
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

			'enable_module_' . $this->get_id() => [
				'section'     => 'activate_fallback',
				'label'       => __( 'Activate Fallback Ads', 'adpresso' ),
				'type'        => 'toggle',
				'description' => __( 'Set placeholder items for unfilled ad slots.', 'adpresso' ),
				'default'     => '0',
				'highlighted' => '1',
			],
			'privacy_fallback'                 => [
				'section'       => 'activate_fallback',
				'label'         => __( 'Privacy fallback item', 'adpresso' ),
				'type'          => 'placement-item-select',
				'sanitize_type' => 'key',
				'default'       => '0',
				'description'   => __( 'Choose a fallback for slots an ad is not available due to missing consent.', 'adpresso' ),
				'options'       => [
					'0' => __( 'No fallback item', 'adpresso' ),
				],
				'premium'       => true,
				'disabled'      => true,
			],
			'general_fallback'                 => [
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
