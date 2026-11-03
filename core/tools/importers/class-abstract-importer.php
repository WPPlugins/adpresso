<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base class for all importers.
 * Defines the contract and provides shared functionality like rollback.
 */
abstract class AbstractImporter {

	/**
	 * Unique key for the current import session.
	 * Used for logging and rollbacks.
	 *
	 * @var string
	 */
	protected string $session_key = '';

	/**
	 * A unique identifier for this importer (e.g., 'adpresso_json', 'advanced_ads').
	 *
	 * @return string
	 */
	abstract public function get_id(): string;

	/**
	 * The display title of the importer in the UI.
	 *
	 * @return string
	 */
	abstract public function get_title(): string;

	/**
	 * Checks if the conditions for this importer are met.
	 * For example, it checks if a competitor's plugin is active.
	 * For native importers, this should always return true.
	 *
	 * @return bool
	 */
	abstract public function is_detected(): bool;

	/**
	 * Renders the specific form fields for this importer's options.
	 * (e.g., file upload, "update existing" checkbox).
	 *
	 * @return void
	 */
	abstract public function render_form(): void;

	/**
	 * Executes the import logic.
	 * This method is responsible for parsing the data, creating/updating posts,
	 * and returning a status message.
	 *
	 * @return array An array of status messages, e.g., [['type' => 'success', 'message' => '...']].
	 */
	abstract public function import(): array;

	/**
	 * Determines if this importer is for migrating from a third-party plugin.
	 * Override this in your specific importer classes.
	 *
	 * @return bool True if it's a migration, false if it's a native import.
	 */
	public function is_migration(): bool {
		return true; // Wir gehen standardmäßig davon aus, dass neue Importer Migrationen sind
	}

	/**
	 * Attaches a session key to a newly created post for rollback purposes.
	 *
	 * @param int    $post_id     The ID of the newly created post.
	 * @param string $session_key The unique key for the current import session.
	 */
	protected function add_session_key( int $post_id, string $session_key ): void {
		update_post_meta( $post_id, Constants::META_PREFIX . 'import_session_key', $session_key );
	}

	/**
	 * Generates a unique key for an import session to track created items.
	 *
	 * @return string The unique session key.
	 */
	protected function generate_session_key(): string {
		return 'adpresso_import_' . time() . '_' . wp_rand();
	}

	/**
	 * Rolls back an import by deleting all posts associated with a session key.
	 * This method only deletes newly created posts, not updated ones.
	 *
	 * @param string $session_key The unique key of the import session to roll back.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function rollback( string $session_key ): bool {
		global $wpdb;

		// Find all post-IDs associated with this import session - only AdPresso entities, like ImportRollback.
		$meta_key           = Constants::META_PREFIX . 'import_session_key';
		$post_ids_to_delete = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND pm.meta_value = %s AND p.post_type IN (%s, %s, %s)",
				$meta_key,
				$session_key,
				Constants::POST_TYPE_AD,
				Constants::POST_TYPE_GROUP,
				Constants::POST_TYPE_PLACEMENT
			)
		);

		if ( empty( $post_ids_to_delete ) ) {
			return true;
		}

		$deleted_count = 0;
		foreach ( $post_ids_to_delete as $post_id ) {
			// Use wp_delete_post to ensure all related data (meta, terms) is cleaned up properly.
			// `true` forces a permanent deletion, skipping the trash.
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$deleted_count++;
			}
		}

		return $deleted_count === count( $post_ids_to_delete );
	}

	/**
	 * Prüft, ob ein Element aus einer fremden Quelle bereits importiert wurde.
	 *
	 * @param string     $source_type Art des Elements (z.B. 'ad', 'group', 'placement').
	 * @param string|int $source_id   Die originale ID aus dem Quellsystem.
	 * @return int Die neue AdPresso Post-ID, falls bereits importiert, sonst 0.
	 */
	protected function get_already_imported_post_id( string $source_type, $source_id ): int {
		global $wpdb;
		$import_uid = $this->get_id() . '_' . $source_type . '_' . $source_id;

		$post_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = '_adpresso_import_uid' AND pm.meta_value = %s
			 AND p.post_status != 'trash'
			 LIMIT 1",
			$import_uid
		) );

		return (int) $post_id;
	}

	/**
	 * Markiert einen Post als erfolgreich importiert.
	 *
	 * @param int        $new_post_id Die neu erstellte AdPresso Post-ID.
	 * @param string     $source_type Art des Elements (z.B. 'ad', 'group').
	 * @param string|int $source_id   Die originale ID aus dem Quellsystem.
	 */
	protected function mark_as_imported( int $new_post_id, string $source_type, $source_id ): void {
		$import_uid = $this->get_id() . '_' . $source_type . '_' . $source_id;

		update_post_meta( $new_post_id, '_adpresso_import_source', $this->get_id() );
		update_post_meta( $new_post_id, '_adpresso_import_uid', $import_uid );

		if ( ! empty( $this->session_key ) ) {
			$this->add_session_key( $new_post_id, $this->session_key );
		}
	}

	/**
	 * Speichert Settings nur dann, wenn sie noch komplett leer sind.
	 * Schützt bestehende AdPresso-Konfigurationen vor dem Überschreiben.
	 *
	 * @param string $option_name Der Name der AdPresso Option in der Datenbank.
	 * @param array  $new_data    Die zu importierenden Daten.
	 * @return bool True wenn gespeichert wurde, False wenn bereits Daten existierten.
	 */
	protected function safe_update_option( string $option_name, array $new_data ): bool {
		$existing = get_option( $option_name );

		// Wenn bereits Settings existieren, fassen wir sie (in Version 1) nicht an
		if ( ! empty( $existing ) ) {
			return false;
		}

		return update_option( $option_name, $new_data );
	}
}
