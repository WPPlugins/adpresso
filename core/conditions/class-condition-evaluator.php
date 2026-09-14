<?php

namespace AdPresso\Conditions;

use AdPresso\Entities\Entity;
use AdPresso\RuntimeDebugger;

/**
 * Condition evaluator class fo the new "Mailchimp-style" two-level condition logic.
 */
class ConditionEvaluator {

	private Condition_Registry $registry;
	private Entity             $entity;
	private string             $target_context;
	private string             $reason = '';

	/**
	 * @param Condition_Registry $registry
	 * @param Entity             $entity
	 * @param string             $target_context
	 */
	public function __construct( Condition_Registry $registry, Entity $entity, string $target_context ) {
		$this->registry       = $registry;
		$this->entity         = $entity;
		$this->target_context = $target_context;
	}

	/**
	 * Gets the reason why a condition failed.
	 *
	 * @return string
	 */
	public function get_reason(): string {
		return $this->reason;
	}

	/**
	 * Evaluates the entire condition tree based on the new two-level structure.
	 *
	 * @param string|array|null $conditions_tree JSON String or already decoded array.
	 *
	 * @return bool True if all conditions are met according to the logic.
	 */
	public function evaluate_tree( string|array|null $conditions_tree, $placement_id = 0 ): bool {
		if ( empty( $conditions_tree ) ) {
			return true; // No conditions means the check passes.
		}

		$tree = is_string( $conditions_tree ) ? json_decode( $conditions_tree, true ) : $conditions_tree;

		// Validate the structure.
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $tree ) || ! isset( $tree['outer_connector'] ) || ! isset( $tree['groups'] ) ) {
			RuntimeDebugger::add_doing_it_wrong_entry(
				esc_html( 'AdPresso Evaluator: Invalid JSON or main condition tree structure. Expected "outer_connector" and "groups".' )
			);
			return true; // Failsafe: if structure is invalid, don't block the ad.
		}

		$outer_connector = strtoupper( $tree['outer_connector'] );
		$groups          = $tree['groups'];

		if ( empty( $groups ) ) {
			return true; // No groups of conditions means the check passes.
		}

		// The inner connector is always the opposite of the outer one - the
		// condition builder only ever exposes the outer toggle and derives the
		// inner one for display. Any per-group 'inner_connector' in stored data
		// is ignored so older trees (where it was hard-defaulted to 'AND') and
		// the current UI agree.
		$inner_connector = 'OR' === $outer_connector ? 'AND' : 'OR';

		// --- Outer Loop: Evaluate each group and connect their results ---
		foreach ( $groups as $group_node ) {
			$group_result = $this->evaluate_group( $group_node, $inner_connector );

			if ( $outer_connector === 'AND' && ! $group_result ) {
				return false; // For AND, the first failed group is enough to fail all.
			}
			if ( $outer_connector === 'OR' && $group_result ) {
				return true; // For OR, the first successful group is enough to pass all.
			}
		}

		// If the loop completes:
		// For AND, it means all groups returned true.
		// For OR, it means no group returned true.
		return ( $outer_connector === 'AND' );
	}

	/**
	 * Evaluates a single group of conditions.
	 *
	 * @param array  $group_node      A single group object from the "groups" array.
	 * @param string $inner_connector 'AND' or 'OR', derived from the outer connector.
	 *
	 * @return bool The result for this specific group.
	 */
	private function evaluate_group( array $group_node, string $inner_connector ): bool {
		if ( ! isset( $group_node['conditions'] ) || ! is_array( $group_node['conditions'] ) ) {
			return true; // Invalid group structure, failsafe.
		}

		$conditions = $group_node['conditions'];

		if ( empty( $conditions ) ) {
			return true; // Empty group is considered true.
		}

		// --- Inner Loop: Evaluate each condition within this group ---
		foreach ( $conditions as $condition_node ) {
			$condition_result = $this->evaluate_condition( $condition_node );

			if ( $inner_connector === 'AND' && ! $condition_result ) {
				return false; // For AND, the first failed condition fails the group.
			}
			if ( $inner_connector === 'OR' && $condition_result ) {
				return true; // For OR, the first successful condition passes the group.
			}
		}

		return ( $inner_connector === 'AND' );
	}

	/**
	 * Evaluates a single condition leaf node.
	 *
	 * @param array $condition_node The condition data object.
	 *
	 * @return bool The result of the single condition check.
	 */
	private function evaluate_condition( array $condition_node ): bool {
		if ( ! isset( $condition_node['type'] ) ) {
			return true; // Invalid node.
		}

		$condition_object = $this->registry->get_condition( $condition_node['type'] );

		if ( ! $condition_object ) {
			// Unknown condition type, don't block the ad.
			return true;
		}

		if ( $condition_object->get_execution_context() !== $this->target_context ) {
			// This condition is for a different context (e.g., frontend JS), so we ignore it here.
			return true;
		}

		$operator = $condition_node['operator'] ?? 'is';
		$value    = $condition_node['value'] ?? null;
		$result   = $condition_object->evaluate( $operator, $value, $this->entity );

		if ( ! $result ) {
			$this->reason = $condition_object->get_label();
		}

		return $result;
	}
}
