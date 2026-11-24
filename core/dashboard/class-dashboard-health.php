<?php
/**
 * "Is everything running?" checks for the dashboard.
 *
 * @package AdPresso
 */

namespace AdPresso\Dashboard;

use AdPresso\Constants;
use AdPresso\Core\Tools\Importers\A2BlockConverter;
use AdPresso\Core\Tools\Importers\A2ShortcodeTakeover;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\Adsense\AdSenseDelivery;
use AdPresso\Modules\ModuleManager;
use AdPresso\Pipeline\CacheGeneration;
use AdPresso\Core\Scheduling\ScheduleValidator;
use DateTimeImmutable;
use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the status report from raw data (post status, meta, dates), never from the request-bound backend validation.
 */
class DashboardHealth {

	public const LEVEL_CRITICAL = 'critical';
	public const LEVEL_WARNING  = 'warning';
	public const LEVEL_INFO     = 'info';
	public const LEVEL_GOOD     = 'good';
	public const LEVEL_NEUTRAL  = 'neutral';

	private const TRANSIENT = 'adpresso_dashboard_health';

	/** Reports built before this time are stale (plugin (de)activated, blocks converted). */
	private const STALE_OPTION = 'adpresso_dashboard_health_stale';

	/** Results get stale on their own (dates move on, impressions come in). */
	private const MAX_AGE = HOUR_IN_SECONDS;

	public const EXPIRY_WARNING_DAYS = 7;
	public const SILENCE_DAYS        = 3;

	/**
	 * The cached report, rebuilt when an ad, group, placement or setting changed or it is older than an hour.
	 *
	 * @param bool $force Rebuild even if the cache is valid.
	 *
	 * @return array{level: string, items: array, checked_at: int, counts: array}
	 */
	public function get_report( bool $force = false ): array {
		// The texts are translated, so one cache per admin language.
		$key    = self::TRANSIENT . '_' . get_user_locale();
		$cached = get_transient( $key );
		if (
			! $force
			&& is_array( $cached )
			&& ( $cached['generation'] ?? null ) === CacheGeneration::get()
			&& ( $cached['report']['checked_at'] ?? 0 ) > time() - self::MAX_AGE
			&& ( $cached['report']['checked_at'] ?? 0 ) >= (int) get_option( self::STALE_OPTION, 0 )
		) {
			return $cached['report'];
		}

		$report = $this->build_report();
		set_transient(
			$key,
			[
				'generation' => CacheGeneration::get(),
				'report'     => $report,
			],
			self::MAX_AGE
		);

		return $report;
	}

	/**
	 * Marks every cached report as stale.
	 *
	 * @return void
	 */
	public static function invalidate(): void {
		update_option( self::STALE_OPTION, time(), false );
	}

	/**
	 * Runs every check.
	 *
	 * @return array{level: string, items: array, checked_at: int, counts: array}
	 */
	public function build_report(): array {
		$placements = adpresso_get_placement_repository()->get_all( [ 'publish' ], false );
		$items      = [];
		$assigned   = 0;
		$ads_in_use = [];
		$covered    = [];

		$this->prime_caches( $placements );
		foreach ( $placements as $placement ) {
			$finding = $this->check_placement( $placement, $ads_in_use, $covered );
			if ( $finding ) {
				$items[] = $finding;
			} else {
				++$assigned;
			}
		}

		foreach ( $ads_in_use as $ad_id => $placement_titles ) {
			$finding = $this->check_schedule( (int) $ad_id, $placement_titles, ! empty( $covered[ $ad_id ] ) );
			if ( $finding ) {
				$items[] = $finding;
			}
		}

		if ( $assigned > 0 ) {
			$items = array_merge( $items, $this->check_tracking() );
		}
		$items = array_merge( $items, $this->check_adsense_delivery(), $this->check_migration() );

		usort( $items, static fn( $a, $b ) => self::rank( $a['level'] ) <=> self::rank( $b['level'] ) );

		return [
			'level'      => $this->overall_level( $items, count( $placements ) ),
			'items'      => $items,
			'checked_at' => time(),
			'counts'     => [
				'placements' => count( $placements ),
				'assigned'   => $assigned,
			],
		];
	}

	/**
	 * Loads the assigned items and then the group ads in one query each, so the checks below read from the cache.
	 *
	 * @param Placement[] $placements Published placements.
	 *
	 * @return void
	 */
	private function prime_caches( array $placements ): void {
		$item_ids = [];
		foreach ( $placements as $placement ) {
			$item_id = absint( $placement->get_meta( 'placement_item_id', 0 ) );
			if ( $item_id ) {
				$item_ids[] = $item_id;
			}
		}
		$item_ids = array_values( array_unique( $item_ids ) );
		if ( empty( $item_ids ) ) {
			return;
		}
		_prime_post_caches( $item_ids, false, true );

		$ad_ids = [];
		foreach ( $item_ids as $item_id ) {
			if ( get_post_type( $item_id ) !== Constants::POST_TYPE_GROUP ) {
				continue;
			}
			$weights = get_post_meta( $item_id, Constants::META_PREFIX . 'ads_with_weights', true );
			if ( is_array( $weights ) ) {
				$ad_ids = array_merge( $ad_ids, array_map( 'absint', array_keys( $weights ) ) );
			}
		}
		$ad_ids = array_values( array_unique( array_filter( $ad_ids ) ) );
		if ( ! empty( $ad_ids ) ) {
			_prime_post_caches( $ad_ids, false, true );
		}
	}

	/**
	 * Empty placement, missing item or an empty group.
	 *
	 * @param Placement $placement  Published placement.
	 * @param array     $ads_in_use Collects ad ID => placement titles of everything this placement can show.
	 * @param array     $covered    Ad ID => true while every use of it is a group with other ads.
	 *
	 * @return array|null
	 */
	private function check_placement( Placement $placement, array &$ads_in_use, array &$covered ): ?array {
		$title   = $this->title( $placement->get_title(), (int) $placement->get_id() );
		$item_id = absint( $placement->get_meta( 'placement_item_id', 0 ) );
		$entity  = [
			'type' => 'placement',
			'id'   => (int) $placement->get_id(),
		];
		$fix     = [
			'label' => __( 'Assign an ad', 'adpresso' ),
			'url'   => Util::get_entity_edit_url( 'placements', (int) $placement->get_id(), 'placements' ),
		];

		if ( ! $item_id ) {
			return $this->finding(
				'placement-empty-' . $placement->get_id(),
				self::LEVEL_CRITICAL,
				$title,
				__( 'This placement is published but has no ad or group, so it shows nothing.', 'adpresso' ),
				$entity,
				$fix
			);
		}

		$item = get_post( $item_id );
		if ( ! $item || ! in_array( $item->post_type, [ Constants::POST_TYPE_AD, Constants::POST_TYPE_GROUP ], true ) || 'publish' !== $item->post_status ) {
			$detail = ( $item && 'trash' === $item->post_status )
				? __( 'Its ad or group is in the trash, so it shows nothing.', 'adpresso' )
				: __( 'Its ad or group was deleted or is not published, so it shows nothing.', 'adpresso' );

			return $this->finding( 'placement-item-missing-' . $placement->get_id(), self::LEVEL_CRITICAL, $title, $detail, $entity, $fix );
		}

		if ( Constants::POST_TYPE_AD === $item->post_type ) {
			$ads_in_use[ $item_id ][] = $title;
			$covered[ $item_id ]      = false;

			return null;
		}

		$group = adpresso_get_group_repository()->get( $item_id, false );
		$ads   = $group instanceof Group ? array_keys( $group->get_raw_ad_data() ) : [];
		$live  = array_filter( $ads, static fn( $ad_id ) => get_post_status( (int) $ad_id ) === 'publish' );
		if ( empty( $live ) ) {
			return $this->finding(
				'group-empty-' . $item_id,
				self::LEVEL_CRITICAL,
				$this->title( $item->post_title, $item_id ),
				/* translators: %s: placement title */
				sprintf( __( 'This group has no published ads, so the placement "%s" shows nothing.', 'adpresso' ), $title ),
				[
					'type' => 'group',
					'id'   => $item_id,
				],
				[
					'label' => __( 'Add ads', 'adpresso' ),
					'url'   => Util::get_entity_edit_url( 'groups', $item_id, 'groups' ),
				]
			);
		}

		foreach ( $live as $ad_id ) {
			$ads_in_use[ (int) $ad_id ][] = $title;
			$covered[ (int) $ad_id ]      = ( $covered[ (int) $ad_id ] ?? true ) && count( $live ) > 1;
		}

		return null;
	}

	/**
	 * Expired, expiring or not yet started ads that a placement uses.
	 *
	 * @param int      $ad_id            Published ad.
	 * @param string[] $placement_titles Placements that can show it.
	 * @param bool     $covered          Only used in groups that still have other ads.
	 *
	 * @return array|null
	 */
	private function check_schedule( int $ad_id, array $placement_titles, bool $covered = false ): ?array {
		$ad = adpresso_get_ad( $ad_id, false );
		if ( ! $ad instanceof Ad || ! ScheduleValidator::get()->is_scheduling_enabled( $ad ) ) {
			return null;
		}

		$now   = new DateTimeImmutable( 'now', wp_timezone() );
		$start = $this->parse_date( $ad->get_meta( 'start_date', '' ) );
		$end   = $this->parse_date( $ad->get_meta( 'end_date', '' ) );

		$title  = $this->title( $ad->get_title(), $ad_id );
		$where  = implode( ', ', array_unique( $placement_titles ) );
		$entity = [
			'type' => 'ad',
			'id'   => $ad_id,
		];
		$fix    = [
			'label' => __( 'Edit schedule', 'adpresso' ),
			'url'   => Util::get_entity_edit_url( 'ads', $ad_id, 'ads' ),
		];
		$format = get_option( 'date_format' );

		if ( $end && $end < $now ) {
			return $this->finding(
				'ad-expired-' . $ad_id,
				$covered ? self::LEVEL_WARNING : self::LEVEL_CRITICAL,
				$title,
				$covered
					/* translators: 1: date, 2: placement titles */
					? sprintf( __( 'Expired on %1$s. Its group in %2$s shows the other ads.', 'adpresso' ), wp_date( $format, $end->getTimestamp() ), $where )
					/* translators: 1: date, 2: placement titles */
					: sprintf( __( 'Expired on %1$s but still assigned to %2$s.', 'adpresso' ), wp_date( $format, $end->getTimestamp() ), $where ),
				$entity,
				$fix
			);
		}

		$soon = $now->modify( '+' . self::EXPIRY_WARNING_DAYS . ' days' );
		if ( $end && $end <= $soon ) {
			return $this->finding(
				'ad-expiring-' . $ad_id,
				self::LEVEL_WARNING,
				$title,
				/* translators: 1: date, 2: placement titles */
				sprintf( __( 'Expires on %1$s. Used in %2$s.', 'adpresso' ), wp_date( $format, $end->getTimestamp() ), $where ),
				$entity,
				$fix
			);
		}

		if ( $start && $start > $now && $start <= $soon ) {
			return $this->finding(
				'ad-starting-' . $ad_id,
				self::LEVEL_INFO,
				$title,
				/* translators: 1: date, 2: placement titles */
				sprintf( __( 'Starts on %1$s in %2$s.', 'adpresso' ), wp_date( $format, $start->getTimestamp() ), $where ),
				$entity,
				$fix
			);
		}

		return null;
	}

	/**
	 * Ads that were counted before and stopped.
	 *
	 * @return array[]
	 */
	private function check_tracking(): array {
		// Tracking off is the user's choice, not a fault.
		if ( ! ModuleManager::is_active( 'tracking' ) ) {
			return [];
		}

		global $wpdb;
		$table = $wpdb->prefix . 'adpresso_stats';
		$since = current_datetime()->modify( '-' . self::SILENCE_DAYS . ' days' )->format( 'Y-m-d' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Aggregate over our own stats table, cached with the report.
		$recent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(impressions), 0) FROM %i WHERE stat_date > %s', $table, $since ) );
		$before = $recent > 0 ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(impressions), 0) FROM %i WHERE stat_date <= %s', $table, $since ) );
		// phpcs:enable

		if ( 0 === $recent && $before > 0 ) {
			return [
				$this->finding(
					'tracking-silent',
					self::LEVEL_WARNING,
					/* translators: %d: number of days */
					sprintf( _n( 'No impressions in the last %d day', 'No impressions in the last %d days', self::SILENCE_DAYS, 'adpresso' ), self::SILENCE_DAYS ),
					__( 'Your placements were counted before. Check on your site whether the ads still show.', 'adpresso' ),
					null,
					[
						'label' => __( 'Open statistics', 'adpresso' ),
						'url'   => admin_url( 'admin.php?page=adpresso-statistics' ),
						'cap'   => 'view_analytics',
					]
				),
			];
		}

		return [];
	}

	/**
	 * AdSense loads but shows nothing: the site or account is not approved yet, or Auto Ads are off in the account.
	 *
	 * @return array[]
	 */
	private function check_adsense_delivery(): array {
		if ( ! ModuleManager::is_active( 'adsense' ) ) {
			return [];
		}

		$summary = AdSenseDelivery::get_summary( AdSenseDelivery::SILENCE_DAYS );
		if ( ! AdSenseDelivery::is_silent( $summary ) ) {
			return [];
		}

		return [
			$this->finding(
				'adsense-silent',
				self::LEVEL_WARNING,
				__( 'AdSense delivers no ads', 'adpresso' ),
				sprintf(
					/* translators: 1: number of page views, 2: number of days */
					__( 'AdSense loaded on %1$s page views in the last %2$d days without showing a single ad. Google serves nothing while the site or account is not approved yet.', 'adpresso' ),
					number_format_i18n( $summary['loaded'] ),
					AdSenseDelivery::SILENCE_DAYS
				),
				null,
				[
					'label' => __( 'Check AdSense delivery', 'adpresso' ),
					'url'   => Util::get_settings_url( 'adsense' ),
					'cap'   => 'manage_settings',
				]
			),
		];
	}

	/**
	 * Leftovers of an Advanced Ads migration.
	 *
	 * @return array[]
	 */
	private function check_migration(): array {
		if ( empty( get_option( 'adpresso_a2_ad_map', [] ) ) && empty( get_option( 'adpresso_a2_group_map', [] ) ) && empty( get_option( 'adpresso_a2_placement_map', [] ) ) ) {
			return [];
		}

		$items = [];
		$fix   = [
			'label' => __( 'Open migration tools', 'adpresso' ),
			'url'   => admin_url( 'admin.php?page=adpresso-tools&tab=migration' ),
			'cap'   => 'use_tools',
		];

		if ( shortcode_exists( 'the_ad' ) && ! self::owns_legacy_shortcode() ) {
			$items[] = $this->finding(
				'a2-shortcode-taken',
				self::LEVEL_WARNING,
				__( 'Advanced Ads shortcodes are not taken over', 'adpresso' ),
				__( 'Advanced Ads still handles [the_ad]. Deactivate Advanced Ads so AdPresso can show your imported ads there.', 'adpresso' ),
				null,
				[
					'label'  => __( 'Open plugins', 'adpresso' ),
					'url'    => admin_url( 'plugins.php' ),
					'wp_cap' => 'activate_plugins',
				]
			);
		}

		$scan    = self::get_block_scan();
		$pending = (int) ( $scan['posts'] ?? 0 ) + (int) ( $scan['widgets'] ?? 0 );
		if ( $pending > 0 ) {
			$items[] = $this->finding(
				'a2-blocks-left',
				self::LEVEL_INFO,
				/* translators: %d: number of posts and widgets */
				sprintf( _n( '%d post still uses Advanced Ads blocks', '%d posts still use Advanced Ads blocks', $pending, 'adpresso' ), $pending ),
				__( 'They keep working through AdPresso, but convert them before you remove Advanced Ads.', 'adpresso' ),
				null,
				$fix
			);
		}

		return $items;
	}

	/**
	 * Whether AdPresso's legacy shortcode takeover owns [the_ad].
	 *
	 * @return bool
	 */
	public static function owns_legacy_shortcode(): bool {
		global $shortcode_tags;
		$callback = $shortcode_tags['the_ad'] ?? null;

		return is_array( $callback ) && ( $callback[0] ?? null ) instanceof A2ShortcodeTakeover;
	}

	/**
	 * Advanced Ads blocks left in content, cached because the scan parses every affected post.
	 *
	 * @param bool $force Scan again.
	 *
	 * @return array{posts: int, widgets: int, counted_at: int}
	 */
	public static function get_block_scan( bool $force = false ): array {
		$cached = get_transient( A2BlockConverter::SCAN_TRANSIENT );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}

		$scan = ( new A2BlockConverter() )->scan();
		$scan = [
			'posts'      => (int) $scan['posts'],
			'widgets'    => (int) $scan['widgets'],
			'counted_at' => time(),
		];
		set_transient( A2BlockConverter::SCAN_TRANSIENT, $scan, 12 * HOUR_IN_SECONDS );

		return $scan;
	}

	/**
	 * Red beats yellow beats green, info never colours. No published placement: neutral.
	 *
	 * @param array $items           Findings.
	 * @param int   $placement_count Published placements.
	 *
	 * @return string
	 */
	private function overall_level( array $items, int $placement_count ): string {
		$levels = array_column( $items, 'level' );
		if ( in_array( self::LEVEL_CRITICAL, $levels, true ) ) {
			return self::LEVEL_CRITICAL;
		}
		if ( in_array( self::LEVEL_WARNING, $levels, true ) ) {
			return self::LEVEL_WARNING;
		}

		return $placement_count > 0 ? self::LEVEL_GOOD : self::LEVEL_NEUTRAL;
	}

	/**
	 * Sort order of the levels.
	 *
	 * @param string $level Level.
	 *
	 * @return int
	 */
	private static function rank( string $level ): int {
		return [
			self::LEVEL_CRITICAL => 0,
			self::LEVEL_WARNING  => 1,
		][ $level ] ?? 2;
	}

	/**
	 * One finding.
	 *
	 * @param string     $id      Stable ID.
	 * @param string     $level   Level.
	 * @param string     $title   Bold first line (entity name).
	 * @param string     $detail  Second line.
	 * @param array|null $entity  Affected entity.
	 * @param array      $action  Fix: label, url, optional cap (AdPresso capability) or wp_cap (WordPress capability).
	 *
	 * @return array
	 */
	private function finding( string $id, string $level, string $title, string $detail, ?array $entity, array $action ): array {
		return [
			'id'     => $id,
			'level'  => $level,
			'title'  => $title,
			'detail' => $detail,
			'entity' => $entity,
			'action' => $action,
		];
	}

	/**
	 * Entity title with a fallback for untitled ones.
	 *
	 * @param string $title Title.
	 * @param int    $id    Post ID.
	 *
	 * @return string
	 */
	private function title( string $title, int $id ): string {
		/* translators: %d: post ID */
		return '' !== $title ? $title : sprintf( __( '(no title) #%d', 'adpresso' ), $id );
	}

	/**
	 * Schedule dates are stored in the site's timezone.
	 *
	 * @param mixed $value Stored date.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function parse_date( mixed $value ): ?DateTimeImmutable {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		try {
			return new DateTimeImmutable( $value, wp_timezone() );
		} catch ( Exception ) {
			return null;
		}
	}
}
