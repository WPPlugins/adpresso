<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Infrastructure\Params;
use WP_Post;
use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Constants;

/**
 * Handles the "Conditions" metabox for ads, placements, and groups.
 */
class Conditions_Box extends AbstractMetaboxHandler {

	public const META_KEY_CONDITIONS = 'adpresso_conditions_tree';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_conditions';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_conditions';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Conditions', 'adpresso' );
	}

	/**
	 * Get the screen(s) where this metabox should be displayed.
	 */
	public function get_screen(): array {
		return [ Constants::POST_TYPE_AD, Constants::POST_TYPE_PLACEMENT, Constants::POST_TYPE_GROUP ];
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return null;
	}

	/**
	 * Displays the metabox content.
	 */
	public function display( WP_Post $post, array $box ): void {
		// Security: Add an additional nonce field for the save action.
		wp_nonce_field( 'adpresso_save_conditions_meta', 'adpresso_conditions_meta_nonce' );

		$saved_json = get_post_meta( $post->ID, self::META_KEY_CONDITIONS, true );
		$json_data  = json_decode( $saved_json, true )
			? $saved_json
			: wp_json_encode( [
				'outer_connector' => 'AND',
				'groups'          => [
					[ 'inner_connector' => 'AND', 'conditions' => [] ],
				],
			] );

		$this->enqueue_and_localize_assets( $post->ID );
		?>
		<div id="adpresso-condition-builder-root" class="adpresso-conditions-container">
			<p><?php esc_html_e( 'Loading Condition Builder...', 'adpresso' ); ?></p>
		</div>
		<textarea
			name="<?php echo esc_attr( self::META_KEY_CONDITIONS ); ?>"
			id="adpresso-conditions-json-input"
			style="display: none;"
		><?php echo esc_textarea( $json_data ); ?></textarea>
		<?php
	}

	/**
	 * Enqueues scripts and localizes data for the Condition Builder.
	 */
	private function enqueue_and_localize_assets( int $post_id ): void {
		$script_handle     = 'adpresso-condition-builder';
		$script_asset_path = ADPRESSO_ABSPATH . 'admin/assets/condition-builder/build/index.asset.php';
		$script_url        = ADPRESSO_BASE_URL . 'admin/assets/condition-builder/build/index.js';

		if ( ! file_exists( $script_asset_path ) ) {
			return;
		}
		$script_asset = require( $script_asset_path );

		wp_enqueue_script(
			$script_handle,
			$script_url,
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		wp_enqueue_style(
			$script_handle,
			ADPRESSO_BASE_URL . 'admin/assets/condition-builder/build/index.css',
			[],
			$script_asset['version']
		);

		wp_localize_script( $script_handle, 'adpressoConditionBuilderData', [
			'conditions' => $this->get_all_condition_configs(),
			'post_id'    => $post_id,
			'i18n'       => [ /* Add translation strings here */ ],
		] );
	}

	/**
	 * Gathers the configuration for all registered conditions for the JS app.
	 * @return array
	 */
	private function get_all_condition_configs(): array {
		$configs  = [];
		$registry = Condition_Registry::get();
		foreach ( $registry->get_all_conditions() as $condition ) {
			$configs[ $condition->get_id() ] = [
				'label'      => $condition->get_label(),
				'group'      => $condition->get_group(),
				'operators'  => $condition->get_supported_operators(),
				'valueField' => $condition->get_value_config(),
			];
		}
		return $configs;
	}

	/**
	 * Recursively renders the condition tree.
	 *
	 * @param array $node                        The actual node data (group or condition)
	 * @param array $available_conditions_for_ui Prepared list for type dropdown.
	 * @param array $condition_type_details      Details (operator, value config) for type.
	 * @param bool  $is_root                     If it's the root node. Can't be removed.
	 */
	private function render_condition_node( array $node, array $available_conditions_for_ui, array $condition_type_details, bool $is_root = false ): void {
		$node_id = 'node_' . bin2hex( random_bytes( 4 ) );

		if ( isset( $node['connector'] ) ) { // It's a group node.
			$connector = strtoupper( $node['connector'] ?? 'AND' );
			?>
			<div class="adpresso-condition-group" data-node-type="group" data-node-id="<?php echo esc_attr( $node_id ); ?>">
				<div class="adpresso-group-header">
					<label>
						<select class="adpresso-group-connector" name="connector_<?php echo esc_attr( $node_id ); ?>">
							<option value="AND" <?php selected( $connector, 'AND' ); ?>><?php esc_html_e( 'All (AND)', 'adpresso' ); ?></option>
							<option value="OR" <?php selected( $connector, 'OR' ); ?>><?php esc_html_e( 'Any (OR)', 'adpresso' ); ?></option>
						</select>
					</label>
					<?php esc_html_e( 'of the following conditions must be met:', 'adpresso' ); ?>
					<div class="adpresso-group-actions">
						<button type="button" class="button button-secondary adpresso-add-condition-button"><?php esc_html_e( '+ Add Condition', 'adpresso' ); ?></button>
						<button type="button" class="button button-secondary adpresso-add-group-button"><?php esc_html_e( '+ Add Group', 'adpresso' ); ?></button>
						<?php if ( ! $is_root ): ?>
							<button type="button" class="button button-link adpresso-remove-button"><?php esc_html_e( 'Remove Group', 'adpresso' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
				<div class="adpresso-group-children">
					<?php
					if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
						foreach ( $node['children'] as $child_node ) {
							$this->render_condition_node( $child_node, $available_conditions_for_ui, $condition_type_details ); // Children are never a root node.
						}
					} else {
						echo '<p class="adpresso-no-conditions">' . esc_html__( 'No conditions added to this group yet.', 'adpresso' ) . '</p>';
					}
					?>
				</div>
			</div>
			<?php
		} elseif ( isset( $node['type'] ) ) { // It's a condition node
			$condition_type_id = $node['type'];
			$operator          = $node['operator'] ?? 'is'; // Get a saved operator or default to 'is'
			$value             = $node['value'] ?? null; // Get saved value or default to null

			// Get details for the current condition type.
			$current_type_details = $condition_type_details[ $condition_type_id ] ?? null;
			$operators            = $current_type_details['operators'] ?? [ 'is' => 'is', 'is_not' => 'is not' ];
			$value_config         = $current_type_details['value_config'] ?? [ 'type' => 'text' ]; // Fallback

			?>
			<div class="adpresso-condition-item" data-node-type="condition" data-condition-type="<?php echo esc_attr( $condition_type_id ); ?>" data-node-id="<?php echo esc_attr( $node_id ); ?>">
				<div class="adpresso-condition-row">
					<label>
						<select class="adpresso-condition-type-select" name="type_<?php echo esc_attr( $node_id ); ?>">
							<?php foreach ( $available_conditions_for_ui as $group_label => $conditions ): ?>
								<optgroup label="<?php echo esc_attr( $group_label ); ?>">
									<?php foreach ( $conditions as $id => $label ): ?>
										<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $condition_type_id, $id ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
					</label>

					<label>
						<select class="adpresso-condition-operator-select" name="operator_<?php echo esc_attr( $node_id ); ?>">
							<?php foreach ( $operators as $op_id => $op_label ): ?>
								<option value="<?php echo esc_attr( $op_id ); ?>" <?php selected( $operator, $op_id ); ?>>
									<?php echo esc_html( $op_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>

					<div class="adpresso-condition-value-container">
						<?php // Renders the initial value field based on the value config. ?>
						<?php $this->render_value_field( $value_config, $value, $node_id ); ?>
					</div>

					<button type="button" class="button button-link adpresso-remove-button"><?php esc_html_e( 'Remove', 'adpresso' ); ?></button>
				</div>
			</div>
			<?php
		}
	}

	/**
	 * Helper method to render the PHP value field.
	 */
	private function render_value_field( array $value_config, mixed $current_value, string $node_id ): void {
		$field_type = $value_config['type'] ?? 'text';
		$field_name = 'value_' . $node_id;
		$field_id   = 'field_' . $node_id;

		// TODO: Consider a FieldRenderer class to handle this logic.
		echo '<div class="adpresso-value-field-wrapper" data-field-type="' . esc_attr( $field_type ) . '">';

		if ( $field_type === 'select' ) {
			$multiple = $value_config['multiple'] ?? false;
			$options  = $value_config['options'] ?? [];
			echo '<select ' . ( $multiple ? 'multiple ' : '' ) . 'name="' . esc_attr( $field_name ) . ( $multiple ? '[]' : '' ) . '" id="' . esc_attr( $field_id ) . '" class="adpresso-condition-value-input">';
			if ( ! $multiple && isset( $value_config['placeholder'] ) ) {
				echo '<option value="">' . esc_html( $value_config['placeholder'] ) . '</option>';
			}
			foreach ( $options as $opt_val => $opt_label ) {
				$is_selected = $multiple ? in_array( (string) $opt_val, (array) $current_value ) : ( $current_value == $opt_val );
				echo '<option value="' . esc_attr( $opt_val ) . '" ' . selected( $is_selected, true, false ) . '>' . esc_html( $opt_label ) . '</option>';
			}
			echo '</select>';
		} elseif ( $field_type === 'key-value-pair' ) {
			$current_key       = $current_value['key'] ?? '';
			$current_val       = $current_value['value'] ?? '';
			$key_placeholder   = $value_config['key_placeholder'] ?? 'Meta Key';
			$value_placeholder = $value_config['value_placeholder'] ?? 'Meta Value';
			echo '<input type="text" name="' . esc_attr( $field_name ) . '[key]" value="' . esc_attr( $current_key ) . '" placeholder="' . esc_attr( $key_placeholder ) . '" class="adpresso-condition-value-input adpresso-key-input">';
			echo ' ';
			echo '<input type="text" name="' . esc_attr( $field_name ) . '[value]" value="' . esc_attr( $current_val ) . '" placeholder="' . esc_attr( $value_placeholder ) . '" class="adpresso-condition-value-input adpresso-value-input">';
		} else { // Default: text
			echo '<input type="text" name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $field_id ) . '" value="' . esc_attr( is_array( $current_value ) ? implode( ',', $current_value ) : $current_value ?? '' ) . '" placeholder="' . esc_attr( $value_config['placeholder'] ?? '' ) . '" class="adpresso-condition-value-input">';
		}
		echo '</div>';
	}

	/**
	 * Save the fields of this metabox.
	 *
	 * @param int $post_id The ID of the post being saved.
	 *
	 * @internal This method should not be called directly. Security checks (nonce verification,
	 *           capability checks) are handled by the calling orchestrator class (e.g., Metabox_Ad).
	 */
	public function save( int $post_id ): void {
		// Security checks should be handled by the orchestrator class (Metabox_Ad etc.),
		//  nevertheless, we add a specific nonce check here as an extra layer since the conditions box is a complex component.
		$nonce_value = Params::post()->getString( 'adpresso_conditions_meta_nonce' );
		if ( ! $nonce_value || ! wp_verify_nonce( $nonce_value, 'adpresso_save_conditions_meta' ) ) {
			return;
		}

		$data = Params::post()->getDecodedJson( self::META_KEY_CONDITIONS );
		if ( empty( $data ) ) {
			delete_post_meta( $post_id, self::META_KEY_CONDITIONS );
			return;
		}
		$sanitized_data = $this->sanitize_tree( $data );
		// Only save if there are any groups with conditions left after sanitization
		if ( ! empty( $sanitized_data['groups'] ) && ! empty( $sanitized_data['groups'][0]['conditions'] ) ) {
			update_post_meta( $post_id, self::META_KEY_CONDITIONS, wp_slash( wp_json_encode( $sanitized_data ) ) );
		} else {
			delete_post_meta( $post_id, self::META_KEY_CONDITIONS );
		}
	}

	/**
	 * Recursively sanitizes the condition tree.
	 *
	 * @param array $tree The decoded JSON tree from the user input.
	 *
	 * @return array The sanitized tree.
	 */
	private function sanitize_tree( array $tree ): array {
		$sanitized_tree = [];

		// Sanitize the outer connector
		$sanitized_tree['outer_connector'] = ( ( $tree['outer_connector'] ?? 'AND' ) === 'OR' ) ? 'OR' : 'AND';
		$sanitized_tree['groups']          = [];

		if ( isset( $tree['groups'] ) && is_array( $tree['groups'] ) ) {
			foreach ( $tree['groups'] as $group_node ) {
				if ( ! is_array( $group_node ) ) {
					continue;
				}

				$sanitized_group = $this->sanitize_group( $group_node );

				// Only add the group if it contains valid conditions after sanitization
				if ( ! empty( $sanitized_group['conditions'] ) ) {
					$sanitized_tree['groups'][] = $sanitized_group;
				}
			}
		}

		return $sanitized_tree;
	}

	/**
	 * Helper function to sanitize a single group node.
	 *
	 * @param array $group The group array.
	 *
	 * @return array The sanitized group.
	 */
	private function sanitize_group( array $group ): array {
		$sanitized_group                    = [];
		$sanitized_group['inner_connector'] = ( ( $group['inner_connector'] ?? 'AND' ) === 'OR' ) ? 'OR' : 'AND';
		$sanitized_group['conditions']      = [];

		if ( isset( $group['conditions'] ) && is_array( $group['conditions'] ) ) {
			foreach ( $group['conditions'] as $condition_node ) {
				if ( ! is_array( $condition_node ) ) {
					continue;
				}

				$sanitized_condition = $this->sanitize_condition( $condition_node );

				// Only add the condition if it's valid and has a value
				if ( ! empty( $sanitized_condition ) ) {
					$sanitized_group['conditions'][] = $sanitized_condition;
				}
			}
		}

		return $sanitized_group;
	}

	/**
	 * Helper function to sanitize a single condition leaf node.
	 *
	 * @param array $condition The condition array from user input.
	 *
	 * @return array The sanitized condition, or an empty array if invalid.
	 */
	private function sanitize_condition( array $condition ): array {
		$sanitized_condition = [];
		$registry            = Condition_Registry::get();

		$type             = $condition['type'] ?? '';
		$condition_object = $registry->get_condition( $type );
		if ( ! $condition_object ) {
			return [];
		}
		$sanitized_condition['type'] = $type;
		$sanitized_condition['id']   = sanitize_key( $condition['id'] ?? '' );

		$operator = $condition['operator'] ?? '';
		if ( ! array_key_exists( $operator, $condition_object->get_supported_operators() ) ) {
			$operator = array_key_first( $condition_object->get_supported_operators() );
		}
		$sanitized_condition['operator'] = $operator;

		$raw_value       = $condition['value'] ?? null;
		$sanitized_value = $condition_object->sanitize_value( $raw_value );

		// Discard conditions with empty values
		if ( $sanitized_value === null || $sanitized_value === '' || ( is_array( $sanitized_value ) && empty( $sanitized_value ) ) ) {
			return [];
		}

		$sanitized_condition['value'] = $sanitized_value;

		return $sanitized_condition;
	}
}
