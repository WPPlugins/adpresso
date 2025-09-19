<?php

namespace AdPresso\Interfaces;

use AdPresso\Entities\Group;

/**
 * Group type interface.
 * TODO: Superfluous at the moment, as we only have one 'default' group type.
 */
interface GroupTypeInterface {

	public function get_id(): string;

	public function get_label(): string;

	public function get_description(): string;

	public function is_premium(): bool;

	public function get_order(): int;

	public function output( Group $group, array $valid_ads ): ?string;

	public function register_fields(): void;

	public function requires_js_rendering(): bool;

	public function get_frontend_config(Group $group): array;
}
