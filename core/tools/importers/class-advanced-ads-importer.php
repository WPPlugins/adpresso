<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the import of data from the Advanced Ads plugin.
 */
class AdvancedAdsImporter extends AbstractImporter {

	/**
	 * A map of old post/term IDs from the import to the new post IDs created on this site.
	 * Format: [ 'ads' => [old_id => new_id], 'groups' => [...], 'placements' => [...] ]
	 * @var array
	 */
	private array $id_map = [ 'ads' => [], 'groups' => [], 'placements' => [] ];

	/**
	 * A unique key for the current import session, used for rollback.
	 * @var string
	 */
	private string $session_key = '';

	/**
	 * Store counts for the scan results.
	 * @var array
	 */
	private array $scan_results = [];

	/**
	 * The unique identifier for this importer.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'advanced_ads';
	}

	/**
	 * The display title of the importer.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Advanced Ads', 'adpresso' );
	}

	/**
	 * Checks if Advanced Ads data exists in the database.
	 *
	 * @return bool
	 */
	public function is_detected(): bool {
		global $wpdb;

		// Check for ads (Post Type)
		$ads_count = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'advanced_ads' AND post_status != 'auto-draft'" );

		// Check for groups (Taxonomy)
		$groups_count = (int) $wpdb->get_var( "SELECT COUNT(term_taxonomy_id) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'advanced_ads_groups'" );

		// Check for placements (Post Type)
		$placements_count = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'advanced_ads_plcmnt' AND post_status != 'auto-draft'" );

		if ( $ads_count > 0 || $groups_count > 0 || $placements_count > 0 ) {
			$this->scan_results = [
				'ads'        => $ads_count,
				'groups'     => $groups_count,
				'placements' => $placements_count,
			];
			return true;
		}

		return false;
	}

	/**
	 * Renders the specific form fields for this importer's options.
	 *
	 * @return void
	 */
	public function render_form(): void {
		// Run detection again to ensure we have the latest counts
		if ( empty( $this->scan_results ) ) {
			$this->is_detected();
		}

		?>
		<p><?php esc_html_e( 'Import data directly from your existing Advanced Ads installation.', 'adpresso' ); ?></p>

		<div class="adpresso-import-scan-results" style="margin: 20px 0; padding: 15px; background: #fff; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
			<h4 style="margin-top:0;"><?php esc_html_e( 'Found Data:', 'adpresso' ); ?></h4>
			<ul style="margin-bottom:0;">
				<li><strong><?php echo esc_html( $this->scan_results['ads'] ?? 0 ); ?></strong> <?php esc_html_e( 'Ads', 'adpresso' ); ?></li>
				<li><strong><?php echo esc_html( $this->scan_results['groups'] ?? 0 ); ?></strong> <?php esc_html_e( 'Groups', 'adpresso' ); ?></li>
				<li><strong><?php echo esc_html( $this->scan_results['placements'] ?? 0 ); ?></strong> <?php esc_html_e( 'Placements', 'adpresso' ); ?></li>
			</ul>
			<p class="description" style="margin-top: 10px;">
				<?php esc_html_e( 'Note: Only Placements created with Advanced Ads 2.0 or newer are supported.', 'adpresso' ); ?>
			</p>
		</div>

		<div class="adpresso-import-toggles">
			<!-- We might not need 'update existing' for a direct DB migration if we just pull everything over once,
			     but let's keep a toggle for "Import Settings" or similar if needed later. -->
			<input type="hidden" name="adpresso_import_run" value="1">
		</div>
		<?php
	}

	/**
	 * Executes the main import logic.
	 *
	 * @return array
	 */
	public function import(): array {
		$params_post = Params::post();

		if ( ! wp_verify_nonce( $params_post->getString( 'adpresso_import_nonce_field' ), 'adpresso_import_nonce' ) ) {
			return [ [ 'type' => 'error', 'message' => __( 'Security check failed. Please try again.', 'adpresso' ) ] ];
		}

		$this->session_key = $this->generate_session_key();
		$this->id_map      = [ 'ads' => [], 'groups' => [], 'placements' => [] ];
		$counts            = [ 'ads' => 0, 'groups' => 0, 'placements' => 0, 'settings' => 0 ];

		// 1. Import Ads
		$counts['ads'] = $this->import_ads();

		// 2. Import Groups
		$counts['groups'] = $this->import_groups();

		// 3. Import Placements
		$counts['placements'] = $this->import_placements();

		// 4. Import Settings (Optional, can be added later based on the export file you provided)
		// $counts['settings'] = $this->import_settings();

		if ( array_sum( $counts ) > 0 ) {
			$summary = sprintf(
				__( 'Import from Advanced Ads successful. Processed: %1$d Ads, %2$d Groups, %3$d Placements.', 'adpresso' ),
				$counts['ads'],
				$counts['groups'],
				$counts['placements']
			);

			$this->log_import_session( $summary );

			return [ [ 'type' => 'success', 'message' => $summary ] ];
		}

		return [ [ 'type' => 'warning', 'message' => __( 'Nothing was imported. No compatible Advanced Ads data was found.', 'adpresso' ) ] ];
	}

	/**
	 * Writes the import in the protocol table.
	 */
	private function log_import_session( string $summary_message ): void {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';

		// Ensure table exists or handle appropriately if your system handles this elsewhere
		$wpdb->insert(
			$log_table,
			[
				'session_key'     => $this->session_key,
				'importer_id'     => $this->get_id(),
				'user_id'         => get_current_user_id(),
				'summary_message' => $summary_message,
				'status'          => 'active',
				'imported_at'     => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%d', '%s', '%s', '%s' ]
		);
	}

	/**
	 * Import Ads from Advanced Ads.
	 *
	 * @return int The number of successfully imported ads.
	 */
	private function import_ads(): int {
		$imported_count = 0;
		$posts = get_posts( [
			'post_type'      => 'advanced_ads',
			'post_status'    => 'any',
			'posts_per_page' => -1,
		] );

		foreach ( $posts as $post ) {

			// 1. Create the new AdPresso Ad Post
			$new_ad_id = wp_insert_post( [
				'post_title'   => $post->post_title,
				'post_content' => $post->post_content,
				'post_status'  => $post->post_status, // Keep original status (publish, draft, etc.)
				'post_type'    => Constants::POST_TYPE_AD,
			] );

			if ( $new_ad_id && ! is_wp_error( $new_ad_id ) ) {
				$this->add_session_key( $new_ad_id, $this->session_key );
				$this->id_map['ads'][ $post->ID ] = $new_ad_id;
				$imported_count++;

				// 2. Fetch and parse Advanced Ads Meta Options
				$a2_options = get_post_meta( $post->ID, 'advanced_ads_ad_options', true );

				if ( is_array( $a2_options ) ) {
					// --- Map Ad Type ---
					$a2_type = $a2_options['type'] ?? 'plain';
					update_post_meta( $new_ad_id, Constants::META_PREFIX . 'type', $this->map_ad_type( $a2_type ) );

					// --- Map Tracking Settings ---
					$tracking_status = $a2_options['tracking']['enabled'] ?? 'default';
					// In A2: 'impressions' tracks both. 'clicks' tracks only clicks. 'none' disables it.
					// We map this roughly to AdPresso's boolean logic.
					if ( $tracking_status === 'impressions' || $tracking_status === 'clicks' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'tracking_impressions', 1 );
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'tracking_clicks', 1 );
					} elseif ( $tracking_status === 'none' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'tracking_impressions', 0 );
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'tracking_clicks', 0 );
					} // If 'default', we don't write meta, letting AdPresso use its global default.

					// --- Layout / Margin (Output wrapper) ---
					if ( ! empty( $a2_options['output']['margin'] ) ) {
						$margins = $a2_options['output']['margin'];
						$css_string = '';
						if ( isset( $margins['top'] ) && $margins['top'] !== '' ) $css_string .= "margin-top: {$margins['top']}px; ";
						if ( isset( $margins['right'] ) && $margins['right'] !== '' ) $css_string .= "margin-right: {$margins['right']}px; ";
						if ( isset( $margins['bottom'] ) && $margins['bottom'] !== '' ) $css_string .= "margin-bottom: {$margins['bottom']}px; ";
						if ( isset( $margins['left'] ) && $margins['left'] !== '' ) $css_string .= "margin-left: {$margins['left']}px;";

						if ( ! empty( $css_string ) ) {
							update_post_meta( $new_ad_id, Constants::META_PREFIX . 'layout_styles', trim( $css_string ) );
						}
					}

					// --- Target URL (for Image / Dummy Ads) ---
					if ( ! empty( $a2_options['url'] ) ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'target_url', sanitize_url( $a2_options['url'] ) );
					}

					// --- AdBlocker Override ---
					// A2 Pro feature to show alternative content if AdBlocker is active.
					// Since we don't have the exact A2 Pro meta structure here, this is a placeholder
					// if we later discover how A2 stores the AdBlock fallback item per Ad.

					// --- Conditions (TODO) ---
					// A2 stores Display Conditions in $a2_options['conditions']
					// A2 stores Visitor Conditions in $a2_options['visitors']
					// This requires a complex translation into AdPresso's Condition JSON array.
				}
			}
		}

		return $imported_count;
	}

	/**
	 * Helper method to map Advanced Ads types to AdPresso types.
	 *
	 * @param string $a2_type The ad type from Advanced Ads.
	 * @return string The corresponding AdPresso ad type.
	 */
	private function map_ad_type( string $a2_type ): string {
		switch ( $a2_type ) {
			case 'image':
				return 'image';
			case 'dummy':
				return 'dummy';
			case 'adsense':
				// If AdPresso has an adsense type, return it, else fallback to html
				return 'adsense';
			case 'rich_media':
			case 'plain':
			default:
				// A2's 'plain' (HTML/JS) or Rich Media translates to AdPresso's HTML type
				return 'html';
		}
	}

	/**
	 * Import Groups from Advanced Ads.
	 * Note: A2 uses a taxonomy ('advanced_ads_groups'), AdPresso uses a CPT.
	 */
	private function import_groups(): int {
		$imported_count = 0;
		$terms = get_terms( [
			'taxonomy'   => 'advanced_ads_groups',
			'hide_empty' => false,
		] );

		if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				// Create the new AdPresso Group as a post
				$new_group_id = wp_insert_post( [
					'post_title'  => $term->name,
					'post_status' => 'publish',
					'post_type'   => Constants::POST_TYPE_GROUP,
				] );

				if ( $new_group_id && ! is_wp_error( $new_group_id ) ) {
					$this->add_session_key( $new_group_id, $this->session_key );
					$this->id_map['groups'][ $term->term_id ] = $new_group_id;
					$imported_count++;

					// TODO: Fetch options/meta for this group from A2
					// A2 often stores group settings in options like 'advads-ad-groups' mapped by term_id.
					// We need to parse that option, find the settings for $term->term_id, and map them to $new_group_id.

					// TODO: Map Ads to this Group.
					// In A2, since it's a taxonomy, ads have the term assigned.
					// We need to find all A2 ads with this term, get their new AdPresso IDs from $this->id_map['ads'],
					// and save them to the new AdPresso group.
				}
			}
		}

		return $imported_count;
	}

	/**
	 * Import Placements from Advanced Ads (Version 2.0+ Post Types).
	 */
	private function import_placements(): int {
		$imported_count = 0;
		$posts = get_posts( [
			'post_type'      => 'advanced_ads_plcmnt',
			'post_status'    => 'any',
			'posts_per_page' => -1,
		] );

		foreach ( $posts as $post ) {
			$new_placement_id = wp_insert_post( [
				'post_title'  => $post->post_title,
				'post_status' => $post->post_status,
				'post_type'   => Constants::POST_TYPE_PLACEMENT,
			] );

			if ( $new_placement_id && ! is_wp_error( $new_placement_id ) ) {
				$this->add_session_key( $new_placement_id, $this->session_key );
				$this->id_map['placements'][ $post->ID ] = $new_placement_id;
				$imported_count++;

				// TODO: Fetch meta from $post->ID and map to $new_placement_id
				// Crucial: Map the assigned item (Ad or Group) using the $this->id_map!
			}
		}

		return $imported_count;
	}
}
