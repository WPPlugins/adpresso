<?php

namespace AdPresso\Core\Blocks;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Frontend\FrontendHooks;
use AdPresso\Infrastructure\Util;
use AdPresso\Placements\PlacementRepository;
use AdPresso\Entities\Placement;
use AdPresso\RuntimeDebugger;
use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the registration, asset enqueuing, and server-side rendering
 * for the AdPresso Ad Inserter Gutenberg block.
 */
class AdInserterBlock {

	private ?PlacementRepository $placement_repo = null;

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
		$block_json_path = ADPRESSO_ABSPATH . 'admin/assets/block/src/';

		if ( file_exists( $block_json_path . 'block.json' ) ) {
			register_block_type_from_metadata(
				$block_json_path,
				[
					'render_callback' => [ $this, 'render_block_callback' ],
				]
			);
		} elseif ( RuntimeDebugger::is_active( 2 ) ) {
			RuntimeDebugger::add_doing_it_wrong_entry(
				esc_html( 'AdPresso Block: block.json not found at ' . $block_json_path )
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
			RuntimeDebugger::add_doing_it_wrong_entry(
				esc_html( 'AdPresso Block: Asset manifest (index.asset.php) not found at ' . $script_asset_path )
			);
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
			'ads'              => adpresso_get_ad_repository()->get_ads_for_select(),
			'groups'           => adpresso_get_group_repository()->get_groups_for_select(),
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
			$data['placementConfig']  = array_replace( $data['placementConfig'], self::$virtual_js_configs );
			self::$virtual_js_configs = [];
		}
		return $data;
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
				$options[] = [ 'value' => $placement->get_id(), 'label' => $placement->get_title() ?: sprintf( __( 'Manual Placement #%d', 'adpresso' ), $placement->get_id() ) ];
			}
		}
		return $options;
	}

	/**
	 * Server-side rendering callback for the Block.
	 *
	 * @param array  $attributes The saved attributes from the block.
	 * @param string $content    The inner content of the block. Not used for dynamic blocks.
	 *
	 * @return string The HTML to output in the frontend.
	 * @throws Exception
	 */
	public function render_block_callback( array $attributes, string $content ): string {
		$item_id = absint( $attributes['selectedItem'] ?? 0 );
		if ( ! $item_id ) {
			return '';
		}

		$entity = Util::get_entity_from_post( $item_id );

		if ( $entity instanceof Ad || $entity instanceof Group ) {
			return FrontendHooks::render_virtual_entity( $entity, 'manual_block' );
		}

		// If it's not an ad or group, we assume that it's a manual placement.
		return FrontendHooks::render_manual_placement( $item_id, 'manual_block' );
	}
}
