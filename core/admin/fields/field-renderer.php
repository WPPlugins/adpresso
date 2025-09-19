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
	 * @param array $tab_options
	 *
	 * @return void
	 */
	public static function render( array $field ): void {
		$type      = $field['type'] ?? 'text';
		$view_path = ADPRESSO_ABSPATH . 'views/admin/fields/' . $type . '.php';

		if ( ! file_exists( $view_path ) ) {
			return;
		}

		$id    = $field['id'] ?? '';
		$name  = $field['name'] ?? ( $field['id'] ?? '' );
		$value = $field['value'] ?? '';
		$html  = $field['html'] ?? '';
//		$options = $field['options'] ?? [];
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
		$text            = $field['text'] ?? '';
		$placeholder     = $field['placeholder'] ?? '';
		$checked         = ( $field['value'] ?? 0 ) === 1;
		$multiple        = $field['multiple'] ?? false;
		$name            .= $multiple ? '[]' : '';
		$min             = absint( $field['min'] ?? 0 );
		$max             = absint( $field['max'] ?? 0 );
		$suffix          = $field['suffix'] ?? '';
		$premium         = $field['premium'] ?? false;
		$disabled        = $field['disabled'] ?? $premium;
		$readonly        = $field['readonly'] ?? false;
		$rows            = absint( $field['rows'] ?? '10' );
		$columns         = absint( $field['columns'] ?? '80' );
		$current_editor  = $field['editor_type'] ?? 'text';
		$wrapper_classes = [ 'adpresso-field-wrapper' ];
		$dependency_json = wp_json_encode( $field['depends_on'] ?? '' );
		if ( isset( $field['depends_on'] ) && is_array( $field['depends_on'] ) ) {
			$wrapper_classes = array_merge( $wrapper_classes, self::check_dependency( $field ) );
		}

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
	 * Checks if a field is visible based on its dependencies.
	 *
	 * @param $field
	 * @param $options
	 *
	 * @return array
	 */
	private static function check_dependency( array $field ): array {
		$visible         = true;
		$wrapper_classes = [];
		foreach ( $field['depends_on'] as $dep ) {
			$parent_id      = $dep['field_id'];
			$expected_value = $dep['value'];
			$operator       = $dep['operator']; // 'is' oder 'is_not'

			// Hole den aktuellen Wert des Master-Feldes aus $options
			$actual_value = Settings::get_setting( $parent_id, null );
			// Für Checkboxen ist der Wert '1' wenn gesetzt, oder nicht im Array/null wenn nicht.
			// Der Vergleich muss das berücksichtigen.

			$dependency_ok = false;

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
			}

			if ( ! $dependency_ok ) {
				$visible = false;
				break; // one dependency not met, no need to check further.
			}
		}

		if ( ! $visible ) {
			$wrapper_classes[] = 'adpresso-field-hidden-by-dependency';
		}

		return $wrapper_classes;
	}
}
