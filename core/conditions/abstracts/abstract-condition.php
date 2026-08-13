<?php

namespace AdPresso\Conditions\Abstracts;

use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;
use Closure;
use LogicException;

/**
 * Abstract base class for all Conditions.
 * Provides default implementations for common interface methods.
 */
abstract class AbstractCondition implements ConditionInterface {

	/**
	 * The unique identifier (slug) for this condition type.
	 * MUST be defined in the child class.
	 * @var string
	 */
	protected string $id;

	/**
	 * The main, human-readable label for this condition type (for UI).
	 * MUST be defined in the child class.
	 * @var string
	 */
	protected string $label;

	/**
	 * The group this condition belongs to (for UI organization).
	 * MUST be defined in the child class (e.g., 'Post', 'User', 'Visitor').
	 * @var string
	 */
	protected string $group;

	/**
	 * Returns the unique ID (slug) of the condition.
	 *
	 * @return string
	 */
	public function get_id(): string {
		if ( empty( $this->id ) ) {
			throw new LogicException( sprintf( 'Condition class %s must define the protected $id property.', static::class ) );
		}
		return $this->id;
	}

	/**
	 * Returns the main label for the condition.
	 *
	 * @return string
	 */
	public function get_label(): string {
		if ( empty( $this->label ) ) {
			throw new LogicException( sprintf( 'Condition class %s must define the protected $label property.', static::class ) );
		}
		return $this->label;
	}

	/**
	 * Returns the group this condition belongs to for UI organization.
	 *
	 * @return string
	 */
	public function get_group(): string {
		if ( empty( $this->group ) ) {
			throw new LogicException( sprintf( 'Condition class %s must define the protected $group property.', static::class ) );
		}
		return $this->group;
	}

	/**
	 * Returns the execution context (default: Backend).
	 * Child classes should override this if they run in JS or AJAX.
	 *
	 * @return string
	 */
	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	/**
	 * Safe-by-default: a condition must explicitly opt in (override this to
	 * `true`) to be considered headless-compatible, rather than every existing
	 * condition needing to opt out.
	 *
	 * @return bool
	 */
	public function is_headless_compatible(): bool {
		return false;
	}

	/**
	 * Returns the supported operators (default: is, is_not).
	 * Child classes should override this to provide specific operators.
	 *
	 * @return array
	 */
	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is', 'adpresso' ),
			'is_not' => __( 'is not', 'adpresso' ),
		];
	}

	/**
	 * Returns the default UI configuration for a simple text value input.
	 * Child classes MUST override this to define their specific value fields.
	 *
	 * @param array $stored_node_data
	 *
	 * @return array
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		return [
			'type'        => 'text',
			'placeholder' => __( 'Enter value...', 'adpresso' ),
			'description' => '',
		];
	}

	/**
	 * Provides a default formatter for simple values.
	 * Child classes can override this for complex values (like Post IDs -> Titles).
	 *
	 * @param mixed $raw
	 *
	 * @return string
	 */
	public function format_value( mixed $raw ): string {
		if ( is_array( $raw ) ) {
			return implode( ', ', array_map( Closure::fromCallable( 'strval' ), $raw ) );
		}
		return (string) $raw;
	}

	/**
	 * The core logic to determine whether the condition is met.
	 * MUST be implemented by the child class.
	 *
	 * @param string $operator The selected operator (e.g., 'is', 'contains').
	 * @param mixed  $value    The stored value (can be scalar, array, or object).
	 * @param Entity $entity   The entity (Ad, Group, Placement) being checked.
	 *
	 * @return bool True if the condition is met.
	 */
	abstract public function evaluate( string $operator, mixed $value, Entity $entity ): bool;

	/**
	 * Provides a default sanitization for the condition's value.
	 * Child classes should override this for specific data types (e.g., integers, keys).
	 *
	 * @param mixed $value The raw value from user input.
	 * @return mixed The sanitized value.
	 */
	public function sanitize_value( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		return $value;
	}
}
