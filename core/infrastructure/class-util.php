<?php

namespace AdPresso\Infrastructure;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Entity;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Fields\AbstractFieldRegistry;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Fields\GroupFieldRegistry;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Modules\ModuleManager;
use AdPresso\Notifications\NotificationManager;
use Exception;
use WP_Post;

/**
 * Provides utility functions.
 *
 */
final class Util {

	/**
	 * Checks if the current user can use unfiltered_html.
	 *
	 * @return bool
	 */
	public static function can_user_unfiltered_html(): bool {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return false;
		}

		return current_user_can( 'unfiltered_html' );
	}

	/**
	 * Checks if the author of a given post can use unfiltered_html.
	 *
	 * @param $post
	 *
	 * @return bool
	 */
	public static function can_author_unfiltered_html( $post ): bool {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return false;
		}

		return author_can( $post, 'unfiltered_html' );
	}

	/**
	 * Checks whether a Pro-only class is safe to reference from Free-tier code.
	 *
	 * Freemius' license state (is_premium()/can_use_premium_code()) reflects what Freemius currently believes about this install, not whether the
	 * /pro/ files are actually present on disk right now - those two can desync
	 *
	 * @param string $class_name Fully-qualified Pro class name, e.g. Ad_Rendered_Tracker::class.
	 *
	 * @return bool
	 */
	public static function pro_class_available( string $class_name ): bool {
		return adpresso_fs()->can_use_premium_code() && class_exists( $class_name );
	}

	/**
	 * Whether the fast-track.php SHORTINIT tracking endpoint should be used
	 * instead of the adpresso/v1/track REST route.
	 *
	 * @return bool
	 */
	public static function is_fast_tracking_enabled(): bool {
		return ( defined( 'ADPRESSO_FAST_TRACKING' ) && ADPRESSO_FAST_TRACKING )
			|| apply_filters( 'adpresso_enable_fast_tracking', false );
	}

	/**
	 * Checks if the current request is a REST request.
	 *
	 * @return bool
	 */
	public static function is_rest_request(): bool {
		$request = Params::server()->getString( 'REQUEST_URI' );

		if ( empty( $request ) ) {
			return false;
		}

		return str_contains( $request, trailingslashit( rest_get_url_prefix() ) );
	}

	/**
	 * Get an effective setting that is either the ad-specific setting or the global setting.
	 *
	 * @param Entity      $entity       Entity-Object with get_meta()
	 * @param string      $meta_key     Key in Ad-Meta, e.g. 'ad_label'
	 * @param string|null $setting_key  Key in Settings-Store, e.g. 'label_override'.
	 *                                  If null, we use $meta_key.
	 * @param string|null $group        Optional Group-Key in Setting, e.g. 'add_link_attributes'
	 * @param string|null $group_key    Key in the group, e.g. 'add_sponsored'.
	 *                                  If null and $group is set, use $setting_key.
	 *
	 * @return mixed
	 */
	public static function get_effective_setting( Entity $entity, string $meta_key, ?string $setting_key = null, ?string $group = null, ?string $group_key = null ): mixed {
		// Fallback
		if ( $setting_key === null ) {
			$setting_key = $meta_key;
		}

		if ( $group !== null && $group_key === null ) {
			$group_key = $setting_key;
		}

		// Helper for 'has useful value'
		$has_meaningful_value = static function( $value ): bool {
			return $value !== null && $value !== '' && $value !== 'default';
		};

		// Check entity meta
		$meta_value = $entity->get_meta( $meta_key );
		if ( $has_meaningful_value( $meta_value ) ) {
			return $meta_value;
		}

		// check settings group (e.g. Settings::get_setting('add_link_attributes')['add_sponsored'])
		if ( $group !== null ) {
			$settings_group = Settings::get_setting( $group );

			if ( is_array( $settings_group ) && array_key_exists( $group_key, $settings_group ) ) {
				$group_value = $settings_group[ $group_key ];
				if ( $has_meaningful_value( $group_value ) ) {
					return $group_value;
				}
			}
		}

		// global setting as a fallback.
		return Settings::get_setting( $setting_key );
	}

	/**
	 * Returns the image sizes.
	 *
	 * @return array
	 */
	public static function get_image_sizes(): array {
		return [
			'thumbnail' => __( 'Thumbnail', 'adpresso' ),
			'medium'    => __( 'Medium', 'adpresso' ),
			'large'     => __( 'Large', 'adpresso' ),
			'full'      => __( 'Full Size', 'adpresso' ),
		];
	}

	/**
	 * Get the field registry based on the post-type.
	 *
	 * @param Entity $entity
	 *
	 * @return AbstractFieldRegistry|null
	 */
	public static function get_field_registry( Entity $entity ): ?AbstractFieldRegistry {
		$post = $entity->get_post();

		if ( $entity instanceof Ad || ( $post && $post->post_type === Constants::POST_TYPE_AD ) ) {
			return AdFieldRegistry::get();
		} elseif ( $entity instanceof Placement || ( $post && $post->post_type === Constants::POST_TYPE_PLACEMENT ) ) {
			return PlacementFieldRegistry::get();
		} elseif ( $entity instanceof Group || ( $post && $post->post_type === Constants::POST_TYPE_GROUP ) ) {
			return GroupFieldRegistry::get();
		}

		return null;
	}

	/**
	 * Creates an AdPresso entity object based on the WP_Post object or a Post-ID.
	 *
	 * This is the central factory method, to load entities from posts.
	 *
	 * @param int|WP_Post $post The post-ID or the WP_Post object.
	 *
	 * @return Entity|null The entity object or null in case of error.
	 */
	public static function get_entity_from_post( int|WP_Post $post, $process_data = true ): ?Entity {
		if ( is_int( $post ) ) {
			$post = get_post( $post );
		}

		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		return match ( $post->post_type ) {
			Constants::POST_TYPE_AD => adpresso_get_ad( $post->ID, $process_data ),
			Constants::POST_TYPE_GROUP => adpresso_get_group_repository()->get( $post->ID, $process_data ),
			Constants::POST_TYPE_PLACEMENT => adpresso_get_placement( $post->ID, $process_data ),
			default => null,
		};
	}

	/**
	 * Creates a random ID of a given length.
	 * Used to generate unique IDs for virtual placements.
	 *
	 * @param int $chars
	 *
	 * @return string
	 */
	public static function create_random_id( int $chars ): string {
		$length = ( $chars > 0 ) ? $chars : 16;

		try {
			$byteLength = (int) ceil( $length / 2 );
			return bin2hex( random_bytes( $byteLength ) );
		} catch ( Exception ) {
			$fallbackId = hash( 'sha256', uniqid( (string) wp_rand(), true ) );
			return substr( $fallbackId, 0, $length );
		}
	}

	/**
	 * Ad/Group/Placement item counts for the admin list table tabs - total excludes trash.
	 *
	 * @return array<string, array{total: int, trash: int}>
	 */
	public static function get_entity_status_counts(): array {
		$post_types = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];

		$counts = [];
		foreach ( $post_types as $key => $post_type ) {
			$post_type_counts = wp_count_posts( $post_type );
			$total            = (int) $post_type_counts->publish + (int) $post_type_counts->draft + (int) $post_type_counts->pending + (int) $post_type_counts->private + (int) $post_type_counts->future;

			$counts[ $key ] = [
				'total' => $total,
				'trash' => (int) ( $post_type_counts->trash ?? 0 ),
			];
		}

		return $counts;
	}

	/**
	 * Get the modal entity URL.
	 *
	 * @param string $list_slug
	 * @param int    $entity_id
	 * @param string $tab
	 *
	 * @return string
	 */
	public static function get_entity_edit_url( string $list_slug, int $entity_id, string $tab = '' ): string {
		$list_table_page = 'adpresso-list-tables';
		$base            = admin_url( 'admin.php' );

		$args = [
			'page'        => $list_table_page,
			'action'      => 'edit',
			'entity_type' => $list_slug,
			'entity_id'   => $entity_id,
		];

		if ( $tab !== '' ) {
			$args['tab'] = $tab;
		} elseif ( Params::get()->getKey( 'page' ) === $list_table_page ) {
			// Keep tab if possible.
			$current_tab = Params::get()->getKey( 'tab' );
			if ( $current_tab !== '' ) {
				$args['tab'] = $current_tab;
			}
		} else {
			// If we are not on the list table.
			// Default: Set tab to the specific list-slug (e.g. 'ads').
			$args['tab'] = $list_slug;
		}

		return add_query_arg( $args, $base );
	}

	/**
	 * Checks if the current admin screen belongs to AdPresso.
	 *
	 * @return bool
	 */
	public static function is_adpresso_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		// CPT list tables and edit screens.
		$adpresso_post_types = [
			Constants::POST_TYPE_AD,
			Constants::POST_TYPE_GROUP,
			Constants::POST_TYPE_PLACEMENT,
		];
		if ( in_array( $screen->post_type, $adpresso_post_types, true ) ) {
			return true;
		}

		// Custom admin pages (like Settings, Tools, or list table).
		if ( str_contains( $screen->id, 'adpresso' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Format a number into a localized short form (k, M, B).
	 *
	 * Examples (de_DE with precision = 1):
	 * 950 -> 950
	 * 1200 -> 1,2k
	 * 3000 -> 3,0k
	 * 3500 -> 3,5k
	 * 15000 -> 15,0k
	 * 1200000 -> 1,2M
	 *
	 * @param float|int|string $number
	 * @param int              $precision
	 *
	 * @return string
	 */
	public static function format_number_short_localized( float|int|string $number, int $precision = 1 ): string {

		if ( ! \is_numeric( $number ) ) {
			return '0';
		}

		$number = (float) $number;
		$abs    = \abs( $number );
		$sign   = $number < 0 ? '-' : '';

		if ( $abs >= 1000000000 ) {
			$value  = $abs / 1000000000;
			$suffix = 'B';
		} elseif ( $abs >= 1000000 ) {
			$value  = $abs / 1000000;
			$suffix = 'M';
		} elseif ( $abs >= 1000 ) {
			$value  = $abs / 1000;
			$suffix = 'k';
			if ( $abs >= 100000 ) {
				$precision = 0;
			}
		} else {
			// No decimal places under 1000, WP localises without suffix.
			return $sign . \number_format_i18n( $abs, 0 );
		}

		// number_format_i18n is using automatically the WP language settings for comma, points.
		$formatted = \number_format_i18n( $value, $precision );

		return $sign . $formatted . $suffix;
	}

	/**
	 * Generates a manual link to wpadpresso.com
	 *
	 * @param string $url
	 * @param string $text
	 *
	 * @return string
	 */
	public static function create_manual_link( string $url, string $text = '' ): string {
		$text = $text ?: __( 'Learn more.', 'adpresso' );

		return sprintf(
			'<a href="%s" title="%s" rel="noopener noreferrer" target="_blank" class="adpresso-manual-link">%s</a>', esc_url( $url ), esc_html( $text ), '<span class="dashicons dashicons-welcome-learn-more"></span>' //esc_html( $text )
		);
	}

	/**
	 * Round smart and show one decimal place when the value is lower 10.
	 *
	 * @param float $number
	 *
	 * @return string
	 */
	public static function round_smart_i18n( float $number ): string {

		$rounded = round( $number, 1 );

		if ( abs( $rounded ) >= 10 ) {
			return number_format_i18n( (int) round( $rounded, 0 ), 0 );
		}

		return number_format_i18n( $rounded, 1 );
	}

	/**
	 * Formats a given date string or timestamp to the WordPress site's default format.
	 *
	 * @param int|string $date         The date string (e.g. 'Y-m-d H:i:s') or timestamp.
	 * @param bool       $include_time Whether to include the time format.
	 *
	 * @return string
	 */
	public static function format_date_localized( int|string $date, bool $include_time = false ): string {
		if ( empty( $date ) ) {
			return '';
		}

		$timestamp = is_numeric( $date ) ? (int) $date : strtotime( $date );

		$format = get_option( 'date_format' );
		if ( $include_time ) {
			$format .= ' ' . get_option( 'time_format' );
		}

		return wp_date( $format, $timestamp );
	}

	/**
	 * Generates a secure frontend prefix.
	 *
	 * @param int $len
	 *
	 * @return string
	 */
	public static function build_frontend_prefix( int $len = 5 ): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		// Define domain label with some exclusions for 2-part suffixes.
		$labels            = $host ? explode( '.', $host ) : [];
		$two_part_suffixes = [ 'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'com.au', 'net.au', 'com.br', 'com.ar', 'co.jp', 'co.kr', 'co.nz', 'co.in', 'com.sg', 'com.tr', 'com.mx', 'com.cn' ];
		$baseLabel         = 'site';
		if ( $labels ) {
			$last2 = implode( '.', array_slice( $labels, -2 ) );
			if ( count( $labels ) >= 3 && in_array( $last2, $two_part_suffixes, true ) ) {
				$baseLabel = $labels[ count( $labels ) - 3 ];
			} else {
				$baseLabel = $labels[ max( 0, count( $labels ) - 2 ) ];
			}
		}

		// Only allow a-z and 0-9 and remove multiple '-'.
		$baseLabel = preg_replace( '/[^a-z0-9-]+/', '-', $baseLabel );
		$baseLabel = trim( preg_replace( '/-+/', '-', $baseLabel ), '-' );
		if ( $baseLabel === '' ) {
			$baseLabel = 'site';
		}

		// Create tokens.
		$parts = array_values( array_filter( explode( '-', $baseLabel ) ) );
		$code  = '';
		foreach ( $parts as $p ) {
			if ( strlen( $code ) < $len && $p !== '' ) {
				$code .= $p[0];
			}
		}

		// If it's too short, fill with more letters.
		if ( strlen( $code ) < $len ) {
			$fillFrom = $parts[0] ?? $baseLabel;
			$code     .= substr( $fillFrom, 1, max( 0, $len - strlen( $code ) ) );
		}

		// Force to start with a letter.
		if ( $code === '' || ! ctype_alpha( $code[0] ) ) {
			$code = 'x' . $code;
		}
		$code = substr( $code, 0, $len );
		if ( strlen( $code ) < $len ) {
			$code = str_pad( $code, $len, 'x' );
		}

		return $code . '-';
	}

	/**
	 * Tries to load the global fallback entity.
	 *
	 * @param string $fallback_key
	 * @param int    $current_item_id The ID of the item that couldn't be loaded.
	 *
	 * @return Entity|null
	 */
	public static function get_global_fallback_entity( string $fallback_key = 'general_fallback', int $current_item_id = 0 ): ?Entity {
		if ( ! ModuleManager::is_active( 'fallback' ) ) {
			return null;
		}

		$fallback_id = absint( Settings::get_setting( $fallback_key, 0 ) );

		if ( $fallback_id === 0 ) {
			return null;
		}

		if ( $current_item_id > 0 && $fallback_id === $current_item_id ) {
			NotificationManager::get()->register(
				'adpresso-fallback-misconfiguration',
				sprintf(
				/* translators: %s is the title of the ad or group */
					__( 'The fallback item you registered for %s is the same as the item that could not be loaded.', 'adpresso' ),
					esc_html( get_the_title( $current_item_id ) )
				),
				[
					'location' => 'dashboard',
					'context'  => 'adpresso-conditional-root',
				]
			);

			return null;
		}

		$entity = Util::get_entity_from_post( $fallback_id );

		if ( ! $entity || ! $entity->is_backend_valid ) {
			return null;
		}

		return $entity;
	}

	/**
	 * Resolves a placement's effective fallback entity
	 *
	 * @param Placement $placement
	 *
	 * @return Entity|null
	 */
	public static function resolve_placement_fallback_entity( Placement $placement ): ?Entity {
		if ( apply_filters( 'adpresso_privacy_module_active', ModuleManager::is_active( 'privacy' ) ) ) {
			$privacy_fallback_id = (int) $placement->get_meta( 'privacy_fallback', 0 );

			if ( $privacy_fallback_id > 0 ) {
				$entity = self::get_entity_from_post( $privacy_fallback_id );

				if ( $entity && $entity->is_backend_valid ) {
					return $entity;
				}
			}
		}

		$general_fallback_id = (int) $placement->get_meta( 'general_fallback', 0 );

		if ( $general_fallback_id > 0 ) {
			$entity = self::get_entity_from_post( $general_fallback_id );

			if ( $entity && $entity->is_backend_valid ) {
				return $entity;
			}
		}

		return null;
	}
}
