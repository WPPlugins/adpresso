<?php

namespace AdPresso\Groups;

use AdPresso\Interfaces\GroupTypeInterface;

/**
 * Group Type Registry. Every group type needs to be registered here.
 */
class GroupTypeRegistry {

	/**
	 * @var GroupTypeRegistry|null
	 */
	private static ?GroupTypeRegistry $instance = null;

	/**
	 * @var array<string, GroupTypeInterface>
	 */
	private array $types = [];

	private function __construct() {
	}

	/**
	 * @return GroupTypeRegistry
	 */
	public static function get(): GroupTypeRegistry {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @param GroupTypeInterface $type
	 *
	 * @return void
	 */
	public function register( GroupTypeInterface $type ): void {
		$id = $type->get_id();

		if ( isset( $this->types[ $id ] ) ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf( 'Group Type ID "%s" was overwritten. Origin type: %s, New type: %s', esc_html( $id ), esc_html( get_class( $this->types[ $id ] ) ), esc_html( get_class( $type ) ) ),
				'0.5.0'
			);
		}

		$this->types[ $id ] = $type;

		add_action( 'adpresso_group_types_registered', [ $type, 'register_fields' ], 10, 0 );
	}

	/**
	 * @param string $id
	 *
	 * @return GroupTypeInterface|null
	 */
	public function get_by_id( string $id ): ?GroupTypeInterface {
		return $this->types[ $id ] ?? null;
	}
}
