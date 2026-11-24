<?php

namespace AdPresso\Entities;

use AdPresso\Conditions\Condition_Registry;
use AdPresso\Constants;
use AdPresso\Conditions\ConditionEvaluator;
use AdPresso\Conditions\ConditionHelper;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Core\Traits\DebuggableDecisionTrait;
use AdPresso\Groups\GroupTypeRegistry;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Infrastructure\SvgLoader;

/**
 * Group entity class.
 * It now relies on processed Ad objects from the repository and uses the
 * ConditionEvaluator for its own conditions.
 */
class Group extends Entity {

	use DebuggableDecisionTrait;

	/**
	 * @var array<int, Ad> Cache for valid child Ad objects after backend checks.
	 */
	private array $valid_child_ads = [];

	/** @var Ad[] Store the winning ads of the current render cycle */
	public array $last_rendered_ads = [];

	/**
	 * Shown when none of the group's ads can be displayed (meta general_fallback).
	 *
	 * @var Entity|null
	 */
	private ?Entity $fallback_entity = null;

	/**
	 * Groups resolving their fallback right now, so A -> B -> A ends.
	 *
	 * @var array<int|string, true>
	 */
	private static array $resolving_fallback = [];

	/**
	 * Gets the (default) GroupType object.
	 * @return Group|null
	 */
	public function get_type_object(): ?object {
		// For now, groups have a single default type.
		return GroupTypeRegistry::get()->get_by_id( 'default' );
	}

	/**
	 * Gets the raw ad IDs and weights assigned to this group.
	 *
	 * @return array<int, int> [ ad_id => weight ]
	 */
	public function get_raw_ad_data(): array {
		$data = $this->get_meta( 'ads_with_weights', [] );

		return is_array( $data ) ? array_map( 'intval', $data ) : [];
	}

	/**
	 * Whether Refresh can never change what is shown: fixed order and no tie between the last shown and the first hidden ad.
	 *
	 * @return bool
	 */
	public function has_static_refresh(): bool {
		if ( ! $this->get_meta( 'refresh', false ) || $this->get_meta( 'random', false ) ) {
			return false;
		}

		$weights = array_map( static fn( $weight ) => max( 1, $weight ), array_values( $this->get_raw_ad_data() ) );
		$limit   = (int) $this->get_meta( 'visible_ads', 1 );
		if ( ! $weights || $limit <= 0 || $limit >= count( $weights ) ) {
			return (bool) $weights;
		}

		rsort( $weights );

		return $weights[ $limit - 1 ] > $weights[ $limit ];
	}

	/**
	 * Gets the processed and backend-valid Ad objects for this group.
	 * This cache is populated by processBackendData().
	 *
	 * @return array<int, Ad> Array of Ad objects, keyed by Ad ID.
	 */
	public function get_valid_ads(): array {
		// Ensure data has been processed before returning.
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}

		return $this->valid_child_ads;
	}

	/**
	 * Max. number of ads in grid mode (columns x rows), shared by SSR and the JS config.
	 *
	 * @return int
	 */
	public function get_grid_limit(): int {
		// Default 2 rows, like the admin field.
		return max( 1, (int) $this->get_meta( 'columns', 3 ) ) * max( 1, (int) $this->get_meta( 'rows', 2 ) );
	}

	/**
	 * Responsive grid CSS scoped to this group (min width, full-width breakpoint), shared by SSR and the JS config.
	 *
	 * @return string CSS rules without <style> tag, '' if none.
	 */
	public function get_grid_css(): string {
		$min_width  = max( 0, (int) $this->get_meta( 'min_width', 0 ) );
		$full_width = max( 0, (int) $this->get_meta( 'full_width', 0 ) );
		$prefix     = sanitize_html_class( Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ) );
		$grid_class = '.' . $prefix . '-group-grid-' . (int) $this->get_id();

		$css = '';
		if ( $min_width > 0 ) {
			// Make sure that the grid stays responsive even if min_width is larger than the column width.
			$css .= $grid_class . '{grid-template-columns:repeat(auto-fit, minmax(' . $min_width . 'px, 1fr))!important}';
		}
		if ( $full_width > 0 ) {
			// After the min_width rule: same specificity and !important, so the later rule wins below the breakpoint.
			$css .= '@media(max-width:' . $full_width . 'px){' . $grid_class . '{grid-template-columns:1fr!important}}';
		}

		return $css;
	}

	/**
	 * Whether the group is output as a slider ('flex' is its legacy key).
	 *
	 * @return bool
	 */
	public function is_slider(): bool {
		return in_array( $this->get_meta( 'output', 'default' ), [ 'slider', 'flex' ], true );
	}

	/**
	 * Autoplay interval of the slider in ms, shared by SSR and the JS config.
	 *
	 * @return int
	 */
	public function get_slider_interval(): int {
		return max( 1000, (int) $this->get_meta( 'slider_interval', 3000 ) );
	}

	/**
	 * Slider CSS (same for every slider), shared by SSR and the JS config.
	 *
	 * @return string CSS rules without <style> tag.
	 */
	public static function get_slider_css(): string {
		$prefix = sanitize_html_class( Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ) );

		return str_replace(
			'.adpresso-',
			'.' . $prefix . '-',
			'.adpresso-slider-wrapper{position:relative;width:100%;overflow:hidden}'
			. '.adpresso-slider-container{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch}'
			. '.adpresso-slider-container::-webkit-scrollbar{display:none}'
			. '.adpresso-slider-slide{flex:0 0 100%;scroll-snap-align:start;display:flex;justify-content:center;align-items:center}'
		);
	}

	/**
	 * Marks all winning ads of this group as rendered.
	 */
	public function mark_as_rendered( bool $client_side = false ): void {
		foreach ( $this->last_rendered_ads as $ad ) {
			$ad->mark_as_rendered( $client_side );
		}
	}

	/**
	 * Runs all backend checks and prepares frontend data.
	 * This is the core logic for the group entity in the pipeline.
	 *
	 * @param array $context_info The current request context (optional).
	 *

	 */
	public function processBackendData( array $context_info = [] ): void {
		$this->reset_debug_log();

		if ( $this->backend_processed ) {
			return;
		}

		$this->prepare_backend_data( $context_info );

		if ( ! $this->is_backend_valid ) {
			return;
		}

		// Get assigned ads and check their validity.
		$raw_ad_data = $this->get_raw_ad_data();

		$ad_repo                = $raw_ad_data ? adpresso_get_ad_repository() : null;
		$group_item_requires_js = false;
		$child_ad_configs       = [];

		foreach ( array_keys( $raw_ad_data ) as $ad_id ) {
			$ad = $ad_repo->get( $ad_id );

			if ( ! $ad instanceof Ad ) {
				$this->log_decision( $ad_id, 'rejected_invalid', 'Child Ad is not an Ad object' );
				continue;
			}

			// Check the pre-calculated validity of the child ad.
			if ( ! $ad->is_backend_valid ) {
				$this->log_decision( $ad_id, 'rejected_invalid', 'Child Ad failed backend checks' );
				continue;
			}

			$this->log_decision( $ad_id, 'selected', 'Passed backend checks' );
			$this->valid_child_ads[ $ad_id ] = $ad;

			if ( $ad->requires_frontend_logic ) {
				$group_item_requires_js = true;
			}

			$ad_config                   = $ad->frontend_config_data;
			$ad_config['label_override'] = $ad->get_meta( 'label_override', '' );
			// Add its conditions if they need frontend evaluation.
			if ( ConditionHelper::tree_contains_frontend_conditions( $ad->conditions_json ) ) {
				$ad_config['conditions_json'] = $ad->get_frontend_conditions_json();
			}
			$child_ad_configs[ $ad_id ] = $ad_config;
		}

		$this->fallback_entity = $this->resolve_fallback_entity();

		// No valid ad left: only the group's fallback keeps it alive.
		if ( empty( $this->valid_child_ads ) && ! $this->fallback_entity ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = empty( $raw_ad_data )
				? __( 'Group contains no ads', 'adpresso' )
				: __( 'No valid ads available in group after backend checks', 'adpresso' );
			$this->backend_processed = true;

			return;
		}

		$this->is_backend_valid        = true;
		$this->requires_frontend_logic = $group_item_requires_js;
		// Without own ads the fallback is what shows, so its browser-side checks decide the path.
		if ( empty( $this->valid_child_ads ) && $this->fallback_entity->requires_frontend_logic ) {
			$this->requires_frontend_logic = true;
		}

		// Check if the group's own conditions require JS.
		if ( ConditionHelper::tree_contains_frontend_conditions( $this->conditions_json ) ) {
			$this->requires_frontend_logic = true;
		}

		// Assemble the final frontend_config_data for this group
		$this->frontend_config_data['type']        = 'group';
		$this->frontend_config_data['visible_ads'] = (int) $this->get_meta( 'visible_ads', 1 );
		$this->frontend_config_data['order'] = $this->get_meta( 'random', false ) ? 'random' : 'priority'; // Unset means priority, like SSR and headless.
		$this->frontend_config_data['ads']         = $child_ad_configs;
		$this->frontend_config_data['weights']     = $this->get_raw_ad_data();
		// Read by the JS renderer (rendering-pipeline.js): group context for tracking and the grid layout.
		$this->frontend_config_data['id']           = $this->get_id();
		$this->frontend_config_data['name']         = $this->get_title();
		$this->frontend_config_data['output_mode']  = $this->get_meta( 'output', 'default' );
		$this->frontend_config_data['columns']      = max( 1, (int) $this->get_meta( 'columns', 3 ) );
		$this->frontend_config_data['inner_margin'] = max( 0, (int) $this->get_meta( 'inner_margin', 2 ) );
		if ( $this->frontend_config_data['output_mode'] === 'grid' ) {
			$this->frontend_config_data['grid_limit'] = $this->get_grid_limit();
			$this->frontend_config_data['grid_css']   = $this->get_grid_css();
		}
		if ( $this->is_slider() ) {
			$this->frontend_config_data['slider_interval'] = $this->get_slider_interval();
			$this->frontend_config_data['slider_css']      = self::get_slider_css();
		}

		if ( $this->fallback_entity ) {
			// placement-controller.js tries it when the group selects no ad; consent-checked like the group itself.
			$this->frontend_config_data['fallback_item'] = Util::get_fallback_frontend_config( $this->fallback_entity );
		}

		if ( $this->get_meta( 'refresh', false ) ) {
			$this->frontend_config_data['refresh_config'] = [
				'enabled'  => true,
				'interval' => (int) $this->get_meta( 'refresh_interval', 2000 ),
			];
			$this->requires_frontend_logic                = true;
		}

		$this->backend_processed = true;
	}

	/**
	 * The group's fallback, shown when none of its ads can be displayed.
	 *
	 * @return Entity|null
	 */
	public function get_fallback_entity(): ?Entity {
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}

		return $this->fallback_entity;
	}

	/**
	 * Loads the fallback set in the group: a valid ad, or a group with valid ads of its own (no fallback chains).
	 *
	 * @return Entity|null
	 */
	private function resolve_fallback_entity(): ?Entity {
		$fallback_id = (int) $this->get_meta( 'general_fallback', 0 );
		$own_id      = $this->get_id();
		if ( $fallback_id <= 0 || $fallback_id === $own_id || isset( self::$resolving_fallback[ $own_id ] ) ) {
			return null;
		}

		self::$resolving_fallback[ $own_id ] = true;
		try {
			$entity = Util::get_entity_from_post( $fallback_id );
			// get_valid_ads() processes the group first.
			if ( $entity instanceof Group && ! $entity->get_valid_ads() ) {
				return null;
			}
			if ( ! ( $entity instanceof Ad || $entity instanceof Group ) || ! $entity->is_backend_valid ) {
				return null;
			}

			return $entity;
		} finally {
			unset( self::$resolving_fallback[ $own_id ] );
		}
	}

	/**
	 * Helper for the debugger. Returns a list of candidates with status.
	 * Combines the group log with the child ad logs.
	 *
	 * @return array
	 */
	public function get_debug_candidates_info(): array {
		$info    = [];
		$raw_ads = $this->get_raw_ad_data(); // All assigned ads (even invalid ones)
		$ad_repo = adpresso_get_ad_repository();

		foreach ( array_keys( $raw_ads ) as $ad_id ) {
			$ad = $ad_repo->get( $ad_id );
			if ( ! $ad ) {
				continue;
			}

			// Get the group decision for this ad.
			$group_decision = $this->get_decision_for( $ad_id );

			// Get the decision for the child ad itself.
			$ad_internal_log = method_exists( $ad, 'get_decision_for' )
				? $ad->get_decision_for( $ad->get_id() )
				: null;

			$status = $group_decision['status'] ?? 'unknown';
			$reason = $group_decision['reason'] ?? '';

			if ( $status === 'rejected_invalid' && $ad_internal_log ) {
				// Override the generic reason with the specific reason from the ad.
				$status = $ad_internal_log['status']; // e.g. 'rejected_schedule'
				$reason = $ad_internal_log['reason'];
			}

			$ad_id = $ad->get_id();

			$info[] = [
				'id'             => $ad_id,
				'title'          => $ad->get_title(),
				'type'           => $ad->get_type(),
				'status'         => $status,
				'reason'         => $reason,
				'backend_checks' => $ad->backend_checks ?? [],
				'edit_url'       => admin_url( sprintf( 'admin.php?page=adpresso-list-tables&tab=ads&action=edit&entity_type=ads&entity_id=%s', $ad_id ) ),
			];
		}

		return $info;
	}

	/**
	 * Generates the inner SSR content by delegating to the GroupType object.
	 *
	 * @param array $context
	 *
	 * @return string|null
	 */
	public function render_ssr( array $context = [] ): ?string {
		if ( ! $this->backend_processed ) {
			$this->processBackendData();
		}
		if ( ! $this->is_backend_valid || $this->requires_frontend_logic ) {
			return null;
		}
		$placement_id      = ! empty( $context['placement_id'] ) ? $context['placement_id'] : 0;
		$group_type_object = $this->get_type_object();

		if ( $group_type_object && method_exists( $group_type_object, 'output' ) ) {
			$valid_ads = $this->get_valid_ads();

			foreach ( $valid_ads as $ad_id => $ad ) {
				// Check if the display_only_once flag is set for this ad.
				$display_once = (bool) $ad->get_meta( 'display_only_once', false );

				if ( $display_once && apply_filters( 'adpresso_ad_display_limit_reached', false, $ad_id ) ) {
					// Ad was already rendered, remove it from the list.
					unset( $valid_ads[ $ad_id ] );

					$this->log_decision( $ad_id, 'rejected_display_once', 'Ad has already been rendered in this request.' );
				}
			}

			$output = null;
			if ( ! empty( $valid_ads ) ) {
				$group_context                 = $context;
				$group_context['placement_id'] = $placement_id;
				$group_context['group_id']     = $this->get_id();

				$output = $group_type_object->output(
					$this,
					apply_filters( 'adpresso_ssr_output_group_context', $group_context, $this ),
					$valid_ads
				);
			}

			return ( null === $output || '' === $output ) ? $this->render_fallback_ssr( $context ) : $output;
		}

		return null;
	}

	/**
	 * Server-side output of the group's fallback when the group itself shows nothing.
	 *
	 * @param array $context The render context the group got.
	 *
	 * @return string|null
	 */
	private function render_fallback_ssr( array $context ): ?string {
		$fallback = $this->fallback_entity;
		// Its browser-side conditions can't be checked here.
		if ( ! ( $fallback instanceof Ad || $fallback instanceof Group ) || $fallback->requires_frontend_logic || ! $fallback->can_be_displayed() ) {
			return null;
		}

		$this->log_decision( $fallback->get_id(), 'fallback', 'No ad of the group can be displayed, showing the group fallback.' );
		// Marks the ads as a fallback (FrontendAttributes), so the SSR scan of tracking.js can count it.
		$output = $fallback->render_ssr( array_merge( $context, [ 'fallback' => 'group' ] ) );
		if ( null === $output || '' === $output ) {
			return null;
		}

		// What was rendered, for mark_as_rendered() and the space reservation.
		$this->last_rendered_ads = $fallback instanceof Group ? $fallback->last_rendered_ads : [ $fallback->get_id() => $fallback ];

		return $output;
	}

	/**
	 * Prepares the entity's data for a REST API response.
	 * Extends the base method from the Entity class to add Group-specific data.
	 *
	 * @param bool $include_edit_only_data See Entity::prepare_for_rest_response().
	 *
	 * @return array The prepared data array for the REST response.
	 */
	public function prepare_for_rest_response( bool $include_edit_only_data = true ): array {
		$data        = parent::prepare_for_rest_response( $include_edit_only_data );
		$visible_ads = (int) ( $this->get_meta( 'visible_ads', 0 ) );
		$data['type']      = match ( true ) {
			$visible_ads === 1 => __( 'Single Ad', 'adpresso' ),
			$visible_ads > 1 => match ( $this->get_meta( 'output', 'default' ) ) {
				'slider' => __( 'Slider', 'adpresso' ),
				'grid' => __( 'Grid', 'adpresso' ),
				default => __( 'Sequence', 'adpresso' ),
			},
			default => __( 'Sequence', 'adpresso' ),
		};
		$data['shortcode'] = '[adpresso_group id="' . $this->get_id() . '"]';

		$raw_ad_data      = $this->get_raw_ad_data();
		$random           = (bool) $this->get_meta( 'random', '0' );
		$data['ads_info'] = sprintf(
			'%d Ads (%s)',
			count( $raw_ad_data ),
			$random ? __( 'Random', 'adpresso' ) : __( 'Weighted', 'adpresso' )
		);
		$data['output']   = match ( $data['meta_data']['output'] ?? 'default' ) {
			'slider' => __( 'Slider', 'adpresso' ),
			'grid' => __( 'Grid', 'adpresso' ),
			default => __( 'Sequence', 'adpresso' ),
		};

		$data['image']                         = SvgLoader::get( ADPRESSO_ABSPATH . $this->get_image(), [ 'class' => 'adpresso-icon-main' ] );
		$data['preview']                       = null;
		$data['used_in']                       = []; // Groups are not "used in" other items in the same way ads are.
		$data['meta_data']['ads_with_weights'] = $this->prepare_weights( $raw_ad_data );

		/**
		 * Filter the prepared data for a REST response.
		 */
		return apply_filters( 'adpresso_prepare_group_for_rest_response', $data, $this );
	}

	/**
	 * Returns the image of a group depending on settings.
	 *
	 * @return string
	 */
	public function get_image(): string {
		$image       = 'admin/assets/img/groups/ap-ui-grp-';
		$visible_ads = (int) ( $this->get_meta( 'visible_ads', 0 ) );
		$image       .= match ( true ) {
			$visible_ads === 1 => 'single.svg',
			$visible_ads > 1 => match ( $this->get_meta( 'output', 'default' ) ) {
				'slider' => 'slider.svg',
				'grid' => 'grid.svg',
				default => 'sequence.svg',
			},
			default => 'sequence.svg',
		};

		return $image;
	}

	/**
	 */
	private function prepare_weights( array $ads_with_weights = [] ): array {
		if ( empty( $ads_with_weights ) ) {
			return [];
		}
		$ad_repo      = adpresso_get_ad_repository();
		$hydrated_ads = [];
		foreach ( $ads_with_weights as $ad_id => $weight ) {
			$ad = $ad_repo->get( $ad_id, false );
			if ( ! $ad ) {
				continue;
			}

			$type_object = $ad->get_type_object();

			$hydrated_ads[] = [
				'id'         => $ad->get_id(),
				'title'      => [ 'raw' => $ad->get_title() ],
				'type'       => $ad->get_type(),
				'image'      => $ad->get_image(),
				'type_label' => $type_object ? $type_object->get_title() : $ad->get_type(),
				'status'     => $ad->get_post()->post_status,
				'conditions' => $ad->conditions_json ? json_decode( $ad->conditions_json, true ) : [],
				'weight'     => (int) $weight,
			];
		}
		usort( $hydrated_ads, function( $a, $b ) {
			return $b['weight'] - $a['weight'];
		} );

		return $hydrated_ads;
	}
}
