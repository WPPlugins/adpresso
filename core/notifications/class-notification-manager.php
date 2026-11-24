<?php

namespace AdPresso\Notifications;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Util;
use AdPresso\RuntimeDebugger;
use WP_Admin_Bar;

defined( 'ABSPATH' ) || exit;

/**
 *
 */
class NotificationManager {

	protected static ?self $instance = null;

	// Save the transient, not DB notices.
	protected array $admin_bar_notices = [];
	protected array $reactive_notices  = [];

	// Save the persistent DB notices that should be displayed as WP admin notices.
	protected array $wp_notices = [];

	/**
	 * Hook suffix of the Notifications page (add_submenu_page()).
	 *
	 * @var string
	 */
	protected string $page_hook = '';

	/**
	 * Singleton constructor.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the hooks of the notification manager.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_notices', [ $this, 'render_wp_notices' ] );
		add_action( 'admin_bar_menu', [ $this, 'render_admin_bar_notices' ], 100 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_menu', [ $this, 'register_menu_page' ], PHP_INT_MAX - 1 );
	}

	/**
	 * Central registration function for all notices.
	 *
	 * @param string $slug    Unique slug (e.g. 'pro-upsell-analytics').
	 * @param string $message The message to show (HTML is allowed).
	 * @param array  $args    Configuration array.
	 */
	public function register( string $slug, string $message, array $args = [] ): void {
		// RuntimeDebugger::is_active(3) is only true for a valid support token.
		if ( ! current_user_can( \adpresso_get_capability() ) && ! RuntimeDebugger::is_active( 3 ) ) {
			return;
		}

		$defaults = [
			'type'        => 'info', // info, success, warning, error
			'location'    => 'dashboard', // dashboard, wp_notice, admin_bar, reactive
			'link'        => null,
			'dismissible' => true,
			'context'     => 'adpresso', // 'all', 'adpresso', 'page_slug'
			// A notice describes the site, so it is global unless a caller addresses one user; dismissals are per user.
			'user_id'     => null,
		];
		$data     = wp_parse_args( $args, $defaults );

		$data['slug']    = $slug;
		$data['message'] = $message;

		switch ( $data['location'] ) {
			case 'admin_bar':
				$this->admin_bar_notices[ $slug ] = $data;
				break;
			case 'reactive':
				$this->reactive_notices[ $slug ] = $data;
				break;
			case 'wp_notice':
			case 'dashboard':
			default:
				Notification_Center::get()->register( $data );
				break;
		}
	}

	/**
	 * Gathers and renders the default WP admin notices.
	 *
	 * @return void
	 */
	public function render_wp_notices(): void {
		$user_id        = get_current_user_id();
		$wp_notices     = Notification_Center::get()->get_active_notices_by_location( 'wp_notice', $user_id );
		$dash_notices   = Notification_Center::get()->get_active_notices_by_location( 'dashboard', $user_id );
		$all_wp_notices = array_merge( $wp_notices, $dash_notices );

		if ( empty( $all_wp_notices ) ) {
			return;
		}

		$current_screen = get_current_screen();
		// The Notifications page lists every notice itself.
		if ( $current_screen && '' !== $this->page_hook && $this->page_hook === $current_screen->id ) {
			return;
		}
		// The dashboard lists its notices itself.
		$is_dashboard = $current_screen && 'toplevel_page_' . Constants::ADPRESSO_SLUG === $current_screen->id;

		foreach ( $all_wp_notices as $notice ) {
			if ( $is_dashboard && 'dashboard' === $notice->location ) {
				continue;
			}

			// Check the context.
			$show_on_this_page = false;
			if ( $notice->context === 'all' ) {
				$show_on_this_page = true;
			} elseif ( $notice->context === 'adpresso' && Util::is_adpresso_admin_screen() ) {
				$show_on_this_page = true;
			} elseif ( $notice->context === 'dashboard' && $current_screen->id === 'dashboard' ) {
				$show_on_this_page = true;
			} elseif ( $notice->context === $current_screen->id ) {
				$show_on_this_page = true;
			}

			if ( ! $show_on_this_page ) {
				continue;
			}

			printf(
				'<div class="notice notice-%s adpresso-notice%s" data-adpresso-notice-slug="%s">
                    <p>%s</p>
                    %s
                 </div>',
				esc_attr( $notice->type ),
				$notice->dismissible ? ' is-dismissible' : '',
				esc_attr( $notice->slug ),
				wp_kses_post( $notice->message ),
				$notice->dismissible ? sprintf(
					'<button type="button" class="notice-dismiss adpresso-dismiss-button" data-slug="%s">
                        <span class="screen-reader-text">%s</span>
                    </button>',
					esc_attr( $notice->slug ),
					esc_html__( 'Dismiss this notice', 'adpresso' )
				) : ''
			);
		}
	}

	/**
	 * Enqueue the JS for the reactive flyouts and the dismiss handler (REST, via apiFetch).
	 *
	 * @param string $hook_suffix
	 *
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$user_id        = get_current_user_id();
		$wp_notices     = Notification_Center::get()->get_active_notices_by_location( 'wp_notice', $user_id );
		$dash_notices   = Notification_Center::get()->get_active_notices_by_location( 'dashboard', $user_id );
		$all_wp_notices = array_merge( $wp_notices, $dash_notices );

		$has_notices_to_show = false;
		if ( ! empty( $all_wp_notices ) ) {
			$current_screen = get_current_screen();
			foreach ( $all_wp_notices as $notice ) {
				if ( $notice->context === 'all' ) {
					$has_notices_to_show = true;
					break;
				} elseif ( $notice->context === 'adpresso' && Util::is_adpresso_admin_screen() ) {
					$has_notices_to_show = true;
					break;
				} elseif ( $notice->context === 'dashboard' && $current_screen->id === 'dashboard' ) {
					$has_notices_to_show = true;
					break;
				} elseif ( $notice->context === $current_screen->id ) {
					$has_notices_to_show = true;
					break;
				}
			}
		}

		if ( ! $has_notices_to_show && ! str_contains( $hook_suffix, 'adpresso' ) ) {
			return;
		}

		// The Notifications page carries the AdPresso header like the other admin pages.
		if ( '' !== $this->page_hook && $hook_suffix === $this->page_hook ) {
			Assets::get()->enqueue_script( 'header' );
			Assets::get()->enqueue_style( 'header' );
			wp_set_script_translations( 'adpresso-header', 'adpresso' );
		}

		$handle = 'adpresso-notifications';
		wp_enqueue_script(
			$handle,
			ADPRESSO_BASE_URL . 'admin/assets/src/notifications.js',
			[ 'adpresso-core-events', 'wp-a11y', 'wp-api-fetch' ],
			ADPRESSO_VERSION,
			true
		);

		wp_localize_script( $handle, 'adpressoInitialNotices', $this->reactive_notices );
	}

	/**
	 * Get the admin bar notices.
	 *
	 * @return array
	 */
	public function get_admin_bar_items(): array {
		return $this->admin_bar_notices;
	}

	/**
	 * Add notices to the admin bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar
	 *
	 * @return void
	 */
	public function render_admin_bar_notices( WP_Admin_Bar $wp_admin_bar ): void {
		if ( empty( $this->admin_bar_notices ) ) {
			return;
		}

		// Main node.
		$count = count( $this->admin_bar_notices );
		$wp_admin_bar->add_node( [
			'id'    => 'adpresso-ab-notices',
			'title' => sprintf( '<span class="ab-icon dashicons-warning"></span><span class="ab-label">%d</span>', $count ),
			'href'  => admin_url( 'admin.php?page=adpresso-notifications' ),
		] );

		foreach ( $this->admin_bar_notices as $slug => $notice ) {
			$wp_admin_bar->add_node( [
				'id'     => 'adpresso-ab-notice-' . $slug,
				'parent' => 'adpresso-ab-notices',
				'title'  => wp_strip_all_tags( $notice['message'] ),
				'href'   => $notice['link'] ?? '#',
			] );
		}
	}

	/**
	 * Register the admin page for the notification dashboard.
	 */
	public function register_menu_page(): void {
		$this->page_hook = (string) add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'Notifications', 'adpresso' ),
			__( 'Notifications', 'adpresso' ),
			adpresso_get_capability( 'manage_settings' ),
			'adpresso-notifications',
			[ $this, 'render_dashboard_page' ],
			999
		);
	}

	/**
	 * Renders the HTML for the dashboard notification page.
	 */
	public function render_dashboard_page(): void {
		$all_notices = Notification_Center::get()->get_dashboard_notifications();

		echo '<div class="adpresso-app-container" data-logo-url="' . esc_url( ADPRESSO_BASE_URL . 'admin/assets/img/adpresso-logo.svg' ) . '"></div>';
		echo '<div class="adpresso-container-wrap wrap adpresso-notification-center"><h2 class="hidden">AdPresso</h2>';
		// Not an h1/h2: WP moves admin notices after the first .wrap h1/h2 (the hidden h2 stays that anchor).
		printf( '<div class="screen-reader-text" role="heading" aria-level="1">%s</div>', esc_html__( 'AdPresso Notifications', 'adpresso' ) );
		?>
		<nav class="adpresso-tab-navigation adpresso-settings-nav">
			<div class="adpresso-tab-item adpresso-settings-arrow">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Constants::ADPRESSO_SLUG ) ); ?>" title="<?php esc_attr_e( 'Back to the dashboard', 'adpresso' ); ?>">
					<svg width="26" height="26" viewBox="0 0 26 26" fill="none" stroke="currentColor" aria-hidden="true">
						<path d="M16.5 3L6.5 13L16.5 23" stroke-width="4" stroke-linecap="square" stroke-linejoin="miter"></path>
					</svg>
				</a>
			</div>
			<div class="adpresso-tab-item adpresso-settings-heading">
				<span class="adpresso-tab-label"><?php esc_html_e( 'Notifications', 'adpresso' ); ?></span>
				<span class="adpresso-tab-count adpresso-pill"><?php echo esc_html( number_format_i18n( count( $all_notices ) ) ); ?></span>
			</div>
		</nav>
		<?php
		if ( empty( $all_notices ) ) {
			echo '<p class="adpresso-notification-center__empty">' . esc_html__( 'You have no active notifications. All clear!', 'adpresso' ) . '</p>';
			echo '</div>';
			return;
		}

		$types = [
			'info'    => [ 'dashicons-info-outline', __( 'Info', 'adpresso' ) ],
			'success' => [ 'dashicons-yes-alt', __( 'Success', 'adpresso' ) ],
			'warning' => [ 'dashicons-warning', __( 'Warning', 'adpresso' ) ],
			'error'   => [ 'dashicons-dismiss', __( 'Error', 'adpresso' ) ],
		];
		?>
		<table class="adpresso-data-table adpresso-notifications-table">
			<thead>
			<tr>
				<th scope="col" class="adpresso-col-type"><span class="screen-reader-text"><?php esc_html_e( 'Type', 'adpresso' ); ?></span></th>
				<th scope="col"><?php esc_html_e( 'Message', 'adpresso' ); ?></th>
				<th scope="col" class="adpresso-col-date"><?php esc_html_e( 'Date', 'adpresso' ); ?></th>
				<th scope="col" class="adpresso-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'adpresso' ); ?></span></th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $all_notices as $notice ) : ?>
				<?php
				$type                        = isset( $types[ $notice->type ] ) ? $notice->type : 'info';
				[ $icon_class, $type_label ] = $types[ $type ];
				?>
				<tr class="adpresso-notice-row" data-slug="<?php echo esc_attr( $notice->slug ); ?>">
					<td class="adpresso-col-type is-<?php echo esc_attr( $type ); ?>">
						<span class="dashicons <?php echo esc_attr( $icon_class ); ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html( $type_label ); ?></span>
					</td>
					<td class="adpresso-col-message">
						<?php echo wp_kses_post( $notice->message ); ?>
						<?php if ( ! empty( $notice->link ) ) : ?>
							<a href="<?php echo esc_url( $notice->link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'adpresso' ); ?></a>
						<?php endif; ?>
					</td>
					<td class="adpresso-col-date">
						<?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $notice->created_at ) ) ); ?>
					</td>
					<td class="adpresso-col-actions">
						<?php if ( $notice->dismissible ) : ?>
							<button
								type="button"
								class="adpresso-btn adpresso-btn-action adpresso-color-inactive adpresso-dismiss-button"
								data-slug="<?php echo esc_attr( $notice->slug ); ?>"
							>
								<?php esc_html_e( 'Dismiss', 'adpresso' ); ?>
							</button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php
		echo '</div>';
	}
}
