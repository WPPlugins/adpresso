<?php

namespace AdPresso\Ads;

use AdPresso\Interfaces\AdTypeInterface;

/**
 * Ad Type Registry. Every ad type needs to be registered here.
 */
class AdTypeRegistry {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * @var AdTypeInterface[]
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
	 * Registers a new ad type.
	 *
	 * @param AdTypeInterface $type
	 *
	 * @return void
	 */
	public function register( AdTypeInterface $type ): void {
		$id = $type->get_id();

		if ( isset( $this->types[ $id ] ) ) {
			_doing_it_wrong(
				__METHOD__,
				sprintf( 'Ad Type ID "%s" was overwritten. Origin type: %s, New type: %s', esc_html( $id ), esc_html( get_class( $this->types[ $id ] ) ), esc_html( get_class( $type ) ) ),
				'0.5.0'
			);
		}
		$this->types[ $id ] = $type;

		add_action( 'adpresso_ad_types_registered', [ $type, 'register_fields' ], 10, 0 );
	}

	/**
	 * Get all registered ad types.
	 *
	 * @return AdTypeInterface[]
	 */
	public function get_all_types(): array {
		return $this->types;
	}

	/**
	 * Get ad type by ID.
	 *
	 * @param string $id
	 *
	 * @return AdTypeInterface|null
	 */
	public function get_by_id( string $id ): ?AdTypeInterface {
		return $this->types[ $id ] ?? null;
	}

	/**
	 * Check if an ad type exists by ID.
	 *
	 * @param string $id
	 *
	 * @return bool
	 */
	public function exists( string $id ): bool {
		return isset( $this->types[ $id ] );
	}
}
