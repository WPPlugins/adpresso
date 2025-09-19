<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Core\Tools\Exporters\JSONExporter;
use AdPresso\Infrastructure\Params;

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
	 */
	public function hooks(): void {
		// This action processes form submissions from the Tools page (e.g., when "Start Import" is clicked).
		add_action( 'admin_init', [ $this, 'process_actions' ] );

		$this->register_importers();
	}

	/**
	 * Discovers and registers all available importer classes.
	 * This makes the system extensible for third-party importers.
	 */
	private function register_importers(): void {
		$core_importers = [
			NativeJSONImporter::class,
			// Future importers like AdvancedAdsImporter::class would be added here.
		];

		// Allow third-party plugins to add their own importer classes.
		$all_importer_classes = apply_filters( 'adpresso_importer_classes', $core_importers );

		foreach ( $all_importer_classes as $importer_class ) {
			if ( class_exists( $importer_class ) && is_subclass_of( $importer_class, AbstractImporter::class ) ) {
				$importer                               = new $importer_class();
				$this->importers[ $importer->get_id() ] = $importer;
			}
		}
	}

	/**
	 * Renders the main UI for the Tools page.
	 * This method is called by the `Tools` screen class.
	 */
	public function render_ui(): void {
		// TODO: Implement tabbed interface (Import/Export, Migration, History)
		?>
		<div class="adpresso-tools-section">
			<h3><?php esc_html_e( 'Import & Export', 'adpresso' ); ?></h3>
			<p><?php esc_html_e( 'Export your AdPresso data as a JSON file for backup or migration, or import data from a file.', 'adpresso' ); ?></p>

			<div class="adpresso-tools-form-wrapper">
				<h4><?php esc_html_e( 'Export', 'adpresso' ); ?></h4>
				<form method="POST">
					<input type="hidden" name="adpresso_action" value="export_data"/>
					<?php wp_nonce_field( 'adpresso_export_nonce', 'adpresso_export_nonce_field' ); ?>

					<p><strong><?php esc_html_e( 'Select data to export:', 'adpresso' ); ?></strong></p>
					<ul>
						<li><label><input type="checkbox" name="export_content[]" value="ads" checked> <?php esc_html_e( 'Ads', 'adpresso' ); ?></label></li>
						<li><label><input type="checkbox" name="export_content[]" value="groups" checked> <?php esc_html_e( 'Groups', 'adpresso' ); ?></label></li>
						<li><label><input type="checkbox" name="export_content[]" value="placements" checked> <?php esc_html_e( 'Placements', 'adpresso' ); ?></label></li>
						<li><label><input type="checkbox" name="export_content[]" value="settings" checked> <?php esc_html_e( 'Plugin Settings', 'adpresso' ); ?></label></li>
					</ul>

					<?php submit_button( __( 'Download Export File', 'adpresso' ) ); ?>
				</form>
			</div>

			<hr>

			<div class="adpresso-tools-form-wrapper">
				<h4><?php esc_html_e( 'Import', 'adpresso' ); ?></h4>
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

					<?php submit_button( __( 'Start Import', 'adpresso' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Processes form submissions from the Tools page on admin_init.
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

			$content_to_export = isset( $_POST['export_content'] ) && is_array( $_POST['export_content'] )
				? array_map( 'sanitize_key', $_POST['export_content'] )
				: [];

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
}
