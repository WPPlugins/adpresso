<?php

namespace AdPresso\Notifications;

use wpdb;

/**
 * TODO: WIP, needs to be implemented.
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
	 * Registers a new notification.
	 *
	 * @param array $notification
	 *
	 * @return void
	 */
	public function register( array $notification ): void {
		// TODO: Limit to role or cap.
		$defaults = [
			'type'            => 'info',
			'slug'            => null,
			'message'         => '',
			'link'            => null,
			'dismissible'     => true,
			'dismissed_until' => null,
			'user_id'         => get_current_user_id(),
			'context'         => 'adpresso-notifications',
			'status'          => 'active',
			'location'        => 'dashboard', // dashboard | admin_bar | wp_notice | reactive
		];

		$data = wp_parse_args( $notification, $defaults );

		switch ( $data['location'] ) {
			case 'admin_bar':
				$this->admin_bar[] = $data;
				break;

			case 'wp_notice':
				$this->wp_notices[] = $data;
				break;

			case 'reactive':
				$this->reactive[] = $data;
				break;

			case 'dashboard':
			default:
				$this->insert_into_db( $data );
				break;
		}
	}

	protected function insert_into_db( array $data ): void {
		if ( empty( $data['slug'] ) || empty( $data['message'] ) ) {
			return;
		}
		// Check if the slug already exists to prevent duplicates.
		$exists = $this->db->get_var( $this->db->prepare(
			"SELECT COUNT(*) FROM `{$this->table}` WHERE slug = %s", $data['slug']
		) );

		if ( $exists ) {
			return;
		}

		$this->db->insert(
			$this->table,
			[
				'type'            => $data['type'],
				'slug'            => sanitize_title( $data['slug'] ),
				'message'         => wp_kses_post( $data['message'] ),
				'link'            => esc_url_raw( $data['link'] ?? '' ),
				'dismissible'     => intval( $data['dismissible'] ),
				'dismissed_until' => $data['dismissed_until'],
				'user_id'         => $data['user_id'],
				'context'         => $data['context'],
				'status'          => 'active',
				'created_at'      => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' ]
		);
	}

	/**
	 * Get already registered admin bar items.
	 *
	 * @return array
	 */
	public function get_admin_bar_items(): array {
		return $this->admin_bar;
	}

	public function get_wp_notices(): array {
		return $this->wp_notices;
	}

	public function get_reactive(): array {
		return $this->reactive;
	}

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
}
