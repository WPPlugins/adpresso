<?php
namespace AdPresso\Fields;

class FieldNormalizer {

	public static function normalize( array $field ): array {
		if ( ! empty( $field['options_callback'] ) && is_callable( $field['options_callback'] ) ) {
			$field['options'] = call_user_func( $field['options_callback'] );
			unset( $field['options_callback'] );
		}

		if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
			foreach ( $field['options'] as $option_key => $option ) {
				if ( empty( $option['dependent_fields'] ) || ! is_array( $option['dependent_fields'] ) ) {
					continue;
				}

				$dependent_fields = $option['dependent_fields'];

				if ( isset( $dependent_fields['id'] ) ) {
					$field['options'][ $option_key ]['dependent_fields'] = self::normalize( $dependent_fields );
					continue;
				}

				foreach ( $dependent_fields as $dependent_key => $dependent_field ) {
					if ( is_array( $dependent_field ) ) {
						$field['options'][ $option_key ]['dependent_fields'][ $dependent_key ] = self::normalize( $dependent_field );
					}
				}
			}
		}

		return $field;
	}
}
