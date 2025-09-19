<?php

namespace AdPresso\Entities;

use AdPresso\Plugin;
use WP_Post;
use AdPresso\Conditions\ConditionHelper;
use AdPresso\Groups\GroupTypeRegistry;
use AdPresso\Interfaces\GroupTypeInterface;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Conditions\ConditionEvaluator;
use AdPresso\Conditions\Interfaces\ConditionInterface;

/**
 * Group entity class.
 * It now relies on processed Ad objects from the repository and uses the
 * ConditionEvaluator for its own conditions.
 */
class Group extends Entity {

	/**
	 * @var array<int, Ad> Cache for valid child Ad objects after backend checks.
	 */
	private array $valid_child_ads = [];

	/**
	 * Gets the (default) GroupType object.
	 * @return GroupTypeInterface|null
	 */
	public function get_type_object(): ?object {
		// For now, groups have a single default type.
		return GroupTypeRegistry::get()->get_by_id( 'default' );
	}

	/**
	 * Gets the raw ad IDs and weights assigned to this group.
	 *
	 * @return array<int, int> [ ad_id => weight ]
	 */
	public function get_raw_ad_data(): array {
		$data = $this->get_meta( 'ads_with_weights', [] );
		return is_array( $data ) ? array_map( 'intval', $data ) : [];
	}

	/**
	 * Gets the processed and backend-valid Ad objects for this group.
	 * This cache is populated by processBackendData().
	 *
	 * @return array<int, Ad> Array of Ad objects, keyed by Ad ID.
	 */
	public function get_valid_ads(): array {
		// Ensure data has been processed before returning.
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}
		return $this->valid_child_ads;
	}

	/**
	 * Runs all backend checks and prepares frontend data.
	 * This is the core logic for the group entity in the pipeline.
	 *
	 * @param array $context_info The current request context (optional).
	 */
	public function processBackendData( array $context_info = [] ): void {
		if ( $this->backend_processed ) {
			return;
		}

		// Step 1: Evaluate the Group's own conditions first.
		$this->conditions_json = $this->get_meta( 'conditions_tree' );
		$evaluator             = new ConditionEvaluator( Condition_Registry::get(), $this, ConditionInterface::CONTEXT_BACKEND );
		if ( ! $evaluator->evaluate_tree( $this->conditions_json ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Group conditions not met', 'adpresso' ) . ': ' . $evaluator->get_reason();
			$this->backend_processed = true;
			return;
		}

		// Step 2: Get assigned ads and check their validity.
		$raw_ad_data = $this->get_raw_ad_data();
		if ( empty( $raw_ad_data ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Group contains no ads', 'adpresso' );
			$this->backend_processed = true;
			return;
		}

		$ad_repo                = adpresso_get_ad_repository();
		$group_item_requires_js = false;
		$child_ad_configs       = [];

		foreach ( array_keys( $raw_ad_data ) as $ad_id ) {
			$ad = $ad_repo->get( $ad_id );

			// Check the pre-calculated validity of the child ad.
			if ( $ad instanceof Ad && $ad->is_backend_valid ) {
				$this->valid_child_ads[ $ad_id ] = $ad;

				if ( $ad->requires_frontend_logic ) {
					$group_item_requires_js = true;
				}

				$ad_config = $ad->frontend_config_data;
				// Add its conditions if they need frontend evaluation.
				if ( ConditionHelper::tree_contains_frontend_conditions( $ad->conditions_json ) ) {
					$ad_config['conditions_json'] = $ad->conditions_json;
				}
				$child_ad_configs[ $ad_id ] = $ad_config;
			}
		}

		// Step 3: Check if any valid ads remain after filtering.
		if ( empty( $this->valid_child_ads ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'No valid ads available in group after backend checks', 'adpresso' );
			$this->backend_processed = true;
			return;
		}

		$this->is_backend_valid        = true;
		$this->requires_frontend_logic = $group_item_requires_js;

		// Also check if the group itself has settings that require JS (e.g., refresh)
		if ( $this->get_meta( 'refresh_enabled', false ) ) {
			$this->requires_frontend_logic = true;
		}

		// Check if the group's own conditions require JS.
		if ( ConditionHelper::tree_contains_frontend_conditions( $this->conditions_json ) ) {
			$this->requires_frontend_logic = true;
		}

		// Assemble the final frontend_config_data for this group
		$this->frontend_config_data['type']  = 'group';
		$this->frontend_config_data['limit'] = (int) $this->get_meta( 'visible_ads', 1 );
		$this->frontend_config_data['order'] = $this->get_meta( 'order_type', 'random' );
		$this->frontend_config_data['ads']   = $child_ad_configs;

		if ( $this->get_meta( 'refresh_enabled', false ) ) {
			$this->frontend_config_data['refresh_config'] = [
				'enabled'  => true,
				'interval' => (int) $this->get_meta( 'refresh_interval', 30000 ),
			];
		}

		$this->backend_processed = true;
	}

	/**
	 * Generates the inner SSR content by delegating to the GroupType object.
	 */
	public function render_ssr(): ?string {
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}
		if ( ! $this->is_backend_valid || $this->requires_frontend_logic ) {
			return null;
		}

		$group_type_object = $this->get_type_object();
		if ( $group_type_object && method_exists( $group_type_object, 'output' ) ) {
			return $group_type_object->output( $this, $this->get_valid_ads() );
		}
		return null;
	}
}
