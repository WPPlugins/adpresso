<?php
/**
 * Advanced Ads block converter.
 *
 * @package AdPresso
 */

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Dashboard\DashboardHealth;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites saved Advanced Ads blocks (advads/gblock) into AdPresso blocks, in posts, templates and block widgets.
 * Same mapping as the editor transform (legacy-advads.js), so a converted block renders like the taken-over one.
 */
class A2BlockConverter {

	public const NEEDLE = '<!-- wp:advads/gblock';

	/** Posts per run, so a large site doesn't hit the request time limit. */
	public const BATCH_SIZE = 50;

	public const WIDGET_BACKUP_OPTION = 'adpresso_a2_widget_block_backup';

	/** Cached scan() result for the dashboard, cleared by convert(). */
	public const SCAN_TRANSIENT = 'adpresso_a2_block_scan';

	/**
	 * Legacy ID maps keyed 'ad', 'group', 'placement', loaded on first use.
	 *
	 * @var array|null
	 */
	private ?array $maps = null;

	/**
	 * Counts what a conversion would change, without writing anything.
	 *
	 * @return array{posts: int, widgets: int, convertible: int, unmapped: int}
	 */
	public function scan(): array {
		$result = [
			'posts'       => 0,
			'widgets'     => 0,
			'convertible' => 0,
			'unmapped'    => 0,
		];

		foreach ( $this->find_post_ids() as $post_id ) {
			$stats = $this->convert_content( (string) get_post_field( 'post_content', $post_id ) )['stats'];
			$this->add_stats( $result, $stats, 'posts' );
		}
		foreach ( $this->get_block_widgets() as $widget ) {
			$stats = $this->convert_content( (string) ( $widget['content'] ?? '' ) )['stats'];
			$this->add_stats( $result, $stats, 'widgets' );
		}

		return $result;
	}

	/**
	 * Converts the next batch of posts and all block widgets.
	 *
	 * @return array{posts: int, widgets: int, converted: int, unmapped: int, remaining: int}
	 */
	public function convert(): array {
		$result   = [
			'posts'     => 0,
			'widgets'   => 0,
			'converted' => 0,
			'unmapped'  => 0,
			'remaining' => 0,
		];
		$post_ids = $this->find_post_ids();
		delete_transient( self::SCAN_TRANSIENT );
		DashboardHealth::invalidate();

		// Without kses filters: a user without unfiltered_html must not strip the ad code of other posts.
		$had_kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();

		// The filters come back even when an update throws.
		try {
			foreach ( $post_ids as $post_id ) {
				if ( $result['posts'] >= self::BATCH_SIZE ) {
					break;
				}
				$converted           = $this->convert_content( (string) get_post_field( 'post_content', $post_id ) );
				$result['unmapped'] += $converted['stats']['unmapped'];
				if ( 0 === $converted['stats']['converted'] ) {
					continue;
				}

				// WP stores a revision only after the update, so keep the original first.
				wp_save_post_revision( $post_id );
				wp_update_post(
					[
						'ID'           => $post_id,
						'post_content' => wp_slash( $converted['content'] ),
					]
				);

				++$result['posts'];
				$result['converted'] += $converted['stats']['converted'];
			}

			$this->convert_widgets( $result );
		} finally {
			if ( $had_kses ) {
				kses_init_filters();
			}
		}

		$result['remaining'] = $this->count_convertible_posts();

		return $result;
	}

	/**
	 * Converts the advads/gblock blocks of a block markup string.
	 *
	 * @param string $content Block markup.
	 *
	 * @return array{content: string, stats: array{converted: int, unmapped: int}}
	 */
	public function convert_content( string $content ): array {
		$stats = [
			'converted' => 0,
			'unmapped'  => 0,
		];
		if ( false === strpos( $content, self::NEEDLE ) ) {
			return [
				'content' => $content,
				'stats'   => $stats,
			];
		}

		$blocks = $this->convert_blocks( parse_blocks( $content ), $stats );

		return [
			'content' => $stats['converted'] ? serialize_blocks( $blocks ) : $content,
			'stats'   => $stats,
		];
	}

	/**
	 * Attributes of the AdPresso block for a legacy block. Mirrors convertAttributes() in legacy-advads.js.
	 *
	 * @param array $attributes The advads/gblock attributes.
	 * @param array $maps       Legacy ID maps keyed 'ad', 'group', 'placement'.
	 *
	 * @return array|null The adpresso/ad-inserter attributes, null when the item was not imported.
	 */
	public static function convert_attributes( array $attributes, array $maps ): ?array {
		if ( ! preg_match( '/^(ad|group|place)_(.+)$/', (string) ( $attributes['itemID'] ?? '' ), $parts ) ) {
			return null;
		}
		$type = 'place' === $parts[1] ? 'placement' : $parts[1];
		$map  = $maps[ $type ] ?? [];
		$key  = is_numeric( $parts[2] ) ? (int) $parts[2] : $parts[2];
		if ( empty( $map[ $key ] ) ) {
			return null;
		}

		$layout    = A2BlockTakeover::to_adpresso_attributes( $attributes );
		$converted = [ 'selectedItem' => (string) (int) $map[ $key ] ];
		if ( ! empty( $layout['className'] ) ) {
			$converted['className'] = $layout['className'];
		}
		// Placements keep the layout set in the placement itself.
		if ( 'placement' === $type ) {
			return $converted;
		}
		if ( 'none' !== $layout['position'] ) {
			$converted['position'] = $layout['position'];
		}
		foreach ( [ 'width', 'height' ] as $size ) {
			if ( isset( $layout[ $size ] ) ) {
				$converted[ $size ] = $layout[ $size ];
			}
		}

		return $converted;
	}

	/**
	 * Walks the block tree, inner blocks included.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $stats  Counters, updated in place.
	 *
	 * @return array
	 */
	private function convert_blocks( array $blocks, array &$stats ): array {
		foreach ( $blocks as $index => $block ) {
			if ( A2BlockTakeover::BLOCK_NAME === ( $block['blockName'] ?? null ) ) {
				$attributes = self::convert_attributes( (array) ( $block['attrs'] ?? [] ), $this->get_maps() );
				if ( null === $attributes ) {
					// Not imported: keep it, the takeover renders nothing until it is.
					++$stats['unmapped'];
					continue;
				}
				$blocks[ $index ] = [
					'blockName'    => 'adpresso/ad-inserter',
					'attrs'        => $attributes,
					'innerBlocks'  => [],
					'innerHTML'    => '',
					'innerContent' => [],
				];
				++$stats['converted'];
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $index ]['innerBlocks'] = $this->convert_blocks( $block['innerBlocks'], $stats );
			}
		}

		return $blocks;
	}

	/**
	 * Converts block widgets, keeping the original option once as a backup.
	 *
	 * @param array $result Counters, updated in place.
	 *
	 * @return void
	 */
	private function convert_widgets( array &$result ): void {
		$widgets = $this->get_block_widgets();
		$changed = false;
		foreach ( $widgets as $number => $widget ) {
			if ( ! is_array( $widget ) || ! isset( $widget['content'] ) ) {
				continue;
			}
			$converted           = $this->convert_content( (string) $widget['content'] );
			$result['unmapped'] += $converted['stats']['unmapped'];
			if ( 0 === $converted['stats']['converted'] ) {
				continue;
			}
			$widgets[ $number ]['content'] = $converted['content'];
			$result['converted']          += $converted['stats']['converted'];
			++$result['widgets'];
			$changed = true;
		}

		if ( $changed ) {
			// Widgets have no revisions.
			if ( false === get_option( self::WIDGET_BACKUP_OPTION ) ) {
				update_option( self::WIDGET_BACKUP_OPTION, get_option( 'widget_block', [] ), false );
			}
			update_option( 'widget_block', $widgets );
		}
	}

	/**
	 * IDs of all posts (any type) that contain a legacy block.
	 *
	 * @return int[]
	 */
	private function find_post_ids(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off admin tool, a content search WP_Query can't express.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type <> 'revision' AND post_status NOT IN ( 'auto-draft', 'trash', 'inherit' ) ORDER BY ID",
				'%' . $wpdb->esc_like( self::NEEDLE ) . '%'
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Posts that still have convertible blocks, e.g. beyond this batch.
	 *
	 * @return int
	 */
	private function count_convertible_posts(): int {
		$count = 0;
		foreach ( $this->find_post_ids() as $post_id ) {
			if ( $this->convert_content( (string) get_post_field( 'post_content', $post_id ) )['stats']['converted'] > 0 ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * The block widget instances.
	 *
	 * @return array
	 */
	private function get_block_widgets(): array {
		$widgets = get_option( 'widget_block', [] );

		return is_array( $widgets ) ? array_filter( $widgets, 'is_array' ) : [];
	}

	/**
	 * Adds the counters of one post or widget.
	 *
	 * @param array  $result Totals, updated in place.
	 * @param array  $stats  Counters of one item.
	 * @param string $bucket 'posts' or 'widgets'.
	 *
	 * @return void
	 */
	private function add_stats( array &$result, array $stats, string $bucket ): void {
		$result['convertible'] += $stats['converted'];
		$result['unmapped']    += $stats['unmapped'];
		if ( $stats['converted'] > 0 ) {
			++$result[ $bucket ];
		}
	}

	/**
	 * The legacy ID maps written by the importer.
	 *
	 * @return array
	 */
	private function get_maps(): array {
		if ( null === $this->maps ) {
			$this->maps = [
				'ad'        => (array) get_option( 'adpresso_a2_ad_map', [] ),
				'group'     => (array) get_option( 'adpresso_a2_group_map', [] ),
				'placement' => (array) get_option( 'adpresso_a2_placement_map', [] ),
			];
		}

		return $this->maps;
	}
}
