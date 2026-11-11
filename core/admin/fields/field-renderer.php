<?php

namespace AdPresso\Fields;

use AdPresso\Infrastructure\Settings;

/**
 * Renders all fields in the admin area.
 */
class FieldRenderer {

	/**
	 * Renders a field based on its type.
	 *
	 * @param array $field
	 *
	 * @return void
	 */
	public static function render( array $field ): void {
		$type      = $field['type'] ?? 'text';
		$view_path = ADPRESSO_ABSPATH . 'views/admin/fields/' . $type . '.php';

		$id              = $field['id'] ?? '';
		$wrapper_classes = [ 'adpresso-field-wrapper' ];
		$dependency_json = wp_json_encode( $field['depends_on'] ?? '' );
		if ( isset( $field['depends_on'] ) && is_array( $field['depends_on'] ) ) {
			$wrapper_classes[] = 'adpresso-field-wrapper__child';
			$wrapper_classes   = array_merge( $wrapper_classes, self::check_dependency( $field ) );
		}

		if ( $type === 'callback' ) {
			?>
			<div id="adpresso_wrapper_<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>" <?php echo $dependency_json ? sprintf( ' data-dependency-config="%s"', esc_attr( $dependency_json ) ) : ''; ?>>
				<?php
				if ( ! empty( $field['callback'] ) && is_callable( $field['callback'] ) ) {
					call_user_func( $field['callback'], $field );
				}
				?>
			</div>
			<?php
			return;
		}

		if ( ! file_exists( $view_path ) ) {
			return;
		}

		$name  = $field['name'] ?? ( $field['id'] ?? '' );
		$value = $field['value'] ?? '';
		$html  = $field['html'] ?? '';
		if ( is_callable( $html ) ) {
			$html = call_user_func( $html );
		}

		$options = [];
		if ( ! empty( $field['options'] ) ) {
			$options = $field['options'];
		} elseif ( ! empty( $field['options_callback'] ) && is_callable( $field['options_callback'] ) ) {
			$options = call_user_func( $field['options_callback'] );
		}

		$html_id         = $field['html_id'] ?? '';
		$html_class      = $field['html_class'] ?? '';
		$label           = $field['label'] ?? '';
		$desc            = $field['description'] ?? '';
		$notice          = $field['notice'] ?? '';
		$link            = $field['link'] ?? '';
		$text            = $field['text'] ?? '';
		$placeholder     = $field['placeholder'] ?? '';
		$checked         = ( $field['value'] ?? 0 ) === 1;
		$multiple        = $field['multiple'] ?? false;
		$name            .= $multiple ? '[]' : '';
		$min             = absint( $field['min'] ?? 0 );
		$max             = absint( $field['max'] ?? 0 );
		$step            = $field['step'] ?? '';
		$suffix          = $field['suffix'] ?? '';
		$highlighted     = $field['highlighted'] ?? false;
		$premium         = $field['premium'] ?? false;
		$disabled        = $field['disabled'] ?? $premium;
		$readonly        = $field['readonly'] ?? false;
		$required        = $field['required'] ?? false;
		$rows            = absint( $field['rows'] ?? '10' );
		$columns         = absint( $field['columns'] ?? '80' );
		$current_editor  = $field['editor_type'] ?? 'text';
		$section_premium = $field['section_config']['premium'] ?? false;

		do_action( 'adpresso/settings/field/' . $id . '/before', $field );
		?>
		<div id="adpresso_wrapper_<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>" <?php echo $dependency_json ? sprintf( ' data-dependency-config="%s"', esc_attr( $dependency_json ) ) : ''; ?>>
			<?php
			include $view_path;
			?>
		</div>
		<?php
		do_action( 'adpresso/settings/field/' . $id . '/after', $field );
	}

	/**
	 * Whether the stored settings hide this field via its depends_on.
	 *
	 * @param array $field The field config with its depends_on.
	 *
	 * @return bool
	 */
	public static function is_hidden_by_dependency( array $field ): bool {
		return isset( $field['depends_on'] ) && is_array( $field['depends_on'] ) && self::check_dependency( $field ) !== [];
	}

	/**
	 * Checks if a field is visible based on its dependencies.
	 *
	 * @param array $field
	 *
	 * @return array
	 */
	private static function check_dependency( array $field ): array {
		$visible         = true;
		$wrapper_classes = [];

		foreach ( $field['depends_on'] as $dep ) {
			$parent_id      = $dep['field_id'];
			$expected_value = $dep['value'];
			$operator       = $dep['operator'];

			$actual_value  = Settings::get_setting( $parent_id, null );
			$dependency_ok = false;

			$actual_numeric   = is_numeric( $actual_value ) ? (float) $actual_value : null;
			$expected_numeric = is_numeric( $expected_value ) ? (float) $expected_value : null;

			if ( $operator === 'is' ) {
				$dependency_ok = is_array( $expected_value )
					? in_array( $actual_value, $expected_value, true )
					: $actual_value == $expected_value;

				if ( ( $field['type'] ?? '' ) === 'checkbox' ) {
					$dependency_ok = $expected_value === '1'
						? ! empty( $actual_value )
						: empty( $actual_value );
				}
			} elseif ( $operator === 'is_not' ) {
				$dependency_ok = is_array( $expected_value )
					? ! in_array( $actual_value, $expected_value, true )
					: $actual_value != $expected_value;

				if ( ( $field['type'] ?? '' ) === 'checkbox' ) {
					$dependency_ok = $expected_value === '1'
						? empty( $actual_value )
						: ! empty( $actual_value );
				}
			} elseif ( $operator === 'is_greater_than' ) {
				if ( $actual_numeric !== null && $expected_numeric !== null ) {
					$dependency_ok = $actual_numeric > $expected_numeric;
				}
			} elseif ( $operator === 'is_smaller_than' ) {
				if ( $actual_numeric !== null && $expected_numeric !== null ) {
					$dependency_ok = $actual_numeric < $expected_numeric;
				}
			} elseif ( $operator === 'is_one_of' ) {
				if ( is_array( $expected_value ) ) {
					$expected_strings = array_map( 'strval', $expected_value );
					$dependency_ok    = in_array( (string) $actual_value, $expected_strings, true );
				}
			} elseif ( $operator === 'is_not_one_of' ) {
				if ( is_array( $expected_value ) ) {
					$expected_strings = array_map( 'strval', $expected_value );
					$dependency_ok    = ! in_array( (string) $actual_value, $expected_strings, true );
				}
			} elseif ( $operator === 'is_checked' ) {
				$dependency_ok = (string) $actual_value === '1';
			} elseif ( $operator === 'not_empty' ) {
				$dependency_ok = $actual_value !== null && $actual_value !== '';
			}

			if ( ! $dependency_ok ) {
				$visible = false;
				break; // One dependency isn't met, no need to check further.
			}
		}

		if ( ! $visible ) {
			$wrapper_classes[] = 'adpresso-field-hidden-by-dependency';
		}

		return $wrapper_classes;
	}
}
