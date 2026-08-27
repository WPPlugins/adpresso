<?php

namespace AdPresso\Placements\Types;

use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Interfaces\PlacementTypeInterface;

/**
 * Injects ads into the content of a post or page.
 */
class Content implements PlacementTypeInterface {

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'content';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'In Content', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Inject your ads into post content at flexible positions such as after a specific paragraph, at the top or bottom of the post.', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-content.svg';
	}

	/**
	 * Returns the placement type order.
	 * @return int
	 */
	public function get_order(): int {
		return 20;
	}

	/**
	 * True if the placement type should be wrapped in a container.
	 * @return bool
	 */
	public function should_wrap(): bool {
		return true;
	}

	/**
	 * True if the placement type is premium.
	 * @return bool
	 */
	public function is_premium(): bool {
		return false;
	}

	/**
	 * Mark, if the ad type needs to be rendered in the Frontend or backend.
	 *
	 * @return bool
	 */
	public function requires_js_rendering(): bool {
		return false;
	}

	/**
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {

	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(): string {
		return '';
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		$fields = [
			[
				'id'                => 'position_after',
				'type'              => 'number',
				'sanitize_callback' => 'absint',
				'label'             => __( 'Element count', 'adpresso' ),
				'default'           => '1',
				'min'               => 0,
				'description'       => __( 'Enter the number of the HTML element to be used as the anchor for this placement.', 'adpresso' ),
			],
			[
				'id'            => 'injection_method',
				'type'          => 'button_group',
				'label'         => __( 'Insert', 'adpresso' ),
				'default'       => 'after',
				'sanitize_type' => 'key',
				'options'       => [
					[ 'key' => 'before', 'label' => __( 'Before', 'adpresso' ) ],
					[ 'key' => 'after', 'label' => __( 'After', 'adpresso' ) ],
				],
			],
			[
				'id'                => 'position_element',
				'type'              => 'select',
				'sanitize_callback' => 'sanitize_key',
				'label'             => __( 'HTML Element', 'adpresso' ),
				'options'           => [
					__( 'Text & structure', 'adpresso' ) => [
						'p'          => __( 'Paragraph (<p>)', 'adpresso' ),
						'blockquote' => __( 'Blockquote (<blockquote>)', 'adpresso' ),
						'hr'         => __( 'Horizontal Rule (<hr>)', 'adpresso' ),
					],
					__( 'Headings', 'adpresso' )         => [
						'h2' => __( 'Heading 2 (<h2>)', 'adpresso' ),
						'h3' => __( 'Heading 3 (<h3>)', 'adpresso' ),
						'h4' => __( 'Heading 4 (<h4>)', 'adpresso' ),
						'h5' => __( 'Heading 5 (<h5>)', 'adpresso' ),
						'h6' => __( 'Heading 6 (<h6>)', 'adpresso' ),
					],
					__( 'Media & Embeds', 'adpresso' )   => [
						'img'    => __( 'Image (<img>)', 'adpresso' ),
						'figure' => __( 'Figure (<figure>)', 'adpresso' ),
						'iframe' => __( 'IFrame (<iframe>)', 'adpresso' ),
					],
					__( 'Lists', 'adpresso' )            => [
						'ul' => __( 'Unordered List (<ul>)', 'adpresso' ),
						'ol' => __( 'Ordered List (<ol>)', 'adpresso' ),
					],
					__( 'Layout and misc', 'adpresso' )  => [
						'div'   => __( 'Container (<div>)', 'adpresso' ),
						'table' => __( 'Table (<table>)', 'adpresso' ),
						'pre'   => __( 'Preformatted Text (<pre>)', 'adpresso' ),
					],
				],
				'default'           => 'p',
				'description'       => __( 'Choose the element to target for injection.', 'adpresso' ),
			],
			[
				'id'            => 'from_bottom',
				'type'          => 'toggle',
				'label'         => __( 'Start counting from bottom', 'adpresso' ),
				'default'       => 0,
				'sanitize_type' => 'bool',
			],
			[
				'id'            => 'repeat_mode',
				'type'          => 'button_group',
				'label'         => __( 'Ad Repeat', 'adpresso' ),
				'default'       => 'off',
				'sanitize_type' => 'key',
				'options'       => [
					[ 'key' => 'off', 'label' => __( 'Off', 'adpresso' ) ],
					[ 'key' => 'manual', 'label' => __( 'Manual', 'adpresso' ) ],
					// NOTE: isPro currently has no effect at all - ButtonGroup.jsx
					// doesn't read per-option isPro/disabled, every option is always
					// clickable. Kept data-correct (unlocked by Pro like everything
					// else) in case that component gets per-option locking later;
					// not a functional fix on its own.
					[ 'key' => 'auto', 'label' => __( 'Auto', 'adpresso' ), 'isPro' => true ],
				],
				'premium'       => true,
			],
			[
				'id'            => 'repeat_every',
				'type'          => 'number',
				'label'         => __( 'Repeat every X elements', 'adpresso' ),
				'default'       => 3,
				'sanitize_type' => 'int',
				'depends_on'    => [
					[ 'field_id' => 'repeat_mode', 'operator' => 'is', 'value' => 'manual' ],
				],
			],
		];

		// Registered unconditionally, like every other Pro-gated field - never
		// gated on a license check here (see Util::pro_class_available()'s
		// docblock for why Free-tier code can't reliably tell whether pro/ is
		// actually loaded). Pro's PremiumFieldUnlocker unlocks them for real.
		$fields = array_merge( $fields, [
				[
					'id'            => 'repeat_density',
					'type'          => 'button_group',
					'label'         => __( 'Ad Density', 'adpresso' ),
					'default'       => 'mid',
					'sanitize_type' => 'key',
					'options'       => [
						[ 'key' => 'low', 'label' => __( 'Low', 'adpresso' ) ],
						[ 'key' => 'mid', 'label' => __( 'Mid', 'adpresso' ) ],
						[ 'key' => 'high', 'label' => __( 'High', 'adpresso' ) ],
					],
					'premium'       => true,
					'depends_on'    => [
						[ 'field_id' => 'repeat_mode', 'operator' => 'is', 'value' => 'auto' ],
					],
				],
				[
					'id'            => 'repeat_limit',
					'type'          => 'number',
					'label'         => __( 'Limit to Y repetitions', 'adpresso' ),
					'default'       => 0,
					'sanitize_type' => 'int',
					'premium'       => true,
					'depends_on'    => [
						[ 'field_id' => 'repeat_mode', 'operator' => 'is', 'value' => 'manual' ],
					],
				],
				[
					'id'            => 'repeat_min_words',
					'type'          => 'number',
					'label'         => __( 'Min. words between ads', 'adpresso' ),
					'default'       => 0,
					'sanitize_type' => 'int',
					'premium'       => true,
					'depends_on'    => [
						'field_id' => 'repeat_mode',
						'operator' => 'is_not',
						'value'    => 'off',
					],
				],
			] );
		$fields = array_merge( $fields, [
			[
				'id'            => 'show_debug_options',
				'label'         => __( 'Show debug options', 'adpresso' ),
				'type'          => 'toggle',
				'sanitize_type' => 'uint',
				'default'       => '0',
			],
			[
				'id'            => 'inject_in_secondary_queries',
				'label'         => __( 'Enable ads in secondary queries', 'adpresso' ),
				'type'          => 'toggle',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'This setting extends ad injection to custom post queries beyond the main content loop. Use this if your ads are missing from specific sections of your layout. Enable this option if ads are not appearing in expected areas such as custom widgets or theme-specific sections.', 'adpresso' ),
				'depends_on'    => [
					[ 'field_id' => 'show_debug_options', 'operator' => 'is', 'value' => '1' ],
				],
			],
			[
				'id'          => 'automatic_depth_search',
				'label'       => __( 'Injection Depth Limit', 'adpresso' ),
				'type'        => 'button_group',
				'default'     => 'automatic',
				'options'     => [
					[ 'key' => 'top_level', 'label' => __( 'Top Level (restricted)', 'adpresso' ) ],
					[ 'key' => 'automatic', 'label' => __( 'Smart (recommended)', 'adpresso' ) ],
					[ 'key' => 'all_levels', 'label' => __( 'All Levels (aggressive)', 'adpresso' ) ],
				],
				'description' => __( 'Determines how strictly AdPresso follows the HTML hierarchy when counting elements. Adjust this setting if placements appear in unintended nested containers or fail to display within complex layouts.', 'adpresso' ),
				'depends_on'  => [
					[ 'field_id' => 'show_debug_options', 'operator' => 'is', 'value' => '1' ],
				],
			],
		] );
		PlacementFieldRegistry::get()->register_type_fields( $this->get_id(), $fields );
	}
}
