<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;
use AdPresso\Core\Tools\Importers\ImportExportManager;
use AdPresso\Infrastructure\Params;
use AdPresso\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the "Tools" admin page which hosts the Import/Export functionality.
 */
class Tools extends Screen {

	/**
	 * Registers all necessary hooks for this screen.
	 */
	public function hooks(): void {
		// Hook to display transient admin notices after an import action.
		add_action( 'admin_notices', [ $this, 'display_import_notices' ] );
	}

	/**
	 * Get the unique ID for this screen. This will be the menu slug.
	 */
	public function get_id(): string {
		return 'adpresso-tools';
	}

	/**
	 * Get the order for the menu item.
	 */
	public function get_order(): int {
		return 50;
	}

	/**
	 * Registers the admin submenu page in the WordPress admin area.
	 */
	public function register_screen(): void {
		add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'AdPresso Tools', 'adpresso' ),
			__( 'Tools', 'adpresso' ),
			'manage_options',
			$this->get_id(),
			[ $this, 'render' ]
		);
	}

	/**
	 * Renders the complete Tools page, including tab navigation and content.
	 */
	public function render(): void {
		// Instantiate the manager that handles the logic and UI rendering for the forms.
		$import_export_manager = Plugin::get()->globals[ ImportExportManager::class ] ?? new ImportExportManager();

		$tabs = [
			'import_export' => __( 'Import & Export', 'adpresso' ),
//			'migration'     => __( 'Migration Tools', 'adpresso' ),
//			'history'       => __( 'Import History', 'adpresso' ),
		];
		// Allow add-ons to add their own tabs to the Tools page.
		$tabs        = apply_filters( 'adpresso_tools_tabs', $tabs );
		$current_tab = Params::get()->getKey( 'tab', 'import_export' );
		?>
		<div class="wrap adpresso-tools-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<nav class="nav-tab-wrapper adpresso-nav-tab-wrapper">
				<?php foreach ( $tabs as $tab_id => $tab_title ): ?>
					<?php
					$is_active = ( $tab_id === $current_tab ) ? ' nav-tab-active' : '';
					$url       = admin_url( 'admin.php?page=' . $this->get_id() . '&tab=' . $tab_id );
					?>
					<a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo esc_attr( $is_active ); ?>">
						<?php echo esc_html( $tab_title ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="adpresso-tab-content">
				<?php
				// Render the content for the active tab.
				switch ( $current_tab ) {
					case 'import_export':
						$import_export_manager->render_ui();
						break;
					case 'migration':
						// TODO: Render UI for detected migration importers (e.g., Advanced Ads)
						echo '<p>' . esc_html__( 'Migration tools for other plugins will be displayed here.', 'adpresso' ) . '</p>';
						break;
					case 'history':
						// TODO: Render the import history and rollback options
						echo '<p>' . esc_html__( 'A history of past imports with rollback options will be displayed here.', 'adpresso' ) . '</p>';
						break;
					default:
						// Allow add-ons to render their custom tab content.
						do_action( 'adpresso_tools_render_tab_' . $current_tab );
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Displays the status messages stored in a transient after an import.
	 */
	public function display_import_notices(): void {
		// Check if we are on our tools page.
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'adpresso_page_' . $this->get_id() ) {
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
}
