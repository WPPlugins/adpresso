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

		// Find all post IDs associated with this import session
		$meta_key = Constants::META_PREFIX . 'import_session_key';
		$post_ids_to_delete = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
				$meta_key,
				$session_key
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

		// Optional: Check if the number of deleted posts matches the number found
		return $deleted_count === count( $post_ids_to_delete );
	}
}
