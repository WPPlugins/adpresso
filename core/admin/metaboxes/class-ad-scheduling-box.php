<?php

namespace AdPresso\Admin\Metaboxes;

use AdPresso\Admin\AbstractMetaboxHandler;
use AdPresso\Constants;
use AdPresso\Infrastructure\ParamsHandler;

/**
 *
 */
class Ad_Scheduling_Box extends AbstractMetaboxHandler {

	public string $summary_callback = 'getSchedulingSummary';

	/**
	 * Returns the ID of the metabox.
	 */
	public function get_box_id(): string {
		return 'adpresso_ad_scheduling';
	}

	public static function get_box_id_static(): string {
		return 'adpresso_ad_scheduling';
	}

	/**
	 * Gets the title of the metabox.
	 */
	public function get_box_title(): string {
		return __( 'Scheduling', 'adpresso' );
	}

	/**
	 * Get the screen(s) where this metabox should be displayed.
	 */
	public function get_screen(): string {
		return Constants::POST_TYPE_AD;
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
		// 1. Rekursions-Schutz (wie in Layout_Box)
		static $is_saving = false;
		if ( $is_saving ) {
			return;
		}
		$is_saving = true;

		// 2. Prüfe den Post-Typ: Scheduling gibt es NUR für Ads.
		if ( get_post_type( $post_id ) !== Constants::POST_TYPE_AD ) {
			$is_saving = false;
			return;
		}

		// --- DATUM (Start & Ende) ---
		// Wir erwarten Strings (z.B. "2025-07-04 07:37" oder ISO),
		// speichern sie aber als saubere Y-m-d H:i Strings für SQL-Vergleichbarkeit.

		$date_fields = [ 'start_date', 'end_date' ];
		foreach ( $date_fields as $field ) {
			$raw_date = $params_handler->getString( $field );
			$meta_key = Constants::META_PREFIX . $field;

			if ( ! empty( $raw_date ) ) {
				// Versuche, das Datum zu validieren und zu formatieren
				// Wir nutzen strtotime, da es sehr tolerant gegenüber Formaten ist
				$timestamp = strtotime( $raw_date );
				if ( $timestamp ) {
					// Speichere in standardisiertem Format für DB-Vergleiche
					update_post_meta( $post_id, $meta_key, gmdate( 'Y-m-d H:i:s', $timestamp ) );
				} else {
					// Ungültiges Format? Ignorieren oder löschen.
					delete_post_meta( $post_id, $meta_key );
				}
			} else {
				// Wenn leer (z.B. "No end"), lösche das Meta-Feld
				delete_post_meta( $post_id, $meta_key );
			}
		}

		// --- WOCHENTAGE ---
		// Erwartet ein Array von Strings: ['mon', 'tue', ...]
		$days_raw = $params_handler->getArray( 'schedule_days' );
		$meta_key_days = Constants::META_PREFIX . 'schedule_days';

		if ( ! empty( $days_raw ) ) {
			// Whitelist-Validierung
			$allowed_days = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
			// Filtere nur erlaubte Werte heraus
			$clean_days = array_values( array_intersect( $days_raw, $allowed_days ) );

			if ( ! empty( $clean_days ) ) {
				update_post_meta( $post_id, $meta_key_days, $clean_days );
			} else {
				delete_post_meta( $post_id, $meta_key_days );
			}
		} else {
			// Wenn das Array leer ist, löschen wir den Key (Default = Alle Tage)
			delete_post_meta( $post_id, $meta_key_days );
		}

		// --- UHRZEITEN ---
		$time_mode = $params_handler->getKey( 'schedule_time_mode', 'all_day' );
		update_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_mode', $time_mode );

		if ( $time_mode === 'scheduled' ) {
			// Speichere Start/Ende nur, wenn der Modus 'scheduled' ist.
			// Wir validieren auf das Format HH:MM
			$time_fields = [ 'schedule_time_start', 'schedule_time_end' ];

			foreach ( $time_fields as $field ) {
				$val = $params_handler->getString( $field );
				// Einfache Regex für Zeitformat (00:00 bis 23:59)
				if ( preg_match( '/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $val ) ) {
					update_post_meta( $post_id, Constants::META_PREFIX . $field, $val );
				} else {
					delete_post_meta( $post_id, Constants::META_PREFIX . $field );
				}
			}
		} else {
			// Aufräumen: Wenn "All day", brauchen wir keine Start/End-Zeiten in der DB
			delete_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_start' );
			delete_post_meta( $post_id, Constants::META_PREFIX . 'schedule_time_end' );
		}

		// Rufe parent::save auf, falls dort generische Logik (z.B. Hooks) läuft
		parent::save( $post_id, $params_handler );

		$is_saving = false;
	}
}
