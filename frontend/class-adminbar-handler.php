<?php

namespace AdPresso\Frontend;

use AdPresso\Infrastructure\Settings;
use AdPresso\Notifications\NotificationManager;
use WP_Admin_Bar;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and manages the admin bar handler for AdPresso.
 */
class Adminbar_Handler {

	/**
	 * @return void
	 */
	public function hooks(): void {
		$disable_admin_notifications = ! empty( Settings::get_setting( 'disable_admin_notifications' ) );
		if ( ! is_admin() && is_admin_bar_showing() && ! $disable_admin_notifications ) {
			if ( current_user_can( 'manage_options' ) || $this->is_debug_token_active() ) {
				add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
				add_action( 'admin_bar_menu', [ $this, 'add_admin_bar_menu' ], 100 );
			}
		}
	}

	/**
	 * Checks if a valid debug token is provided in the request.
	 *
	 * @return bool
	 */
	protected function is_debug_token_active(): bool {
		$token = $_GET['adpresso_token'] ?? '';
		if ( empty( $token ) ) {
			return false;
		}

		if ( ! class_exists( '\AdPresso\DebugTokenManager' ) ) {
			return false;
		}

		return \AdPresso\DebugTokenManager::validate_token( $token );
	}

	/**
	 * @return void
	 */
	public function enqueue_assets(): void {
	}


	/**
	 * Adds the AdPresso notifications to the WordPress admin bar.
	 * @param WP_Admin_Bar $bar
	 *
	 * @return void
	 */
	public function add_admin_bar_menu( WP_Admin_Bar $bar ): void {
		$this->register_default_entries();
		$notifications = NotificationManager::get()->get_admin_bar_items();
		if ( empty( $notifications ) ) {
			return;
		}

		$bar->add_node( [
			'id'    => 'adpresso-notifications',
			'title' => 'AdPresso',
			'href'  => false,
		] );

		foreach ( $notifications as $item ) {

			$item['badge'] = $item['badge'] ?? false;
			$onclick       = $item['onclick'] ?? '';

			$args = [
				'parent'  => $item['context'] ?? 'adpresso-notifications',
				'id'      => sanitize_title( $item['slug'] ?? uniqid() ),
				'title'   => esc_html( $item['message'] ),
				'href'    => $item['link'] ?? '#',
				'onclick' => $onclick,
				'tooltip' => $item['tooltip'] ?? '',
				'meta'    => [
					'class'  => 'adpresso-adminbar-notice adpresso-notice-' . esc_attr( $item['type'] ?? 'info' ),
					'title'  => wp_strip_all_tags( $item['message'] ),
					'target' => '_blank',
				],
			];

			if ( $item['badge'] ) {
				$args['title'] = wp_kses_post( sprintf(
					'<span class="dashicons %s dashicons-controls-play adpresso-icon"></span>%s<span class="adpresso-badge">NEW</span>',
					esc_attr( $this->get_icon_for_type( $args['badge'] ) ),
					$args['title']
				) );
			}

			if ( ! empty( $onclick ) ) {
				$args['href']        = '#';
				$args['data-action'] = esc_attr( $onclick );
				$args['class']       .= ' adpresso-notice-action';
			} elseif ( ! empty( $args['href'] ) && $args['href'] !== '#' ) {
				$args['href']   = esc_url( $args['href'] );
				$args['target'] = str_starts_with( $args['href'], 'http' ) ? '_blank' : '_self';
				$args['rel'] = 'noopener noreferrer';
			} else {
				$args['href'] = '#';
			}
			$bar->add_node( $args );
		}
	}

	/**
	 * Returns the icon class for a given notification type.
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	protected function get_icon_for_type( string $type ): string {
		$icons = [
			'info'    => 'dashicons-info',
			'warning' => 'dashicons-warning',
			'error'   => 'dashicons-dismiss',
			'success' => 'dashicons-yes-alt',
			'debug'   => 'dashicons-editor-code',
			'action'  => 'dashicons-controls-play',
			'link'    => 'dashicons-external',
			'help'    => 'dashicons-sos',
		];

		return $icons[ $type ] ?? 'dashicons-info';
	}

	/**
	 * Registers default entries in the admin bar.
	 *
	 * @return void
	 */
	public function register_default_entries(): void {
		NotificationManager::get()->register(
			'get-help',
			__('⚠️ Adblocker detected. Ads could be blocked.', 'adpresso'),
			[
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
				'type' => 'info',
				'link'     => 'https://wpadpresso.com/contact?utm_source=plugin-backend&utm_medium=description-link&utm_campaign=contact&utm_content=description',
			]
		);
	}
}
