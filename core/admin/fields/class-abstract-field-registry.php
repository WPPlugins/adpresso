<?php

namespace AdPresso\Fields;

/**
 *
 */
abstract class AbstractFieldRegistry {
	protected static ?self $instance = null;

	protected array $base_fields = [];
	protected array $type_fields = [];
	protected bool  $initialized = false;

	/**
	 * @return void
	 */
	abstract protected function load_default_fields(): void;

	/**
	 * @return self
	 */
	public static function get(): self {
		if ( static::$instance === null ) {
			static::$instance = new static();
		}
		return static::$instance;
	}

	protected function __construct() {
		if ( ! $this->initialized ) {
			$this->load_default_fields();
			$this->initialized = true;
		}
	}

	/**
	 * Get the base fields that are always available.
	 *
	 * @return array
	 */
	public function get_base_fields(): array {
		return $this->base_fields;
	}

	/**
	 * Registers fields that come from a specific type.
	 *
	 * @param string $type_id
	 * @param array  $fields
	 *
	 * @return void
	 */
	public function register_type_fields( string $type_id, array $fields ): void {
		$this->type_fields[ $type_id ] = array_merge(
			$this->type_fields[ $type_id ] ?? [],
			$fields
		);
	}

	/**
	 * Get all registered type fields.
	 *
	 * @return array
	 */
	public function get_all_type_fields(  ): array {
		return $this->type_fields;
	}

	/**
	 * Get fields for a specific type, optionally including global base fields.
	 *
	 * @param string|null $type_id
	 * @param bool        $include_global
	 *
	 * @return array
	 */
	public function get_fields_for_type( ?string $type_id = null, bool $include_global = false ): array {
		$fields = $include_global ? $this->base_fields : [];

		if ( is_null( $type_id ) ) {
			return $fields;
		}

		if ( isset( $this->type_fields[ $type_id ] ) ) {
			$fields = array_merge( $fields, $this->type_fields[ $type_id ] );
		}

		/**
		 * Filters the list of fields for a specific placement type.
		 *
		 * @param array  $fields  Die Liste der Feld-Definitionen.
		 * @param string $type_id Die ID des Placement-Typs (z.B. 'content').
		 */
		return apply_filters( 'adpresso_placement_type_fields', $fields, $type_id );
	}
}
