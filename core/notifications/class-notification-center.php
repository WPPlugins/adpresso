<?php

namespace AdPresso\Notifications;

use wpdb;

/**
 *
 */
class Notification_Center {

	protected static ?self $instance = null;
	protected wpdb         $db;
	protected string       $table;

	protected array $admin_bar  = [];
	protected array $wp_notices = [];
	protected array $reactive   = [];

	/**
	 * @return self
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	protected function __construct() {
		global $wpdb;
		$this->db    = $wpdb;
		$this->table = $wpdb->prefix . 'adpresso_notifications';
	}

	/**
	 * Registers or updates a persistent notification in the database.
	 *
	 * @param array $data
	 *
	 * @return void
	 */
	public function register( array $data ): void {
		if ( empty( $data['slug'] ) || empty( $data['message'] ) ) {
			return;
		}

		$user_id = ! empty( $data['user_id'] ) ? absint( $data['user_id'] ) : null;

		// Check if the slug/user combination already exists, and if so, in what state.
		$query = $user_id
			? $this->db->prepare( "SELECT id, status FROM `{$this->table}` WHERE slug = %s AND user_id = %d", $data['slug'], $user_id )
			: $this->db->prepare( "SELECT id, status FROM `{$this->table}` WHERE slug = %s AND user_id IS NULL", $data['slug'] );

		$existing = $this->db->get_row( $query );

		$db_data = [
			'type'        => sanitize_key( $data['type'] ?? 'info' ),
			'slug'        => sanitize_key( $data['slug'] ),
			'location'    => sanitize_text_field( $data['location'] ?? 'dashboard' ),
			'message'     => wp_kses_post( $data['message'] ),
			'link'        => esc_url_raw( $data['link'] ?? '' ),
			'dismissible' => intval( $data['dismissible'] ?? 1 ),
			'user_id'     => $user_id,
			'context'     => sanitize_key( $data['context'] ?? 'adpresso' ),
		];

		if ( $existing ) {
			// A user's own dismissal must not be resurrected by re-registering the same
			// slug. A system resolve() is different - the condition recurring is a fresh
			// occurrence, not a resurrection, so re-activate it in that case.
			if ( $existing->status === 'resolved' ) {
				$db_data['status']          = 'active';
				$db_data['dismissed_until'] = null;
			}
			$this->db->update( $this->table, $db_data, [ 'id' => $existing->id ] );
		} else {
			// A genuinely new notice always starts active.
			$db_data['status']          = 'active';
			$db_data['dismissed_until'] = null;
			$db_data['created_at']      = current_time( 'mysql' );
			$this->db->insert( $this->table, $db_data );
		}
	}

	/**
	 * Fetch all active (undismissed) notices for a user and location.
	 *
	 * @param string $location
	 * @param int    $user_id
	 *
	 * @return array
	 */
	public function get_active_notices_by_location( string $location, int $user_id ): array {
		$sql = $this->db->prepare(
			"SELECT * FROM $this->table
            WHERE location = %s
              AND (user_id = %d OR user_id IS NULL)
              AND status = 'active'
              AND (dismissed_until IS NULL OR dismissed_until < NOW())",
			$location,
			$user_id
		);
		return $this->db->get_results( $sql );
	}

	/**
	 * Get all dashboard notifications for a user.
	 *
	 * @param int|null $user_id
	 *
	 * @return array
	 */
	public function get_dashboard_notifications( ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();

		$sql = $this->db->prepare(
			"SELECT * FROM $this->table
			 WHERE (user_id = %d OR user_id IS NULL)
			   AND status = 'active'
			   AND (dismissed_until IS NULL OR dismissed_until < NOW())",
			$user_id
		);

		return $this->db->get_results( $sql );
	}

	/**
	 * Dismiss a notification by its slug.
	 *
	 * @param string      $slug
	 * @param int|null    $user_id
	 * @param string|null $until
	 *
	 * @return void
	 */
	public function dismiss( string $slug, ?int $user_id = null, ?string $until = null ): void {
		$user_id = $user_id ?? get_current_user_id();
		$until   = $until ?? '9999-12-31 23:59:59';

		$this->db->update(
			$this->table,
			[
				'status'          => 'dismissed',
				'dismissed_until' => $until,
			],
			[
				'slug'    => $slug,
				'user_id' => $user_id,
			],
			[ '%s', '%s' ],
			[ '%s', '%d' ]
		);
	}

	/**
	 * Slugs of all active notices that start with $prefix.
	 *
	 * @param string $prefix
	 *
	 * @return string[]
	 */
	public function get_active_slugs( string $prefix ): array {
		$sql = $this->db->prepare(
			"SELECT DISTINCT slug FROM `{$this->table}` WHERE status = 'active' AND slug LIKE %s",
			$this->db->esc_like( $prefix ) . '%'
		);

		return $this->db->get_col( $sql );
	}

	/**
	 * Clears a notice for every user it was registered for, because the condition that caused it no longer holds (as opposed to dismiss())
	 *
	 * @param string $slug
	 *
	 * @return void
	 */
	public function resolve( string $slug ): void {
		$this->db->update(
			$this->table,
			[ 'status' => 'resolved' ],
			[ 'slug' => $slug, 'status' => 'active' ],
			[ '%s' ],
			[ '%s', '%s' ]
		);
	}
}
