<?php

namespace AdPresso\Core\Tools\Exporters;

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Entities\Entity;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the export of AdPresso data to a JSON file.
 */
class JSONExporter extends AbstractExporter {

	/**
	 * A unique identifier for this exporter.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'json';
	}

	/**
	 * The display title of the exporter in the UI.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AdPresso JSON', 'adpresso' );
	}

	/**
	 * Gets the appropriate file extension for the export file.
	 *
	 * @return string
	 */
	protected function get_file_extension(): string {
		return 'json';
	}

	/**
	 * Gets the MIME type for the HTTP header.
	 *
	 * @return string
	 */
	protected function get_mime_type(): string {
		return 'application/json';
	}

	/**
	 * Generates the export data as a JSON string.
	 *
	 * @return string The formatted JSON data.
	 */
	protected function generate_export_data(): string {
		$export_data = [
			'meta'       => [
				'version'     => ADPRESSO_VERSION,
				'site_url'    => home_url(),
				'export_date' => gmdate( 'Y-m-d H:i:s' ),
			],
			'ads'        => [],
			'groups'     => [],
			'placements' => [],
			'settings'   => [],
		];

		if ( in_array( 'ads', $this->content_to_export, true ) ) {
			$export_data['ads'] = $this->export_entities( adpresso_get_ad_repository() );
		}
		if ( in_array( 'groups', $this->content_to_export, true ) ) {
			$export_data['groups'] = $this->export_entities( adpresso_get_group_repository() );
		}
		if ( in_array( 'placements', $this->content_to_export, true ) ) {
			$export_data['placements'] = $this->export_entities( adpresso_get_placement_repository() );
		}
		if ( in_array( 'settings', $this->content_to_export, true ) ) {
			$export_data['settings'] = $this->export_settings();
		}

		return wp_json_encode( $export_data, JSON_PRETTY_PRINT );
	}

	/**
	 * Exports all entities from a given repository.
	 *
	 * @param object $repository The repository instance (AdRepository, GroupRepository, etc.).
	 *
	 * @return array An array of entity data.
	 */
	private function export_entities( object $repository ): array {
		$entities_data = [];
		$entities      = $repository->get_all();

		foreach ( $entities as $entity ) {
			if ( ! $entity instanceof Entity ) {
				continue;
			}

			$post = get_post( $entity->get_id() );
			if ( ! $post ) {
				continue;
			}

			$meta_data = $this->get_entity_meta_data( $entity );

			// Add the placement item type manually to make it easier for importers to map the entities correctly.
			if ( $post->post_type === Constants::POST_TYPE_PLACEMENT ) {
				$item_id_key = Constants::META_PREFIX . 'placement_item_id';
				if ( ! empty( $meta_data[ $item_id_key ] ) ) {
					$item_id                                                     = (int) $meta_data[ $item_id_key ];
					$raw_post_type                                               = get_post_type( $item_id );
					$meta_data[ Constants::META_PREFIX . 'placement_item_type' ] = ( $raw_post_type === Constants::POST_TYPE_GROUP ) ? 'group' : 'ad';
				}
			}

			$entities_data[] = [
				'id'           => $entity->get_id(),
				'title'        => $post->post_title,
				'content'      => $post->post_content,
				'status'       => $post->post_status,
				'post_name'    => $post->post_name,
				'date_gmt'     => $post->post_date_gmt,
				'modified_gmt' => $post->post_modified_gmt,
				'meta_data'    => $meta_data,
			];
		}
		return $entities_data;
	}

	/**
	 * Gathers all relevant post meta for a given entity.
	 *
	 * @param Entity $entity The entity object.
	 *
	 * @return array A key-value array of meta data.
	 */
	private function get_entity_meta_data( Entity $entity ): array {
		$meta_data = [];
		$all_meta  = get_post_meta( $entity->get_id() );

		foreach ( $all_meta as $key => $value ) {
			// Check for the prefix. Also check for the underscored version,
			// as WordPress treats keys starting with an underscore as "private".
			if ( str_starts_with( $key, Constants::META_PREFIX ) || str_starts_with( $key, '_' . Constants::META_PREFIX ) ) {
				// get_post_meta returns an array of values, we usually want the first one.
				$value = maybe_unserialize( $value[0] );
				$meta_data[ $key ] = $value;

				// Special handling for media IDs: export the URL to allow remapping on import.
				if ( $key === Constants::META_PREFIX . 'image_id' && ! empty( $value ) ) {
					$meta_data[ $key . '_url' ] = wp_get_attachment_url( (int) $value );
				}
			}
		}
		return $meta_data;
	}

	/**
	 * Exports all AdPresso-related settings.
	 *
	 * @return array An array of settings.
	 */
	private function export_settings(): array {
		$settings_data = [];
		$settings_page = SettingsPage::get();

		foreach ( $settings_page->get_tabs() as $tab ) {
			$option_name                   = Constants::META_PREFIX . 'settings_' . $tab->get_id();
			$settings_data[ $option_name ] = get_option( $option_name, [] );
		}

		// Allow add-ons to add their own settings to the export.
		return apply_filters( 'adpresso_export_settings', $settings_data );
	}
}
