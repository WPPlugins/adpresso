<?php
/**
 * REST routes of the dashboard.
 *
 * @package AdPresso
 */

namespace AdPresso\Dashboard;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under adpresso/v1/dashboard: status check, hiding dashboard elements, blog feed.
 */
class DashboardController {

	public const BLOG_FEED      = 'https://wpadpresso.com/feed/';
	public const BLOG_TRANSIENT = 'adpresso_dashboard_blog';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected string $namespace = 'adpresso/v1';

	/**
	 * Registers the WP hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/dashboard/health',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_health' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'refresh' => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/dismiss',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'dismiss' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'key'  => [
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => static fn( $key ) => is_string( $key ) && DashboardData::is_valid_key( $key ),
					],
					'undo' => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/site-checked',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_site_checked' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		);

		register_rest_route(
			$this->namespace,
			'/dashboard/blog',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_blog' ],
				'permission_callback' => [ $this, 'permissions_check' ],
			]
		);
	}

	/**
	 * Same capability as the dashboard menu.
	 *
	 * @return bool|WP_Error
	 */
	public function permissions_check(): bool|WP_Error {
		if ( ! current_user_can( adpresso_get_capability( 'edit_ad' ) ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to view the dashboard.', 'adpresso' ), [ 'status' => rest_authorization_required_code() ] );
		}

		return true;
	}

	/**
	 * Status report, rebuilt on "Check again".
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_health( WP_REST_Request $request ): WP_REST_Response {
		$report = ( new DashboardHealth() )->get_report( (bool) $request->get_param( 'refresh' ) );

		return new WP_REST_Response( DashboardData::for_current_user( $report ), 200 );
	}

	/**
	 * Hides (or shows again) the onboarding, the migration card, a pitch or a tip for the current user.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function dismiss( WP_REST_Request $request ): WP_REST_Response {
		DashboardData::dismiss( (string) $request->get_param( 'key' ), (bool) $request->get_param( 'undo' ) );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Onboarding step "Check it on your site", done by hand.
	 *
	 * @return WP_REST_Response
	 */
	public function mark_site_checked(): WP_REST_Response {
		$prefs                 = DashboardData::get_prefs();
		$prefs['site_checked'] = time();
		DashboardData::save_prefs( $prefs );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Latest posts of the AdPresso blog, the dashboard's only remote content.
	 *
	 * @return WP_REST_Response
	 */
	public function get_blog(): WP_REST_Response {
		$cached = get_transient( self::BLOG_TRANSIENT );
		if ( is_array( $cached ) ) {
			return new WP_REST_Response( $cached, 200 );
		}

		$feed = fetch_feed( self::BLOG_FEED );
		if ( is_wp_error( $feed ) ) {
			// Retry soon, but not on every dashboard visit.
			set_transient(
				self::BLOG_TRANSIENT,
				[
					'items' => [],
					'error' => true,
				],
				HOUR_IN_SECONDS
			);

			return new WP_REST_Response(
				[
					'items' => [],
					'error' => true,
				],
				200
			);
		}

		$items = [];
		foreach ( $feed->get_items( 0, 3 ) as $item ) {
			$link = (string) $item->get_permalink();
			if ( ! wp_http_validate_url( $link ) ) {
				continue;
			}
			$items[] = [
				'title' => html_entity_decode( wp_strip_all_tags( (string) $item->get_title() ), ENT_QUOTES, 'UTF-8' ),
				'url'   => add_query_arg(
					[
						'utm_source'   => 'plugin-backend',
						'utm_medium'   => 'blog-link',
						'utm_campaign' => 'blog',
						'utm_content'  => 'dashboard-feed',
					],
					$link
				),
				'date'  => (string) $item->get_date( get_option( 'date_format' ) ),
			];
		}

		$data = [
			'items' => $items,
			'error' => false,
		];
		set_transient( self::BLOG_TRANSIENT, $data, 12 * HOUR_IN_SECONDS );

		return new WP_REST_Response( $data, 200 );
	}
}
