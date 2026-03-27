<?php

namespace AdPresso\Entities;

use AdPresso\Core\Traits\DebuggableDecisionTrait;
use AdPresso\Infrastructure\SvgLoader;
use AdPresso\Plugin;
use Exception;
use WP_Post;
use AdPresso\Conditions\ConditionHelper;
use AdPresso\Groups\GroupTypeRegistry;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Conditions\ConditionEvaluator;
use AdPresso\Conditions\Interfaces\ConditionInterface;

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
	 * Runs all backend checks and prepares frontend data.
	 * This is the core logic for the group entity in the pipeline.
	 *
	 * @param array $context_info The current request context (optional).
	 */
	public function processBackendData( array $context_info = [] ): void {
		$this->reset_debug_log();

		if ( $this->backend_processed ) {
			return;
		}

		// Step 1: Evaluate the Group's own conditions first.
		$this->conditions_json = $this->get_meta( 'conditions_tree' );
		$evaluator             = new ConditionEvaluator( Condition_Registry::get(), $this, ConditionInterface::CONTEXT_BACKEND );
		if ( ! $evaluator->evaluate_tree( $this->conditions_json ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Group conditions not met', 'adpresso' ) . ': ' . $evaluator->get_reason();
			$this->backend_processed = true;

			return;
		}

		// Step 2: Get assigned ads and check their validity.
		$raw_ad_data = $this->get_raw_ad_data();
		if ( empty( $raw_ad_data ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Group contains no ads', 'adpresso' );
			$this->backend_processed = true;

			return;
		}

		$ad_repo                = adpresso_get_ad_repository();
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

			$ad_config = $ad->frontend_config_data;
			// Add its conditions if they need frontend evaluation.
			if ( ConditionHelper::tree_contains_frontend_conditions( $ad->conditions_json ) ) {
				$ad_config['conditions_json'] = $ad->conditions_json;
			}
			$child_ad_configs[ $ad_id ] = $ad_config;
		}

		// Step 3: Check if any valid ads remain after filtering.
		if ( empty( $this->valid_child_ads ) ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'No valid ads available in group after backend checks', 'adpresso' );
			$this->backend_processed = true;

			return;
		}

		$this->is_backend_valid        = true;
		$this->requires_frontend_logic = $group_item_requires_js;

		// Also check if the group itself has settings that require JS (e.g., refresh)
		if ( $this->get_meta( 'refresh_enabled', false ) ) {
			$this->requires_frontend_logic = true;
		}

		// Check if the group's own conditions require JS.
		if ( ConditionHelper::tree_contains_frontend_conditions( $this->conditions_json ) ) {
			$this->requires_frontend_logic = true;
		}

		// Assemble the final frontend_config_data for this group
		$this->frontend_config_data['type']        = 'group';
		$this->frontend_config_data['visible_ads'] = (int) $this->get_meta( 'visible_ads', 1 );
		$this->frontend_config_data['order']       = $this->get_meta( 'order_type', 'random' );
		$this->frontend_config_data['ads']         = $child_ad_configs;
		$this->frontend_config_data['weights']     = $this->get_raw_ad_data();

		if ( $this->get_meta( 'refresh_enabled', false ) ) {
			$this->frontend_config_data['refresh_config'] = [
				'enabled'  => true,
				'interval' => (int) $this->get_meta( 'refresh_interval', 30000 ),
			];
		}

		$this->backend_processed = true;
	}

	/**
	 * Helper für den Debugger. Liefert die Liste aller Kandidaten mit Status.
	 * Kombiniert das Gruppen-Log mit den Logs der Child-Ads.
	 *
	 * @return array
	 */
	public function get_debug_candidates_info(): array {
		$info    = [];
		$raw_ads = $this->get_raw_ad_data(); // Alle zugeordneten Ads (auch ungültige)
		$ad_repo = adpresso_get_ad_repository();

		foreach ( array_keys( $raw_ads ) as $ad_id ) {
			$ad = $ad_repo->get( $ad_id );
			if ( ! $ad ) {
				continue;
			}

			// 1. Entscheidung der Gruppe abrufen
			$group_decision = $this->get_decision_for( $ad_id );

			// 2. Entscheidung der Ad selbst abrufen (falls vorhanden)
			// Da wir in Ad auch den Trait nutzen, können wir get_decision_for($ad_id) aufrufen?
			// Nein, die Ad loggt ihre eigene ID unter ihrer eigenen ID.
			// Also: $ad_log = $ad->get_decision_for($ad_id);
			// ACHTUNG: processBackendData muss gelaufen sein!
			$ad_internal_log = method_exists( $ad, 'get_decision_for' )
				? $ad->get_decision_for( $ad->get_id() )
				: null;

			// Logik zusammenführen:
			// Wenn die Gruppe sagt "invalid", dann schauen wir in die Ad, warum.
			$status = $group_decision['status'] ?? 'unknown';
			$reason = $group_decision['reason'] ?? '';

			if ( $status === 'rejected_invalid' && $ad_internal_log ) {
				// Wir überschreiben den generischen Grund "Child Ad failed..."
				// mit dem echten Grund aus der Ad (z.B. "Not scheduled").
				$status = $ad_internal_log['status']; // z.B. 'rejected_schedule'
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
		$placement_id = ! empty( $context['placement_id'] ) ? $context['placement_id'] : 0;

		$group_type_object = $this->get_type_object();
		if ( $group_type_object && method_exists( $group_type_object, 'output' ) ) {
			return $group_type_object->output( $this, apply_filters( 'adpresso_ssr_output_group_context', [ 'placement_id' => $placement_id, 'group_id' => $this->get_id() ], $this ), $this->get_valid_ads() );
		}

		return null;
	}

	/**
	 * Prepares the entity's data for a REST API response.
	 * Extends the base method from the Entity class to add Group-specific data.
	 *
	 * @return array The prepared data array for the REST response.
	 * @throws Exception
	 */
	public function prepare_for_rest_response(): array {
		$data        = parent::prepare_for_rest_response();
		$type_object = $this->get_type_object();
		// TODO: Add custom label here.
		$data['type']      = $type_object ? $type_object->get_label() : '';
		$data['shortcode'] = '[adpresso_group id="' . $this->get_id() . '"]';

		$raw_ad_data      = $this->get_raw_ad_data();
		$order_type       = $this->get_meta( 'order_type', 'random' );
		$data['ads_info'] = sprintf(
			'%d Ads (%s)',
			count( $raw_ad_data ),
			ucfirst( $order_type )
		);

		$data['image']                         = SvgLoader::get( ADPRESSO_ABSPATH . $this->get_image(), [ 'class' => 'adpresso-icon-main' ] );
		$data['preview']                       = null;
		$data['used_in']                       = []; // Groups are not "used in" other items in the same way ads are.
		$data['meta_data']['ads_with_weights'] = $this->prepare_weights( $raw_ad_data );

		return $data;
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
	 * @throws Exception
	 */
	private function prepare_weights( array $ads_with_weights = [] ): array {
		if ( empty( $ads_with_weights ) ) {
			return [];
		}
		$ad_repo = adpresso_get_ad_repository();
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
				'image'      => $type_object ? SvgLoader::get( ADPRESSO_ABSPATH . $type_object->get_image(), [ 'class' => 'adpresso-icon-main' ] ) : '',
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
