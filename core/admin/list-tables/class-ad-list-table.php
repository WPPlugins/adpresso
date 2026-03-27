<?php

namespace AdPresso\Admin\ListTables;

use AdPresso\Infrastructure\Params;
use JetBrains\PhpStorm\NoReturn;
use WP_Post;
use AdPresso\Admin\Abstract_List_Table;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Constants;

/**
 *
 */
class Ad_List_Table extends Abstract_List_Table {

	protected string  $post_type = Constants::POST_TYPE_AD;
	protected ?object $object    = null;

	/**
	 * @param array $columns
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 * @return array
	 */
	public function define_columns( array $columns ): array {
		return [
			'cb'         => $columns['cb'] ?? '<input type="checkbox" />',
			'id'         => __( 'ID', 'adpresso' ),
			'title'      => __( 'Name', 'adpresso' ),
			'conditions' => __( 'Conditions', 'adpresso' ),
			'type'       => __( 'Type', 'adpresso' ),
			'used_in'    => __( 'Used In', 'adpresso' ),
			'size'       => __( 'Size', 'adpresso' ),
			'preview'    => __( 'Preview', 'adpresso' ),
			'date'       => __( 'Date', 'adpresso' ),
			'author'     => __( 'Author', 'adpresso' ),
		];
	}

	/**
	 * @param array $columns
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 * @return array
	 */
	public function define_sortable_columns( array $columns ): array {
		$columns           = parent::define_sortable_columns( $columns );
		$columns['title']  = 'title';
		$columns['date']   = 'date';
		$columns['author'] = 'author';
		$columns['type']   = 'type';
		return $columns;
	}

	/**
	 * @return array
	 */
	protected function get_hidden_columns(): array {
		return [ 'used_in', 'size' ];
	}

	/**
	 * @param int $post_id
	 *
	 * @return void
	 */
	protected function prepare_row_data( int $post_id ): void {
		if ( ! $this->object || $this->object->get_id() !== $post_id ) {
			$this->object = adpresso_get_ad_repository()->get( $post_id );
		}
	}

	/**
	 * Renders the preview column for the ad.
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	#[NoReturn]
	protected function render_column_preview(): void {
		$ad = $this->object;
		if ( ! $ad || $ad->get_type() !== 'image' ) {
			echo '&mdash;';
			return;
		}

		$image_id = $ad->get_meta( 'image_id' );
		if ( ! $image_id ) {
			echo '&mdash;';
			return;
		}

		$src_small = wp_get_attachment_image_src( $image_id, 'thumbnail' );
		$src_large = wp_get_attachment_image_src( $image_id, 'large' );

		if ( ! $src_small || ! $src_large ) {
			echo '&mdash;';
			return;
		}

		echo sprintf(
			'<span class="adpresso-tooltip"><span class="adpresso-tooltip-text"><img src="%s" width="200" height="auto"  alt="Preview of %s"/></span><img src="%s" width="50" height="auto" alt="%s"/></span>',
			esc_url( $src_large[0] ),
			esc_attr( $ad->get_title() ),
			esc_url( $src_small[0] ),
			esc_attr( $ad->get_title() )
		);
	}

	/**
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_column_type(): void {
		$type = AdTypeRegistry::get()->get_by_id( $this->object->get_type() );
		echo esc_html( $type ? $type->get_title() : '-' );
	}

	/**
	 * @return void
	 */
	protected function render_filters(): void {
		parent::render_filters();
		$selected_type = Params::get()->getString( 'ad_type' );
		$ad_types      = AdTypeRegistry::get()->get_all_types();

		echo '<select name="ad_type">';
		echo '<option value="">' . esc_html__( 'All Types', 'adpresso' ) . '</option>';

		foreach ( $ad_types as $type ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $type->get_id() ),
				selected( $selected_type, $type->get_id(), false ),
				esc_html( $type->get_title() )
			);
		}
		echo '</select>';

		$groups         = adpresso_get_group_repository()->get_all();
		$selected_group = Params::get()->getString( 'adpresso_group_usage' );
		echo '<select name="adpresso_group_usage">';
		echo '<option value="">' . esc_html__( 'All Groups', 'adpresso' ) . '</option>';
		foreach ( $groups as $group ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $group->get_id() ),
				selected( $selected_group, $group->get_id(), false ),
				esc_html( $group->get_title() )
			);
		}
		echo '</select>';

		$placements         = adpresso_get_placement_repository()->get_all();
		$selected_placement = Params::get()->getString( 'adpresso_placement_usage' );
		echo '<select name="adpresso_placement_usage">';
		echo '<option value="">' . esc_html__( 'All Placements', 'adpresso' ) . '</option>';
		foreach ( $placements as $placement ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $placement->get_id() ),
				selected( $selected_placement, $placement->get_id(), false ),
				esc_html( $placement->get_title() )
			);
		}
		echo '</select>';
	}

	/**
	 * @param array $query_vars
	 *
	 * @return array
	 */
	protected function query_filters( array $query_vars ): array {
		$query_vars   = parent::query_filters( $query_vars );
		$ad_type      = Params::get()->getString( 'ad_type' );
		$group_id     = Params::get()->getId( 'adpresso_group_usage' );
		$placement_id = Params::get()->getId( 'adpresso_placement_usage' );

		if ( $ad_type !== '' ) {
			$query_vars['meta_query'][] = [
				'key'     => Constants::META_PREFIX . 'ad_type',
				'value'   => $ad_type,
				'compare' => '=',
			];
		}

		// Group usage filter
		if ( $group_id > 0 ) {
			$meta = get_post_meta( $group_id, 'adpresso_ads_with_weights', true );
			if ( is_array( $meta ) ) {
				$query_vars['post__in'] = array_keys( $meta );
			}
		}

		// Placement usage filter
		if ( $placement_id > 0 ) {
			$placement = adpresso_get_placement( $placement_id );

			if ( $placement && method_exists( $placement, 'get_item_type' ) && method_exists( $placement, 'get_item_id' ) ) {
				if ( $placement->get_item_type() === 'ad' ) {
					$query_vars['post__in'] = [ $placement->get_item_id() ];
				}
			}
		}

		return $query_vars;
	}

	/**
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_column_size(): void {
		$width  = absint( $this->object->get_meta( 'width', 0 ) );
		$height = absint( $this->object->get_meta( 'height', 0 ) );

		if ( $width && $height ) {
			printf( '%d × %d', esc_html( $width ), esc_html( $height ) );
		} else {
			echo '–';
		}
	}

	/**
	 * @param WP_Post $post
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_column_used_in( WP_Post $post ): void {
		if ( ! $this->object ) {
			return;
		}
		$ad_id      = $this->object->get_id();
		$placements = adpresso_get_placement_repository()->get_by_using_item( $ad_id );
		$groups     = adpresso_get_group_repository()->find_by_contained_ad( $ad_id );

		if ( empty( $placements ) && empty( $groups ) ) {
			echo '—';
			return;
		}
		require ADPRESSO_ABSPATH . 'views/admin/tables/ads/column-used-in.php';
	}
}
