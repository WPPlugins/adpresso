<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Core\Tools\ImportExportManager;
use AdPresso\Infrastructure\Params;
use AdPresso\Plugin;
use AdPresso\Tools\ImportRollback;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the "Tools" admin page which hosts the Import/Export functionality.
 */
class Tools extends Screen {

	/**
	 * Registers all necessary hooks for this screen.
	 */
	public function hooks(): void {
		parent::hooks();
		// Hook to display transient admin notices after an import action.
		add_action( 'admin_notices', [ $this, 'display_import_notices' ] );
		add_action( 'admin_post_adpresso_rollback_import', [ ImportRollback::class, 'handle_rollback_action' ] );
	}

	/**
	 * Get the unique ID for this screen. This will be the menu slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'adpresso-tools';
	}

	/**
	 * Get the order for the menu item.
	 *
	 * @return int
	 */
	public function get_order(): int {
		return 50;
	}

	/**
	 * Registers the admin submenu page in the WordPress admin area.
	 *
	 * @return void
	 */
	public function register_screen(): void {
		$this->hook = add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'AdPresso Tools', 'adpresso' ),
			__( 'Tools', 'adpresso' ),
			adpresso_get_capability( 'use_tools' ),
			$this->get_id(),
			[ $this, 'render' ]
		);
	}

	/**
	 * Renders the complete Tools page, including tab navigation and content.
	 *
	 * @return void
	 */
	public function render(): void {
		// Instantiate the manager that handles the logic and UI rendering for the forms.
		$import_export_manager = Plugin::get()->globals[ ImportExportManager::class ] ?? new ImportExportManager();
		$tabs                  = [
			'import'    => __( 'Import', 'adpresso' ),
			'export'    => __( 'Export', 'adpresso' ),
			'migration' => __( 'Migration Tools', 'adpresso' ),
			'history'       => __( 'Import History', 'adpresso' ),
		];
		// Allow add-ons to add their own tabs to the Tools page.
		$tabs        = apply_filters( 'adpresso_tools_tabs', $tabs );
		$current_tab = Params::get()->getKey( 'tab', 'import' );
		$logo_url    = ADPRESSO_BASE_URL . 'admin/assets/img/adpresso-logo.svg';
		echo '<div class="adpresso-app-container" data-logo-url="' . esc_url( $logo_url ) . '"></div>';

		echo '<div class="adpresso-container-wrap wrap"><h2 class="hidden">AdPresso</h2>';

		// Not an h1/h2: WP moves admin notices after the first .wrap h1/h2 (the hidden h2 stays that anchor).
		printf(
			'<div class="screen-reader-text" role="heading" aria-level="1">%s</div>',
			/* translators: %s: tools tab title */
			esc_html( sprintf( __( 'AdPresso Tools: %s', 'adpresso' ), $tabs[ $current_tab ] ?? __( 'Tools', 'adpresso' ) ) )
		);

		?>

		<nav class="adpresso-tab-navigation adpresso-settings-nav">
			<div class="adpresso-tab-item adpresso-settings-arrow">
				<a href="#" onclick="
								const tab = window.AdPresso?.last_tab || 'ads';
     							window.location.href = 'admin.php?page=adpresso-list-tables&tab=' + tab;
     							return false;"
				   title="<?php echo esc_html__( 'Back to the list view', 'adpresso' ); ?>">
					<svg width="26" height="26" viewBox="0 0 26 26" fill="none" stroke="currentColor">
						<path d="M16.5 3L6.5 13L16.5 23" stroke-width="4" stroke-linecap="square" stroke-linejoin="miter"></path>
					</svg>
				</a>
			</div>
			<div class="adpresso-tab-item adpresso-settings-heading">
				<span class="adpresso-tab-label">
					<?php echo esc_html__( 'Tools', 'adpresso' ); ?>
				</span>
			</div>
			<?php foreach ( $tabs as $tab_id => $tab_title ): ?>
				<?php
				$is_active = ( $tab_id === $current_tab ) ? 'is-active' : '';
				$url       = admin_url( 'admin.php?page=' . $this->get_id() . '&tab=' . $tab_id );
				?>
				<a class="adpresso-tab-item <?php echo esc_attr( $is_active ); ?>" href="<?php echo esc_url( $url ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
					<span class="adpresso-tab-label">
					<?php echo esc_html( $tab_title ); ?>
					</span>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="adpresso-tab-content">
			<?php
			// Render the content for the active tab.
			switch ( $current_tab ) {
				case 'import':
					$import_export_manager->render_import_ui();
					break;
				case 'export':
					$import_export_manager->render_export_ui();
					break;
				case 'migration':
					$import_export_manager->render_migration_ui();
					break;
				case 'history':
					$import_export_manager->render_history_tab();
					echo '<p>' . esc_html__( 'A history of past imports with rollback options will be displayed here.', 'adpresso' ) . '</p>';
					break;
				default:
					// Allow add-ons to render their custom tab content.
					do_action( 'adpresso_tools_render_tab_' . $current_tab );
					break;
			}
			?>
		</div>
		<?php
	}

	/**
	 * Displays the status messages stored in a transient after an import.
	 *
	 * @return void
	 */
	public function display_import_notices(): void {
		// Check if we are on our tools page.
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'admin_page_' . $this->get_id() ) {
			return;
		}

		$messages = get_transient( 'adpresso_import_messages' );

		if ( false !== $messages && is_array( $messages ) ) {
			foreach ( $messages as $message ) {
				$type = $message['type'] ?? 'info';
				$text = $message['message'] ?? '';
				if ( $text ) {
					printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $text ) );
				}
			}
			// Delete the transient so the messages don't show up again on refresh.
			delete_transient( 'adpresso_import_messages' );
		}
	}

	/**
	 * Enqueues scripts and styles for the Tools page.
	 *
	 * @param WP_Screen|null $current_screen The current WordPress screen object.
	 *
	 * @return void
	 */
	public function enqueue_assets( ?WP_Screen $current_screen = null ): void {
		if ( ! $current_screen ) {
			return;
		}

		/* @var Assets $assets_manager */
		$assets_manager = Plugin::get()->globals[ Assets::class ] ?? null;
		if ( ! $assets_manager ) {
			return;
		}

		if ( $current_screen->id === $this->hook ) {
			$assets_manager->enqueue_script( 'header' );
			$assets_manager->enqueue_style( 'header' );
			wp_set_script_translations( 'adpresso-header', 'adpresso' );
		}
	}
}
