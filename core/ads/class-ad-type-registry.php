<?php

namespace AdPresso\Ads;

use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Infrastructure\SvgLoader;
use AdPresso\Interfaces\AdTypeInterface;
use AdPresso\RuntimeDebugger;

defined( 'ABSPATH' ) || exit;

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
			RuntimeDebugger::add_doing_it_wrong_entry(
				sprintf( 'Ad Type ID "%s" was overwritten. Origin type: %s, New type: %s', esc_html( $id ), esc_html( get_class( $this->types[ $id ] ) ), esc_html( get_class( $type ) ) )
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

	/**
	 * Get all types for the select field.
	 *
	 * @return array
	 */
	public function get_all_types_for_select(): array {
		$field_registry = AdFieldRegistry::get();

		return array_reduce(
			$this->get_all_types(),
			function( $carry, $type ) use ( $field_registry ) {
				$type_id = $type->get_id();

				$carry[ $type_id ] = [
					'label'            => $type->get_title(),
					'image'            => SvgLoader::get( ADPRESSO_ABSPATH . $type->get_image(), [ 'class' => 'adpresso-icon-unselected' ] ),
					'description'      => $type->get_description(),
					'dependent_fields' => $field_registry->get_fields_for_type_filtered( $type_id ),
				];

				return $carry;
			},
			[]
		);
	}
}
