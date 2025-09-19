<?php

namespace AdPresso\Admin\ListTables;

// Pfad anpassen

use AdPresso\Admin\Abstract_List_Table;
use AdPresso\Constants;
use AdPresso\Entities\Group;
use AdPresso\Groups\GroupRepository;
use AdPresso\Infrastructure\Params;
use AdPresso\Plugin;

/**
 *
 */
class Group_List_Table extends Abstract_List_Table {

	/**
	 * Der Post-Typ für diese Tabelle.
	 * @var string
	 */
	protected string  $post_type = Constants::POST_TYPE_GROUP;
	protected ?object $object    = null;

	/**
	 * Definiert die Spalten für die Gruppen-Liste.
	 */
	public function define_columns( array $columns ): array {

		return [
			'cb'          => $columns['cb'] ?? '<input type="checkbox" />',
			'id'          => __( 'ID', 'adpresso' ),
			'title'       => __( 'Group Name', 'adpresso' ),
			'conditions'  => __( 'Conditions', 'adpresso' ),
			'output_type' => __( 'Output', 'adpresso' ),
			'ads_info'    => __( 'Count / Order / Visibility', 'adpresso' ),
//			'refresh'     => __( 'Refresh', 'adpresso' ),
			'author'      => __( 'Author', 'adpresso' ),
			'date'        => __( 'Date', 'adpresso' ),
		];
	}

	/**
	 * Definiert, welche Spalten sortierbar sind.
	 * @used-by WP_List_Table::single_row_columns()
	 */
	public function define_sortable_columns( array $columns ): array {
		$columns                = parent::define_sortable_columns( $columns );
		$columns['title']       = 'title';
		$columns['author']      = 'author';
		$columns['date']        = 'date';
		$columns['output_type'] = 'output_type';
//		$columns['refresh']     = 'refresh';
		return $columns;
	}

	/**
	 * Lädt das Group-Objekt für die aktuelle Zeile.
	 * Wird von render_column() aufgerufen.
	 */
	protected function prepare_row_data( int $post_id ): void {
		if ( ! $this->object || $this->object->get_id() !== $post_id ) {
			$this->object = adpresso_get_group_repository()->get( $post_id );
		}
	}

	/**
	 * Renders the column "Output".
	 * @used-by WP_List_Table::single_row_columns()
	 */
	protected function render_column_output_type(): void {
		if ( $this->object instanceof Group ) {
			$output_type  = $this->object->get_meta( 'output', 'default', true );
			$output_label = match ( $output_type ) {
				'grid' => __( 'Grid', 'adpresso' ),
				'flex' => __( 'Flex (Row/Col)', 'adpresso' ),
				'slider' => __( 'Slider', 'adpresso' ),
				default => __( 'Default (Sequence)', 'adpresso' ),
			};
			echo esc_html( $output_label );
		} else {
			echo '–';
		}
	}

	/**
	 * Renders the column "Ads (Count/Order)".
	 * Shows the number of assigned ads.
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 */
	protected function render_column_ads_info(): void {
		if ( $this->object instanceof Group ) {
			$raw_ads_data = $this->object->get_raw_ad_data(); // Format: [ad_id => weight]
			$ad_count     = count( $raw_ads_data );

			$is_random   = (bool) $this->object->get_meta( 'random', false, true );
			$limit       = (int) $this->object->get_meta( 'visible_ads', 1, true );
			$output_type = $this->object->get_meta( 'output', 'default', true );

			if ( $output_type === 'grid' ) {
				$cols  = max( 1, (int) $this->object->get_meta( 'grid_columns', 3, true ) );
				$rows  = max( 1, (int) $this->object->get_meta( 'grid_rows', 1, true ) );
				$limit = $cols * $rows;
			}

			/* translators: %d is the number of ads */
			$limit_text = ( $limit <= 0 || $limit >= $ad_count ) ? __( 'All', 'adpresso' ) : sprintf( _n( '%d Ad', '%d Ads', $limit, 'adpresso' ), $limit );
			$order_text = $is_random ? __( 'Random', 'adpresso' ) : __( 'Ordered', 'adpresso' );

			echo esc_html( sprintf(
				'%d Ads / %s / %s',
				$ad_count,
				$order_text,
				$limit_text
			) );
		} else {
			echo '–';
		}
	}

	/**
	 * Renders the column "Refresh".
	 *
	 * @used-by WP_List_Table::single_row_columns()
	 */
	protected function render_column_refresh(): void {
		if ( $this->object instanceof Group ) {
			$refresh_interval = (int) $this->object->get_meta( 'refresh_interval', 2000, true );
			$refresh          = (bool) $this->object->get_meta( 'refresh', false, true );
			if ( $refresh && $refresh_interval > 0 ) {
				/* translators: %d is the number of ms */
				echo esc_html( sprintf( __( 'Every %d ms', 'adpresso' ), $refresh_interval ) );
			} else {
				echo '–';
			}
		} else {
			echo '–';
		}
	}

	/**
	 * @used-by WP_List_Table::single_row_columns()
	 * @return void
	 */
	protected function render_filters(): void {

		parent::render_filters();
		$output_types   = [ 'default' => __( 'Default', 'adpresso' ), 'grid' => __( 'Grid', 'adpresso' ) ]; // etc.
		$current_output = Params::get()->getString( 'output_type_filter' );
		echo '<select name="output_type_filter">';
		echo '<option value="">' . esc_html( 'All Output Types', 'adpresso' ) . '</option>';
		foreach ( $output_types as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $current_output, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * @param array $query_vars
	 *
	 * @return array
	 */
	protected function query_filters( array $query_vars ): array {
		$query_vars  = parent::query_filters( $query_vars );
		$orderby     = Params::get()->getKey( 'orderby' );
		$output_type = Params::get()->getString( 'output_type_filter' );

		if ( $orderby === 'output_type' ) {
			$query_vars['meta_key'] = Constants::META_PREFIX . 'output';
			$query_vars['orderby']  = 'meta_value';
		}
		if ( $orderby === 'refresh' ) {
			$query_vars['meta_key'] = Constants::META_PREFIX . 'refresh';
			$query_vars['orderby']  = 'meta_value_num';
		}

		if ( $output_type !== '' ) {
			$query_vars['meta_query'][] = [
				'key'   => Constants::META_PREFIX . 'output',
				'value' => $output_type,
			];
		}
		return $query_vars;
	}

}
