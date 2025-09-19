<?php

namespace AdPresso\Conditions;

use Exception;
use AdPresso\Conditions\Interfaces\ConditionInterface;

/**
 * Condition registry class.
 */
class Condition_Registry {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Save the registered conditions.
	 *
	 * @var ConditionInterface[]
	 */
	private array $conditions = [];

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers a new condition.
	 *
	 * @param ConditionInterface $condition The condition to register.
	 *
	 * @throws Exception Throws an exception if a condition with the same ID is already registered.
	 */
	public function register_condition( ConditionInterface $condition ): void {
		$id = $condition->get_id();

		if ( isset( $this->conditions[ $id ] ) ) {
			throw new Exception( 'Condition with ID ' . esc_html( $id ) . '  is already registered.' );
		}

		$this->conditions[ $id ] = $condition;
	}

	/**
	 * Gets a registered condition by its ID.
	 *
	 * @param string $id ID of the condition to retrieve.
	 *
	 * @return ConditionInterface|null The condition if found, null otherwise.
	 */
	public function get_condition( string $id ): ?ConditionInterface {
		return $this->conditions[ $id ] ?? null;
	}

	/**
	 * Returns all registered conditions.
	 *
	 * @return ConditionInterface[] Array of registered conditions.
	 */
	public function get_all_conditions(): array {
		return $this->conditions;
	}
}
