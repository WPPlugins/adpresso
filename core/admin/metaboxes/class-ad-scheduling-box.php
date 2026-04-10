<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Constants;
use AdPresso\Infrastructure\ParamsHandler;

/**
 * Handles the "Scheduling" section for ads.
 */
class Ad_Scheduling_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getSchedulingSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_scheduling';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Scheduling', 'adpresso' );
	}

	/**
	 * Get the entity type based on the entity object.
	 */
	protected function get_entity_type( object $entity ): ?string {
		return method_exists( $entity, 'get_type' ) ? $entity->get_type() : null;
	}

	/**
	 * Saves the meta fields for this box.
	 *
	 * @param int $post_id The ID of the post being saved.
	 *
	 * @internal This method should not be called directly.
	 */
	public function save( int $post_id, ParamsHandler $params_handler ): void {
		// Recursion-Prevention
		static $is_saving = false;
		if ( $is_saving ) {
			return;
		}
		$is_saving = true;

		// Check if the current post is an ad
		if ( get_post_type( $post_id ) !== Constants::POST_TYPE_AD ) {
			$is_saving = false;
			return;
		}

		// DATE (Start & End)
		// We expect strings in the format "2025-07-04 07:37" or "2025-07-04".
		// We save them as Y-m-d H:i strings for SQL comparison.
		$date_fields = [ 'start_date', 'end_date' ];
		foreach ( $date_fields as $field ) {
			$raw_date = $params_handler->getString( $field );
			$meta_key = Constants::META_PREFIX . $field;

			if ( ! empty( $raw_date ) ) {
				// Try to validate and format the date with strtotime
				$timestamp = strtotime( $raw_date );
				if ( $timestamp ) {
					// Save in standardized format for DB comparison
					update_post_meta( $post_id, $meta_key, gmdate( 'Y-m-d H:i:s', $timestamp ) );
				} else {
					// Unknown date format, delete the meta field
					delete_post_meta( $post_id, $meta_key );
				}
			} else {
				// Delete the meta field if the date is empty
				delete_post_meta( $post_id, $meta_key );
			}
		}

		// Days of the week, e.g. ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']
		$days_raw      = $params_handler->getArray( 'schedule_days' );
		$meta_key_days = Constants::META_PREFIX . 'schedule_days';

		if ( ! empty( $days_raw ) ) {
			// Whitelist-Validation
			$allowed_days = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
			$clean_days   = array_values( array_intersect( $days_raw, $allowed_days ) );

			if ( ! empty( $clean_days ) ) {
				update_post_meta( $post_id, $meta_key_days, $clean_days );
			} else {
				delete_post_meta( $post_id, $meta_key_days );
			}
		} else {
			// If the array is empty, delete the key (default = all days)
			delete_post_meta( $post_id, $meta_key_days );
		}

		// Times
		$time_mode = $params_handler->getKey( 'schedule_time_mode', 'all_day' );
		update_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_mode', $time_mode );

		if ( $time_mode === 'scheduled' ) {
			// Only save start/end times if the mode is 'scheduled'
			// we validate the format of the time fields to be HH:MM
			$time_fields = [ 'schedule_time_start', 'schedule_time_end' ];

			foreach ( $time_fields as $field ) {
				$val = $params_handler->getString( $field );
				// Simple regex for time format
				if ( preg_match( '/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $val ) ) {
					update_post_meta( $post_id, Constants::META_PREFIX . $field, $val );
				} else {
					delete_post_meta( $post_id, Constants::META_PREFIX . $field );
				}
			}
		} else {
			// Cleanup: If "All day", delete the start/end time meta fields
			delete_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_start' );
			delete_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_end' );
		}

		parent::save( $post_id, $params_handler );

		$is_saving = false;
	}
}
