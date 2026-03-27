<?php

namespace AdPresso\Admin;

use AdPresso\Conditions\ConditionHelper;
use AdPresso\Constants;
use AdPresso\Infrastructure\Params;
use WP_Post;
use WP_Posts_List_Table;
use WP_Screen;
use AdPresso\Entities\Entity;

defined( 'ABSPATH' ) || exit;

/**
 *
 */
abstract class Abstract_List_Table {

	protected string  $post_type = '';
	protected ?object $object    = null;

	/**
	 * @return void
	 */
	public function hooks(): void {
		if ( empty( $this->post_type ) ) {
			return;
		}

		add_filter( "manage_{$this->post_type}_posts_columns", [ $this, 'define_columns' ] );
		add_filter( "manage_edit-{$this->post_type}_sortable_columns", [ $this, 'define_sortable_columns' ] );
		add_action( "manage_{$this->post_type}_posts_custom_column", [ $this, 'render_column' ], 10, 2 );
		add_filter( 'default_hidden_columns', [ $this, 'default_hidden_columns' ], 10, 2 );
		add_action( 'restrict_manage_posts', [ $this, 'render_filters_if_needed' ] );
		add_filter( 'request', [ $this, 'handle_query_vars' ] );
		add_filter( 'admin_body_class', [ $this, 'admin_body_class' ] );
		add_filter( 'post_row_actions', [ $this, 'row_actions' ], 10, 2 );
	}

	/**
	 * @param array        $actions
	 * @param bool|WP_Post $always_visible
	 *
	 * @return array
	 */
	public function row_actions( array $actions, bool|WP_Post $always_visible = false ): array {
		return $actions;
	}

	/**
	 * Extend columns array to add own columns.
	 *
	 * @param array $columns
	 *
	 * @return array
	 */
	public function define_columns( array $columns ): array {
		return $columns;
	}

	/**
	 * Define columns that should be sortable.
	 *
	 * @param array $columns
	 *
	 * @return array
	 */
	public function define_sortable_columns( array $columns ): array {
		$columns['id']         = 'id';
		$columns['conditions'] = 'conditions';
		return $columns;
	}

	/**
	 * Add columns to the hidden state.
	 *
	 * @param array     $hidden
	 * @param WP_Screen $screen
	 *
	 * @return array
	 */
	public function default_hidden_columns( array $hidden, WP_Screen $screen ): array {
		if ( $screen->id === "edit-{$this->post_type}" ) {
			$hidden = array_merge( $hidden, $this->get_hidden_columns() );
		}
		return $hidden;
	}

	/**
	 * @return array
	 */
	protected function get_hidden_columns(): array {
		return [];
	}

	/**
	 * Output the ID of the object.
	 *
	 * @return void
	 */
	protected function render_column_id(): void {
		echo esc_html( $this->object->get_id() );
	}

	/**
	 * @return void
	 */
	protected function render_filters(): void {

		$authors = get_users( [ 'who' => 'authors' ] );
		$current = Params::post()->getString( 'author' );
		?>
		<label>
			<select name="author">
				<option value=""><?php esc_html_e( 'All Authors', 'adpresso' ); ?></option>
				<?php foreach ( $authors as $author ) : ?>
					<option value="<?php echo esc_attr( $author->ID ); ?>" <?php selected( $current, $author->ID ); ?>>
						<?php echo esc_html( $author->display_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>
		<?php
		$current_condition = Params::post()->getString( 'has_conditions' );
		echo '<select name="has_conditions">';
		echo '<option value="">' . esc_html__( 'All Conditions', 'adpresso' ) . '</option>';
		echo '<option value="1"' . selected( $current_condition, '1', false ) . '>' . esc_html__( 'With Conditions', 'adpresso' ) . '</option>';
		echo '<option value="0"' . selected( $current_condition, '0', false ) . '>' . esc_html__( 'Without Conditions', 'adpresso' ) . '</option>';
		echo '</select>';
	}

	/**
	 * @return void
	 */
	public function render_filters_if_needed(): void {
		if ( get_current_screen()->post_type === $this->post_type ) {
			$this->render_filters();
		}
	}

	/**
	 * @return string
	 */
	public function get_primary_column_name(): string {
		return 'title';
	}

	/**
	 * Handle query vars for the list table.
	 *
	 * @param array $query_vars
	 *
	 * @return array
	 */
	public function handle_query_vars( array $query_vars ): array {
		if ( $query_vars['post_type'] === $this->post_type ) {
			return $this->query_filters( $query_vars );
		}
		return $query_vars;
	}

	/**
	 * @param array $query_vars
	 *
	 * @return array
	 */
	protected function query_filters( array $query_vars ): array {
		$has_conditions = Params::get()->getString( 'has_conditions' );
		$filter_author  = Params::get()->getId( 'author' );
		$orderby        = Params::get()->getString( 'orderby' );

		if ( $has_conditions !== null ) {
			$query_vars['meta_query'][] = [
				'key'     => Constants::META_PREFIX . 'conditions',
				'compare' => $has_conditions === '1' ? 'EXISTS' : 'NOT EXISTS',
			];
		}

		if ( $filter_author > 0 ) {
			$query_vars['post_author'] = $filter_author;
		}

		if ( $orderby === 'conditions' ) {
			$query_vars['meta_key'] = Constants::META_PREFIX . 'conditions_tree';
			$query_vars['orderby']  = 'meta_value';
		}
		if ( $orderby === 'id' ) {
			$query_vars['orderby'] = 'ID';
		}

		return $query_vars;
	}

	/**
	 * @param string $column
	 * @param int    $post_id
	 *
	 * @return void
	 */
	public function render_column( string $column, int $post_id ): void {
		$this->prepare_row_data( $post_id );

		if ( ! $this->object ) {
			return;
		}

		$post = get_post( $post_id );

		if ( method_exists( $this, "render_column_{$column}" ) ) {
			$this->{"render_column_{$column}"}( $post );
			return;
		}

		// Native WP columns like "author"
		require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
		$wp_table = new WP_Posts_List_Table( [ 'screen' => 'edit-adpresso_placement' ] );

		$method = "column_{$column}";
		if ( method_exists( $wp_table, $method ) ) {
			echo wp_kses_post( $wp_table->{$method}( $post ) );
		}
	}

	/**
	 * @param int $post_id
	 *
	 * @return void
	 */
	protected function prepare_row_data( int $post_id ): void {
		// In der Kindklasse wird das konkrete Objekt geladen
	}

	public function admin_body_class( string $classes ): string {
		$screen = get_current_screen();
		if ( $screen->id === "edit-{$this->post_type}" ) {
			$classes .= ' adpresso-admin-list';
		}
		return $classes;
	}

	/**
	 * Renders the content for the 'conditions' column.
	 * UPDATED: Correctly parses the new "Mailchimp-style" condition tree.
	 *
	 * @param WP_Post $post The current post object.
	 */
	protected function render_column_conditions( WP_Post $post ): void {
		if ( ! $this->object instanceof Entity ) {
			echo '–';
			return;
		}

		$conditions_json = $this->object->get_meta( 'conditions_tree', true );

		if ( empty( $conditions_json ) ) {
			echo '–';
			return;
		}

		$conditions_tree = json_decode( $conditions_json, true );

		// Check for the new, valid structure
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $conditions_tree ) || empty( $conditions_tree['groups'] ) ) {
			echo '<em>' . esc_html__( 'No conditions', 'adpresso' ) . '</em>';
			return;
		}

		// Generate a summary from the new structure
		$summary = ConditionHelper::summarize_conditions_recursive( $conditions_tree );

		if ( empty( $summary ) ) {
			echo '<em>' . esc_html__( 'No conditions', 'adpresso' ) . '</em>';
		} else {
			echo '<ul class="adpresso-condition-summary">';
			foreach ( $summary as $label => $value ) {
				$tooltip = sprintf( ' <span class="adpresso-tooltip">🛈<span class="adpresso-tooltip-text">%s</span></span>', $value );
				echo '<li>' . esc_html( $label ) . wp_kses_post( $tooltip ) . '</li>';
			}
			echo '</ul>';
		}
	}
}
