<?php

namespace AdPresso\Core\Blocks;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Placements\PlacementRepository;
use AdPresso\Ads\AdRepository;
use AdPresso\Groups\GroupRepository;
use AdPresso\Entities\Placement;
use AdPresso\Factories\PlacementFactory;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Runtime;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the registration, asset enqueuing, and server-side rendering
 * for the AdPresso Ad Inserter Gutenberg block.
 */
class AdInserterBlock {

	private ?PlacementRepository $placement_repo = null;
	private ?AdRepository        $ad_repo        = null;
	private ?GroupRepository     $group_repo     = null;

	private static array $virtual_js_configs = [];

	/**
	 * Registers WordPress hooks.
	 */
	public function hooks(): void {
		$this->register_block();
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
		add_filter( 'adpresso_data_for_js', [ $this, 'add_frontend_config' ], 20 );
	}

	/**
	 * Registers the Gutenberg block using block.json.
	 */
	public function register_block(): void {
		$block_json_path = ADPRESSO_ABSPATH . 'admin/assets/block/build/';

		if ( file_exists( $block_json_path . 'block.json' ) ) {
			register_block_type_from_metadata(
				$block_json_path,
				[
					'render_callback' => [ $this, 'render_block_callback' ],
				]
			);
		} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html( 'AdPresso Block: block.json not found at ' . $block_json_path ),
				'0.5.0'
			);
		}
	}

	/**
	 * Enqueues JavaScript and CSS assets for the block editor.
	 * Also localizes data needed by the block's edit component.
	 */
	public function enqueue_editor_assets(): void {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) || ! get_current_screen() || ! get_current_screen()->is_block_editor() ) {
			return;
		}

		$script_asset_path = ADPRESSO_ABSPATH . 'admin/assets/block/build/index.asset.php';
		$script_url        = ADPRESSO_BASE_URL . 'admin/assets/block/build/index.js';
		$style_url         = ADPRESSO_BASE_URL . 'admin/assets/block/build/index.css';

		if ( ! file_exists( $script_asset_path ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html( 'AdPresso Block: Asset manifest (index.asset.php) not found at ' . $script_asset_path ),
					'0.5.0'
				);
			}
			return;
		}

		$script_asset = require( $script_asset_path );

		wp_enqueue_script(
			'adpresso-ad-inserter-block-editor',
			$script_url,
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		// Optional: Editor specific styles
		wp_enqueue_style(
			'adpresso-ad-inserter-block-editor-style',
			$style_url,
			[ 'wp-edit-blocks' ],
			$script_asset['version']
		);

		// Prepare data for the block editor select field.
		$data_for_js = [
			'ads'              => $this->get_ads_for_select(),
			'groups'           => $this->get_groups_for_select(),
			'manualPlacements' => $this->get_manual_placements_for_select(),
			'editLinks'        => [
				'ad'        => admin_url( 'post.php?post=%ID%&action=edit' ),
				'group'     => admin_url( 'post.php?post=%ID%&action=edit' ),
				'placement' => admin_url( 'post.php?post=%ID%&action=edit' ),
			],
			'i18n'             => [
				'blockTitle'         => __( 'AdPresso', 'adpresso' ),
				'selectItem'         => __( 'Select Ad, Group, or Manual Placement...', 'adpresso' ),
				'adsOptgroup'        => __( 'Ads', 'adpresso' ),
				'groupsOptgroup'     => __( 'Groups', 'adpresso' ),
				'placementsOptgroup' => __( 'Manual Placements', 'adpresso' ),
			],
		];

		wp_localize_script( 'adpresso-ad-inserter-block-editor', 'adpressoBlockAdInserterData', $data_for_js );
	}

	/**
	 * Add frontend configuration for virtual placements to the global adpressoData.
	 *
	 * @param array $data
	 *
	 * @return array
	 */
	public function add_frontend_config( array $data ): array {
		if ( ! empty( self::$virtual_js_configs ) ) {
			if ( ! isset( $data['placementConfig'] ) ) {
				$data['placementConfig'] = [];
			}
			// Add the gathered virtual placement configurations to the global data.
			$data['placementConfig']  = array_merge( $data['placementConfig'], self::$virtual_js_configs );
			self::$virtual_js_configs = [];
		}
		return $data;
	}

	/**
	 * Prepares the data for Ads, Groups, and Manual Placements for the select field in the block editor.
	 */
	private function get_ads_for_select(): array {
		if ( $this->ad_repo === null ) {
			$this->ad_repo = adpresso_get_ad_repository();
		}
		$ads     = $this->ad_repo->get_all();
		$options = [];
		foreach ( $ads as $ad ) {
			if ( $ad instanceof Ad && $ad->is_backend_valid ) {
				/* translators: %d is the ad id */
				$options[] = [ 'value' => 'ad_' . $ad->get_id(), 'label' => $ad->get_title() ?: sprintf( __( 'Ad #%d', 'adpresso' ), $ad->get_id() ) ];
			}
		}
		return $options;
	}

	/**
	 * Prepares the data for Groups for the select field in the block editor.
	 */
	private function get_groups_for_select(): array {
		if ( $this->group_repo === null ) {
			$this->group_repo = adpresso_get_group_repository();
		}
		$groups  = $this->group_repo->get_all();
		$options = [];
		foreach ( $groups as $group ) {
			if ( $group instanceof Group && $group->is_backend_valid ) {
				/* translators: %d is the group id. */
				$options[] = [ 'value' => 'group_' . $group->get_id(), 'label' => $group->get_title() ?: sprintf( __( 'Group #%d', 'adpresso' ), $group->get_id() ) ];
			}
		}
		return $options;
	}

	/**
	 * Prepares the data for Manual Placements for the select field in the block editor.
	 */
	private function get_manual_placements_for_select(): array {
		if ( $this->placement_repo === null ) {
			$this->placement_repo = adpresso_get_placement_repository();
		}

		$all_placements = $this->placement_repo->get_by_type( 'manual' );
		$options        = [];
		foreach ( $all_placements as $placement ) {
			if ( $placement instanceof Placement && $placement->is_type( 'manual' ) && $placement->is_backend_valid ) {
				/* translators: %d is the placement id. */
				$options[] = [ 'value' => 'placement_' . $placement->get_id(), 'label' => $placement->get_title() ?: sprintf( __( 'Manual Placement #%d', 'adpresso' ), $placement->get_id() ) ];
			}
		}
		return $options;
	}

	/**
	 * Server-side rendering callback für den Block.
	 *
	 * @param array  $attributes Die vom Block gespeicherten Attribute.
	 * @param string $content    Der innere Inhalt des Blocks (nicht verwendet für dynamische Blöcke).
	 *
	 * @return string Das HTML, das im Frontend ausgegeben werden soll.
	 */
	public function render_block_callback( array $attributes, string $content ): string {
		$selected_item = $attributes['selectedItem'] ?? null;
		$output        = '';

		if ( empty( $selected_item ) ) {
			return $output;
		}

		// Extract type and ID from the selected item
		list( $item_type_prefix, $item_id ) = explode( '_', $selected_item, 2 );
		$item_id = absint( $item_id );

		if ( ! $item_id ) {
			return $output;
		}

		if ( $this->placement_repo === null ) {
			$this->placement_repo = adpresso_get_placement_repository();
		}

		$renderer = PlacementRenderer::get_instance();

		switch ( $item_type_prefix ) {
			case 'ad':
			case 'group':
				$placement = PlacementFactory::make_virtual( $item_type_prefix, $item_id );
				$item      = $placement->get_item();
				$placement->processBackendData();
				$item_type_object = $item->get_type_object();

				if ( $item->is_backend_valid ) {
					if ( $item->requires_frontend_logic ) {
						$output                                           = $placement->get_placeholder_html();
						self::$virtual_js_configs[ $placement->get_id() ] = $placement->frontend_config_data;
					} else {
						$output = $renderer->render( $placement, $item_type_object->output( $item ) );
					}
				}

				break;

			case
			'placement':
				$placement = $this->placement_repo->get( $item_id );
				if ( $placement && $placement->is_type( 'manual' ) && $placement->is_backend_valid ) {
					$placements = Runtime::get_processed_data();
					if ( isset( $placements[ $item_id ] ) ) {
						$output = $renderer->render_placements_by_type( $placement->get_type() );
					} else {
						// Fallback: Emergency rendering if the placement is not in processed data.
						$output = $renderer->render( $placement, $placement_data['content'] ?? '' );
					}
				}
				break;
		}

		return $output ?: '';
	}
}
