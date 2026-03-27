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
		// Implement fallback solutions, decide if Pro or free.
		$options = [
//			'privacy_fallback'   => [
//				'section'       => 'activate_fallback',
//				'label'         => __( 'Privacy fallback item', 'adpresso' ),
//				'type'          => 'placement-item-select',
//				'sanitize_type' => 'key',
//				'default'       => '0',
//				'description'   => __( 'Choose a fallback to display when user consent is missing and standard ad delivery is prevented.', 'adpresso' ),
//				'options'       => [
//					'0' => __( 'No fallback item', 'adpresso' ),
//				],
//				'premium' => true,
//			],
//			'adblocker_fallback' => [
//				'section'       => 'activate_fallback',
//				'label'         => __( 'AdBlocker fallback item', 'adpresso' ),
//				'type'          => 'placement-item-select',
//				'sanitize_type' => 'key',
//				'default'       => '0',
//				'description'   => __( 'Choose a fallback displayed to users with an active ad blocker.', 'adpresso' ),
//				'options'       => [
//					'0' => __( 'No fallback item', 'adpresso' ),
//				],
//				'premium' => true,
//			],
//			'adsense_fallback'   => [
//				'section'       => 'activate_fallback',
//				'label'         => __( 'AdSense fallback item', 'adpresso' ),
//				'type'          => 'placement-item-select',
//				'sanitize_type' => 'key',
//				'default'       => '0',
//				'description'   => __( 'Choose a fallback displayed when an AdSense slot remains unfilled.', 'adpresso' ),
//				'options'       => [
//					'0' => __( 'No fallback item', 'adpresso' ),
//				],
//				'premium' => true,
//			],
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
