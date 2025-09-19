<?php

namespace AdPresso\Entities;

use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Interfaces\PlacementTypeInterface;
use WP_Post;
use AdPresso\Conditions\ConditionHelper;
use AdPresso\Constants;
use AdPresso\Placements\PlacementTypeRegistry;

/**
 * Placement entity class.
 */
class Placement extends Entity {

	private $item_cache = null;

	/**
	 * Get the Placement type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->get_meta( 'placement_type', 'manual' );
	}

	/**
	 * Gets the PlacementType object associated with this placement.
	 *
	 * @return PlacementTypeInterface|null
	 */
	public function get_type_object(): ?object {
		return PlacementTypeRegistry::get()->get_by_id( $this->get_type() );
	}

	/**
	 * Checks if this Placement is of a specific type.
	 *
	 * @param string $type
	 *
	 * @return bool
	 */
	public function is_type( string $type ): bool {
		return $this->get_type() === $type;
	}

	/**
	 * Gets the assigned item (Ad or Group).
	 * The returned item is already processed (backend checks, etc.).
	 *
	 * @return Ad|Group|null
	 */
	public function get_item(): Ad|Group|null {
		// TODO: Check if a separate cache is needed here.
		if ( $this->item_cache !== null ) {
			return ( $this->item_cache === 'checked_no_item' ) ? null : $this->item_cache;
		}

		$item_type = $this->get_meta( 'placement_item_type', 'ad' );
		$item_id   = absint( $this->get_meta( 'placement_item_id', $this->item_id ?? 0 ) );

		if ( empty( $item_id ) ) {
			$this->item_cache = 'checked_no_item';
			return null;
		}

		$item = null;
		if ( $item_type === 'ad' ) {
			$item = adpresso_get_ad_repository()->get( $item_id );
		} elseif ( $item_type === 'group' ) {
			$item = adpresso_get_group_repository()->get( $item_id );
		}

		$this->item_cache = $item;
		return $item;
	}

	/**
	 * Runs all backend checks for this placement, conditions, and item.
	 * Prepares the frontend config data.
	 */
	public function processBackendData( array $context_info = [] ): void {
		if ( $this->backend_processed ) {
			return;
		}

		$this->prepare_backend_data( $context_info );

		$item = $this->get_item();
		if ( ! $item || ! $item->is_backend_valid ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = $item ? ( $item->skip_reason ?: __( 'Associated item invalid', 'adpresso' ) ) : __( 'No valid item associated', 'adpresso' );
			$this->backend_processed = true;
			return;
		}

		if ( ConditionHelper::tree_contains_frontend_conditions( $this->conditions_json ) || $item->requires_frontend_logic ) {
			$this->requires_frontend_logic = true;
		}

		/**
		 * Filter to determine if this placement requires frontend logic.
		 */
		$this->requires_frontend_logic = apply_filters(
			'adpresso_placement_requires_frontend_logic',
			$this->requires_frontend_logic,
			$this,
			$item
		);

		// Add frontend config data for specific placement types.
		$this->frontend_config_data['item']           = $item->frontend_config_data;
		$this->frontend_config_data['should_wrap']    = $this->should_wrap();
		$this->frontend_config_data['placement_type'] = $this->get_type();
		$this->frontend_config_data['ad_label_text']  = Settings::get_setting( 'ad_label_text' ) ?? __( 'Advertisement', 'adpresso' );
		$this->frontend_config_data['ad_allow_html']  = Settings::get_setting( 'ad_allow_html' ) ?? false;
		$this->frontend_config_data['id']             = $this->get_id();
		$this->frontend_config_data['public_id']      = $this->get_public_id();
		$this->frontend_config_data['layout_styles']  = $this->get_layout_styles_string();
		if ( ConditionHelper::tree_contains_frontend_conditions( $item->conditions_json ) ) {
			$this->frontend_config_data['item_conditions_json'] = $item->conditions_json;
		}

		$this->frontend_config_data = apply_filters(
			'adpresso_placement_frontend_config_data',
			$this->frontend_config_data,
			$this,
			$item
		);

		$this->backend_processed = true;
	}

	/**
	 * Generates the final SSR-output for this placement.
	 * Takes the already server-side rendered inner content from the item.
	 *
	 * @param string $inner_content The content that has already been server-side rendered.
	 *
	 * @return string Final HTML for the SSR output of this placement.
	 */
	public function render_with_wrapper( string $inner_content ): string {
		if ( empty( $inner_content ) ) {
			return '';
		}

		// If the site or the author is not allowed to have unfiltered HTML, we need to sanitize the inner content, regardless of how it was saved.
		if ( ! Util::can_author_unfiltered_html( $this->post ) ) {
			$inner_content = wp_kses_post( $inner_content );
		}

		if ( ! $this->should_wrap() ) {
			return apply_filters( 'adpresso.output.wrapper', $inner_content, $this );
		}

		$frontend_prefix = sanitize_html_class( Settings::get_setting( 'frontend_prefix' ) ?? Constants::DEFAULT_FRONTEND_PREFIX );
		$type_class      = sprintf( '%s-type-' . sanitize_html_class( $this->get_type() ), $frontend_prefix );
		$public_id       = $this->get_public_id();
		$placement_id    = $this->get_id();
		$custom_classes  = sanitize_html_class( $this->get_meta( 'custom_classes', '' ) );
		$html_id         = sprintf( '%s-pl-' . $public_id, $frontend_prefix );
		$css_classes     = sprintf( '%s-placement %s-ssr %s %s-placement-%d %s', $frontend_prefix, $frontend_prefix, $type_class, $frontend_prefix, $placement_id, $custom_classes );

		$inline_css = safecss_filter_attr( $this->get_meta( 'inline_css', '' ) );
		$alignment  = safecss_filter_attr( $this->get_layout_styles_string() );

		$content = sprintf(
			'<div id="%s" class="%s" style="%s">%s%s</div>%s',
			esc_attr( $html_id ),
			esc_attr( $css_classes ),
			esc_attr( $inline_css . $alignment ),
			$this->get_label_html(), // returns pre-escaped, safe HTML. phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$inner_content,
			wp_kses_post( $this->get_meta( 'custom_placement_code', '' ) )
		);
		/**
		 * Filter to modify the final HTML output of a placement.
		 */
		return apply_filters( 'adpresso.output.wrapper', $content, $this );
	}

	/**
	 * Checks if this placement should be wrapped in a container.
	 *
	 * @return bool
	 */
	public function should_wrap(): bool {
		$registry = PlacementTypeRegistry::get();
		$type     = $registry->get_by_id( $this->get_type() );
		return ! $type || ! method_exists( $type, 'should_wrap' ) || $type->should_wrap();
	}

	/**
	 * Generates the label HTML for this placement.
	 *
	 * @return string
	 */
	private function get_label_html(): string {
		$label      = Settings::get_setting( 'ad_label_text', '' );
		$allow_html = Settings::get_setting( 'ad_label_allow_html', false );
		$label_html = '';
		if ( ! empty( $label ) ) {
			$label_output = $allow_html ? wp_kses_post( $label ) : esc_html( $label );
			// TODO: Needs to be prefixed with the frontend prefix.
			$label_html = '<div class="adpresso-label">' . $label_output . '</div>';
		}
		return $label_html;
	}

	/**
	 * Generates the HTML for the placeholder script tag to get replaced with JS.
	 *
	 * @return string
	 */
	public function get_placeholder_html(): string {
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}

		$item          = $this->get_item();
		$item_id       = $item ? $item->get_id() : 0;
		$item_type     = $item ? ( ( $item instanceof Ad ) ? 'ad' : 'group' ) : 'none';
		$allowed_types = [ 'ad', 'group', 'none' ];
		if ( ! in_array( $item_type, $allowed_types, true ) ) {
			$item_type = 'none';
		}
		$frontend_prefix = Settings::get_setting( 'frontend_prefix' ) ?? Constants::DEFAULT_FRONTEND_PREFIX;

		$html_id = $frontend_prefix . '-' . $this->get_public_id();
		// TODO: Check if we need to use the frontend prefix here too.
		$attrs = [
			'type'                     => 'text/adpresso-placeholder',
			'id'                       => $html_id,
			'data-placement-id'        => $this->get_id(),
			'data-placement-public-id' => $this->get_public_id(),
			'data-item-id'             => $item_id,
			'data-item-type'           => $item_type,
			'class'                    => 'adpresso-placeholder',
		];

		if ( $this->get_type() === 'content' ) {
			$attrs['data-target-element'] = $this->get_meta( 'position_element', 'p' );
			$attrs['data-target-nth']     = max( 1, absint( $this->get_meta( 'position_after', 1 ) ) );
			$attrs['data-target-method']  = $this->get_meta( 'position_method', 'after' );
		}

		$attr_string = '';
		foreach ( $attrs as $key => $value ) {
			// Sanitize the key in case we add support for 3rd-party attributes.
			$attr_string .= sprintf( ' %s="%s"', sanitize_key( $key ), esc_attr( $value ?? '' ) );
		}

		return sprintf( '<script%s></script>', $attr_string );
	}

}
