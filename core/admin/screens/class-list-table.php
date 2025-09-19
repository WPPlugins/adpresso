<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Admin\Ajax\GlobalSearchHandler;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the admin page that will host the React-based list table application.
 * Its only purpose is to render the root div element for React to mount into.
 */
class ListTableViewScreen extends Screen {

	/**
	 * Get the unique ID for this screen. This will be the menu slug.
	 */
	public function get_id(): string {
		return 'adpresso-list-tables';
	}

	/**
	 * Get the order for the menu item.
	 * We can place it right after the Dashboard.
	 */
	public function get_order(): int {
		return 20;
	}

	/**
	 * @return void
	 */
	public function hooks(): void {
//		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Registers the admin submenu page in the WordPress admin area.
	 * This method is called by a central menu manager.
	 */
	public function register_screen(): void {
		$this->hook = add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'Ads, Groups & Placements', 'adpresso' ),
			__( 'List View', 'adpresso' ),
			'edit_posts',
			$this->get_id(),
			[ $this, 'render' ]
		);
	}

	/**
	 * Renders the root element for the React application.
	 * This is the only HTML output this PHP page generates.
	 */
	public function render(): void {
		// This div is the mounting point for our entire React application.
		// The JavaScript bundle loaded on this page will take over from here.
		echo '<div id="adpresso-react-app-root"></div>';
	}

	/**
	 * Enqueues the React application's scripts and styles, and localizes data.
	 * This is hooked into 'admin_enqueue_scripts'.
	 *
	 * @param string $hook_suffix The hook suffix of the current page.
	 */
	public function enqueue_assets( \WP_Screen $current_screen = null ): void {
		// We need the hook from add_submenu_page to check if we are on the correct page.
		// A common pattern is to store the hook in a property when register_screen is called.
		// For this example, we'll construct the expected hook suffix.
		// 'toplevel_page_' is for main menu items, 'adpresso_' for sub-menu items.
		// The actual hook is often 'adpresso_page_adpresso-list-tables'.
		// A robust check is recommended.

		if ( ! $current_screen ) {
			return;
		}

		/* @var Assets $assets_manager */
		$assets_manager = Plugin::get()->globals[ Assets::class ] ?? null;
		if ( ! $assets_manager ) {
			return;
		}

		if ( $current_screen->base !== 'adpresso_page_' . $this->get_id() ) {
			return;
		}

		// 1. Get asset manifest from build process
		$script_asset_path = ADPRESSO_ABSPATH . 'admin/assets/app/build/index.asset.php';
		if ( ! file_exists( $script_asset_path ) ) {
			wp_die( 'AdPresso React App Error: You need to run `npm run build`. Asset file not found.' );
		}
		$script_asset = require( $script_asset_path );

		// 2. Enqueue the main React app script
		$script_handle = 'adpresso-react-app';
		wp_enqueue_script(
			$script_handle,
			ADPRESSO_BASE_URL . 'admin/assets/app/build/index.js',
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		// 3. Enqueue the app's CSS
		wp_enqueue_style(
			$script_handle,
			ADPRESSO_BASE_URL . 'admin/assets/app/build/index.css',
			[],
			$script_asset['version']
		);

		// 4. Localize all necessary data for the React app
		wp_localize_script(
			$script_handle,
			'adpressoAdminData',
			[
				'ajaxUrl'             => esc_url_raw( rest_url( 'adpresso/v1/entities' ) ),
				'globalSearchAjaxUrl' => admin_url( 'admin-ajax.php' ),
				'globalSearchNonce'   => wp_create_nonce( GlobalSearchHandler::NONCE_ACTION ),
				'apiNonce'            => wp_create_nonce( 'wp_rest' ),
				'initialCounts'       => $this->get_initial_entity_counts(),
				'uiConfig'            => $this->get_list_table_ui_config(),
				'logoUrl'             => ADPRESSO_BASE_URL . 'admin/assets/img/adpresso-logo.svg',
			]
		);
	}

	/**
	 * Gets the total counts for each entity type.
	 * @return array
	 */
	private function get_initial_entity_counts(): array {
		return [
			'ads'        => array_sum( (array) wp_count_posts( Constants::POST_TYPE_AD ) ),
			'groups'     => array_sum( (array) wp_count_posts( Constants::POST_TYPE_GROUP ) ),
			'placements' => array_sum( (array) wp_count_posts( Constants::POST_TYPE_PLACEMENT ) ),
		];
	}

	/**
	 * Defines and returns the entire UI configuration for the list table.
	 * This includes column and filter definitions and is made filterable for extensions.
	 * @return array
	 */
	private function get_list_table_ui_config(): array {
		$stati = get_post_stati( [  ], 'objects' );
		$status_filter_options = array_map( function( $status ) {
			return [
				'value' => $status->name,
				'label' => $status->label
			];
		}, array_values($stati) );

		// TODO: Find a better way to get the counts and everything in the right format.
		$ad_type_options = [];
		foreach ( AdTypeRegistry::get()->get_all_types() as $type ) {
			$ad_type_options[] = [ 'value' => $type->get_id(), 'label' => $type->get_title() ];
		}
		$ad_type_counts  = adpresso_get_ad_repository()->counts_by_type( array_column( $ad_type_options, 'value' ) );
		$ad_type_options = array_map( function( $item ) use ( $ad_type_counts ) {
			$value = $item['value'];
			return [
				'value' => $value,
				'label' => $item['label'],
				'count' => $ad_type_counts[ $value ] ?? 0,
			];
		}, $ad_type_options );

		$conditions_options = [];
		foreach ( Condition_Registry::get()->get_all_conditions() as $type ) {
			$conditions_options[] = [ 'value' => $type->get_id(), 'label' => $type->get_label() ];
		}

		$columns = [
			'ads'        => [
				[
					'key'            => 'type',
					'label'          => __( 'Type', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => false,
					'filter'         => [
						'type'       => 'checkbox_list',
						'options'    => $ad_type_options,
						'searchable' => true,
					],
				],
				[
					'key'            => 'id',
					'label'          => __( 'ID', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type' => 'text',
					],
				],
				[
					'key'            => 'title',
					'label'          => __( 'Name', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type' => 'text',
					],
				],
				[
					'key'            => 'status',
					'label'          => __( 'Status', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => false,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $status_filter_options,
						'selection' => 'single',
					],
				],
				[
					'key'            => 'conditions',
					'label'          => __( 'Conditions', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $conditions_options,
						'selection' => 'single',
					],
				],
				[
					'key'            => 'used_in',
					'label'          => __( 'Used In', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => false,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => [],
						'selection' => 'single',
						//					'rest_endpoint' => ''
					],
				],
				[ 'key' => 'preview', 'label' => __( 'Preview', 'adpresso' ), 'defaultVisible' => true, 'sortable' => true ],
				[
					'key'            => 'author',
					'label'          => __( 'Author', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'          => 'searchable_list',
						'options'       => [],
						'rest_endpoint' => 'adpresso/v1/filter-options/users',
					],
				],
				[
					'key'            => 'date_modified',
					'label'          => __( 'Last Modified', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type' => 'date',
					],
				],
			],
			'groups'     => [
				[ 'key' => 'id', 'label' => __( 'ID', 'adpresso' ), 'defaultVisible' => false, 'sortable' => true ],
				[ 'key' => 'title', 'label' => __( 'Name', 'adpresso' ), 'defaultVisible' => true, 'sortable' => true ],
				[
					'key'            => 'conditions',
					'label'          => __( 'Conditions', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $conditions_options,
						'selection' => 'single',
					],
				],
				[
					'key'            => 'status',
					'label'          => __( 'Status', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => false,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $status_filter_options,
						'selection' => 'single',
					],
				],
				[ 'key' => 'output', 'label' => __( 'Output', 'adpresso' ), 'defaultVisible' => true, 'sortable' => false ],
				[ 'key' => 'ads_info', 'label' => __( 'Ads (Count/Order/Visibility)', 'adpresso' ), 'defaultVisible' => true, 'sortable' => false ],
				[ 'key' => 'refresh', 'label' => __( 'Refresh', 'adpresso' ), 'defaultVisible' => true, 'sortable' => false ],
				[
					'key'            => 'author',
					'label'          => __( 'Author', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'          => 'searchable_list',
						'options'       => [],
						'rest_endpoint' => 'adpresso/v1/filter-options/users',
					],
				],
				[
					'key'            => 'date_modified',
					'label'          => __( 'Last Modified', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type' => 'date',
					],
				],
			],
			'placements' => [
				[ 'key' => 'id', 'label' => __( 'ID', 'adpresso' ), 'defaultVisible' => true, 'sortable' => true ],
				[ 'key' => 'type', 'label' => __( 'Type', 'adpresso' ), 'defaultVisible' => true, 'sortable' => false ],
				[ 'key' => 'title', 'label' => __( 'Name', 'adpresso' ), 'defaultVisible' => true, 'sortable' => true ],
				[
					'key'            => 'status',
					'label'          => __( 'Status', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => false,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $status_filter_options,
						'selection' => 'single',
					],
				],
				[
					'key'            => 'conditions',
					'label'          => __( 'Conditions', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'      => 'checkbox_list',
						'options'   => $conditions_options,
						'selection' => 'single',
					],
				],
				[ 'key' => 'item', 'label' => __( 'Ad / Group', 'adpresso' ), 'defaultVisible' => true, 'sortable' => false ],
				[
					'key'            => 'author',
					'label'          => __( 'Author', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type'          => 'searchable_list',
						'options'       => [],
						'rest_endpoint' => 'adpresso/v1/filter-options/users',
					],
				],
				[
					'key'            => 'date_modified',
					'label'          => __( 'Last Modified', 'adpresso' ),
					'defaultVisible' => true,
					'sortable'       => true,
					'filter'         => [
						'type' => 'date',
					],
				],
			],
		];

		$filters = [];

		return [
			'columns' => apply_filters( 'adpresso_list_table_columns', $columns ),
			'filters' => apply_filters( 'adpresso_list_table_filters', $filters ),
		];
	}
}
