<?php

namespace AdPresso\Conditions;

use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

/**
 * Device Condition Class
 */
class DeviceCondition extends AbstractCondition {

	public function __construct() {
	}

	/**
	 * Returns the unique ID (slug) of the condition.
	 */
	public function get_id(): string {
		return 'device';
	}

	/**
	 * Returns the main label for the condition.
	 */
	public function get_label(): string {
		return __( 'Device', 'adpresso' );
	}

	/**
	 * @return string
	 */
	public function get_label_detailed(): string {
		return __( 'Device Type Condition', 'adpresso' );
	}

	/**
	 * Returns the group this condition belongs to for UI organization.
	 */
	public function get_group(): string {
		return __( 'Audience', 'adpresso' );
	}

	/**
	 * This condition MUST be evaluated in the visitor's browser.
	 */
	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_FRONTEND_JS;
	}

	/**
	 * Returns the supported operators (default: is, is_not).
	 */
	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is', 'adpresso' ),
			'is_not' => __( 'is not', 'adpresso' ),
		];
	}

	/**
	 * Configures the value selection field in the Admin UI.
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		return [
			'type'        => 'select',
			'options'     => [
				'mobile'  => __( 'Mobile (including Tablets)', 'adpresso' ),
				'desktop' => __( 'Desktop', 'adpresso' ),
			],
			'default'     => 'mobile',
			'description' => __( 'Show ads based on selected device types.', 'adpresso' ),
			'link' => 'https://wpadpresso.com/docs/conditions/device/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=cond-device&utm_content=modal',
		];
	}

	/**
	 * Formats the saved value for display.
	 */
	public function format_value( mixed $raw ): string {
		if ( $raw === 'mobile' ) {
			return __( 'Mobile', 'adpresso' );
		}
		if ( $raw === 'desktop' ) {
			return __( 'Desktop', 'adpresso' );
		}
		return (string) $raw;
	}

	/**
	 * The PHP evaluate method.
	 * Always returns true because the actual logic happens in JavaScript.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		return true;
	}
}
