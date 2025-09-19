<?php

namespace AdPresso\Entities;

use AdPresso\Conditions\Condition_Registry;
use AdPresso\Conditions\ConditionEvaluator;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Constants;
use AdPresso\Infrastructure\MetaHandler;
use AdPresso\Infrastructure\Util;
use WP_Post;

/**
 * Abstract base class for all entities in AdPresso.
 */
abstract class Entity {
	protected ?WP_Post    $post            = null;
	protected array       $frontend_config = [];
	protected MetaHandler $meta;
	protected string      $public_id;

	/** @var bool Were the backend checks for this entity already processed */
	protected bool $backend_processed = false;

	/** @var bool Is this entity valid after the backend checks? */
	public bool $is_backend_valid = false;

	/** @var string|null Backend-reason why the ad is invalid. */
	public ?string $skip_reason = null;

	/** @var bool Does this entity requires frontend logic? */
	public bool $requires_frontend_logic = false;

	/** @var array Processed configuration data for the frontend. */
	public array $frontend_config_data = [];

	/** @var string|null Raw JSON string of the conditions to evaluate. */
	public ?string $conditions_json = null;

	protected bool $is_virtual = false;

	protected array $virtual_data = [];

	/**
	 * @param WP_Post|null $post
	 * @param array        $virtual_data
	 */
	public function __construct( ?WP_Post $post = null, array $virtual_data = [] ) {
		$this->is_virtual   = is_null( $post );
		$this->virtual_data = $virtual_data;
		if ( ! $this->is_virtual ) {
			$this->post = $post;
			$this->meta = new MetaHandler( $post->ID );
		}
		$this->public_id = Util::create_random_id( 24 );
	}

	/**
	 * Get the ID of this entity.
	 * Returns 0 for virtual entities (those without a WP_Post).
	 *
	 * @return int
	 */
	public function get_id(): int {
		return $this->is_virtual ? 0 : $this->post->ID;
	}

	/**
	 * Return the public ID of this entity.
	 *
	 * @return string
	 */
	public function get_public_id(): string {
		return $this->public_id;
	}

	/**
	 * @return string
	 */
	public function get_title(): string {
		return $this->post->post_title ?? __( '(No Title)', 'adpresso' );
	}

	/**
	 * Get the post object for this entity.
	 *
	 * @return WP_Post|null
	 */
	public function get_post(): ?WP_Post {
		return $this->post ?? null;
	}

	/**
	 * Get a specific meta value for this entity.
	 * If the entity is virtual, it will return the value from the virtual data array.
	 *
	 * @param string     $key
	 * @param mixed|null $default
	 * @param bool       $single
	 *
	 * @return mixed
	 */
	public function get_meta( string $key, mixed $default = null, bool $single = true ): mixed {
		if ( $this->is_virtual ) {
			return $this->virtual_data[ $key ] ?? $default;
		}

		return $this->meta->get( $key, $default, $single );
	}

	/**
	 * Set a specific meta value for this entity.
	 *
	 * @param string $key
	 * @param mixed  $value
	 *
	 * @return void
	 */
	public function set_meta( string $key, mixed $value ): void {
		$this->meta->set( $key, $value );
	}

	/**
	 * Get the frontend configuration for this entity.
	 *
	 * @return array
	 */
	public function get_frontend_config(): array {
		return $this->frontend_config;
	}

	/**
	 * Get the corresponding type object (e.g., AdType, GroupType, PlacementType).
	 * Must be implemented by child classes.
	 *
	 * @return object|null The type object instance or null if not found.
	 */
	abstract public function get_type_object(): ?object;

	/**
	 * Duplicate this entity.
	 *
	 * @return int|null
	 */
	public function duplicate(): ?int {
		$post = get_post( $this->get_id() );

		if ( ! $post ) {
			return null;
		}

		$copy_suffix = ' (' . __( 'Copy', 'adpresso' ) . ' ' . current_time( 'Y-m-d H:i:s' ) . ')';

		$new_post_data = [
			'post_type'    => $post->post_type,
			'post_title'   => $post->post_title . $copy_suffix,
			'post_content' => $post->post_content,
			'post_status'  => 'draft',
			'post_author'  => get_current_user_id(),
		];

		$new_post_id = wp_insert_post( wp_slash( $new_post_data ) );

		if ( ! $new_post_id || is_wp_error( $new_post_id ) ) {
			return null;
		}

		// Copy meta data and avoid copying certain keys.
		$blacklist = [
			'_edit_lock',
			'_edit_last',
			'_wp_old_slug',
		];
		$meta      = get_post_meta( $this->get_id() );
		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, $blacklist, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_post_id, $key, maybe_unserialize( $value ) );
			}
		}

		return $new_post_id;
	}

	/**
	 * Get the layout styles as a string for this entity.
	 *
	 * @return string
	 */
	public function get_layout_styles_string(): string {
		$styles          = [];
		$layout_settings = $this->get_meta( 'layout_settings', [], true );

		if ( empty( $layout_settings ) ) {
			return '';
		}

		$margins = $layout_settings['margin'] ?? [];
		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $direction ) {
			if ( isset( $margins[ $direction ] ) && is_numeric( $margins[ $direction ] ) ) {
				$styles[] = sprintf( 'margin-%s: %dpx;', $direction, (int) $margins[ $direction ] );
			}
		}

		$position                = $layout_settings['position'] ?? 'none';
		$needs_clearfix_behavior = false;

		switch ( $position ) {
			case 'left_float':
			case 'left_nofloat': // 'left_nofloat' can also be display: block; margin-right: auto;
				$styles[]                = 'float: left;';
				$needs_clearfix_behavior = true;
				break;
			case 'right_float':
			case 'right_nofloat':
				$styles[]                = 'float: right;';
				$needs_clearfix_behavior = true;
				break;
			case 'center_nofloat':
				$styles[] = 'display: block;';
				$styles[] = 'margin-left: auto;';
				$styles[] = 'margin-right: auto;';
				// text-align: center is for the content of the wrapper, not the wrapper itself.
				$styles[] = 'text-align: center;';
				break;
			case 'none':
			default:
				break;
		}

		// Handle the dimensions of the entity.
		$apply_dimensions = $this->get_meta( Constants::META_PREFIX . 'apply_dimensions', false );
		if ( $apply_dimensions ) {
			$width = $this->get_meta( Constants::META_PREFIX . 'width' );
			if ( is_numeric( $width ) ) {
				$styles[] = "width: {$width}px;";
			} elseif ( is_string( $width ) && ( str_ends_with( $width, '%' ) || $width === 'auto' ) ) {
				$styles[] = "width: {$width};";
			}

			$height = $this->get_meta( Constants::META_PREFIX . 'height' );
			if ( is_numeric( $height ) ) {
				$styles[] = "height: {$height}px;";
			} elseif ( is_string( $height ) && ( str_ends_with( $height, '%' ) || $height === 'auto' ) ) {
				$styles[] = "height: {$height};";
			}
		}

		// Handle the clearfix behavior.
		// A simple way to contain floated elements is to use overflow: hidden/auto on the wrapper.
		// Or the user can add a clearfix class.
		// If the wrapper itself is floated, the parent element needs the clearfix.
		if ( $needs_clearfix_behavior ) {
			// $styles[] = 'overflow: hidden;'; // a useful method to contain floats
			// Or we leave it to the user to add a clearfix class.
			// For the wrapper itself, overflow:hidden is an option if it contains other floats.
			// If the wrapper *itself* floats, the parent element needs the clearfix.
		}

		return trim( implode( ' ', $styles ) );
	}

	/**
	 * Prepares the backend data for this entity, so it's ready to get process in its specific entity class.
	 *
	 * @param array $context_info
	 *
	 * @return void
	 */
	protected function prepare_backend_data( array $context_info = [] ): void {

		// Standardwerte
		$this->is_backend_valid        = true;
		$this->skip_reason             = null;
		$this->requires_frontend_logic = false;
		$this->frontend_config_data    = [];
		$this->conditions_json         = $this->get_meta( 'conditions_tree' );

		$registry       = Condition_Registry::get();
		$evaluator      = new ConditionEvaluator( $registry, $this, ConditionInterface::CONTEXT_BACKEND );
		$conditions_met = $evaluator->evaluate_tree( $this->conditions_json, $this->get_id() );
		$conditions_met = apply_filters( 'adpresso_placement_backend_conditions_met', $conditions_met, $this, $context_info );
		if ( ! $conditions_met ) {
			$this->is_backend_valid  = false;
			$this->skip_reason       = __( 'Backend conditions not met', 'adpresso' ) . ': ' . $evaluator->get_reason();
			$this->backend_processed = true;
		}
	}
}
