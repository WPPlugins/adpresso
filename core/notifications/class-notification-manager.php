<?php

namespace AdPresso\Notifications;

use AdPresso\Constants;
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
		add_action( 'wp_ajax_adpresso_dismiss_notification', [ $this, 'ajax_dismiss_notification' ] );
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
			'user_id'     => get_current_user_id(),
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

		foreach ( $all_wp_notices as $notice ) {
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
					'<button type="button" class="notice-dismiss adpresso-dismiss-button" data-slug="%s" data-nonce="%s">
                        <span class="screen-reader-text">%s</span>
                    </button>',
					esc_attr( $notice->slug ),
					esc_attr( wp_create_nonce( 'adpresso-dismiss-' . $notice->slug ) ),
					esc_html__( 'Dismiss this notice', 'adpresso' )
				) : ''
			);
		}
	}

	/**
	 * Enqueue the JS for the reactive flyouts AND the dismiss handler.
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

		$handle = 'adpresso-notifications';
		wp_enqueue_script(
			$handle,
			ADPRESSO_BASE_URL . 'admin/assets/src/notifications.js',
			[ 'adpresso-core-events', 'wp-a11y' ], ADPRESSO_VERSION, true
		);

		wp_localize_script( $handle, 'adpressoInitialNotices', $this->reactive_notices );
		// Give the data for the AJAX dismiss handler.
		wp_localize_script( $handle, 'adpressoNoticeConfig', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'action'   => 'adpresso_dismiss_notification',
		] );
	}

	/**
	 * AJAX callback to dismiss a persistent notice.
	 */
	public function ajax_dismiss_notification(): void {
		$slug  = Params::post()->getKey( 'slug' );
		$nonce = Params::post()->getString( 'nonce' );

		if ( ! $slug || ! wp_verify_nonce( $nonce, 'adpresso-dismiss-' . $slug ) ) {
			wp_send_json_error( 'Security check failed.' );
		}

		Notification_Center::get()->dismiss( $slug, get_current_user_id(), '9999-12-31 23:59:59' );

		wp_send_json_success( 'Notice dismissed.' );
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
		add_submenu_page(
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

		echo '<div class="wrap adpresso-notification-center">';
		echo '<h1>' . esc_html__( 'AdPresso Notification Center', 'adpresso' ) . '</h1>';

		if ( empty( $all_notices ) ) {
			echo '<p>' . esc_html__( 'You have no active notifications. All clear!', 'adpresso' ) . '</p>';
			echo '</div>';
			return;
		}

		?>
		<table class="wp-list-table widefat striped adpresso-notifications-table">
			<thead>
			<tr>
				<th scope="col" class="adpresso-col-type"><?php esc_html_e( 'Type', 'adpresso' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Message', 'adpresso' ); ?></th>
				<th scope="col" class="adpresso-col-date"><?php esc_html_e( 'Date', 'adpresso' ); ?></th>
				<th scope="col" class="adpresso-col-actions"><?php esc_html_e( 'Actions', 'adpresso' ); ?></th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $all_notices as $notice ) : ?>
				<?php
				$icon_class = 'dashicons-info-outline';
				$type_class = 'is-info';
				$type_label = __( 'Info', 'adpresso' );
				switch ( $notice->type ) {
					case 'success':
						$icon_class = 'dashicons-yes-alt';
						$type_class = 'is-success';
						$type_label = __( 'Success', 'adpresso' );
						break;
					case 'warning':
						$icon_class = 'dashicons-warning';
						$type_class = 'is-warning';
						$type_label = __( 'Warning', 'adpresso' );
						break;
					case 'error':
						$icon_class = 'dashicons-dismiss';
						$type_class = 'is-error';
						$type_label = __( 'Error', 'adpresso' );
						break;
				}
				?>
				<tr class="adpresso-notice-row" data-slug="<?php echo esc_attr( $notice->slug ); ?>">
					<td class="adpresso-col-type <?php echo esc_attr( $type_class ); ?>">
						<span class="dashicons <?php echo esc_attr( $icon_class ); ?>" title="<?php echo esc_attr( $notice->type ); ?>" aria-hidden="true"></span>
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
								class="adpresso-btn-link adpresso-dismiss-button"
								data-slug="<?php echo esc_attr( $notice->slug ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'adpresso-dismiss-' . $notice->slug ) ); ?>"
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
