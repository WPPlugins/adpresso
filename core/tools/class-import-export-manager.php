<?php

namespace AdPresso\Core\Tools;

use AdPresso\Core\Tools\Exporters\JSONExporter;
use AdPresso\Core\Tools\Importers\AbstractImporter;
use AdPresso\Core\Tools\Importers\NativeJSONImporter;
use AdPresso\Infrastructure\Params;
use AdPresso\RuntimeDebugger;
use AdPresso\Tools\ImportRollback;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the UI and processing for all import and export functionality.
 * This class is the main controller for the "Tools" admin screen.
 */
class ImportExportManager {

	/** @var array Holds instances of registered importer classes. */
	private array $importers = [];

	/**
	 * Registers hooks and initializes the manager.
	 *
	 * @return void
	 */
	public function hooks(): void {
		// This action processes form submissions from the Tools page (e.g., when "Start Import" is clicked).
		add_action( 'admin_init', [ $this, 'process_actions' ] );
		add_action( 'admin_notices', [ $this, 'clear_frontend_cache_on_success' ] );

		$this->register_importers();
	}

	/**
	 * Discovers and registers all available importer classes.
	 * This makes the system extensible for third-party importers.
	 *
	 * @return void
	 */
	private function register_importers(): void {
		$core_importers = [
			NativeJSONImporter::class,
		];

		// Allow third-party plugins to add their own importer classes.
		$all_importer_classes = apply_filters( 'adpresso_importer_classes', $core_importers );

		foreach ( $all_importer_classes as $importer_class ) {
			if ( class_exists( $importer_class ) && is_subclass_of( $importer_class, AbstractImporter::class ) ) {
				$importer                               = new $importer_class();
				$this->importers[ $importer->get_id() ] = $importer;
			} else {
				RuntimeDebugger::add_doing_it_wrong_entry(
					sprintf( 'Importer %s was incorrectly implemented.', esc_html( $importer_class ) )
				);
			}
		}
	}

	/**
	 * Renders the export UI for the Tools page.
	 * This method is called by the `Tools` screen class.
	 *
	 * @return void
	 */
	public function render_export_ui(): void {
		$export_options = [
			'ads'        => __( 'Ads', 'adpresso' ),
			'groups'     => __( 'Groups', 'adpresso' ),
			'placements' => __( 'Placements', 'adpresso' ),
			'settings'   => __( 'Plugin Settings', 'adpresso' ),
		];
		?>
		<div class="adpresso-tools-section">
			<p><?php esc_html_e( 'Export your AdPresso data as a JSON file for backup or migration, or import data from a file.', 'adpresso' ); ?></p>
			<div class="adpresso-tools-form-wrapper">
				<form method="POST">
					<input type="hidden" name="adpresso_action" value="export_data"/>
					<?php wp_nonce_field( 'adpresso_export_nonce', 'adpresso_export_nonce_field' ); ?>

					<p><strong><?php esc_html_e( 'Select data to export:', 'adpresso' ); ?></strong></p>
					<div class="adpresso-export-toggles" style="margin-bottom: 20px;">
						<?php
						foreach ( $export_options as $key => $label ) {
							$id              = 'adpresso_export_' . $key;
							$name            = 'export_content[' . $key . ']';
							$value           = 1;
							$desc            = '';
							$link            = '';
							$highlighted     = false;
							$disabled        = false;
							$premium         = false;
							$section_premium = false;

							require ADPRESSO_ABSPATH . 'views/admin/fields/toggle.php';
						}
						?>
					</div>
					<?php submit_button( __( 'Download Export File', 'adpresso' ), 'adpresso-btn adpresso-btn-action adpresso-color-accent', 'submit', true,
						[
							'data-adpresso-action' => 'start-export',
						] ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the import UI for the Tools page.
	 * This method is called by the `Tools` screen class.
	 *
	 * @return void
	 */
	public function render_import_ui(): void {
		?>
		<div class="adpresso-tools-section">
			<div class="adpresso-tools-form-wrapper">
				<form method="POST" enctype="multipart/form-data">
					<input type="hidden" name="adpresso_action" value="import_data"/>
					<?php wp_nonce_field( 'adpresso_import_nonce', 'adpresso_import_nonce_field' ); ?>

					<?php
					// Get the first (and currently only) importer
					$native_importer = $this->importers['adpresso_json'] ?? null;
					if ( $native_importer ) {
						$native_importer->render_form();
					}
					?>

					<?php submit_button( __( 'Start import', 'adpresso' ), 'adpresso-btn adpresso-btn-action adpresso-color-accent', 'submit', true,
						[
							'data-adpresso-action' => 'start-import',
						] ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the import form and history table.
	 *
	 * @return void
	 */
	public function render_history_tab(): void {
		echo '<h2>' . esc_html__( 'Import History', 'adpresso' ) . '</h2>';

		$history = ImportRollback::get_import_history();

		if ( empty( $history ) ) {
			echo '<p>' . esc_html__( 'No imports have been performed yet.', 'adpresso' ) . '</p>';
			return;
		}
		?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
			<tr>
				<th><?php esc_html_e( 'Date', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'Summary', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'Importer', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'User', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'adpresso' ); ?></th>
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $history as $log_entry ) : ?>
				<tr>
					<td><?php echo esc_html( $log_entry->imported_at ); ?></td>
					<td><?php echo esc_html( $log_entry->summary_message ); ?></td>
					<td><?php echo esc_html( $log_entry->importer_id ); ?></td>
					<td><?php echo esc_html( get_user_by( 'id', $log_entry->user_id )->display_name ?? 'N/A' ); ?></td>
					<td>
						<?php if ( $log_entry->status === 'active' ) : ?>
							<?php
							// Link for the rollback action.
							$rollback_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=adpresso_rollback_import&session_key=' . $log_entry->session_key ),
								'adpresso_rollback_' . $log_entry->session_key
							);
							?>
							<a href="<?php echo esc_url( $rollback_url ); ?>" class="button button-link-delete">
								<?php esc_html_e( 'Rollback', 'adpresso' ); ?>
							</a>
						<?php else: ?>
							<em><?php esc_html_e( 'Rolled Back', 'adpresso' ); ?></em>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Processes form submissions from the Tools page on admin_init.
	 *
	 * @return void
	 */
	public function process_actions(): void {
		$action = Params::post()->getKey( 'adpresso_action' );
		if ( $action === '' ) {
			return;
		}

		if ( $action === 'export_data' ) {
			if ( ! isset( $_POST['adpresso_export_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adpresso_export_nonce_field'] ) ), 'adpresso_export_nonce' ) ) {
				wp_die( 'Security check failed.' );
			}

			$content_to_export = [];
			if ( isset( $_POST['export_content'] ) && is_array( $_POST['export_content'] ) ) {
				$selected_items = array_filter( wp_unslash( $_POST['export_content'] ) );
				$content_to_export = array_map( 'sanitize_key', array_keys( $selected_items ) );
			}

			if ( empty( $content_to_export ) ) {
				add_action( 'admin_notices', function() {
					echo '<div class="notice notice-warning"><p>' . esc_html__( 'Please select at least one content type to export.', 'adpresso' ) . '</p></div>';
				} );
				return;
			}

			$exporter = new JSONExporter();
			$exporter->set_content_to_export( $content_to_export );
			$exporter->download_export_file();
		}

		if ( $action === 'import_data' ) {
			if ( ! isset( $_POST['adpresso_import_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adpresso_import_nonce_field'] ) ), 'adpresso_import_nonce' ) ) {
				wp_die( 'Security check failed.' );
			}

			// For now, we assume it's always the native JSON importer.
			$importer = $this->importers['adpresso_json'] ?? null;
			if ( $importer ) {
				$messages = $importer->import();
				set_transient( 'adpresso_import_messages', $messages, 60 );
			}

			// Redirect to the same page to prevent form re-submission.
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools' ) );
			exit;
		}
	}

	/**
	 * Outputs a small inline script to clear the React sessionStorage cache if an import was just performed.
	 *
	 * @return void
	 */
	public function clear_frontend_cache_on_success(): void {
		// Check if we come from the import page and if the import was successful.
		$messages = get_transient( 'adpresso_import_messages' );

		if ( ! empty( $messages ) ) {
			?>
			<script type="text/javascript">
				document.addEventListener( 'DOMContentLoaded', function () {
					try {
						Object.keys( window.sessionStorage ).forEach( function ( key ) {
							// Remove every API cache.
							if ( key.indexOf( 'adpresso_api_cache_' ) === 0 ) {
								window.sessionStorage.removeItem( key );
							}
						} );
						console.log( 'AdPresso: List-Table-Cache cleared after import.' );
					} catch ( e ) {
						console.warn( 'AdPresso: Could not clear cache.', e );
					}
				} );
			</script>
			<?php
		}
	}
}
