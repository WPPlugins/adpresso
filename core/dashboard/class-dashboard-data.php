<?php
/**
 * Everything the dashboard page shows, except statistics (read from the analytics endpoint) and the blog feed.
 *
 * @package AdPresso
 */

namespace AdPresso\Dashboard;

use AdPresso\Constants;
use AdPresso\Core\Tools\Importers\AdvancedAdsImporter;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\AdblockerCounter\AdblockerCounterService;
use AdPresso\Modules\ModuleManager;
use AdPresso\Modules\Tracking\TrackingStorage;
use AdPresso\Notifications\Notification_Center;
use AdPresso\Notifications\Premium_Availability_Debug;
use AdPresso\Tools\ImportRollback;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the initial dashboard payload and stores the per-user dashboard choices.
 */
class DashboardData {

	public const USER_META = 'adpresso_dashboard';

	/** Hidden tips and pitches come back after this time. */
	public const DISMISS_DAYS = 30;

	/** The Pro suggestions (Free) and the tips (Pro) that can be hidden. */
	public const PITCH_IDS = [ 'active-view', 'scheduling', 'group-limit', 'privacy-fallback' ];
	public const TIP_IDS   = [ 'lazy-loading', 'privacy-fallback' ];

	/** How long "Setup complete" stays after the last onboarding step. */
	public const SETUP_DONE_DAYS = 7;

	private const DOCS_URL = 'https://wpadpresso.com/docs/';
	private const BLOG_URL = 'https://wpadpresso.com/blog/';

	/**
	 * Status checks.
	 *
	 * @var DashboardHealth
	 */
	private DashboardHealth $health;

	/**
	 * Whether any impression was counted, null until read.
	 *
	 * @var bool|null
	 */
	private ?bool $has_stats = null;

	/**
	 * Constructor.
	 *
	 * @param DashboardHealth|null $health Status checks.
	 */
	public function __construct( ?DashboardHealth $health = null ) {
		$this->health = $health ?? new DashboardHealth();
	}

	/**
	 * Data for the dashboard app.
	 *
	 * @return array
	 */
	public function get(): array {
		$counts   = Util::get_entity_status_counts();
		$report   = self::for_current_user( $this->health->get_report() );
		$is_pro   = Util::is_pro_active();
		$tracking = ModuleManager::is_active( 'tracking' );
		$state    = [
			'counts'    => $counts,
			'report'    => $report,
			'tracking'  => $tracking,
			'migration' => $this->get_migration(),
		];

		$onboarding   = $this->get_onboarding( $state );
		$can_settings = current_user_can( adpresso_get_capability( 'manage_settings' ) );
		// An expired license explains the missing Pro features; it is not a reason to pitch them.
		$expired = ! $is_pro && ( new Premium_Availability_Debug() )->has_expired_license();

		return [
			'version'        => ADPRESSO_VERSION,
			'isPro'          => $is_pro,
			'licenseExpired' => $expired,
			'caps'           => [
				'analytics' => current_user_can( adpresso_get_capability( 'view_analytics' ) ),
				'settings'  => $can_settings,
				'tools'     => current_user_can( adpresso_get_capability( 'use_tools' ) ),
				'create'    => [
					'ads'        => self::can_create( Constants::POST_TYPE_AD ),
					'groups'     => self::can_create( Constants::POST_TYPE_GROUP ),
					'placements' => self::can_create( Constants::POST_TYPE_PLACEMENT ),
				],
			],
			'urls'           => $this->get_urls(),
			'counts'         => $counts,
			'health'         => $report,
			'onboarding'     => $onboarding,
			'tracking'       => [
				'active'     => $tracking,
				'hasData'    => $tracking && $this->has_any_stats(),
				'activeView' => $is_pro && TrackingStorage::is_active_view_enabled( Settings::get_setting( 'activate_tracking', [] ) ),
				// Stats days are site days.
				'today'      => current_datetime()->format( 'Y-m-d' ),
			],
			'notifications'  => $this->get_notifications(),
			'migration'      => $state['migration'],
			// Pitches and tips lead to settings or the upgrade, so only for users who can act on them.
			'pitch'          => $is_pro || $expired || ! $can_settings ? null : $this->get_pitch( $state ),
			'tips'           => $is_pro && $can_settings ? $this->get_pro_tips() : [],
			'modules'        => $this->get_modules( $is_pro ),
			'learn'          => [
				'tutorials' => $this->get_tutorials( $state, $is_pro ),
				'whatsNew'  => self::get_whats_new(),
			],
		];
	}

	/**
	 * Drops fix links the current user can't open.
	 *
	 * @param array $report Health report.
	 *
	 * @return array
	 */
	public static function for_current_user( array $report ): array {
		foreach ( $report['items'] as &$item ) {
			$action = $item['action'] ?? null;
			if ( ! $action ) {
				continue;
			}
			$allowed = true;
			if ( ! empty( $action['cap'] ) ) {
				$allowed = current_user_can( adpresso_get_capability( $action['cap'] ) );
			} elseif ( ! empty( $action['wp_cap'] ) ) {
				$allowed = current_user_can( $action['wp_cap'] );
			} elseif ( ! empty( $item['entity']['id'] ) ) {
				$allowed = current_user_can( 'edit_post', (int) $item['entity']['id'] );
			}
			if ( ! $allowed ) {
				$item['action'] = null;
			}
		}

		return $report;
	}

	/**
	 * Whether the current user may create posts of an AdPresso post type.
	 *
	 * @param string $post_type Post type.
	 *
	 * @return bool
	 */
	private static function can_create( string $post_type ): bool {
		$object = get_post_type_object( $post_type );

		return $object && current_user_can( $object->cap->create_posts );
	}

	/**
	 * Common URLs.
	 *
	 * @return array
	 */
	private function get_urls(): array {
		$list = admin_url( 'admin.php?page=adpresso-list-tables' );

		return [
			'dashboard'  => admin_url( 'admin.php?page=' . Constants::ADPRESSO_SLUG ),
			'settings'   => Util::get_settings_url(),
			'statistics' => admin_url( 'admin.php?page=adpresso-statistics' ),
			'tools'      => admin_url( 'admin.php?page=adpresso-tools' ),
			'migration'  => admin_url( 'admin.php?page=adpresso-tools&tab=migration' ),
			'import'     => admin_url( 'admin.php?page=adpresso-tools&tab=import' ),
			'history'    => admin_url( 'admin.php?page=adpresso-tools&tab=history' ),
			'notices'    => admin_url( 'admin.php?page=adpresso-notifications' ),
			'site'       => home_url( '/' ),
			'manual'     => self::utm( self::DOCS_URL, 'manual-link', 'docs' ),
			'blog'       => self::utm( self::BLOG_URL, 'blog-link', 'blog' ),
			'upgrade'    => adpresso_fs()->get_upgrade_url(),
			'account'    => adpresso_fs()->get_account_url(),
			'lists'      => [
				'ads'        => add_query_arg( 'tab', 'ads', $list ),
				'groups'     => add_query_arg( 'tab', 'groups', $list ),
				'placements' => add_query_arg( 'tab', 'placements', $list ),
			],
			// Entity ID 0 opens the modal for a new entity.
			'new'        => [
				'ads'        => Util::get_entity_edit_url( 'ads', 0, 'ads' ),
				'groups'     => Util::get_entity_edit_url( 'groups', 0, 'groups' ),
				'placements' => Util::get_entity_edit_url( 'placements', 0, 'placements' ),
			],
		];
	}

	/**
	 * "Get your first ad live" checklist.
	 *
	 * @param array $state Counts, health report, tracking state, migration.
	 *
	 * @return array{visible: bool, complete: bool, steps: array}
	 */
	private function get_onboarding( array $state ): array {
		$prefs    = self::get_prefs();
		$counts   = $state['counts'];
		$imported = ( $state['migration']['state'] ?? '' ) !== '' && ( $state['migration']['state'] ?? '' ) !== 'found';

		$steps = [];
		if ( $state['migration'] && ( $state['migration']['state'] ?? '' ) === 'found' ) {
			$steps[] = [
				'id'   => 'import',
				'done' => false,
			];
		}
		$steps[] = [
			'id'       => 'ad',
			'done'     => $counts['ads']['total'] > 0,
			'imported' => $imported,
		];
		$steps[] = [
			'id'       => 'placement',
			'done'     => $counts['placements']['total'] > 0,
			'imported' => $imported,
		];
		$steps[] = [
			'id'       => 'assign',
			'done'     => ( $state['report']['counts']['assigned'] ?? 0 ) > 0,
			'imported' => $imported,
		];
		$steps[] = [
			'id'   => 'site',
			'done' => ! empty( $prefs['site_checked'] ) || ( $state['tracking'] && $this->has_any_stats() ),
		];
		$steps[] = [
			'id'       => 'tracking',
			'done'     => $state['tracking'],
			'optional' => true,
		];
		$steps[] = [
			'id'       => 'privacy',
			'done'     => ModuleManager::is_active( 'privacy' ),
			'optional' => true,
		];

		$required = array_filter( $steps, static fn( $step ) => empty( $step['optional'] ) && 'site' !== $step['id'] );
		// Once set up, the first steps never come back (e.g. after deleting the last ad).
		$complete = ! empty( $prefs['setup_done_at'] ) || ! in_array( false, array_column( $required, 'done' ), true );

		if ( $complete && empty( $prefs['setup_done_at'] ) ) {
			$prefs['setup_done_at'] = time();
			self::save_prefs( $prefs );
		}

		$visible = ! self::is_dismissed( 'onboarding', 0 )
			&& ( ! $complete || time() - (int) ( $prefs['setup_done_at'] ?? time() ) < self::SETUP_DONE_DAYS * DAY_IN_SECONDS );

		return [
			'visible'  => $visible,
			'complete' => $complete,
			'steps'    => array_values( $steps ),
		];
	}

	/**
	 * Advanced Ads migration state: found, imported or done. Null when Advanced Ads never was on this site.
	 *
	 * @return array|null
	 */
	public function get_migration(): ?array {
		$maps     = [
			'ads'        => count( (array) get_option( 'adpresso_a2_ad_map', [] ) ),
			'groups'     => count( (array) get_option( 'adpresso_a2_group_map', [] ) ),
			'placements' => count( (array) get_option( 'adpresso_a2_placement_map', [] ) ),
		];
		$imported = array_sum( $maps ) > 0;

		if ( ! $imported ) {
			// "Not now": the card and the import step stay away until an import happens.
			if ( self::is_dismissed( 'import', 0 ) ) {
				return null;
			}
			$found = self::count_a2_data();
			if ( array_sum( $found ) === 0 ) {
				return null;
			}

			return [
				'state' => 'found',
				'found' => $found,
			];
		}

		$scan      = DashboardHealth::get_block_scan();
		$a2_active = defined( 'ADVADS_VERSION' ) || class_exists( 'Advanced_Ads', false );
		$takeover  = DashboardHealth::owns_legacy_shortcode() ? 'active' : ( shortcode_exists( 'the_ad' ) ? 'taken' : 'inactive' );
		$pending   = (int) $scan['posts'] + (int) $scan['widgets'];
		$last      = class_exists( ImportRollback::class ) ? ( ImportRollback::get_import_history()[0] ?? null ) : null;
		$is_done   = 0 === $pending && ! $a2_active;

		if ( $is_done && self::is_dismissed( 'migration', 0 ) ) {
			return null;
		}

		return [
			'state'      => $is_done ? 'done' : 'imported',
			'mapped'     => $maps,
			'blocks'     => $pending,
			'countedAt'  => (int) $scan['counted_at'],
			'takeover'   => $takeover,
			'a2Active'   => $a2_active,
			'lastImport' => $last ? [
				'date'   => mysql2date( get_option( 'date_format' ), (string) $last->imported_at ),
				'status' => self::import_status_label( (string) $last->status ),
			] : null,
		];
	}

	/**
	 * Readable import log status.
	 *
	 * @param string $status Stored status.
	 *
	 * @return string
	 */
	private static function import_status_label( string $status ): string {
		return match ( $status ) {
			'active'      => __( 'active', 'adpresso' ),
			'rolled_back' => __( 'rolled back', 'adpresso' ),
			default       => $status,
		};
	}

	/**
	 * Advanced Ads ads, groups and placements in the database.
	 *
	 * @return array{ads: int, groups: int, placements: int}
	 */
	private static function count_a2_data(): array {
		$importer = new AdvancedAdsImporter();
		if ( ! $importer->is_detected() ) {
			return [
				'ads'        => 0,
				'groups'     => 0,
				'placements' => 0,
			];
		}

		return $importer->get_scan_results();
	}

	/**
	 * Dashboard notices of the notification center, most severe first.
	 *
	 * @return array{items: array, total: int}
	 */
	private function get_notifications(): array {
		$rows  = Notification_Center::get()->get_active_notices_by_location( 'dashboard', get_current_user_id() );
		$order = [
			'error'   => 0,
			'warning' => 1,
			'info'    => 2,
			'success' => 3,
		];

		usort(
			$rows,
			static function ( $a, $b ) use ( $order ) {
				$by_type = ( $order[ $a->type ] ?? 2 ) <=> ( $order[ $b->type ] ?? 2 );

				return 0 !== $by_type ? $by_type : strcmp( (string) $b->created_at, (string) $a->created_at );
			}
		);

		$items = array_map(
			static fn( $row ) => [
				'slug'        => (string) $row->slug,
				'type'        => (string) $row->type,
				'message'     => wp_kses_post( (string) $row->message ),
				'link'        => esc_url_raw( (string) $row->link, [ 'http', 'https' ] ),
				'date'        => mysql2date( get_option( 'date_format' ), (string) $row->created_at ),
				'dismissible' => (bool) $row->dismissible,
			],
			array_slice( $rows, 0, 5 )
		);

		return [
			'items' => $items,
			'total' => count( $rows ),
		];
	}

	/**
	 * One Pro suggestion for Free, chosen from what the site already uses.
	 *
	 * @param array $state Counts, health report, tracking state, migration.
	 *
	 * @return array|null
	 */
	private function get_pitch( array $state ): ?array {
		// Deliver value first: no pitch before an ad is assigned to a placement. One "No thanks" hides them all.
		$assigned = ( $state['report']['counts']['assigned'] ?? 0 ) > 0;
		if ( ! $assigned || self::is_dismissed( 'pitch' ) ) {
			return null;
		}

		$groups    = (int) $state['counts']['groups']['total'];
		$scheduled = self::count_scheduled_ads();

		$pitches = [
			[
				'id'   => 'active-view',
				'when' => $state['tracking'] && $this->has_any_stats(),
			],
			[
				'id'    => 'scheduling',
				'when'  => $scheduled > 0,
				'count' => $scheduled,
			],
			[
				'id'    => 'group-limit',
				'when'  => $groups > 0,
				'count' => $groups,
			],
			[
				'id'   => 'privacy-fallback',
				'when' => ModuleManager::is_active( 'privacy' ),
			],
		];

		foreach ( $pitches as $pitch ) {
			if ( $pitch['when'] ) {
				return [
					'id'    => $pitch['id'],
					'count' => $pitch['count'] ?? 0,
				];
			}
		}

		return null;
	}

	/**
	 * Unused Pro features the user already paid for.
	 *
	 * @return array[]
	 */
	private function get_pro_tips(): array {
		$tips = [];
		if ( isset( ModuleManager::get_registered()['lazy_loading'] ) && ! ModuleManager::is_active( 'lazy_loading' ) ) {
			$tips[] = [
				'id'  => 'lazy-loading',
				'url' => Util::get_settings_url( 'pro' ),
			];
		}
		$fallbacks = (array) get_option( 'adpresso_settings_fallback', [] );
		if ( ModuleManager::is_active( 'privacy' ) && empty( $fallbacks['privacy_fallback'] ) ) {
			$tips[] = [
				'id'  => 'privacy-fallback',
				'url' => Util::get_settings_url( 'fallback' ),
			];
		}

		return array_values( array_filter( $tips, static fn( $tip ) => ! self::is_dismissed( 'tip:' . $tip['id'] ) ) );
	}

	/**
	 * Module list with status. Free lists the Pro modules as locked rows.
	 *
	 * @param bool $is_pro Pro active.
	 *
	 * @return array[]
	 */
	private function get_modules( bool $is_pro ): array {
		$known    = [
			'tracking'          => [ __( 'Tracking', 'adpresso' ), 'tracking' ],
			'privacy'           => [ __( 'Privacy', 'adpresso' ), 'privacy' ],
			'adsense'           => [ __( 'AdSense', 'adpresso' ), 'adsense' ],
			'ads_txt'           => [ __( 'ads.txt', 'adpresso' ), 'ads_txt' ],
			'adblocker_counter' => [ __( 'Ad blocker counter', 'adpresso' ), 'adblocker' ],
			'asset_masking'     => [ __( 'Asset masking', 'adpresso' ), 'adblocker' ],
			'lazy_loading'      => [ __( 'Lazy loading', 'adpresso' ), 'pro' ],
			'fallback'          => [ __( 'Fallbacks', 'adpresso' ), 'fallback' ],
		];
		$pro_only = [ 'lazy_loading' ];
		// Free module without a ModuleManager registration: its switch lives on the Fallback tab.
		$always     = [ 'fallback' ];
		$registered = ModuleManager::get_registered();
		$modules    = [];

		foreach ( $known as $id => [ $label, $tab ] ) {
			$is_pro_module = in_array( $id, $pro_only, true );
			if ( ! isset( $registered[ $id ] ) && ! ( $is_pro_module && ! $is_pro ) && ! in_array( $id, $always, true ) ) {
				continue;
			}

			$module = [
				'id'     => $id,
				'label'  => $label,
				'url'    => Util::get_settings_url( $tab ),
				'active' => 'fallback' === $id
					? ModuleManager::is_active( 'fallback', 'adpresso_settings_fallback' )
					: isset( $registered[ $id ] ) && ModuleManager::is_active( $id, (string) ( $registered[ $id ]['setting'] ?? '' ) ),
				'locked' => $is_pro_module && ! $is_pro,
				'stat'   => null,
			];

			if ( 'adblocker_counter' === $id && $module['active'] && class_exists( AdblockerCounterService::class ) ) {
				$blocked = (int) Settings::get_direct_option( AdblockerCounterService::OPTION_BLOCKER, 0 );
				$total   = $blocked + (int) Settings::get_direct_option( AdblockerCounterService::OPTION_NON_BLOCKER, 0 );
				if ( $total > 0 ) {
					$module['stat'] = (int) round( $blocked / $total * 100 );
				}
			}

			$modules[] = $module;
		}

		// Modules of add-ons that this list doesn't know.
		foreach ( $registered as $id => $args ) {
			if ( isset( $known[ $id ] ) ) {
				continue;
			}
			$modules[] = [
				'id'     => (string) $id,
				'label'  => (string) ( $args['label'] ?? $id ),
				'url'    => Util::get_settings_url(),
				'active' => ModuleManager::is_active( (string) $id, (string) ( $args['setting'] ?? '' ) ),
				'locked' => false,
				'stat'   => null,
			];
		}

		return $modules;
	}

	/**
	 * Three documentation links that fit the site's state.
	 *
	 * @param array $state  Counts, health report, tracking state, migration.
	 * @param bool  $is_pro Pro active.
	 *
	 * @return array[]
	 */
	private function get_tutorials( array $state, bool $is_pro ): array {
		$docs = [
			'placements' => [ 'placements/', __( 'Placements: where your ads appear', 'adpresso' ), false ],
			'content'    => [ 'placements/content-placement/', __( 'Insert ads into your posts', 'adpresso' ), false ],
			'ad-types'   => [ 'ad-types/', __( 'Ad types: HTML, image and HTML5', 'adpresso' ), false ],
			'conditions' => [ 'conditions/', __( 'Show ads only where they fit', 'adpresso' ), false ],
			'groups'     => [ 'ad-groups/', __( 'Rotate ads with groups', 'adpresso' ), false ],
			'refresh'    => [ 'ad-refresh/', __( 'Refresh ads in a group', 'adpresso' ), true ],
			'scheduling' => [ 'scheduling-ads/', __( 'Schedule ads', 'adpresso' ), false ],
			'privacy'    => [ 'privacy-options/', __( 'Show ads only with consent', 'adpresso' ), false ],
			'lazy'       => [ 'lazy-loading/', __( 'Load ads only when they are seen', 'adpresso' ), true ],
			'fallback'   => [ 'fallback-ads/', __( 'Fill empty slots with fallback ads', 'adpresso' ), false ],
		];

		if ( 0 === (int) $state['counts']['placements']['total'] ) {
			$pick = [ 'placements', 'ad-types', 'content' ];
		} elseif ( $is_pro ) {
			$pick = [ 'lazy', 'fallback', 'conditions' ];
		} elseif ( (int) $state['counts']['groups']['total'] > 0 ) {
			$pick = [ 'conditions', 'privacy', 'fallback' ];
		} else {
			$pick = [ 'groups', 'conditions', 'privacy' ];
		}

		return array_map(
			static fn( $key ) => [
				'url'   => self::utm( self::DOCS_URL . $docs[ $key ][0], 'manual-link', basename( $docs[ $key ][0] ) ),
				'title' => $docs[ $key ][1],
				'pro'   => $docs[ $key ][2] && ! $is_pro,
			],
			$pick
		);
	}

	/**
	 * Changelog highlights of the installed version, read from readme.txt.
	 *
	 * @return array{version: string, items: string[]}
	 */
	public static function get_whats_new(): array {
		$key    = 'adpresso_dashboard_whats_new_' . ADPRESSO_VERSION;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$readme = ADPRESSO_ABSPATH . 'readme.txt';
		$text   = is_readable( $readme ) ? (string) file_get_contents( $readme ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$result = self::parse_changelog( $text, ADPRESSO_VERSION );

		set_transient( $key, $result, WEEK_IN_SECONDS );

		return $result;
	}

	/**
	 * Up to three "Feature"/"Improvement" lines of one changelog section, features first.
	 *
	 * @param string $readme  readme.txt content.
	 * @param string $version Version of the section, the newest one if it is missing.
	 *
	 * @return array{version: string, items: string[]}
	 */
	public static function parse_changelog( string $readme, string $version ): array {
		$changelog = strstr( $readme, '== Changelog ==' );
		if ( false === $changelog || ! preg_match_all( '/^= *([\d.]+) *=\s*$(.*?)(?=^= *[\d.]+ *=|\z)/ms', $changelog, $sections, PREG_SET_ORDER ) ) {
			return [
				'version' => $version,
				'items'   => [],
			];
		}

		$section = $sections[0];
		foreach ( $sections as $candidate ) {
			if ( $candidate[1] === $version ) {
				$section = $candidate;
				break;
			}
		}

		preg_match_all( '/^[-*] *(Feature|Improvement): *(.+)$/m', $section[2], $lines, PREG_SET_ORDER );
		usort( $lines, static fn( $a, $b ) => ( 'Feature' === $a[1] ? 0 : 1 ) <=> ( 'Feature' === $b[1] ? 0 : 1 ) );

		return [
			'version' => $section[1],
			'items'   => array_map( static fn( $line ) => ucfirst( trim( $line[2] ) ), array_slice( $lines, 0, 3 ) ),
		];
	}

	/**
	 * Whether any impression was ever counted.
	 *
	 * @return bool
	 */
	private function has_any_stats(): bool {
		if ( null === $this->has_stats ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-row existence check on our own table.
			$this->has_stats = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE impressions > 0 LIMIT 1', $wpdb->prefix . 'adpresso_stats' ) );
		}

		return $this->has_stats;
	}

	/**
	 * Published ads with a start or end date whose scheduling toggle is not switched off (as ScheduleValidator reads it).
	 *
	 * @return int
	 */
	private static function count_scheduled_ads(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Count only, no WP_Query equivalent without loading every ad.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_key IN (%s, %s) AND m.meta_value <> ''
				AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} s WHERE s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = '0')",
				Constants::POST_TYPE_AD,
				Constants::META_PREFIX . 'start_date',
				Constants::META_PREFIX . 'end_date',
				Constants::META_PREFIX . 'scheduling_enabled'
			)
		);
	}

	/**
	 * The user's dashboard choices, per site on a multisite.
	 *
	 * @return array{dismissed?: array<string, int>, site_checked?: int, setup_done_at?: int}
	 */
	public static function get_prefs(): array {
		$prefs = get_user_option( self::USER_META, get_current_user_id() );

		return is_array( $prefs ) ? $prefs : [];
	}

	/**
	 * Stores the user's dashboard choices.
	 *
	 * @param array $prefs Dashboard choices.
	 *
	 * @return void
	 */
	public static function save_prefs( array $prefs ): void {
		update_user_option( get_current_user_id(), self::USER_META, $prefs );
	}

	/**
	 * Whether the user hid something, and the hiding hasn't run out yet.
	 *
	 * @param string $key  Onboarding, migration, import, pitch or tip:<id>.
	 * @param int    $days How long it stays hidden, 0 = forever.
	 *
	 * @return bool
	 */
	public static function is_dismissed( string $key, int $days = self::DISMISS_DAYS ): bool {
		$at = (int) ( self::get_prefs()['dismissed'][ $key ] ?? 0 );
		if ( ! $at ) {
			return false;
		}

		return 0 === $days || time() - $at < $days * DAY_IN_SECONDS;
	}

	/**
	 * Hides or shows again one dashboard element for the current user.
	 *
	 * @param string $key  Onboarding, migration, import, pitch or tip:<id>.
	 * @param bool   $undo Show it again.
	 *
	 * @return void
	 */
	public static function dismiss( string $key, bool $undo = false ): void {
		$prefs = self::get_prefs();
		if ( $undo ) {
			unset( $prefs['dismissed'][ $key ] );
		} else {
			$prefs['dismissed'][ $key ] = time();
		}
		self::save_prefs( $prefs );
	}

	/**
	 * Keys the dashboard may hide.
	 *
	 * @param string $key Requested key.
	 *
	 * @return bool
	 */
	public static function is_valid_key( string $key ): bool {
		return in_array( $key, [ 'onboarding', 'migration', 'import', 'pitch' ], true )
			|| in_array( $key, array_map( static fn( $id ) => 'tip:' . $id, self::TIP_IDS ), true );
	}

	/**
	 * Tracking parameters for links to the AdPresso site.
	 *
	 * @param string $url      Link.
	 * @param string $medium   Kind of link.
	 * @param string $campaign Topic, the slug of the target page.
	 *
	 * @return string
	 */
	private static function utm( string $url, string $medium, string $campaign ): string {
		return add_query_arg(
			[
				'utm_source'   => 'plugin-backend',
				'utm_medium'   => $medium,
				'utm_campaign' => $campaign,
				'utm_content'  => 'dashboard',
			],
			$url
		);
	}
}
