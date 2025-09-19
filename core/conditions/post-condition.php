<?php

namespace AdPresso\Conditions;

use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;
use AdPresso\Plugin;

/**
 * The Post/Page condition class.
 */
class Post_Condition extends AbstractCondition {

	public function get_id(): string {
		return 'post';
	}

	public function get_label(): string {
		return __( 'Post / Page', 'adpresso' );
	}

	/**
	 * @return string
	 */
	public function get_label_detailed(): string {
		return __( 'Post / Page condition', 'adpresso' );
	}

	public function get_group(): string {
		return __( 'Post', 'adpresso' );
	}

	/**
	 * Returns the execution context (default: Backend).
	 * Child classes should override this if they run in JS or AJAX.
	 *
	 * @return string
	 */
	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	/**
	 * Returns the supported operators (default: is, is_not).
	 * Child classes should override this to provide specific operators.
	 *
	 * @return array
	 */
	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is', 'adpresso' ),
			'is_not' => __( 'is not', 'adpresso' ),
		];
	}

	/**
	 * Returns the UI configuration for the post condition.
	 *
	 * @param array $stored_node_data
	 *
	 * @return array
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		$post_types = apply_filters( 'adpresso_condition_post_id_post_types', [ 'post', 'page' ] );

		// TODO: Check if only published posts are needed.
		$posts = get_posts( [
			'post_type'        => $post_types,
			'post_status'      => 'publish',
			'posts_per_page'   => apply_filters( 'adpresso_condition_post_id_select_limit', 100 ),
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		] );

		$options = [];
		if ( ! empty( $posts ) ) {
			foreach ( $posts as $p ) {
				// Add post title and type to the laber for better clarity.
				$options[ $p->ID ] = sprintf( '%s (%s)', esc_html( $p->post_title ), esc_html( $p->post_type ) );
			}
		}
		// Add already stored values that aren't in the list.
		$current_values = isset( $stored_node_data['value'] ) ? (array) $stored_node_data['value'] : [];
		foreach ( $current_values as $post_id ) {
			if ( is_numeric( $post_id ) && ! isset( $options[ $post_id ] ) ) {
				$p = get_post( (int) $post_id );
				if ( $p ) {
					$options[ $p->ID ] = sprintf( '%s (%s) - [%s]', esc_html( $p->post_title ), esc_html( $p->post_type ), __( 'selected', 'adpresso' ) );
				}
			}
		}

		return [
			'type'        => 'select',
			'multiple'    => true,
			'options'     => $options,
			'placeholder' => __( 'Select posts or pages...', 'adpresso' ),
			'description' => __( 'Show only on the selected posts or pages.', 'adpresso' ),
		];
	}

	/**
	 * Provides a default formatter for simple values.
	 * Child classes can override this for complex values (like Post IDs -> Titles).
	 *
	 * @param mixed $raw
	 *
	 * @return string
	 */
	public function format_value( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			$raw = [ $raw ];
		}
		$names = array_map( function( $id ) {
			if ( ! is_numeric( $id ) ) {
				return "Invalid ID";
			}
			$post = get_post( (int) $id );
			// Zeige Titel und Typ
			return $post ? sprintf( '%s (%s)', esc_html( $post->post_title ), esc_html( $post->post_type ) ) : "ID $id";
		}, $raw );
		return implode( ', ', $names );
	}

	/**
	 * Evaluates the post condition.
	 *
	 * @param string $operator The selected operator (e.g., 'is', 'contains').
	 * @param mixed  $value    The stored value (can be scalar, array, or object).
	 * @param Entity $entity   The entity (Ad, Group, Placement) being checked.
	 *
	 * @return bool True if the condition is met.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		if ( ! Plugin::get()->context['is_singular'] ) {
			return false;
		}

		$current_id = get_queried_object_id();
		if ( $current_id <= 0 ) {
			return false;
		}

		$selected_ids = array_map( 'intval', (array) $value );
		$selected_ids = array_filter( $selected_ids, fn( $id ) => $id > 0 ); // Remove invalid IDs

		if ( empty( $selected_ids ) ) {
			return true;
		}

		$is_match = in_array( $current_id, $selected_ids, true );

		if ( $operator === 'is' ) {
			return $is_match;
		}

		if ( $operator === 'is_not' ) {
			return ! $is_match;
		}

		// Unknown operator.
		return false;
	}
}
