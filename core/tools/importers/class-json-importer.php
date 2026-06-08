<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the import of AdPresso's native JSON export files.
 */
class NativeJSONImporter extends AbstractImporter {

	/**
	 * A map of old post-IDs from the import file to the new post-IDs created on this site.
	 * Format: [ 'ads' => [old_id => new_id], 'groups' => [...], 'placements' => [...] ]
	 * @var array
	 */
	private array $id_map = [ 'ads' => [], 'groups' => [], 'placements' => [] ];

	/**
	 * A flag to determine if existing posts should be updated.
	 * @var bool
	 */
	private bool $update_existing = false;

	/**
	 * The unique identifier for this importer.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'adpresso_json';
	}

	public function is_migration(): bool {
		return false;
	}

	/**
	 * The display title of the importer.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AdPresso JSON File', 'adpresso' );
	}

	/**
	 * Native Importers are always detected, as they are built-in.
	 *
	 * @return bool
	 */
	public function is_detected(): bool {
		return true;
	}

	/**
	 * Renders the specific form fields for this importer's options.
	 *
	 * @return void
	 */
	public function render_form(): void {
		?>
		<p><?php esc_html_e( 'Import Ads, Groups, and Placements from an AdPresso JSON export file.', 'adpresso' ); ?></p>
		<p>
			<label for="adpresso-import-file"><?php esc_html_e( 'Choose a JSON file to upload:', 'adpresso' ); ?></label>
			<input type="file" id="adpresso-import-file" name="adpresso_import_file" accept=".json,application/json" required>
		</p>
		<div class="adpresso-import-toggles">
			<?php
			$id              = 'adpresso-import-update-existing';
			$name            = 'adpresso_import_update_existing';
			$label           = __( 'Update existing items if an item with the same slug/name is found in the database.', 'adpresso' );
			$value           = 0;
			$desc            = __( 'If unchecked, new items will always be created with new IDs.', 'adpresso' );
			$link            = '';
			$highlighted     = false;
			$disabled        = false;
			$premium         = false;
			$section_premium = false;

			require ADPRESSO_ABSPATH . 'views/admin/fields/toggle.php';
			?>
		</div>
		<?php
	}

	/**
	 * Executes the main import logic.
	 *
	 * @return array
	 */
	public function import(): array {
		$params_post  = Params::post();
		$params_files = Params::files();

		if ( ! wp_verify_nonce( $params_post->getString( 'adpresso_import_nonce_field' ), 'adpresso_import_nonce' ) ) {
			return [
				[
					'type'    => 'error',
					'message' => __( 'Security check failed. Please try again.', 'adpresso' ),
					'slug'    => 'import_error_security',
				]
			];
		}

		$file = $params_files->getFile( 'adpresso_import_file' );

		if ( ! $file ) {
			return [
				[
					'type'    => 'error',
					'message' => __( 'File upload failed, no file selected, or the file was not a valid upload.', 'adpresso' ),
					'slug'    => 'import_error_no_file',
				]
			];
		}

		if ( strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) !== 'json' ) {
			return [
				[
					'type'    => 'error',
					'message' => __( 'Invalid file type. Please upload a .json file.', 'adpresso' ),
					'slug'    => 'import_error_invalid_type',
				]
			];
		}

		$content = file_get_contents( $file['tmp_name'] );
		$data    = json_decode( $content, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) ) {
			return [
				[
					'type'    => 'error',
					'message' => __( 'Invalid JSON file or file could not be read.', 'adpresso' ),
					'slug'    => 'import_error_invalid_json',
				]
			];
		}

		$this->update_existing = $params_post->getBool( 'adpresso_import_update_existing' );
		$this->session_key     = $this->generate_session_key();
		$this->id_map          = [ 'ads' => [], 'groups' => [], 'placements' => [] ];
		$counts                = [ 'ads' => 0, 'groups' => 0, 'placements' => 0, 'settings' => 0 ];

		// Import Process in correct order
		if ( ! empty( $data['ads'] ) ) {
			$this->import_ads( $data['ads'] );
			$counts['ads'] = count( $this->id_map['ads'] );
		}
		if ( ! empty( $data['groups'] ) ) {
			$this->import_groups( $data['groups'] );
			$counts['groups'] = count( $this->id_map['groups'] );
		}
		if ( ! empty( $data['placements'] ) ) {
			$this->import_placements( $data['placements'] );
			$counts['placements'] = count( $this->id_map['placements'] );
		}
		if ( ! empty( $data['settings'] ) ) {
			$this->import_settings( $data['settings'] );
			$counts['settings'] = count( $data['settings'] );
		}

		if ( array_sum( $counts ) > 0 ) {
			$summary = sprintf(
			/* translators: %1$d is the number of processed ads, %2$d the number of processed groups, %3$d the number of processed placements and %4$d the number of processed settings. */
				__( 'Import successful. Processed: %1$d Ads, %2$d Groups, %3$d Placements, %4$d Setting groups. Please check your conditions (authors, posts, categories), as WordPress IDs may vary between different websites. ', 'adpresso' ),
				$counts['ads'],
				$counts['groups'],
				$counts['placements'],
				$counts['settings']
			);

			$this->log_import_session( $summary );

			return [
				[
					'type'    => 'success',
					'message' => $summary,
					'slug'    => 'import_summary',
				]
			];
		}

		return [
			[
				'type'    => 'warning',
				'message' => __( 'Nothing was imported. The file might be empty or contain no valid data.', 'adpresso' ),
				'slug'    => 'import_skipped_empty',
			]
		];
	}

	/**
	 * Writes the import in the protocol table.
	 *
	 * @param string $summary_message The summary message.
	 *
	 * @return void
	 */
	private function log_import_session( string $summary_message ): void {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';

		$wpdb->insert(
			$log_table,
			[
				'session_key'     => $this->session_key,
				'importer_id'     => $this->get_id(),
				'user_id'         => get_current_user_id(),
				'summary_message' => $summary_message,
				'status'          => 'active',
				'imported_at'     => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%d', '%s', '%s', '%s' ]
		);
	}

	/**
	 * Generic entity importer.
	 *
	 * @param array  $entity_data
	 * @param string $post_type
	 *
	 * @return int
	 */
	private function import_entity( array $entity_data, string $post_type ): int {
		$old_id    = $entity_data['id'] ?? 0;
		$post_id   = 0;
		$is_update = false;

		// We check the post slug to map existing entities.
		$post_slug = $entity_data['post_name'] ?? '';
		if ( $this->update_existing && ! empty( $post_slug ) ) {
			$existing_posts = get_posts( [
				'name'           => $post_slug,
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			] );

			if ( ! empty( $existing_posts ) ) {
				$post_id   = $existing_posts[0];
				$is_update = true;
			}
		}

		$post_args = [
			'post_title'   => $entity_data['title'] ?? '',
			'post_content' => $entity_data['content'] ?? '',
			'post_status'  => $entity_data['status'] ?? 'draft',
			'post_name'    => $entity_data['post_name'] ?? '',
			'post_type'    => $post_type,
		];

		if ( $is_update ) {
			$post_args['ID'] = $post_id;
			wp_update_post( $post_args );
		} else {
			$post_id = wp_insert_post( $post_args );
			if ( $post_id > 0 ) {
				$this->add_session_key( $post_id, $this->session_key );
			}
		}

		if ( $post_id > 0 && $old_id > 0 ) {
			// Map old ID to new/existing ID
			$map_key = null;
			switch ( $post_type ) {
				case Constants::POST_TYPE_AD:
					$map_key = 'ads';
					break;
				case Constants::POST_TYPE_GROUP:
					$map_key = 'groups';
					break;
				case Constants::POST_TYPE_PLACEMENT:
					$map_key = 'placements';
					break;
			}

			if ( $map_key ) {
				$this->id_map[ $map_key ][ $old_id ] = $post_id;
			}
		}

		return $post_id;
	}

	/**
	 * Import ad data from the JSON file.
	 *
	 * @param array $ads_data
	 *
	 * @return void
	 */
	private function import_ads( array $ads_data ): void {
		foreach ( $ads_data as $ad_data ) {
			$post_id = $this->import_entity( $ad_data, Constants::POST_TYPE_AD );
			if ( $post_id > 0 && ! empty( $ad_data['meta_data'] ) ) {
				foreach ( $ad_data['meta_data'] as $meta_key => $meta_value ) {
					if ( str_starts_with( $meta_key, Constants::META_PREFIX ) ) {
						// Special handling for media IDs: try to remap by URL.
						if ( $meta_key === Constants::META_PREFIX . 'image_id' ) {
							$url = $ad_data['meta_data'][ $meta_key . '_url' ] ?? '';
							if ( ! empty( $url ) ) {
								$new_attachment_id = attachment_url_to_postid( $url );
								if ( $new_attachment_id ) {
									$meta_value = $new_attachment_id;
								}
							}
						}

						update_post_meta( $post_id, $meta_key, $meta_value );
					}
				}
			}
		}
	}

	/**
	 * Import group data from the JSON file.
	 *
	 * @param array $groups_data
	 *
	 * @return void
	 */
	private function import_groups( array $groups_data ): void {
		foreach ( $groups_data as $group_data ) {
			$post_id = $this->import_entity( $group_data, Constants::POST_TYPE_GROUP );
			if ( $post_id > 0 && ! empty( $group_data['meta_data'] ) ) {
				foreach ( $group_data['meta_data'] as $meta_key => $meta_value ) {
					if ( str_starts_with( $meta_key, Constants::META_PREFIX ) ) {
						// Remap ad IDs within the group
						if ( $meta_key === Constants::META_PREFIX . 'ads_with_weights' && is_array( $meta_value ) ) {
							$remapped_ads = [];
							foreach ( $meta_value as $old_ad_id => $weight ) {
								$new_ad_id = $this->id_map['ads'][ $old_ad_id ] ?? 0;
								if ( $new_ad_id ) {
									$remapped_ads[ $new_ad_id ] = $weight;
								}
							}
							$meta_value = $remapped_ads;
						}
						update_post_meta( $post_id, $meta_key, $meta_value );
					}
				}
			}
		}
	}

	/**
	 * Import placement data from the JSON file.
	 *
	 * @param array $placements_data
	 *
	 * @return void
	 */
	private function import_placements( array $placements_data ): void {
		foreach ( $placements_data as $placement_data ) {
			$post_id = $this->import_entity( $placement_data, Constants::POST_TYPE_PLACEMENT );
			if ( $post_id > 0 && ! empty( $placement_data['meta_data'] ) ) {
				foreach ( $placement_data['meta_data'] as $meta_key => $meta_value ) {
					if ( str_starts_with( $meta_key, Constants::META_PREFIX ) ) {
						// Don't save the placement item type in the DB.
						if ( $meta_key === Constants::META_PREFIX . 'placement_item_type' ) {
							continue;
						}
						// Remap the assigned item ID.
						if ( $meta_key === Constants::META_PREFIX . 'placement_item_id' ) {
							$item_type   = $placement_data['meta_data'][ Constants::META_PREFIX . 'placement_item_type' ] ?? '';
							$old_item_id = (int) $meta_value;
							if ( $item_type === 'ad' ) {
								$meta_value = $this->id_map['ads'][ $old_item_id ] ?? 0;
							} elseif ( $item_type === 'group' ) {
								$meta_value = $this->id_map['groups'][ $old_item_id ] ?? 0;
							}
						}
						update_post_meta( $post_id, $meta_key, $meta_value );
					}
				}
			}
		}
	}

	/**
	 * Import plugin settings from the JSON file.
	 *
	 * @param array $settings_data
	 *
	 * @return void
	 */
	private function import_settings( array $settings_data ): void {
		foreach ( $settings_data as $option_name => $option_value ) {
			if ( str_starts_with( $option_name, Constants::META_PREFIX . 'settings_' ) ) {
				update_option( $option_name, $option_value );
			}
		}
	}
}
