<?php

namespace AdPresso\Placements;

use AdPresso\Interfaces\PlacementTypeInterface;

/**
 * Placement Type Registry class.
 */
class PlacementTypeRegistry {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered types.
	 *
	 * @var array<string, PlacementTypeInterface>
	 */
	private array $types = [];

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
	 * Register a placement type.
	 *
	 * @param PlacementTypeInterface $type
	 *
	 * @return void
	 */
	public function register( PlacementTypeInterface $type ): void {
		$id = $type->get_id();

		if ( isset( $this->types[ $id ] ) ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf( 'Placement Type ID "%s" was overwritten. Origin type: %s, new type: %s', esc_attr( $id ), esc_html( get_class( $this->types[ $id ] ) ), esc_html( get_class( $type ) ) ),
				'0.5.0'
			);
		}

		$this->types[ $id ] = $type;

		add_action( 'adpresso_placement_types_registered', [ $type, 'register_fields' ], 10, 0 );

		// Optionen durchführen
		if ( method_exists( $type, 'register_misc' ) ) {
			$type->register_misc();
		}

		// Optionen durchführen
		if ( method_exists( $type, 'hooks' ) ) {
			$type->hooks();
		}
	}

	/**
	 * Get a placement type by ID.
	 *
	 * @param string $id
	 *
	 * @return PlacementTypeInterface|null
	 */
	public function get_by_id( string $id ): ?PlacementTypeInterface {
		return $this->types[ $id ] ?? null;
	}

	/**
	 * Get all registered placement types.
	 *
	 * @return PlacementTypeInterface[]
	 */
	public function get_all_types(): array {
		return $this->types;
	}

	/**
	 * Returns all registered placement types formatted for a select field.
	 *
	 * @return array [ 'id' => 'Title', ... ]
	 */
	public function get_all_types_for_select(  ):array {
		return array_reduce(
			$this->get_all_types(),
			function( $carry, $type ) {
				$carry[ $type->get_id() ] = $type->get_title();
				return $carry;
			},
			[]
		);
	}
}
