<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Frontend\FrontendHooks;
use AdPresso\Infrastructure\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Overtakes the shortcodes from Advanced Ads, when it's disabled and forward them to AdPresso entities.
 */
class A2ShortcodeTakeover {

	public function hooks(): void {
		// Late initiative. We use wp_loaded to ensure we are after init and Advanced Ads has had its chance.
		if ( ! did_action( 'wp_loaded' ) ) {
			add_action( 'wp_loaded', [ $this, 'register_legacy_shortcodes' ], 99 );
		} else {
			$this->register_legacy_shortcodes();
		}
	}

	public function register_legacy_shortcodes(): void {
		// Never register twice.
		if ( shortcode_exists( 'the_ad' ) ) {
			return;
		}

		add_shortcode( 'the_ad', [ $this, 'render_legacy_ad' ] );
		add_shortcode( 'the_ad_group', [ $this, 'render_legacy_group' ] );
		add_shortcode( 'the_ad_placement', [ $this, 'render_legacy_placement' ] );
	}

	/**
	 * Retain [the_ad id="123" margin="10px" align="center" inline]
	 *
	 * @param $atts
	 *
	 * @return string
	 */
	public function render_legacy_ad( $atts ): string {
		$atts      = $this->normalize_atts( is_array( $atts ) ? $atts : [] );
		$legacy_id = (int) ( $atts['id'] ?? 0 );

		if ( ! $legacy_id ) {
			return '';
		}

		$id_map = get_option( 'adpresso_a2_ad_map', [] );

		if ( isset( $id_map[ $legacy_id ] ) ) {
			$entity = Util::get_entity_from_post( $id_map[ $legacy_id ] );
			if ( $entity ) {
				// Pass the legacy-attributes directly to AdPresso.
				return FrontendHooks::render_virtual_entity( $entity, 'a2_takeover', $atts );
			}
		}

		return '';
	}

	/**
	 * Retain [the_ad_group id="123"]
	 *
	 * @param $atts
	 *
	 * @return string
	 */
	public function render_legacy_group( $atts ): string {
		$atts      = is_array( $atts ) ? $atts : [];
		$legacy_id = (int) ( $atts['id'] ?? 0 );

		if ( ! $legacy_id ) {
			return '';
		}

		$id_map = get_option( 'adpresso_a2_group_map', [] );

		if ( isset( $id_map[ $legacy_id ] ) ) {
			$entity = Util::get_entity_from_post( $id_map[ $legacy_id ] );
			if ( $entity ) {
				return FrontendHooks::render_virtual_entity( $entity, 'a2_takeover', $atts );
			}
		}

		return '';
	}

	/**
	 * Retain [the_ad_placement id="slug"]
	 *
	 * @param $atts
	 *
	 * @return string
	 */
	public function render_legacy_placement( $atts ): string {
		$atts      = is_array( $atts ) ? $atts : [];
		$legacy_id = sanitize_text_field( $atts['id'] ?? '' );

		if ( empty( $legacy_id ) ) {
			return '';
		}

		$id_map = get_option( 'adpresso_a2_placement_map', [] );

		// Check if it's an ID (numeric) or a slug (string) in the map.
		if ( isset( $id_map[ $legacy_id ] ) ) {
			return adpresso_the_placement( (int) $id_map[ $legacy_id ], true, $atts );
		}

		return '';
	}

	/**
	 * Advanced Ads shows an ad inline as soon as the attribute is there (inline="1"), AdPresso expects inline="true".
	 * Only [the_ad] knows the attribute there, groups and placements ignore it.
	 *
	 * @param array $atts Shortcode attributes.
	 *
	 * @return array
	 */
	private function normalize_atts( array $atts ): array {
		if ( isset( $atts['inline'] ) ) {
			$atts['inline'] = 'true';
		}

		return $atts;
	}
}
