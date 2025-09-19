<?php

namespace AdPresso\Pipeline;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Placements\PlacementRepository;
use AdPresso\Conditions\ConditionHelper;
use AdPresso\RuntimeDebugger;

/**
 * Orchestrates the retrieval of processed placement data for output.
 * Caching and backend validation take place in the repositories/entities.
 */
class AdPipelineProcessor {

	private PlacementRepository $placement_repo;

	/**
	 * Constructor of the AdPipelineProcessor.
	 */
	public function __construct() {
		$this->placement_repo = adpresso_get_placement_repository();
	}

	/**
	 * Main method: Fetches all processed Placements and prepares the final output structure.
	 * Structure (SSR or JS-Config) for all valid placements.
	 *
	 * @return array Array [placement_id => ['output_mode'=>..., 'content'=>..., 'config'=>...]]
	 */
	public function process_context(): array {
		$output     = [];
		$placements = $this->placement_repo->get_all( [ 'publish' ] );

		foreach ( $placements as $placement ) {
			$placement_id = $placement->get_id();
			RuntimeDebugger::add_log_entry( $placement_id, [
				'id'             => $placement_id,
				'data'           => $placement,
				'name'           => $placement->get_title(),
				'type'           => $placement->get_type() ?? 'unknown',
				'hook_fired'     => false,
				'backend_checks' => [],
				'output_mode'    => 'not_processed',
				'item'           => null,
				'skip_reason'    => null,
				'public_id'      => $placement->get_public_id(),
			] );
			// Prepare output data for this placement.
			$placement_data = $this->_prepare_placement_output( $placement );

			if ( $placement_data !== null ) {
				$output[ $placement_id ] = $placement_data;
			}
		}

		return $output;
	}

	/**
	 * Prepares the final output structure for a SINGLE processed placement.
	 * Checks validity from placement & item and decides about the output path SSR/JS.
	 *
	 * @param Placement $placement The already processed placement object.
	 *
	 * @return array|null Output data or null if there is nothing to output.
	 */
	private function _prepare_placement_output( Placement $placement ): ?array {

		$placement_id = $placement->get_id();

		// Check, if the placement passed the backend checks.
		if ( ! $placement->is_backend_valid ) {
			RuntimeDebugger::update_log_entry( $placement_id, [ 'output_mode' => 'skipped', 'skip_reason' => $placement->skip_reason ] );
			RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Skipping - Placement itself is not backend valid. Reason: " . $placement->skip_reason );

			return null;
		}

		// Fetch the assigned item (Ad or Group).
		$item = $placement->get_item();

		// Check, if the item passed the backend checks.
		if ( ! $item || ! $item->is_backend_valid ) {
			$reason = $item ? ( $item->skip_reason ?: __( 'Associated item invalid', 'adpresso' ) ) : __( 'No valid item associated', 'adpresso' );
			RuntimeDebugger::update_log_entry( $placement_id, [ 'output_mode' => 'skipped', 'skip_reason' => $reason ] );
			RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Skipping - Item invalid. Reason: " . $reason );

			return null;
		}

		$item_type              = ( $item instanceof Ad ) ? 'ad' : 'group';
		$placement_needs_js     = $placement->requires_frontend_logic;
		$item_needs_js          = $item->requires_frontend_logic;
		$needs_js               = $placement_needs_js || $item_needs_js;
		$needs_js_before_filter = $needs_js;
		$needs_js               = apply_filters( 'adpresso_requires_frontend_logic', $needs_js, $placement, $item );
		RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Checking frontend logic needs: Placement needs JS? " . ( $placement_needs_js ? 'Yes' : 'No' ) . ' | Item needs JS? ' . ( $item_needs_js ? 'Yes' : 'No' ) );

		if ( $needs_js !== $needs_js_before_filter ) {
			RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Filter 'adpresso_requires_frontend_logic' changed \$needs_js to: " . ( $needs_js ? 'true' : 'false' ) );
		} else {
			RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Final \$needs_js = " . ( $needs_js ? 'true' : 'false' ) );
		}

		// Prepares the final output structure.
		$output_data = [
			'output_mode'     => null,
			'content'         => null,
			'config'          => null,
			'injection_rules' => ( $placement->get_type() === 'content' ) ? $this->_get_injection_rules( $placement ) : null,
		];
		if ( RuntimeDebugger::is_active() ) {
			$debug_item_info = [
				'type'              => $item_type,
				'id'                => $item->get_id(),
				'name'              => $item->get_title(),
				'requires_frontend' => $item->requires_frontend_logic,
				'candidate_ads'     => ( $item instanceof Group ) ? $this->get_ad_debug_info_from_group( $item ) : null,
			];
		}

		if ( $needs_js ) {
			$output_data['output_mode'] = 'js';
			$config                     = $placement->frontend_config_data;
			$config['item']             = $item->frontend_config_data;

			/* phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r Error logging is intended for debugging.*/
			RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: JS Path - Initial Config (Placement+Item): " . print_r( $config, true ) );

			// Add Condition-JSON, if placement or item contain Frontend-Conditions
			if ( ConditionHelper::tree_contains_frontend_conditions( $placement->conditions_json ) ) {
				$config['placement_conditions_json'] = $placement->conditions_json;
				RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Added Placement Frontend Conditions JSON." );
			}
			if ( ConditionHelper::tree_contains_frontend_conditions( $item->conditions_json ) ) {
				$config['item_conditions_json'] = $item->conditions_json;
				RuntimeDebugger::add_server_error_log_entry( "[P#{$placement_id}]: Added Item Frontend Conditions JSON." );
			}

			/**
			 * Filter to modify the JS configuration for placements.
			 */
			$output_data['config'] = apply_filters( 'adpresso_placement_js_config', $config, $placement, $item );
			if ( empty( $output_data['config'] ) ) {
				RuntimeDebugger::add_server_error_log_entry( "AdPresso WARNING [P#{$placement_id}]: JS Config is empty after processing!" );
			}

			RuntimeDebugger::update_log_entry( $placement_id, [
				'output_mode' => 'js',
				'item'        => $debug_item_info ?? [],
				'skip_reason' => null,
			] );
		} else {
			// SSR path
			$inner_ssr_content = $item->render_ssr();

			if ( ! empty( $inner_ssr_content ) ) {
				$output_data['output_mode'] = 'ssr';
				$output_data['content']     = $inner_ssr_content;
				RuntimeDebugger::update_log_entry( $placement_id, [
					'output_mode' => 'ssr',
					'item'        => $debug_item_info ?? [],
					'skip_reason' => null,
				] );
			} else {
				RuntimeDebugger::update_log_entry( $placement_id, [ 'output_mode' => 'skipped', 'skip_reason' => __( 'SSR rendering failed. Empty content.', 'adpresso' ), 'item' => $debug_item_info ?? [] ] );
				return null;
			}
		}

		return $output_data;
	}

	/**
	 * Fetches injection rules for a content placement.
	 */
	private function _get_injection_rules( Placement $placement ): ?array {
		$rules = [
			'target_element'   => $placement->get_meta( 'position_element', 'p' ),
			'position_after'   => max( 1, (int) $placement->get_meta( 'position_after', 1 ) ),
			'placement_method' => $placement->get_meta( 'position_method', 'after' ),
		];

		return ! empty( $rules['target_element'] ) ? $rules : null;
	}

	/**
	 * Fetches Ad Debug information for a group.
	 *
	 * @param Group $group The already processed group object.
	 *
	 * @return array|null Array with ad information.
	 */
	private function get_ad_debug_info_from_group( Group $group ): ?array {

		// Get ads that have passed the backend checks.
		$valid_ads = $group->get_valid_ads();
		if ( empty( $valid_ads ) ) {
			return null;
		}

		$ad_info = [];
		foreach ( $valid_ads as $ad ) {
			if ( $ad instanceof Ad ) {
				$ad_info[] = [
					'id'                => $ad->get_id(),
					'name'              => $ad->get_title(),
					'type'              => $ad->get_type(),
					'requires_frontend' => $ad->requires_frontend_logic,
				];
			}
		}

		return $ad_info;
	}

}
