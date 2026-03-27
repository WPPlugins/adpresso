<?php

namespace AdPresso\Placements\Types;

use AdPresso\Admin\Metaboxes\Placement_Type_Box;
use AdPresso\Entities\Placement;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Interfaces\PlacementTypeInterface;
use AdPresso\Runtime;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Injects ads into post-lists, such as archive pages or search results.
 */
class Post_list implements PlacementTypeInterface {

	/**
	 * Saves the placements of this type to reduce DB-calls.
	 *
	 * @var Placement[]|null
	 */
	private ?array $placements_cache = null;

	/**
	 * Prevents multiple injections in the main-loop (e.g. after wp_reset_postdata()).
	 *
	 * @var array
	 */
	private static array $handled_indexes = [];

	/**
	 * Returns the placement type ID. Custom and unique slug.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'post_lists';
	}

	/**
	 * Returns the placement type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Post Lists', 'adpresso' );
	}

	/**
	 * Returns the placement type description.
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Post Lists placement', 'adpresso' );
	}

	/**
	 * Returning the image icon URL for this placement type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return 'admin/assets/img/placement-types/ap-ui-plcmnts-postlist.svg';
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
	 * Uses this method to register the WordPress hooks for this placement type.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'the_post', [ $this, 'inject' ], 20, 2 );
	}

	/**
	 * Inject the ads into the post-list.
	 *
	 * @param $post
	 * @param $wp_query
	 *
	 * @return string
	 */
	public function inject( $post, $wp_query = null ): string {
		if ( ! $wp_query instanceof WP_Query || ! isset( $wp_query->current_post ) ) {
			return '';
		}

		if ( is_feed() || ( is_admin() && ! wp_doing_ajax() ) || ! $wp_query->in_the_loop ) {
			return '';
		}

		if ( $wp_query->is_singular() ) {
			return '';
		}

		if ( ! is_admin() && ! did_action( 'wp_head' ) ) {
			return '';
		}

		if ( $this->placements_cache === null ) {
			$this->placements_cache = adpresso_get_placement_repository()->get_by_type( $this->get_id() );
		}

		if ( empty( $this->placements_cache ) ) {
			return '';
		}

		$current_index = $wp_query->current_post + 1;
		if ( $wp_query->is_main_query() ) {
			if ( in_array( $current_index, self::$handled_indexes, true ) ) {
				return '';
			}
			self::$handled_indexes[] = $current_index;
		}

		foreach ( $this->placements_cache as $placement ) {

			$allow_secondary = (bool) $placement->get_meta( 'allow_secondary_queries', false );
			if ( ! $allow_secondary && ! $wp_query->is_main_query() ) {
				continue;
			}

			if ( ! $placement->get_meta( 'repeat_enabled', false ) ) {
				continue;
			}

			$mode        = $placement->get_meta( 'repeat_mode', 'manual' );
			$every       = max( 1, (int) $placement->get_meta( 'repeat_every', 3 ) );
			$offset      = 0;
			$limit       = 0;
			$from_bottom = false;

			/*[adpresso_fs()->can_use_premium_code()]*/
			$offset      = (int) $placement->get_meta( 'repeat_offset', 0 );
			$limit       = (int) $placement->get_meta( 'repeat_limit', 0 );
			$from_bottom = (bool) $placement->get_meta( 'repeat_from_bottom', false );

			if ( $mode === 'auto' ) {
				$density     = $placement->get_meta( 'repeat_density', 'mid' );
				$total_posts = $wp_query->post_count;
				$every       = $this->calculate_every_from_density( $density, $total_posts );
			}
			/*[/adpresso_fs()->can_use_premium_code()]*/

			$total_posts = $wp_query->post_count;
			$check_index = $from_bottom ? ( $total_posts - $current_index ) : ( $current_index + 1 );

			if ( $check_index <= $offset ) {
				continue;
			}

			$relative_index = $check_index - $offset;

			if ( $relative_index <= 0 || ( $relative_index % $every ) !== 0 ) {
				continue;
			}

			/*[adpresso_fs()->can_use_premium_code()]*/
			if ( $limit > 0 ) {
				$expected_injections = floor( $relative_index / $every );
				if ( $expected_injections > $limit ) {
					continue;
				}
			}
			/*[/adpresso_fs()->can_use_premium_code()]*/

			$data = Runtime::get_processed_data()[ $placement->get_id() ];

			if ( empty( $data ) ) {
				continue;
			}

			$content_to_inject = '';
			if ( $data['output_mode'] === 'js' ) {
				$content_to_inject = $placement->get_placeholder_html();
			} elseif ( $data['output_mode'] === 'ssr' ) {
				$renderer          = PlacementRenderer::get_instance();
				$content_to_inject = $renderer->render( $placement, $data['content'] );
			}

			if ( ! empty( $content_to_inject ) ) {
				return $content_to_inject;
			}
		}
		return '';
	}

	/**
	 * Renders the placements with this type.
	 *
	 * @return string
	 */
	public function render(): string {
		$renderer = PlacementRenderer::get_instance();
		return $renderer->render_placements_by_type( $this->get_id() );
	}

	/**
	 * Register the fields for this placement type.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		$box_id = Placement_Type_Box::class;
		PlacementFieldRegistry::get()->register_type_fields( $this->get_id(), [
			[
				'id'            => 'position',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Insert before post #', 'adpresso' ),
				'default'       => '1',
				'description'   => __( 'Enter the number of the HTML element after which the ad should be inserted.', 'adpresso' ),
			],
			[
				'id'            => 'repeat_enabled',
				'type'          => 'toggle',
				'label'         => __( 'Repeat Ad Injection', 'adpresso' ),
				'default'       => 0,
				'sanitize_type' => 'bool',
			],
			[
				'id'            => 'repeat_mode',
				'type'          => 'button_group',
				'label'         => __( 'Repetition Mode', 'adpresso' ),
				'default'       => 'manual',
				'sanitize_type' => 'key',
				'options'       => [
					[ 'key' => 'manual', 'label' => __( 'Manual', 'adpresso' ) ],
					[ 'key' => 'auto', 'label' => __( 'Auto', 'adpresso' ), 'isPro' => true ],
				],
				'depends_on'    => [
					'field_id' => 'repeat_enabled',
					'operator' => 'is',
					'value'    => '1',
				],
			],
			[
				'id'            => 'repeat_every',
				'type'          => 'number',
				'label'         => __( 'Repeat every X posts', 'adpresso' ),
				'default'       => 3,
				'sanitize_type' => 'int',
				'depends_on'    => [
					[ 'field_id' => 'repeat_enabled', 'operator' => 'is', 'value' => '1' ],
					[ 'field_id' => 'repeat_mode', 'operator' => 'is', 'value' => 'manual' ],
				],
			],
			[
				'id'            => 'allow_secondary_queries',
				'type'          => 'toggle',
				'label'         => __( 'Allow Injection in Secondary Queries', 'adpresso' ),
				'description'   => __( 'Enable this to inject into custom loops (e.g., related posts widgets).', 'adpresso' ),
				'default'       => 0,
				'sanitize_type' => 'bool',
			],
		] );
	}

	/*[adpresso_fs()->can_use_premium_code()]*/
	/**
	 * Helper-Funktion zur Berechnung der "Auto"-Dichte (nur in Pro).
	 */
	private function calculate_every_from_density( string $density, int $total_items ): int {
		switch ( $density ) {
			case 'high':
				return max( 1, (int) floor( $total_items / 5 ) ); // Bis zu 5 Anzeigen
			case 'low':
				return max( 1, (int) floor( $total_items / 2 ) ); // Bis zu 2 Anzeigen
			case 'mid':
			default:
				return max( 1, (int) floor( $total_items / 3 ) ); // Bis zu 3 Anzeigen
		}
	}
	/*[/adpresso_fs()->can_use_premium_code()]*/
}
