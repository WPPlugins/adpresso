<?php

namespace AdPresso\Admin\ListTables;

use AdPresso\Admin\Abstract_List_Table;
use AdPresso\Constants;
use AdPresso\Entities\Entity;
use AdPresso\Infrastructure\Params;
use AdPresso\Placements\PlacementTypeRegistry;
use WP_Post;
use function get_column_headers;
use function get_hidden_columns;
use function get_current_screen;

/**
 *
 */
class Placement_List_Table extends Abstract_List_Table {

	protected string  $post_type = Constants::POST_TYPE_PLACEMENT;
	protected ?object $object    = null;

	/**
	 * @param array $columns
	 *
	 * @return array
	 */
	public function define_columns( array $columns ): array {
		$columns = [
			'cb'         => $columns['cb'] ?? '<input type="checkbox" />',
			'id'         => __( 'ID', 'adpresso' ),
			'type'       => __( 'Type', 'adpresso' ),
			'title'      => __( 'Name', 'adpresso' ),
			'conditions' => __( 'Conditions', 'adpresso' ),
			'item'       => __( 'Ad / Group', 'adpresso' ),
			'author'     => __( 'Author', 'adpresso' ),
			'date'       => __( 'Date', 'adpresso' ),
		];

		/**
		 * Filter: `adpresso_define_columns_{$post_type}`
		 * Ermöglicht es, die Columns dynamisch zu erweitern.
		 *
		 * @param array  $columns   Die aktuellen Columns.
		 * @param string $post_type Der aktuelle Post-Typ.
		 */
		return apply_filters( "adpresso_define_columns_{$this->post_type}", $columns, $this->post_type );
	}

	/**
	 * @param array        $actions
	 * @param bool|WP_Post $always_visible
	 *
	 * @return array
	 */
	public function row_actions( array $actions, bool|WP_Post $always_visible = false ): array {
		$post_id = $this->object ? $this->object->get_id() : 0;

		// set the placement object during runtime.
		$this->object = adpresso_get_placement( $post_id );
		$placement_id = absint( $this->object->get_id() );
		unset( $actions['hide-if-no-js'], $actions['inline hide-if-no-js'] );

		if ( $this->object->is_type( 'manual' ) ) {
			$actions['usage'] = sprintf(
				'<a href="#modal-placement-usage-%s" data-modal-target="#modal-placement-usage-%s" class="adpresso-modal-link edits">%s</a>',
				esc_attr( $placement_id ),
				esc_attr( $placement_id ),
				esc_html__( 'Show Usage', 'adpresso' )
			);
		}

		return $actions;
	}

	/**
	 * @return void
	 */
	protected function render_filters(): void {

		parent::render_filters();

		$selected_type = Params::get()->getString( 'type' );

		$placement_types = PlacementTypeRegistry::get()->get_all_types();

		echo '<select name="type">';
		echo '<option value="">' . esc_html__( 'All Types', 'adpresso' ) . '</option>';

		foreach ( $placement_types as $type ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $type->get_id() ),
				selected( $selected_type, $type->get_id(), false ),
				esc_html( $type->get_title() )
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
		$query_vars     = parent::query_filters( $query_vars );
		$placement_type = Params::get()->getString( 'type' );

		if ( $placement_type !== '' ) {
			$query_vars['meta_query'][] = [
				'key'     => 'adpresso_placement_type',
				'value'   => $placement_type,
				'compare' => '=',
			];
		}

		return $query_vars;
	}

	/**
	 * @param array $columns
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 * @return array
	 */
	public function define_sortable_columns( array $columns ): array {
		$columns           = parent::define_sortable_columns( $columns );
		$columns['type']   = 'type';
		$columns['title']  = 'title';
		$columns['date']   = 'date';
		$columns['author'] = 'author';
		$columns['item']   = 'item';
		return $columns;
	}

	/**
	 * @return array
	 */
	protected function get_hidden_columns(): array {
		return [];
	}

	/**
	 * @param int $post_id
	 *
	 * @return void
	 */
	protected function prepare_row_data( int $post_id ): void {
		if ( ! $this->object || $this->object->get_id() !== $post_id ) {
			$this->object = adpresso_get_placement( $post_id );
		}
	}

	/**
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_column_type(): void {
		$placement = $this->object;
		$type_id   = $placement->get_type();
		$type      = PlacementTypeRegistry::get()->get_by_id( $type_id );

		require ADPRESSO_ABSPATH . 'views/admin/tables/placements/column-usage.php';

		if ( $type ) {
			$image_url = $type->get_image();
			if ( $image_url ) {
				// TODO: Enable images again.
//				echo sprintf(
//					'<img src="%s" alt="%s" style="max-width: 50px; height: auto;" />',
//					esc_url( $image_url ),
//					esc_attr( $type->get_title() )
//				);
			}
			echo '<br />' . esc_html( $type->get_title() );
		} else {
			echo '-';
		}
	}

	/**
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_column_item(): void {
		$item = $this->object->get_item();
		if ( $item ) {
			$edit_link = get_edit_post_link( $item->get_id() );
			echo sprintf( '<a href="%s">%s</a>', esc_url( $edit_link ), esc_html( $item->get_title() ) );
		} else {
			echo '–';
		}
	}

	/**
	 * TODO: Used by the non-react modal solution. Can be probably removed in the future.
	 *
	 * @param Entity $entity
	 *
	 * @return string
	 */
	public function single_row( Entity $entity ): string {
		$post = get_post( $entity->get_id() );
		ob_start();

		$this->prepare_row_data( $post->ID );

		$columns      = $this->define_columns( [] );
		$hidden       = $this->get_hidden_columns();
		$primary      = $this->get_primary_column_name();
		$post_classes = "iedit author-self level-0 post-{$post->ID} type-{$post->post_type} status-{$post->post_status}";

		printf(
			'<tr id="post-%s" class="%s">',
			esc_attr( $post->ID ),
			esc_attr( $post_classes )
		);

		foreach ( $columns as $column_name => $column_display_name ) {
			$classes = [
				$column_name,
				'column-' . $column_name,
			];

			if ( in_array( $column_name, $hidden, true ) ) {
				$classes[] = 'hidden';
			}

			printf( '<td class="%s">', esc_attr( implode( ' ', $classes ) ) );

			if ( $primary === $column_name ) {
				$edit_link = get_edit_post_link( $post->ID );
				echo '<strong><a class="row-title" href="' . esc_url( $edit_link ) . '">' . esc_html( get_the_title( $post ) ) . '</a></strong>';
				$temp_list = new \WP_Posts_List_Table( [ 'screen' => get_current_screen() ] );
				$actions   = $temp_list->get_row_actions( $post );
				echo wp_kses_post( implode( ' | ', $this->row_actions( $actions, true ) ) );
			}

			ob_start();
			$this->render_column( $column_name, $post->ID );
			echo wp_kses_post( ob_get_clean() );

			echo '</td>';
		}

		echo '</tr>';

		return ob_get_clean();
	}

}
