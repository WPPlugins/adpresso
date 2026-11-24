<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Dashboard\DashboardData;
use AdPresso\Dashboard\DashboardHealth;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Util;
use AdPresso\Plugin;
use WP_Screen;

/**
 * Dashboard Screen class.
 */
class Dashboard extends Screen {
	public function get_id(): string {
		return 'dashboard';
	}

	public function get_order(): int {
		return 0;
	}

	/**
	 * Registers the hooks of the screen.
	 *
	 * @return void
	 */
	public function hooks(): void {
		parent::hooks();
		add_action( 'admin_init', [ $this, 'redirect_legacy_settings_url' ] );
		// The status checks look at Advanced Ads, so a plugin switch makes them stale.
		add_action( 'activated_plugin', [ DashboardHealth::class, 'invalidate' ] );
		add_action( 'deactivated_plugin', [ DashboardHealth::class, 'invalidate' ] );
	}

	public function register_screen(): void {
		$this->hook = (string) add_menu_page(
			__( 'AdPresso Dashboard', 'adpresso' ),
			__( 'AdPresso', 'adpresso' ),
			adpresso_get_capability( 'edit_ad' ),
			Constants::ADPRESSO_SLUG,
			[ $this, 'render' ],
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyMCIgaGVpZ2h0PSIyMCIgdmlld0JveD0iLTAuMjA1IDAgMjAgMjAiIG92ZXJmbG93PSJ2aXNpYmxlIj48cGF0aCBmaWxsPSJjdXJyZW50Q29sb3IiIGQ9Ik0xOS41OSAyMEwxMi44MTggMEg2Ljc3MUwwIDIwaDQuODY2di0zLjMwN2EuNDcuNDcgMCAwIDEgLjQ3My0uNDczaDIuNjI1Yy4yNjEgMCAuNDcyLS4yMTIuNDcyLS40NzN2LTIuOTNjMC0uMjYtLjIxMS0uNDcyLS40NzItLjQ3MmgtLjU2M2MtLjI2MSAwLS40NzItLjIxMi0uNDcyLS40NzNWOS4wNGMwLTEuNTgzIDEuMjgzLTIuODY2IDIuODY2LTIuODY2czIuODY3IDEuMjgzIDIuODY3IDIuODY2djIuODM0YzAgLjI2MS0uMjEzLjQ3My0uNDczLjQ3M2gtLjU2MmMtLjI2IDAtLjQ3My4yMTItLjQ3My40NzJ2Mi45M2MwIC4yNjEuMjEzLjQ3My40NzMuNDczaDIuNjI1Yy4yNjEgMCAuNDczLjIxMS40NzMuNDczVjIwaDQuODY1eiIvPjwvc3ZnPgo=',
			56
		);

		// The first submenu entry repeats the top-level slug: name it "Dashboard" instead of "AdPresso".
		add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'AdPresso Dashboard', 'adpresso' ),
			__( 'Dashboard', 'adpresso' ),
			adpresso_get_capability( 'edit_ad' ),
			Constants::ADPRESSO_SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * The settings used to live on the main slug: send old links with a tab to the settings page.
	 *
	 * @return void
	 */
	public function redirect_legacy_settings_url(): void {
		$url = $this->get_legacy_settings_redirect();
		if ( null !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}
	}

	/**
	 * Settings URL for an old settings link (main slug plus a tab), null for everything else.
	 *
	 * @return string|null
	 */
	public function get_legacy_settings_redirect(): ?string {
		if ( wp_doing_ajax() || Params::get()->getKey( 'page' ) !== Constants::ADPRESSO_SLUG || Params::get()->getKey( 'tab' ) === '' ) {
			return null;
		}
		// Freemius renders its opt-in or license page on the main slug until it gets an answer.
		if ( adpresso_fs()->is_activation_mode() ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect, the target page checks its own capability.
		$args = array_map( 'sanitize_text_field', array_filter( wp_unslash( $_GET ), 'is_scalar' ) );
		unset( $args['page'] );
		// add_query_arg() expects encoded values; $_GET holds the decoded ones.
		$args = array_map( 'rawurlencode', $args );

		return add_query_arg( $args, Util::get_settings_url() );
	}

	public function render(): void {
		$logo_url = ADPRESSO_BASE_URL . 'admin/assets/img/adpresso-logo.svg';
		echo '<div class="adpresso-app-container" data-logo-url="' . esc_url( $logo_url ) . '"></div>';
		// Same frame as the settings page: WP moves admin notices after the hidden h2, so they stay above the app.
		echo '<div class="adpresso-container-wrap wrap"><h2 class="hidden">AdPresso</h2>';
		printf( '<div class="screen-reader-text" role="heading" aria-level="1">%s</div>', esc_html__( 'AdPresso Dashboard', 'adpresso' ) );
		echo '<div id="adpresso-dashboard-root"></div>';
		echo '</div>';
	}

	/**
	 * Header and dashboard app.
	 *
	 * @param WP_Screen|null $current_screen Current screen.
	 *
	 * @return void
	 */
	public function enqueue_assets( ?WP_Screen $current_screen = null ): void {
		/* @var Assets $assets_manager */
		$assets_manager = Plugin::get()->globals[ Assets::class ] ?? null;
		if ( ! $current_screen || ! $assets_manager || $current_screen->id !== $this->hook ) {
			return;
		}

		$assets_manager->enqueue_script( 'header' );
		$assets_manager->enqueue_style( 'header' );
		wp_set_script_translations( 'adpresso-header', 'adpresso' );

		$assets_manager->enqueue_script( 'dashboard' );
		$assets_manager->enqueue_style( 'dashboard' );
		wp_set_script_translations( 'adpresso-dashboard', 'adpresso' );
		// Inline JSON instead of wp_localize_script(), which turns top-level booleans into strings.
		wp_add_inline_script( 'adpresso-dashboard', 'window.adpressoDashboard = ' . wp_json_encode( ( new DashboardData() )->get() ) . ';', 'before' );
		// The statistics chart renderer reads its date format from here.
		wp_add_inline_script( 'adpresso-dashboard', 'window.adpressoAnalyticsData = window.adpressoAnalyticsData || ' . wp_json_encode( [ 'dateFormat' => get_option( 'date_format' ) ] ) . ';', 'before' );
	}
}
