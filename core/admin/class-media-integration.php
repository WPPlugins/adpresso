<?php

namespace AdPresso\Admin;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;
use WP_Post;
use WP_Query;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Handles integrations with the WordPress Media Library.
 * Adds an indicator to attachments used in AdPresso.
 * Adds a filter dropdown to the Media Library list table.
 * Filters the Media Library query based on the dropdown.
 * TODO: needs some general rework.
 */
class MediaIntegration {
	/**
	 * Meta key used to mark attachments used by AdPresso.
	 */
	public const META_KEY = Constants::META_PREFIX . 'used_for_ad';

	/**
	 * Registers the necessary hooks for Media Library integration.
	 */
	public function hooks(): void {
		// Adds a field to the attachment edit screen to indicate usage in AdPresso
		add_filter( 'attachment_fields_to_edit', [ $this, 'add_used_in_ads_field' ], 10, 2 );
		add_action( 'restrict_manage_posts', [ $this, 'add_media_library_filter_dropdown' ] );
		add_filter( 'pre_get_posts', [ $this, 'filter_media_library_query' ] );
		add_action( 'save_post', [ $this, 'mark_media_as_used' ], 10, 2 );
		add_filter( 'manage_upload_columns', [ $this, 'add_adpresso_usage_column_header' ] );
		add_action( 'manage_media_custom_column', [ $this, 'render_adpresso_usage_column' ], 10, 2 );
	}

	/**
	 * Adds a new column to the Media Library list table to indicate usage in AdPresso.
	 * Callback for the 'manage_upload_columns' filter.
	 *
	 * @param array $columns Existing columns in the Media Library.
	 *
	 * @return array Changed columns with the new "AdPresso Usage" column added.
	 */
	public function add_adpresso_usage_column_header( array $columns ): array {

		$columns['adpresso_usage'] = __( 'Used in AdPresso', 'adpresso' );

		return $columns;
	}

	/**
	 * Renders the content for the "Used in AdPresso" column in the Media Library.
	 *
	 * @param string $column_name Name of the column being rendered.
	 * @param int    $post_id     ID of the post (attachment) being rendered.
	 */
	public function render_adpresso_usage_column( string $column_name, int $post_id ): void {
		if ( 'adpresso_usage' === $column_name ) {
			$is_used = get_post_meta( $post_id, self::META_KEY, true );

			if ( $is_used ) {
				echo '<span class="dashicons dashicons-yes-alt" style="color:#46b450; font-size:1.3em; vertical-align:middle;" title="' . esc_attr__( 'Used in AdPresso', 'adpresso' ) . '"></span>';
			} else {
				echo '<span style="color:#999; vertical-align:middle;">&ndash;</span>';
			}
		}
	}

	/**
	 * Marks an attachment as used by AdPresso.
	 *
	 * @param int     $post_id The ID of the post being saved.
	 * @param WP_Post $post    The post object.
	 */
	public function mark_media_as_used( int $post_id, WP_Post $post ): void {
		if ( $post->post_type !== Constants::POST_TYPE_AD || get_post_meta( $post_id, Constants::META_PREFIX . 'ad_type', true ) !== 'image' ) {
			return;
		}

		// Hole die ID des verknüpften Bildes
		$image_id = get_post_meta( $post_id, Constants::META_PREFIX . 'image_id', true );
		if ( $image_id ) {
			// Setze das Flag in der Datenbank
			update_post_meta( $image_id, self::META_KEY, 1 );
		}
	}

	/**
	 * Adds a read-only field to the attachment details modal indicating usage in AdPresso.
	 *
	 * @param array   $fields Existing form fields.
	 * @param WP_Post $post   The attachment post object.
	 *
	 * @return array Modified form fields.
	 */
	public function add_used_in_ads_field( array $fields, WP_Post $post ): array {
		if ( get_post_meta( $post->ID, self::META_KEY, true ) ) {
			$fields['adpresso_used_for_ad'] = [
				'label' => __( 'AdPresso Usage', 'adpresso' ),
				'input' => 'html',
				'html'  => '<span class="dashicons dashicons-yes-alt" style="color:#46b450;"></span> ' . __( 'Used in AdPresso', 'adpresso' ),
				'helps' => __( 'This attachment is currently used in one or more AdPresso items (Ads, Placements, etc.).', 'adpresso' ),
			];
		}
		return $fields;
	}

	/**
	 * Adds a filter dropdown to the Media Library list table ("List" mode).
	 */
	public function add_media_library_filter_dropdown(): void {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || $screen->base !== 'upload' || $screen->post_type !== 'attachment' ) {
			return;
		}

		$selected = Params::get()->getKey( 'adpresso_filter' );

		echo '<label for="adpresso-filter" class="screen-reader-text">' . esc_html__( 'Filter by AdPresso usage', 'adpresso' ) . '</label>';
		echo '<select name="adpresso_filter" id="adpresso-filter">';
		echo '<option value="">' . esc_html__( 'All Media', 'adpresso' ) . '</option>';
		echo '<option value="adpresso_used"' . selected( $selected, 'adpresso_used', false ) . '>' . esc_html__( 'Used in AdPresso', 'adpresso' ) . '</option>';
		echo '</select>';
	}

	/**
	 * Modifies the Media Library query based on the selected filter.
	 *
	 * @param WP_Query $query The WP_Query instance (passed by reference).
	 */
	public function filter_media_library_query( WP_Query $query ): void {
		if ( ! $query->is_admin || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'attachment' ) {
			return;
		}
		$filter_value = Params::get()->getString( 'adpresso_filter', '' );

		if ( $filter_value === 'adpresso_used' ) {
			$meta_query = $query->get( 'meta_query' ) ?: [];
			if ( ! empty( $meta_query ) && ! isset( $meta_query['relation'] ) ) {
				$meta_query['relation'] = 'AND';
			}
			$meta_query[] = [
				'key'     => self::META_KEY,
				'compare' => 'EXISTS',
			];
			$query->set( 'meta_query', $meta_query );
		} elseif ( $filter_value === 'adpresso_not_used' ) {
			$meta_query = $query->get( 'meta_query' ) ?: [];
			if ( ! empty( $meta_query ) && ! isset( $meta_query['relation'] ) ) {
				$meta_query['relation'] = 'AND';
			}
			$meta_query[] = [
				'key'     => self::META_KEY,
				'compare' => 'NOT EXISTS',
			];
			$query->set( 'meta_query', $meta_query );
		}
	}

}
