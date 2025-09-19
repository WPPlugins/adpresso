<?php

namespace AdPresso\Placements\Types;

use AdPresso\Admin\Metaboxes\Placement_Type_Box;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Frontend\PlacementRenderer;
use AdPresso\Interfaces\PlacementTypeInterface;

/**
 * Injects ads into post lists, such as archive pages or search results.
 */
class Post_list implements PlacementTypeInterface {

	public function get_id(): string {
		return 'post_lists';
	}

	public function get_title(): string {
		return __( 'Post Lists', 'adpresso' );
	}

	public function get_description(): string {
		return __( 'Post Lists placement', 'adpresso' );
	}

	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/placement-types/ap-ui-placement-PostList.svg';
	}

	public function get_order(): int {
		return 20;
	}

	public function should_wrap(): bool {
		return true;
	}

	public function is_premium(): bool {
		return false;
	}

	public function hooks(): void {
		add_action( 'the_post', [ $this, 'inject' ], 20, 2 );
	}

	public function inject( $post, $wp_query = null ): string {
		//TODO: Check how we handle secondary queries.
//		if ( wp_doing_ajax() && empty( AdPresso::get_instance()->options()['disabled-ads']['secondary'] ) ) {
//			return; // Nur bei AJAX, wenn sekundäre Abfragen erlaubt sind
//		}

//		if ( is_feed() || is_admin() || ! $wp_query->in_the_loop || $wp_query->is_singular() ) {
//			return '';
//		}
//
//		// Sicherstellen, dass wir uns im Haupt-Loop oder einem Loop auf Archivseiten befinden
//		if ( ! $wp_query->is_archive() && ! $wp_query->is_home() ) {
//			return '';
//		}
//
//		if ( ! wp_doing_ajax() && ! did_action( 'wp_head' ) ) {
//			return '';
//		}
//
//		// Normalisiere den Index des aktuellen Beitrags (1-basiert)
//		$currentIndex = $wp_query->current_post + 1;
//
//		// Verhindere Mehrfachinjektionen im Haupt-Loop (z.B. nach wp_reset_postdata())
//		static $handledIndexes = [];
//		if ( $wp_query->is_main_query() && in_array( $currentIndex, $handledIndexes, true ) ) {
//			return '';
//		}
//		if ( $wp_query->is_main_query() ) {
//			$handledIndexes[] = $currentIndex;
//		}
//
//		$placement = $this;
//		$placementId = $this->get_id();
//		$placementItem = $placement->get_item();
//
//		// Hole den konfigurierten Injektionsindex (Standard ist 1)
//		$injectionIndex = absint( $options['pro_archive_pages_index'] ?? 1 );
//
//		if ( $injectionIndex === $currentIndex ) {
//			// Output is pre-escaped HTML from placement renderer.
//			echo $this->render();
//		}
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
		PlacementFieldRegistry::get()->register_type_fields( $this->get_id(), [
			[
				'id'            => 'position',
				'type'          => 'number',
				'sanitize_type' => 'uint',
				'label'         => __( 'Insert before post #', 'adpresso' ),
				'default'       => '1',
				'description'   => __( 'Enter the number of the HTML element after which the ad should be inserted.', 'adpresso' ),
				'box'           => Placement_Type_Box::class,
			],
		] );
	}
}
