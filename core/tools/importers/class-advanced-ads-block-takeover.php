<?php
/**
 * Advanced Ads block takeover.
 *
 * @package AdPresso
 */

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Core\Blocks\AdInserterBlock;
use AdPresso\Frontend\FrontendHooks;
use AdPresso\Infrastructure\Util;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Advanced Ads block (advads/gblock) through AdPresso once Advanced Ads is disabled.
 */
class A2BlockTakeover {

	public const BLOCK_NAME = 'advads/gblock';

	/**
	 * Advanced Ads "align" values mapped to the AdPresso position vocabulary.
	 */
	private const POSITION_MAP = [
		'default'     => 'none',
		'float-left'  => 'left_float',
		'float-right' => 'right_float',
		'block-left'  => 'left_nofloat',
		'block-right' => 'right_nofloat',
		'center'      => 'center_nofloat',
	];

	/**
	 * Registers the takeover late, after Advanced Ads could register its own block.
	 *
	 * @return void
	 */
	public function hooks(): void {
		// Same late point as the shortcode takeover, after Advanced Ads had its chance on init.
		if ( ! did_action( 'wp_loaded' ) ) {
			add_action( 'wp_loaded', [ $this, 'register_legacy_block' ], 99 );
		} else {
			$this->register_legacy_block();
		}
	}

	/**
	 * Registers advads/gblock with an AdPresso render callback.
	 *
	 * @return void
	 */
	public function register_legacy_block(): void {
		// Advanced Ads is still active and owns the block.
		if ( $this->is_block_registered() ) {
			return;
		}

		register_block_type( self::BLOCK_NAME, [ 'render_callback' => [ $this, 'render_legacy_block' ] ] );
	}

	/**
	 * Whether another plugin already registered advads/gblock.
	 *
	 * @return bool
	 */
	protected function is_block_registered(): bool {
		return WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK_NAME );
	}

	/**
	 * Data for the editor side of the takeover, null while Advanced Ads owns the block.
	 *
	 * @return array|null The legacy ID maps, keyed 'ad', 'group' and 'placement'.
	 */
	public static function get_editor_data(): ?array {
		$block    = WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK_NAME );
		$callback = $block->render_callback ?? null;
		if ( ! is_array( $callback ) || ! ( $callback[0] ?? null ) instanceof self ) {
			return null;
		}

		// Objects in JS, so numeric legacy IDs keep their keys.
		return [
			'ad'        => (object) get_option( 'adpresso_a2_ad_map', [] ),
			'group'     => (object) get_option( 'adpresso_a2_group_map', [] ),
			'placement' => (object) get_option( 'adpresso_a2_placement_map', [] ),
		];
	}

	/**
	 * Renders a saved advads/gblock, e.g. {"itemID":"ad_12","align":"center","width":300}.
	 *
	 * @param array|mixed $attributes The block attributes.
	 *
	 * @return string
	 */
	public function render_legacy_block( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : [];
		$item_id    = (string) ( $attributes['itemID'] ?? '' );

		if ( ! preg_match( '/^(ad|group|place)_(.+)$/', $item_id, $parts ) ) {
			return '';
		}
		[ , $type, $legacy_id ] = $parts;

		$atts = self::attributes_to_atts( $attributes );

		if ( 'place' === $type ) {
			// Placements are mapped by ID and by slug.
			$map = get_option( 'adpresso_a2_placement_map', [] );
			$key = is_numeric( $legacy_id ) ? (int) $legacy_id : $legacy_id;

			// Like the AdPresso block: a placement keeps its own layout, only the class passes.
			$atts = array_intersect_key( $atts, [ 'class' => true ] );

			return isset( $map[ $key ] ) ? FrontendHooks::render_manual_placement( (int) $map[ $key ], 'a2_takeover', $atts ) : '';
		}

		$map = get_option( 'ad' === $type ? 'adpresso_a2_ad_map' : 'adpresso_a2_group_map', [] );
		$key = (int) $legacy_id;
		if ( ! isset( $map[ $key ] ) ) {
			return '';
		}

		$entity = Util::get_entity_from_post( (int) $map[ $key ] );

		return $entity ? FrontendHooks::render_virtual_entity( $entity, 'a2_takeover', $atts ) : '';
	}

	/**
	 * Maps the Advanced Ads block layout onto the AdPresso block attributes, then onto shortcode attributes.
	 *
	 * @param array $attributes The advads/gblock attributes.
	 *
	 * @return array Shortcode attributes for FrontendHooks::apply_shortcode_overrides().
	 */
	public static function attributes_to_atts( array $attributes ): array {
		return AdInserterBlock::attributes_to_atts( self::to_adpresso_attributes( $attributes ) );
	}

	/**
	 * Translates advads/gblock attributes into adpresso/ad-inserter layout attributes (without the item).
	 *
	 * @param array $attributes The advads/gblock attributes.
	 *
	 * @return array
	 */
	public static function to_adpresso_attributes( array $attributes ): array {
		$adpresso = [ 'position' => self::POSITION_MAP[ (string) ( $attributes['align'] ?? 'default' ) ] ?? 'none' ];

		foreach ( [ 'width', 'height' ] as $size ) {
			if ( ! empty( $attributes[ $size ] ) && absint( $attributes[ $size ] ) > 0 ) {
				$adpresso[ $size ] = absint( $attributes[ $size ] );
			}
		}

		if ( ! empty( $attributes['className'] ) ) {
			$adpresso['className'] = (string) $attributes['className'];
		}

		return $adpresso;
	}
}
