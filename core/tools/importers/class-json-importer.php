<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Admin\AuthorGuard;
use AdPresso\Constants;
use AdPresso\Fields\AbstractFieldRegistry;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Fields\GroupFieldRegistry;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the import of AdPresso's native JSON export files.
 */
class NativeJSONImporter extends AbstractImporter {

	/** Source-site bookkeeping / exporter helper keys that must never be written. */
	private const SKIPPED_META_KEYS = [
		Constants::META_PREFIX . 'import_session_key',
		Constants::META_PREFIX . 'image_id_url',
	];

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

	/** @var int Updated entries whose author outranked the importing user and were reassigned to them. */
	private int $reassigned_count = 0;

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

		foreach ( [ 'ads', 'groups', 'placements', 'settings' ] as $section ) {
			if ( isset( $data[ $section ] ) && ! is_array( $data[ $section ] ) ) {
				return [
					[
						'type'    => 'error',
						'message' => __( 'Invalid import file: the data structure is not an AdPresso export.', 'adpresso' ),
						'slug'    => 'import_error_invalid_structure',
					],
				];
			}
		}

		$this->update_existing = $params_post->getBool( 'adpresso_import_update_existing' );
		$result                = $this->import_from_array( $data );

		if ( array_sum( $result['counts'] ) > 0 ) {
			return [
				[
					'type'    => 'success',
					'message' => $result['summary'],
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
	 * Imports an already-decoded export payload.
	 *
	 * @param array $data Decoded payload, same shape JSONExporter produces.
	 *
	 * @return array{counts: array{ads: int, groups: int, placements: int, settings: int}, summary: string}
	 */
	public function import_from_array( array $data ): array {
		if ( empty( $this->session_key ) ) {
			$this->session_key = $this->generate_session_key();
		}
		$this->id_map           = [ 'ads' => [], 'groups' => [], 'placements' => [] ];
		$this->reassigned_count = 0;
		$counts                 = [ 'ads' => 0, 'groups' => 0, 'placements' => 0, 'settings' => 0 ];

		// Import Process in correct order
		if ( ! empty( $data['ads'] ) && is_array( $data['ads'] ) ) {
			$counts['ads'] = $this->import_ads( $data['ads'] );
		}
		if ( ! empty( $data['groups'] ) && is_array( $data['groups'] ) ) {
			$counts['groups'] = $this->import_groups( $data['groups'] );
		}
		if ( ! empty( $data['placements'] ) && is_array( $data['placements'] ) ) {
			$counts['placements'] = $this->import_placements( $data['placements'] );
		}
		if ( ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$counts['settings'] = $this->import_settings( $data['settings'] );
		}

		$summary = sprintf(
		/* translators: %1$d is the number of processed ads, %2$d the number of processed groups, %3$d the number of processed placements and %4$d the number of processed settings. */
			__( 'Import successful. Processed: %1$d Ads, %2$d Groups, %3$d Placements, %4$d Setting groups. Please check your conditions (authors, posts, categories), as WordPress IDs may vary between different websites. ', 'adpresso' ),
			$counts['ads'],
			$counts['groups'],
			$counts['placements'],
			$counts['settings']
		);

		if ( $this->reassigned_count > 0 ) {
			$summary .= ' ' . sprintf(
				/* translators: %d is the number of imported entries */
				_n(
					'%d updated entry was assigned to you because its previous author has more rights than you - its raw ad code stays filtered until such a user saves it again.',
					'%d updated entries were assigned to you because their previous authors have more rights than you - their raw ad code stays filtered until such a user saves them again.',
					$this->reassigned_count,
					'adpresso'
				),
				$this->reassigned_count
			);
		}

		if ( array_sum( $counts ) > 0 ) {
			$this->log_import_session( $summary );
		}

		return [
			'counts'     => $counts,
			'summary'    => $summary,
			'reassigned' => $this->reassigned_count,
		];
	}

	/**
	 * @return string[] Prefixed meta keys of every raw-code field for this entity type.
	 */
	private function custom_code_meta_keys( AbstractFieldRegistry $registry ): array {
		return array_map( static fn( string $id ) => Constants::META_PREFIX . $id, $registry->get_custom_code_field_ids() );
	}

	private function sanitize_meta_value( string $meta_key, mixed $meta_value, array $custom_code_keys ): mixed {
		if ( is_string( $meta_value ) && in_array( $meta_key, $custom_code_keys, true ) ) {
			return Util::sanitize_custom_code( $meta_value );
		}

		return $meta_value;
	}

	/**
	 * Returns the AdPresso-prefixed meta of an entity entry.
	 *
	 * @param array $entity_data One entity entry of the import file.
	 *
	 * @return array Empty if the entry has no meta or it is malformed.
	 */
	private function get_meta_data( array $entity_data ): array {
		$meta_data = $entity_data['meta_data'] ?? [];
		if ( ! is_array( $meta_data ) ) {
			return [];
		}

		return array_filter( $meta_data, static fn( $key ) => str_starts_with( (string) $key, Constants::META_PREFIX ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Writes one imported meta value, skipping source-site bookkeeping keys.
	 *
	 * @param int    $post_id    Target post.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Unslashed value.
	 */
	private function write_meta( int $post_id, string $meta_key, mixed $meta_value ): void {
		if ( in_array( $meta_key, self::SKIPPED_META_KEYS, true ) ) {
			return;
		}
		// update_post_meta() unslashes its value; slash it so backslashes in code/regex survive.
		update_post_meta( $post_id, $meta_key, wp_slash( $meta_value ) );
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

			$existing_author = (int) get_post_field( 'post_author', $post_id );
			if ( $existing_author !== get_current_user_id() && ! AuthorGuard::can_assign_to( $existing_author ) ) {
				$post_args['post_author'] = get_current_user_id();
				$this->reassigned_count++;
			}

			// Both expect slashed data.
			wp_update_post( wp_slash( $post_args ) );
		} else {
			$post_id = wp_insert_post( wp_slash( $post_args ) );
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
	 * @return int Number of imported ads.
	 */
	private function import_ads( array $ads_data ): int {
		$custom_code_keys = $this->custom_code_meta_keys( AdFieldRegistry::get() );
		$imported_count   = 0;

		foreach ( $ads_data as $ad_data ) {
			if ( ! is_array( $ad_data ) ) {
				continue;
			}
			$post_id = $this->import_entity( $ad_data, Constants::POST_TYPE_AD );
			if ( $post_id <= 0 ) {
				continue;
			}
			++$imported_count;

			$meta_data = $this->get_meta_data( $ad_data );
			foreach ( $meta_data as $meta_key => $meta_value ) {
				$meta_value = $this->sanitize_meta_value( $meta_key, $meta_value, $custom_code_keys );
				// Media IDs are site-specific: remap by URL, clear if the image does not exist here.
				if ( $meta_key === Constants::META_PREFIX . 'image_id' ) {
					$url        = $meta_data[ $meta_key . '_url' ] ?? '';
					$meta_value = ! empty( $url ) && is_string( $url ) ? (int) attachment_url_to_postid( $url ) : 0;
				}

				$this->write_meta( $post_id, $meta_key, $meta_value );
			}
		}

		return $imported_count;
	}

	/**
	 * Import group data from the JSON file.
	 *
	 * @param array $groups_data
	 *
	 * @return int Number of imported groups.
	 */
	private function import_groups( array $groups_data ): int {
		$custom_code_keys = $this->custom_code_meta_keys( GroupFieldRegistry::get() );
		$imported_count   = 0;
		$fallbacks        = [];

		foreach ( $groups_data as $group_data ) {
			if ( ! is_array( $group_data ) ) {
				continue;
			}
			$post_id = $this->import_entity( $group_data, Constants::POST_TYPE_GROUP );
			if ( $post_id <= 0 ) {
				continue;
			}
			++$imported_count;

			foreach ( $this->get_meta_data( $group_data ) as $meta_key => $meta_value ) {
				$meta_value = $this->sanitize_meta_value( $meta_key, $meta_value, $custom_code_keys );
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
				// The fallback may be a group imported later in this loop: remapped once all groups exist.
				if ( Constants::META_PREFIX . 'general_fallback' === $meta_key ) {
					$fallbacks[ $post_id ] = (int) $meta_value;
					continue;
				}
				$this->write_meta( $post_id, $meta_key, $meta_value );
			}
		}

		foreach ( $fallbacks as $post_id => $old_item_id ) {
			$new_item_id = $this->id_map['ads'][ $old_item_id ] ?? $this->id_map['groups'][ $old_item_id ] ?? 0;
			$this->write_meta( $post_id, Constants::META_PREFIX . 'general_fallback', $new_item_id );
		}

		return $imported_count;
	}

	/**
	 * Import placement data from the JSON file.
	 *
	 * @param array $placements_data
	 *
	 * @return int Number of imported placements.
	 */
	private function import_placements( array $placements_data ): int {
		$custom_code_keys = $this->custom_code_meta_keys( PlacementFieldRegistry::get() );
		$imported_count   = 0;

		foreach ( $placements_data as $placement_data ) {
			if ( ! is_array( $placement_data ) ) {
				continue;
			}
			$post_id = $this->import_entity( $placement_data, Constants::POST_TYPE_PLACEMENT );
			if ( $post_id <= 0 ) {
				continue;
			}
			++$imported_count;

			$meta_data = $this->get_meta_data( $placement_data );
			foreach ( $meta_data as $meta_key => $meta_value ) {
				$meta_value = $this->sanitize_meta_value( $meta_key, $meta_value, $custom_code_keys );
				// Don't save the placement item type in the DB.
				if ( $meta_key === Constants::META_PREFIX . 'placement_item_type' ) {
					continue;
				}
				// Remap the assigned item ID; without a known type the source ID can't be resolved.
				if ( $meta_key === Constants::META_PREFIX . 'placement_item_id' ) {
					$item_type   = $meta_data[ Constants::META_PREFIX . 'placement_item_type' ] ?? '';
					$old_item_id = (int) $meta_value;
					if ( $item_type === 'ad' ) {
						$meta_value = $this->id_map['ads'][ $old_item_id ] ?? 0;
					} elseif ( $item_type === 'group' ) {
						$meta_value = $this->id_map['groups'][ $old_item_id ] ?? 0;
					} else {
						$meta_value = 0;
					}
				}
				// Fallbacks reference an ad or a group; old IDs are unique post IDs of the source site.
				if ( in_array( $meta_key, [ Constants::META_PREFIX . 'general_fallback', Constants::META_PREFIX . 'privacy_fallback' ], true ) ) {
					$old_item_id = (int) $meta_value;
					$meta_value  = $this->id_map['ads'][ $old_item_id ] ?? $this->id_map['groups'][ $old_item_id ] ?? 0;
				}
				$this->write_meta( $post_id, $meta_key, $meta_value );
			}
		}

		return $imported_count;
	}

	/**
	 * Import plugin settings from the JSON file.
	 *
	 * @param array $settings_data
	 *
	 * @return int Number of imported setting groups.
	 */
	private function import_settings( array $settings_data ): int {
		$imported_count = 0;
		foreach ( $settings_data as $option_name => $option_value ) {
			if ( str_starts_with( (string) $option_name, Constants::META_PREFIX . 'settings_' ) ) {
				update_option( $option_name, $option_value );
				++$imported_count;
			}
		}

		return $imported_count;
	}
}
