<?php

namespace AdPresso\Conditions\Interfaces;

use AdPresso\Entities\Entity;

/**
 * Interface for all Conditions.
 */
interface ConditionInterface {

	public const CONTEXT_BACKEND     = 'backend';
	public const CONTEXT_FRONTEND_JS   = 'frontend_js';
	public const CONTEXT_FRONTEND_AJAX = 'frontend_ajax';

	/**
	 * Get the ID of the condition.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Get the public label of the condition.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Get the group of the condition. Will be used for the select fields.
	 *
	 * @return string
	 */
	public function get_group(): string;

	/**
	 * Says, if the condition needs frontend, backend or both (AJAX) evaluation.
	 *
	 * @return string
	 */
	public function get_execution_context(): string;

	/**
	 * Whether this condition can be meaningfully evaluated for a headless-delivered placement
	 *
	 * @return bool
	 */
	public function is_headless_compatible(): bool;

	/**
	 * Returns an array with used operators, e.g. 'is', 'is not', 'contains', 'equals', 'starts_with', etc.
	 *
	 * @return array
	 */
	public function get_supported_operators(): array;

	/**
	 * Gets the configuration for the value field(s) in the UI.
	 * Describes what the UI for the 'value' part of the Condition Node should look like.
	 *
	 * @param array $stored_node_data The current stored node data.
	 *
	 * @return array The configuration for the value field(s) UI generation.
	 */
	public function get_value_config(array $stored_node_data = []): array;

	/**
	 * Evaluates the condition
	 *
	 * @param string $operator The selected operator (e.g. 'is', 'is not', 'contains', 'equals', 'starts_with', etc.)
	 * @param mixed $value The saved value from the user input.
	 * @param Entity $entity The entity to check the condition against.
	 *
	 * @return bool True, if the condition is met, false otherwise.
	 */
	public function evaluate(string $operator, mixed $value, Entity $entity): bool;

	/**
	 * Formats the value for display in the UI, e.g., simple string, formatted array, etc.
	 *
	 * @param mixed $raw
	 *
	 * @return string
	 */
	public function format_value( mixed $raw ): string;

	/**
	 * Sanitizes the value for this specific condition type.
	 *
	 * @param mixed $value The raw value from user input.
	 * @return mixed The sanitized value.
	 */
	public function sanitize_value( mixed $value ): mixed;
}
