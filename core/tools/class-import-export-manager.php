<?php

namespace AdPresso\Core\Tools;

use AdPresso\Core\Tools\Exporters\JSONExporter;
use AdPresso\Core\Tools\Importers\A2BlockConverter;
use AdPresso\Core\Tools\Importers\AbstractImporter;
use AdPresso\Core\Tools\Importers\AdvancedAdsImporter;
use AdPresso\Core\Tools\Importers\NativeJSONImporter;
use AdPresso\Infrastructure\Params;
use AdPresso\Notifications\NotificationManager;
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
			AdvancedAdsImporter::class,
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
					<div class="adpresso-export-toggles">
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
			<p><?php esc_html_e( 'Restore your AdPresso data from a JSON backup file.', 'adpresso' ); ?></p>
			<?php
			foreach ( $this->importers as $importer ) {
				// Only show native importers here.
				if ( ! $importer->is_migration() ) {
					$this->render_single_importer_form( $importer );
				}
			}
			?>
		</div>
		<?php
	}

	/**
	 * Renders the Migration UI for third-party plugins.
	 */
	public function render_migration_ui(): void {
		?>
		<div class="adpresso-tools-section adpresso-tools-section--inline-submit">
			<p><?php esc_html_e( 'Switching from another ad manager? Seamlessly migrate your existing ads, groups, and placements to AdPresso.', 'adpresso' ); ?></p>
			<?php
			$migration_found = false;
			foreach ( $this->importers as $importer ) {
				if ( $importer->is_migration() && $importer->is_detected() ) {
					$this->render_single_importer_form( $importer );
					$migration_found = true;
				}
			}

			if ( ! $migration_found ) {
				echo '<div style="margin: 20px 0;" class="adpresso-notification-box adpresso-warning"><em>' . esc_html__( 'No migration tools are currently active or no third-party plugins were detected.', 'adpresso' ) . '</em></div>';
			}

			$this->render_a2_block_conversion();
			?>
		</div>
		<?php
	}

	/**
	 * Renders the conversion of saved Advanced Ads blocks, once anything was imported from Advanced Ads.
	 *
	 * @return void
	 */
	private function render_a2_block_conversion(): void {
		if ( ! get_option( 'adpresso_a2_ad_map' ) && ! get_option( 'adpresso_a2_group_map' ) && ! get_option( 'adpresso_a2_placement_map' ) ) {
			return;
		}

		$scan = ( new A2BlockConverter() )->scan();
		?>
		<div class="adpresso-tools-form-wrapper" style="margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid #ddd;">
			<form method="POST">
				<input type="hidden" name="adpresso_action" value="convert_a2_blocks"/>
				<?php wp_nonce_field( 'adpresso_convert_a2_blocks', 'adpresso_convert_a2_blocks_nonce' ); ?>
				<h2 style="font-size:1.6em;"><?php esc_html_e( 'Advanced Ads blocks', 'adpresso' ); ?></h2>
				<p><?php esc_html_e( 'AdPresso already renders the blocks Advanced Ads saved in your content. Converting them turns them into AdPresso blocks, so you can edit them in the block editor and the content no longer depends on the import.', 'adpresso' ); ?></p>
				<p><strong>
				<?php
				printf(
					/* translators: 1: number of blocks, 2: number of posts/templates, 3: number of block widgets. */
					esc_html__( 'Found %1$d convertible blocks in %2$d posts or templates and %3$d widgets.', 'adpresso' ),
					(int) $scan['convertible'],
					(int) $scan['posts'],
					(int) $scan['widgets']
				);
				?>
				</strong>
				<?php
				if ( $scan['unmapped'] > 0 ) {
					echo ' ' . esc_html(
						sprintf(
							/* translators: %d: number of blocks whose ad, group or placement was not imported. */
							_n( '%d block points to an item that was not imported and stays as it is.', '%d blocks point to items that were not imported and stay as they are.', (int) $scan['unmapped'], 'adpresso' ),
							(int) $scan['unmapped']
						)
					);
				}
				?>
				</p>
				<?php if ( $scan['convertible'] > 0 ) : ?>
					<p class="description"><?php esc_html_e( 'A revision of every changed post is kept, block widgets are backed up once. Placements keep the layout set in the placement itself, the alignment and size of a block are not carried over to them.', 'adpresso' ); ?></p>
					<?php submit_button( __( 'Convert blocks', 'adpresso' ), 'adpresso-btn adpresso-btn-action adpresso-color-accent', 'submit', true ); ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Helper method to render the form wrapper for a single importer.
	 */
	private function render_single_importer_form( AbstractImporter $importer ): void {
		?>
		<div class="adpresso-tools-form-wrapper" style="margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid #ddd;">
			<form method="POST" enctype="multipart/form-data">
				<input type="hidden" name="adpresso_action" value="import_data"/>
				<input type="hidden" name="adpresso_importer_id" value="<?php echo esc_attr( $importer->get_id() ); ?>"/>

				<?php wp_nonce_field( 'adpresso_import_nonce', 'adpresso_import_nonce_field' ); ?>
				<h2 style="font-size:1.6em;"><?php echo esc_html($importer->get_title()); ?></h2>
				<p><?php
					/* translators: %s: name of the third-party plugin being imported from, wrapped in <strong> tags. */
					echo sprintf( esc_html__( 'Import data directly from your existing %s installation.', 'adpresso' ), '<strong>' . esc_html( $importer->get_title() ) . '</strong>' );
				?></p>

				<?php $importer->render_form(); ?>

				<?php
				$button_text = $importer->is_migration() ? __( 'Start Migration', 'adpresso' ) : __( 'Start Import', 'adpresso' );
				submit_button( $button_text, 'adpresso-btn adpresso-btn-action adpresso-color-accent', 'submit', true,
					[
//						'data-adpresso-action' => 'start-import',
					] );
				?>
			</form>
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
				<!--				<th>--><?php //esc_html_e( 'Actions', 'adpresso' ); ?><!--</th>-->
			</tr>
			</thead>
			<tbody>
			<?php foreach ( $history as $log_entry ) : ?>
				<tr>
					<td><?php echo esc_html( $log_entry->imported_at ); ?></td>
					<td><?php echo esc_html( $log_entry->summary_message ); ?></td>
					<td><?php echo esc_html( $log_entry->importer_id ); ?></td>
					<td><?php echo esc_html( get_user_by( 'id', $log_entry->user_id )->display_name ?? 'N/A' ); ?></td>
					<!--					<td>-->
					<!--						--><?php //if ( $log_entry->status === 'active' ) : ?>
					<!--							--><?php
					//							// Link for the rollback action.
					//							$rollback_url = wp_nonce_url(
					//								admin_url( 'admin-post.php?action=adpresso_rollback_import&session_key=' . $log_entry->session_key ),
					//								'adpresso_rollback_' . $log_entry->session_key
					//							);
					//							?>
					<!--							<a href="--><?php //echo esc_url( $rollback_url ); ?><!--" class="button button-link-delete">-->
					<!--								--><?php //esc_html_e( 'Rollback', 'adpresso' ); ?>
					<!--							</a>-->
					<!--						--><?php //else: ?>
					<!--							<em>--><?php //esc_html_e( 'Rolled Back', 'adpresso' ); ?><!--</em>-->
					<!--						--><?php //endif; ?>
					<!--					</td>-->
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

		if ( ! current_user_can( adpresso_get_capability( 'use_tools' ) ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to perform this action.', 'adpresso' ) );
		}

		if ( $action === 'export_data' ) {
			if ( ! isset( $_POST['adpresso_export_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adpresso_export_nonce_field'] ) ), 'adpresso_export_nonce' ) ) {
				wp_die( 'Security check failed.' );
			}

			$content_to_export = [];
			if ( isset( $_POST['export_content'] ) && is_array( $_POST['export_content'] ) ) {
				$selected_items    = array_filter( wp_unslash( $_POST['export_content'] ) );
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

		if ( 'convert_a2_blocks' === $action ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adpresso_convert_a2_blocks_nonce'] ?? '' ) ), 'adpresso_convert_a2_blocks' ) ) {
				wp_die( 'Security check failed.' );
			}

			$result  = ( new A2BlockConverter() )->convert();
			$message = sprintf(
				/* translators: 1: number of converted blocks, 2: number of posts/templates, 3: number of block widgets. */
				__( 'Converted %1$d Advanced Ads blocks in %2$d posts or templates and %3$d widgets.', 'adpresso' ),
				$result['converted'],
				$result['posts'],
				$result['widgets']
			);
			if ( $result['remaining'] > 0 ) {
				/* translators: %d: number of posts still to convert. */
				$message .= ' ' . sprintf( __( '%d more posts are left, run the conversion again.', 'adpresso' ), $result['remaining'] );
			}
			set_transient(
				'adpresso_import_messages',
				[
					[
						'type'    => 'success',
						'message' => $message,
					],
				],
				60
			);
			// Shown once on the tools page (transient above), the last result is kept in the Notification Center.
			NotificationManager::get()->register(
				'a2-block-conversion',
				$message,
				[
					'type'     => 'success',
					'location' => 'dashboard',
				]
			);

			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools&tab=migration' ) );
			exit;
		}

		if ( $action === 'import_data' ) {
			if ( ! isset( $_POST['adpresso_import_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['adpresso_import_nonce_field'] ) ), 'adpresso_import_nonce' ) ) {
				wp_die( 'Security check failed.' );
			}

			$importer_id = Params::post()->getKey( 'adpresso_importer_id' );
			$importer    = $this->importers[ $importer_id ] ?? null;
			if ( $importer ) {
				$messages = $importer->import();
				set_transient( 'adpresso_import_messages', $messages, 60 );

				// Shown once on the tools page (transient above). The last result per message is kept in the
				// Notification Center; a fixed slug replaces it instead of adding one notice per import.
				foreach ( $messages as $index => $message ) {
					$slug = ! empty( $message['slug'] ) ? $message['slug'] : 'import-notice-' . $index;

					NotificationManager::get()->register(
						$importer->get_id() . '-' . $slug,
						$message['message'],
						[
							'type'     => $message['type'] ?? 'info',
							'location' => 'dashboard',
						]
					);
				}
			} else {
				set_transient( 'adpresso_import_messages', [ [ 'type' => 'error', 'message' => __( 'Selected importer not found or inactive.', 'adpresso' ) ] ], 60 );
			}

			// Redirect back to the importer's own tab to prevent form re-submission.
			$tab = $importer && $importer->is_migration() ? '&tab=migration' : '';
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools' . $tab ) );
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
