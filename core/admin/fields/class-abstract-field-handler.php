<?php

namespace AdPresso\Fields;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base class for AJAX handlers that dynamically load and render fields.
 *
 * Child classes must implement the abstract methods to provide specific
 * action names, nonce actions, capabilities, and the field rendering logic.
 */
abstract class AbstractAjaxFieldsHandler {

	/**
	 * Returns the specific suffix for the AJAX action.
	 * Example: 'get_placement_type_fields' (full action will be 'wp_ajax_adpresso_get_placement_type_fields')
	 * The 'adpresso_' prefix will be added automatically.
	 *
	 * @return string The AJAX action suffix.
	 */
	abstract protected function get_ajax_action_suffix(): string;

	/**
	 * Returns the specific nonce action string for security verification.
	 *
	 * @return string The nonce action name.
	 */
	abstract protected function get_nonce_action(): string;

	/**
	 * Returns the WordPress capability required to execute this AJAX action.
	 *
	 * @return string The capability string (e.g., 'edit_posts', 'manage_options').
	 */
	abstract protected function get_required_capability(): string;

	/**
	 * Fetches and renders the HTML for the specific fields.
	 * This method is implemented by the child class to handle its specific logic.
	 *
	 * @param array $request_params Sanitized parameters received from the AJAX request (e.g., ['type_id' => 'xyz', 'post_id' => 123]).
	 *
	 * @return array The HTML string of the rendered fields.
	 */
	abstract protected function prepare_fields_html( array $request_params ): array;

	/**
	 * Registers the AJAX action hook(s).
	 * This method is typically called by the main plugin's loader for the handler instance.
	 */
	public function hooks(): void {
		$action_suffix = $this->get_ajax_action_suffix();
		if ( ! empty( $action_suffix ) ) {
			add_action( 'wp_ajax_adpresso_' . $action_suffix, [ $this, 'handle_ajax_request' ] );
		}
	}

	/**
	 * Handles the incoming AJAX request.
	 * Performs security checks, calls the child's method to get field HTML,
	 * and sends a JSON response.
	 * This method is typically marked as final to ensure a consistent AJAX handling flow.
	 */
	final public function handle_ajax_request(): void {
		if ( ! check_ajax_referer( $this->get_nonce_action(), '_ajax_nonce', false ) ) {
			wp_send_json_error( [
				'message' => __( 'Nonce verification failed. Security check.', 'adpresso' ),
			], 403 );
		}

		$capability = $this->get_required_capability();
		$post_id    = Params::post()->getId( 'post_id', 0 );

		if ( $post_id <= 0 || ! current_user_can( $capability, $post_id ) ) {
			wp_send_json_error( [
				'message' => __( 'You do not have sufficient permissions to perform this action.', 'adpresso' ),
			], 403 );
		}

		// Fetches parameters from the request.
		// Uses $_GET and $_POST to allow child classes to validate parameters more specifically.
		// Secure handling for all unknown parameters.
		$request_params = [];
		$post_handler   = Params::post();
		$get_handler    = Params::get();

		foreach ( array_keys( $_POST ) as $key ) {
			$request_params[ sanitize_key( $key ) ] = $post_handler->getString( $key );
		}

		foreach ( array_keys( $_GET ) as $key ) {
			$request_params[ sanitize_key( $key ) ] = $get_handler->getString( $key );
		}

		$rendered_html = $this->get_fields_html( $request_params );

		if ( $rendered_html === false ) {
			wp_send_json_error( [
				'message' => __( 'Failed to generate field HTML.', 'adpresso' ),
			], 500 );
		} else {
			wp_send_json_success( [ 'html' => $rendered_html ] );
		}
	}

	/**
	 * TODO: This method is used to create an entity object based on the post ID. Wrong place and potentially duplicate.
	 *
	 * @param int $post_id
	 *
	 * @return object|null
	 */
	protected function make_entity( int $post_id ): ?object {
		$post = get_post( $post_id );
		if ( $post->post_type === Constants::POST_TYPE_AD ) {
			return adpresso_get_ad_repository()->get( $post->ID );
		} elseif ( $post->post_type === Constants::POST_TYPE_GROUP ) {
			return adpresso_get_group_repository()->get( $post->ID );
		}

		return adpresso_get_placement_repository()->get( $post->ID );
	}

	/**
	 * Gets the HTML for the fields based on the request parameters.
	 *
	 * @param $request_params
	 *
	 * @return string|bool
	 */
	public function get_fields_html( $request_params ): string|bool {
		$post_id = $this->sanitize_param( 'post_id', $request_params, 'int', 0 );
		$entity  = $this->make_entity( $post_id );
		$fields  = $this->prepare_fields_html( $request_params );

		if ( empty( $fields ) ) {
			return '';
		}

		ob_start();

		$all_current_meta_values = [];
		if ( $post_id > 0 ) {
			$all_meta = get_post_meta( $post_id );
			foreach ( $all_meta as $meta_key => $value_array ) {
				// Only use meta keys that start with the defined prefix or are direct field IDs.
				if ( str_starts_with( $meta_key, Constants::META_PREFIX ) ) {
					$all_current_meta_values[ str_replace( Constants::META_PREFIX, '', $meta_key ) ] = $value_array[0] ?? null;
				} else {
					$all_current_meta_values[ $meta_key ] = $value_array[0] ?? null;
				}
			}
		}

		foreach ( $fields as $field_id_from_registry => $field ) {
			$field_id = $field['id'] ?? $field_id_from_registry;
			if ( empty( $field['id'] ) ) {
				$field['id'] = $field_id;
			}

			$value = $all_current_meta_values[ $field_id ] ?? $field['default'] ?? '';

			$render_args         = $field;
			$render_args['name'] = $field_id;
			if ( $field['type'] === 'html-editor' ) {
				$render_args['value'] = $entity->get_content();
			} else {
				$render_args['value'] = $value;
			}

			FieldRenderer::render( $render_args, $all_current_meta_values );
		}

		return ob_get_clean();
	}

	/**
	 * Sanitizes a single request parameter.
	 *
	 * @param string     $param_name    Name of the parameter to sanitize.
	 * @param array      $request_data  The array containing request data (usually $_GET or $_POST).
	 * @param string     $sanitize_type Type of sanitization to apply (e.g., 'text', 'int', 'key', 'url', 'textarea').
	 * @param mixed|null $default       Default value to return if the parameter is not set.
	 *
	 * @return mixed The sanitized value or the default value if the parameter is not set.
	 */
	protected function sanitize_param( string $param_name, array $request_data, string $sanitize_type = 'text', mixed $default = null ): mixed {
		if ( ! isset( $request_data[ $param_name ] ) ) {
			return $default;
		}

		$value = wp_unslash( $request_data[ $param_name ] );

		return match ( $sanitize_type ) {
			'int' => absint( $value ),
			'key' => sanitize_key( $value ),
			'url' => esc_url_raw( $value ),
			'textarea' => sanitize_textarea_field( $value ),
			default => sanitize_text_field( $value ),
		};
	}
}
