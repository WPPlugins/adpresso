<?php

namespace AdPresso\Modules\Adsense;

use AdPresso\Admin\Settings\Tabs\AbstractSettingsTab;

/**
 *
 */
class SettingsTab extends AbstractSettingsTab {

	/**
	 * @return string
	 */
	public function get_id(): string {
		return 'adsense';
	}

	/**
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AdSense', 'adpresso' );
	}

	/**
	 * Define the sections for this settings tab.
	 *
	 * @return string[] section_id => title
	 */
	public function get_sections(): array {
		return [
			'adsense_module_activation' => [
				'title'       => __( 'AdSense settings', 'adpresso' ),
				'description' => __( 'Adjust your AdSense settings.', 'adpresso' ),
			],
			'adsense_auto_ads'          => [
				'title'          => __( 'AdSense Auto Ads', 'adpresso' ),
				'description'    => __( 'Connect your website to AdSense to enable Google Auto ads and verify your domain.', 'adpresso' ),
				'controlled_by'  => 'enable_module_' . $this->get_id(),
				'initially_open' => true,
			],
		];
	}

	/**
	 * Define the options for this settings tab.
	 *
	 * @return array
	 */
	protected function define_options(): array {
		$options          = [];
		$adsense_settings = get_option( 'adpresso_settings_adsense', [] );

		$options[ 'enable_module_' . $this->get_id() ] = [
			'type'        => 'checkbox',
			'label'       => __( 'Enable AdSense modul', 'adpresso' ),
			'description' => __( 'Enables Google AdSense functionality', 'adpresso' ),
			'default'     => 0,
			'sanitize_type' => 'uint',
			'section'     => 'adsense_module_activation',
		];
		$options['adsense_publisher_id']    = [
			'type'        => 'text',
			'label'       => __( 'Publisher ID', 'adpresso' ),
			'description' => __( 'e.g. pub-123456789', 'adpresso' ),
			'section'     => 'adsense_auto_ads',
			'default'     => '',
		];

		$is_auto_ads_configured = ! empty( $adsense_settings['adsense_enable_auto_ads'] ) && ! empty( $adsense_settings['auto_ads_placement_id'] );

		if ( $is_auto_ads_configured ) {
			$options['auto_ads_status'] = [
				'type'    => 'html-content',
				'section' => 'adsense_auto_ads',
				'label'   => __( 'Auto Ads status', 'adpresso' ),
				'html'    => $this->get_auto_ads_status_html( $adsense_settings ),
			];
		}
		$options['adsense_enable_auto_ads'] = [
			'type'        => 'checkbox',
			'label'       => __( 'Enable Auto Ads', 'adpresso' ),
			'description' => __( 'Automatically creates the required ad and placement for AdSense Auto Ads.', 'adpresso' ),
			'default'     => 0,
			'sanitize_type' => 'uint',
			'section'     => 'adsense_auto_ads',
		];

		return $options;
	}

	/**
	 * Generates the HTML for the Auto Ads status section.
	 */
	private function get_auto_ads_status_html( array $settings ): string {
		$placement_id = $settings['auto_ads_placement_id'] ?? 0;
		$ad_id        = $settings['auto_ads_ad_id'] ?? 0;
		$output       = '';

		if ( ! $placement_id || ! $ad_id ) {
			return '<p class="error-message">' . __( 'Configuration is incomplete. Please disable and re-enable Auto Ads.', 'adpresso' ) . '</p>';
		}

		$placement = adpresso_get_placement( $placement_id );
		$ad        = adpresso_get_ad( $ad_id );

		if ( $placement && $placement->get_post()->post_status === 'publish' && $ad && $ad->get_post()->post_status === 'publish' ) {
			$output .= '<h4 style="margin-top: 5px; color: green;">' . __( 'Running', 'adpresso' ) . '</h4>';
		} else {
			$output .= '<h4 style="margin-top: 5px;" class="error-message">' . __( 'Not running', 'adpresso' ) . '</h4>';
		}

		$output .= '<p>' . __( 'The following items were created automatically. You can edit them to add conditions or other settings.', 'adpresso' ) . '</p>';
		$output .= '<ul>';
		if ( $placement ) {
			$edit_link    = get_edit_post_link( $placement_id );
			$status_label = get_post_status_object( $placement->get_post()->post_status )->label;
			$output       .= sprintf(
				'<li><strong>%s:</strong> <a href="%s" target="_blank">%s (#%d)</a> - <em>%s: %s</em></li>',
				__( 'Placement', 'adpresso' ),
				esc_url( $edit_link ),
				esc_html( $placement->get_title() ),
				$placement_id,
				__( 'Status', 'adpresso' ),
				esc_html( $status_label )
			);
		} else {
			$output .= '<li class="error-message">' . __( 'Placement not found. Please disable and re-enable Auto Ads.', 'adpresso' ) . '</li>';
		}

		if ( $ad ) {
			$edit_link    = get_edit_post_link( $ad_id );
			$status_label = get_post_status_object( $ad->get_post()->post_status )->label;
			$output       .= sprintf(
				'<li><strong>%s:</strong> <a href="%s" target="_blank">%s (#%d)</a> - <em>%s: %s</em></li>',
				__( 'Ad', 'adpresso' ),
				esc_url( $edit_link ),
				esc_html( $ad->get_post()->post_title ),
				$ad_id,
				__( 'Status', 'adpresso' ),
				esc_html( $status_label )
			);
		} else {
			$output .= '<li class="error-message">' . __( 'Ad not found. Please disable and re-enable Auto Ads.', 'adpresso' ) . '</li>';
		}
		$output .= '</ul>';
		$output .= '<p><em>' . __( 'To change your Publisher ID or disable Auto Ads, uncheck the "Enable Auto Ads" option above and save settings. The fields will reappear.', 'adpresso' ) . '</em></p>';

		return $output;
	}
}
