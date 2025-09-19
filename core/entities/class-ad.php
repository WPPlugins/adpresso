<?php

namespace AdPresso\Entities;

use AdPresso\Conditions\ConditionHelper;
use WP_Post;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Infrastructure\MetaHandler;
use AdPresso\Interfaces\AdTypeInterface;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Conditions\ConditionEvaluator;
use AdPresso\Conditions\Interfaces\ConditionInterface;

/**
 * Ad entity class.
 */
class Ad extends Entity {

	/**
	 * Get the ad type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->get_meta( 'ad_type', '' );
	}

	/**
	 * Get the ad type object.
	 *
	 * @return AdTypeInterface|null
	 */
	public function get_type_object(): ?AdTypeInterface {
		return AdTypeRegistry::get()->get_by_id( $this->get_type() );
	}

	/**
	 * @return string
	 */
	public function get_content(): string {
		return $this->post->post_content ?? '';
	}

	/**
	 * @param array $context_info
	 *
	 * @return void
	 */
	public function processBackendData( array $context_info = [] ): void {
		if ( $this->backend_processed ) {
			return;
		}

		$this->prepare_backend_data( $context_info );

		// 2. Scheduling
		if ( ! $this->_check_schedule( $context_info ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Not scheduled', 'adpresso' );
			$this->backend_processed = true;
			return;
		}

		// 3. Global Limits
		if ( $this->_is_limit_reached() ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Global limit reached', 'adpresso' );
			$this->backend_processed = true;
			return;
		}

		$this->is_backend_valid = true;
		$ad_type_object         = $this->get_type_object();

		if ( $ad_type_object && $ad_type_object->requires_js_rendering() ) {
			$this->requires_frontend_logic = true;
		}

		if ( ConditionHelper::tree_contains_frontend_conditions( $this->conditions_json ) ) {
			$this->requires_frontend_logic = true;
		}

		// TODO: Add frequency capping logic here if needed.
		$fc_rules = $this->get_meta( 'frequency_capping_rules' );
		if ( ! empty( $fc_rules ) ) {
			$this->requires_frontend_logic                   = true;
			$this->frontend_config_data['frequency_capping'] = $fc_rules;
		}

		if ( $ad_type_object ) {
			$type_config = $ad_type_object->get_frontend_config( $this );
			if ( ! empty( $type_config ) ) {
				$this->frontend_config_data = array_merge( $this->frontend_config_data, $type_config );
			}
		}

		$this->frontend_config_data['adId']           = $this->get_id();
		$this->frontend_config_data['type']           = $this->get_type();
		$this->frontend_config_data['name']           = $this->get_title() ?: __( '(No Name)', 'adpresso' );
		$this->frontend_config_data['layout_styles']  = $this->get_layout_styles_string();
		$this->frontend_config_data['custom_id']      = $this->get_meta( 'custom_id', '' );
		$this->frontend_config_data['custom_classes'] = $this->get_meta( 'custom_classes', '' );
		$this->frontend_config_data['inline_css']     = $this->get_meta( 'inline_css', '' );
		$this->frontend_config_data['custom_ad_code'] = $this->get_meta( 'custom_ad_code', '' );

		/**
		 * Filter to modify the frontend logic requirement for the ad.
		 */
		$this->requires_frontend_logic = apply_filters(
			'adpresso_ad_requires_frontend_logic',
			$this->requires_frontend_logic,
			$this
		);

		$this->backend_processed = true;
	}

	/**
	 * Check scheduling conditions for the ad.
	 * TODO: Needs to be implemented.
	 *
	 * @param array $context_info
	 *
	 * @return bool
	 */
	private function _check_schedule( array $context_info ): bool {
		return true;
	}

	/**
	 * Check limiter for the ad.
	 * TODO: Needs to be implemented.
	 *
	 * @return bool
	 */
	private function _is_limit_reached(): bool {
		return false;
	}

	/**
	 * Renders the ad for server-side rendering (SSR).
	 *
	 * @return string|null
	 */
	public function render_ssr(): ?string {
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}
		if ( ! $this->is_backend_valid || $this->requires_frontend_logic ) {
			return null;
		}

		$ad_type_object = $this->get_type_object();
		if ( $ad_type_object && method_exists( $ad_type_object, 'output' ) ) {
			return $ad_type_object->output( $this );
		}
		return null;
	}

	/**
	 *
	 *
	 * @param array $entities Group|Placement
	 *
	 * @return array
	 */
	public function get_used_in_format( array $entities ): array {
		$raw_entities = [];
		foreach ( $entities as $entity ) {
			if ( ! $entity instanceof Group && ! $entity instanceof Placement ) {
				continue;
			}
			$raw_entities[] = [
				'id'        => $entity->get_id(),
				'title'     => $entity->get_title(),
				'edit_link' => get_edit_post_link( $entity->get_id() ),
			];
		}
		return $raw_entities;
	}
}
