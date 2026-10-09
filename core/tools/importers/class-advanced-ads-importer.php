<?php

namespace AdPresso\Core\Tools\Importers;

use AdPresso\Admin\AuthorGuard;
use AdPresso\Constants;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\ParamsHandler;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the safe import of data from the Advanced Ads plugin.
 */
class AdvancedAdsImporter extends AbstractImporter {

	private array $id_map       = [ 'ads' => [], 'groups' => [], 'placements' => [] ];
	private array $scan_results = [];

	// Only import these post-statuses
	private array $allowed_post_statuses = [ 'publish', 'draft', 'pending', 'private', 'future', 'advanced_ads_expired', 'advanced_ads_expiring' ];

	/**
	 * Map for ad IDs (Old A2 ID => New AdPresso ID).
	 *
	 * @var array
	 */
	private array $ad_map = [];

	/**
	 * Map for group IDs (Old A2 ID => New AdPresso ID).
	 *
	 * @var array
	 */
	private array $group_map = [];

	/**
	 * Map for placement IDs/Slugs (Old A2 ID/Slug => New AdPresso ID).
	 *
	 * @var array
	 */
	private array $placement_map = [];

	/** @var int Entries whose A2 author outranked the importing user and were reassigned to them. */
	private int $reassigned_count = 0;

	public function get_id(): string {
		return 'advanced_ads';
	}

	public function get_title(): string {
		return __( 'Advanced Ads', 'adpresso' );
	}

	public function is_detected(): bool {
		global $wpdb;

		$ads_count        = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'advanced_ads' AND post_status NOT IN ('auto-draft', 'trash')" );
		$groups_count     = (int) $wpdb->get_var( "SELECT COUNT(term_taxonomy_id) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'advanced_ads_groups'" );
		$placements_count = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'advanced_ads_plcmnt' AND post_status NOT IN ('auto-draft', 'trash')" );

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

	public function render_form(): void {
		if ( empty( $this->scan_results ) ) {
			$this->is_detected();
		}
		?>
		<div style="margin: 20px 0;" class="adpresso-notification-box adpresso-warning"><em><?php esc_html_e( 'Migration is currently in beta. Due to the wide variety of WordPress configurations and plugin setups, we recommend creating a backup before running a migration and reviewing the imported ads, placements, and groups afterwards.', 'adpresso' ); ?></em></div>
		<div class="adpresso-import-scan-results" style="margin: 20px 0; padding: 15px; background: #fff; border: 1px solid #ccd0d4;">
			<h4 style="margin-top:0;"><?php esc_html_e( 'Select data to import:', 'adpresso' ); ?></h4>

			<div class="adpresso-import-toggles">
				<?php
				$import_options = [
					'ads'        => [
						'label' => __( 'Ads', 'adpresso' ),
						'count' => $this->scan_results['ads'] ?? 0,
					],
					'groups'     => [
						'label' => __( 'Groups', 'adpresso' ),
						'count' => $this->scan_results['groups'] ?? 0,
					],
					'placements' => [
						'label' => __( 'Placements', 'adpresso' ),
						'count' => $this->scan_results['placements'] ?? 0,
					],
				];

				foreach ( $import_options as $key => $data ) {
					$id              = 'adpresso_import_' . $key;
					$name            = 'import_content[' . $key . ']';
					$value           = $data['count'] > 0 ? 1 : 0;
					$label           = $data['label'];
					/* translators: %d: number of items found to import. */
					$desc            = sprintf( __( '(%d found)', 'adpresso' ), $data['count'] );
					$link            = '';
					$highlighted     = false;
					$disabled        = $data['count'] === 0;
					$premium         = false;
					$section_premium = false;

					require ADPRESSO_ABSPATH . 'views/admin/fields/toggle.php';
				}

				$id              = 'adpresso_import_settings';
				$name            = 'import_content[settings]';
				$value           = 1;
				$label           = __( 'Global Settings', 'adpresso' );
				$desc            = __( 'Only imports if your AdPresso settings are still empty', 'adpresso' );
				$link            = '';
				$highlighted     = false;
				$disabled        = false;
				$premium         = false;
				$section_premium = false;

				require ADPRESSO_ABSPATH . 'views/admin/fields/toggle.php';
				?>
			</div>

			<h4 style="margin-top: 20px;"><?php esc_html_e( 'Import Options:', 'adpresso' ); ?></h4>
			<div class="adpresso-import-toggles">
				<?php
				// Toggle 1: Status
				$id              = 'adpresso_import_keep_status';
				$name            = 'import_options[keep_status]';
				$value           = 1;
				$label           = __( 'Keep original post status', 'adpresso' );
				$desc            = __( 'If disabled, all imported items will be saved as "Draft".', 'adpresso' );
				$link            = '';
				$highlighted     = false;
				$disabled        = false;
				$premium         = false;
				$section_premium = false;
				require ADPRESSO_ABSPATH . 'views/admin/fields/toggle.php';
				?>
			</div>
		</div>
		<?php
	}

	public function import(): array {
		$this->ensure_advanced_ads_registered();
		$this->session_key      = $this->generate_session_key();
		$this->id_map           = [ 'ads' => [], 'groups' => [], 'placements' => [] ];
		$this->reassigned_count = 0;

		$this->preload_id_map();

		$counts   = [ 'ads' => 0, 'groups' => 0, 'placements' => 0, 'settings' => 0 ];
		$messages = [];

		// Nonce already verified by the caller (ImportExportManager::process_actions()) before import() is invoked.
		$import_selection = Params::post()->getArray( 'import_content' );
		if ( empty( $import_selection ) ) {
			return [ [ 'type' => 'error', 'message' => __( 'Please select at least one content type to import.', 'adpresso' ) ] ];
		}

		// Initialize ID maps from options to maintain continuity across multiple import runs
		$this->ad_map        = get_option( 'adpresso_a2_ad_map', [] );
		$this->group_map     = get_option( 'adpresso_a2_group_map', [] );
		$this->placement_map = get_option( 'adpresso_a2_placement_map', [] );

		// Only import what user wants to import
		if ( ! empty( $import_selection['ads'] ) ) {
			$counts['ads'] = $this->import_ads();
		}
		if ( ! empty( $import_selection['groups'] ) ) {
			$counts['groups'] = $this->import_groups();
		}
		if ( ! empty( $import_selection['placements'] ) ) {
			$counts['placements'] = $this->import_placements();
		}
		if ( ! empty( $import_selection['settings'] ) ) {
			$counts['settings'] = $this->import_settings();
		}

		if ( array_sum( $counts ) > 0 ) {
			// Save the updated maps back to options
			update_option( 'adpresso_a2_ad_map', $this->ad_map, false );
			update_option( 'adpresso_a2_group_map', $this->group_map, false );
			update_option( 'adpresso_a2_placement_map', $this->placement_map, false );

			/* translators: %1$d: number of ads imported, %2$d: number of groups imported, %3$d: number of placements imported. */
			$summary = sprintf(
				__( 'Import finished. Processed: %1$d Ads, %2$d Groups, %3$d Placements.', 'adpresso' ),
				$counts['ads'], $counts['groups'], $counts['placements']
			);

			$this->log_import_session( $summary );

			// Success
			$messages[] = [
				'type'    => 'success',
				'message' => $summary,
				'slug'    => 'import_summary',
			];

			if ( ! empty( $import_selection['ads'] ) || ! empty( $import_selection['placements'] ) ) {
				$messages[] = [
					'type'    => 'warning',
					'message' => __( 'Note: Display & Visitor Conditions have been converted successfully. Please briefly review your Ads and Placements to ensure complex logic (like deeply nested OR-connectors) was transferred correctly to AdPresso.', 'adpresso' ),
					'slug'    => 'import_conditions_note',
				];
			}
			if ( ! empty( $import_selection['settings'] ) && $counts['settings'] === 0 ) {
				$messages[] = [
					'type'    => 'info',
					'message' => __( 'Global settings were skipped to protect your existing AdPresso configuration.', 'adpresso' ),
					'slug'    => 'import_settings_skipped',
				];
			}
			if ( $this->reassigned_count > 0 ) {
				$messages[] = [
					'type'    => 'warning',
					'message' => sprintf(
						/* translators: %d is the number of imported entries */
						_n(
							'%d entry was assigned to you because its original author has more rights than you - its raw ad code stays filtered until such a user saves it again.',
							'%d entries were assigned to you because their original authors have more rights than you - their raw ad code stays filtered until such a user saves them again.',
							$this->reassigned_count,
							'adpresso'
						),
						$this->reassigned_count
					),
					'slug'    => 'import_authors_reassigned',
				];
			}

			return $messages;
		}

		return [
			[
				'type'    => 'warning',
				'message' => __( 'Nothing new was imported. Items might have been skipped because they were already imported.', 'adpresso' ),
				'slug'    => 'import_skipped_nothing_new',
			]
		];
	}

	private function author_for_import( int $original_author ): int {
		if ( AuthorGuard::can_assign_to( $original_author ) ) {
			return $original_author;
		}
		$this->reassigned_count++;

		return get_current_user_id();
	}

	private function log_import_session( string $summary_message ): void {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';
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

	private function import_ads(): int {
		$imported_count = 0;
		$keep_status    = ! empty( Params::post()->getArray( 'import_options' )['keep_status'] );
		$posts          = get_posts( [
			'post_type'      => 'advanced_ads',
			'post_status'    => $this->allowed_post_statuses,
			'posts_per_page' => -1,
		] );

		foreach ( $posts as $post ) {
			// Idempotenz Check
			$existing_id = $this->get_already_imported_post_id( 'ad', $post->ID );
			if ( $existing_id > 0 ) {
				$this->id_map['ads'][ $post->ID ] = $existing_id;
				continue; // Skip, because it's already imported'
			}

			$post_args = [
				'post_title'    => $post->post_title,
				'post_content'  => $post->post_content,
				'post_type'     => Constants::POST_TYPE_AD,
				'post_author'   => $this->author_for_import( (int) $post->post_author ),
				'post_status'   => $keep_status ? $post->post_status : 'draft',
				'post_date'     => $post->post_date,
				'post_modified' => $post->post_modified,
			];

			$new_ad_id = wp_insert_post( $post_args );

			if ( $new_ad_id && ! is_wp_error( $new_ad_id ) ) {
				$this->mark_as_imported( $new_ad_id, 'ad', $post->ID );
				$this->id_map['ads'][ $post->ID ] = $new_ad_id;
				$this->ad_map[ $post->ID ]        = $new_ad_id;
				$imported_count++;

				$a2_options = get_post_meta( $post->ID, 'advanced_ads_ad_options', true );

				if ( is_array( $a2_options ) ) {
					$opt = new ParamsHandler( $a2_options );
					$out = new ParamsHandler( $a2_options['output'] ?? [] );
					$trk = new ParamsHandler( $a2_options['tracking'] ?? [] );

					// Type
					$a2_type = $opt->getString( 'type', 'plain' );
					update_post_meta( $new_ad_id, Constants::META_PREFIX . 'ad_type', $this->map_ad_type( $a2_type ) );

					// AdSense Code Generator
					if ( $a2_type === 'adsense' ) {
						$adsense_data = json_decode( $post->post_content, true );
						if ( is_array( $adsense_data ) ) {
							$pub_id    = $adsense_data['pubId'] ?? '';
							$slot_id   = $adsense_data['slotId'] ?? '';
							$unit_type = $adsense_data['unitType'] ?? 'responsive';

							$client_id = str_starts_with( $pub_id, 'ca-' ) ? $pub_id : 'ca-' . $pub_id;

							if ( ! empty( $client_id ) && ! empty( $slot_id ) ) {

								// Default values
								$format          = 'auto';
								$layout_attr     = '';
								$style           = 'display:block; text-align:center;';
								$responsive_attr = 'data-full-width-responsive="true"';

								// Overwrite specific formats
								if ( $unit_type === 'in-article' ) {
									$format          = 'fluid';
									$layout_attr     = 'data-ad-layout="in-article"';
									$responsive_attr = ''; // Not needed for in-article
								} elseif ( $unit_type === 'in-feed' || $unit_type === 'feed' ) {
									$format     = 'fluid';
									$layout_key = $adsense_data['layoutKey'] ?? '';
									if ( $layout_key ) {
										$layout_attr = 'data-ad-layout-key="' . esc_attr( $layout_key ) . '"';
									}
									$responsive_attr = '';
								} elseif ( $unit_type === 'multiplex' || $unit_type === 'matched-content' ) {
									$format = 'autorelaxed';
								} elseif ( $unit_type === 'fixed' ) {
									$w               = $adsense_data['width'] ?? 300;
									$h               = $adsense_data['height'] ?? 250;
									$style           = "display:inline-block; width:{$w}px; height:{$h}px;";
									$format          = ''; // No format for fixed widths
									$responsive_attr = '';
								}

								// Build the <ins> Tag
								$ins_tag = '<ins class="adsbygoogle"' . "\n";
								$ins_tag .= '     style="' . $style . '"' . "\n";
								$ins_tag .= '     data-ad-client="' . esc_attr( $client_id ) . '"' . "\n";
								$ins_tag .= '     data-ad-slot="' . esc_attr( $slot_id ) . '"';

								if ( $layout_attr ) {
									$ins_tag .= "\n" . '     ' . $layout_attr;
								}
								if ( $format ) {
									$ins_tag .= "\n" . '     data-ad-format="' . esc_attr( $format ) . '"';
								}
								if ( $responsive_attr ) {
									$ins_tag .= "\n" . '     ' . $responsive_attr;
								}
								$ins_tag .= '></ins>';

								// Create the final HTML block. The inline <script> tags are the AdSense
								// loader snippet, required by Google to sit directly next to the rendered
								// <ins> ad unit - not a static page asset, so wp_enqueue_script() doesn't apply.
								// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- See comment above.
								$adsense_html = sprintf(
									'<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=%s" crossorigin="anonymous"></script>' . "\n" .
									'%s' . "\n" .
									'<script>' . "\n" .
									'     (adsbygoogle = window.adsbygoogle || []).push({});' . "\n" .
									'</script>',
									esc_attr( $client_id ),
									$ins_tag
								);

								// Security check via ParamsHandler
								$dummy_handler = new ParamsHandler( [ 'code' => $adsense_html ] );
								$final_content = $dummy_handler->getCustomCode( 'code' );

								wp_update_post( [
									'ID'           => $new_ad_id,
									'post_content' => $final_content,
								] );
							}
						}
					}

					// Width & Height
					$width = $opt->getInt( 'width' );
					if ( $width > 0 ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'image_width', $width );
					}

					$height = $opt->getInt( 'height' );
					if ( $height > 0 ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'image_height', $height );
					}

					// Image ID
					$image_id = $opt->getInt( 'image_id' );
					if ( $a2_type === 'image' && $image_id > 0 ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'image_id', $image_id );
					}

					// Custom ID & Classes
					$wrapper_id = $opt->getString( 'wrapper-id', $out->getString( 'wrapper-id' ) );
					if ( $wrapper_id ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'custom_id', sanitize_html_class( $wrapper_id ) );
					}

					$wrapper_class = $opt->getString( 'wrapper-class', $out->getString( 'wrapper-class' ) );
					if ( $wrapper_class ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'custom_classes', sanitize_text_field( $wrapper_class ) );
					}

					// Ad Label
					$ad_label = $opt->getString( 'ad_label' );
					if ( $ad_label ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'label_override', $ad_label );
					}

					// Expiry Date
					$expiry_date = $opt->getInt( 'expiry_date' );
					if ( $expiry_date > 0 ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'expiry_date', $expiry_date );
					}

					// Display Once
					if ( $opt->getString( 'once_per_page' ) === 'on' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'display_only_once', 1 );
					}

					// Target URL
					$url = $opt->getUrl( 'url' );
					if ( $url ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'target_url', $url );
					}

					// Specific Hours (ads_by_hours) ---
					$ads_by_hours = $opt->getArray( 'ads_by_hours' );
					if ( ! empty( $ads_by_hours['enabled'] ) && $ads_by_hours['enabled'] === '1' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'schedule_time_mode', 'scheduled' );

						$start_time = sprintf( '%02d:%02d', (int) ( $ads_by_hours['start_hour'] ?? 0 ), (int) ( $ads_by_hours['start_min'] ?? 0 ) );
						$end_time   = sprintf( '%02d:%02d', (int) ( $ads_by_hours['end_hour'] ?? 0 ), (int) ( $ads_by_hours['end_min'] ?? 0 ) );

						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'schedule_time_start', $start_time );
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'schedule_time_end', $end_time );
					}

					// Specific days
					$weekdays = $opt->getArray( 'weekdays' );
					if ( isset( $weekdays['enabled'] ) && $weekdays['enabled'] === 'yes' ) {
						$a2_days = $weekdays['day_indexes']['day_indexes'] ?? [];

						if ( ! empty( $a2_days ) && is_array( $a2_days ) ) {
							$day_map = [
								0 => 'sun',
								1 => 'mon',
								2 => 'tue',
								3 => 'wed',
								4 => 'thu',
								5 => 'fri',
								6 => 'sat',
							];

							$ap_days = [];
							foreach ( $a2_days as $a2_day_index ) {
								$index = (int) $a2_day_index;
								if ( isset( $day_map[ $index ] ) ) {
									$ap_days[] = $day_map[ $index ];
								}
							}

							if ( ! empty( $ap_days ) ) {
								update_post_meta( $new_ad_id, Constants::META_PREFIX . 'schedule_days', $ap_days );
							}
						}
					}

					// Tracking & Links
					$target = $trk->getString( 'target' );
					if ( $target && $target !== 'default' ) {
						if ( $target === 'new' ) {
							$target = 1;
						} else {
							$target = 0;
						}
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'target_blank', $target );
					}

					if ( $trk->getString( 'nofollow' ) !== 'default' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'add_nofollow', 1 );
					}
					if ( $trk->getString( 'sponsored' ) !== 'default' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'add_sponsored', 1 );
					}
					if ( $trk->getString( 'cloaking' ) === 'on' ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'link_masking', 1 );
					}

					// Layout Margin (Checks Root and Output)
					$margins = $opt->getArray( 'margin', 'intval' ) ?: $out->getArray( 'margin', 'intval' );
					if ( ! empty( $margins ) ) {
						$layout_settings = [
							'margin'   => [
								'top'    => $margins['top'] ?? 0,
								'right'  => $margins['right'] ?? 0,
								'bottom' => $margins['bottom'] ?? 0,
								'left'   => $margins['left'] ?? 0,
							],
							'position' => 'none',
						];
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'layout_settings', $layout_settings );
					}

					// Conditions
					$a2_visitors   = $opt->getArray( 'visitors' );
					$a2_conditions = $opt->getArray( 'conditions' );

					$conditions_json = $this->map_conditions( $a2_visitors, $a2_conditions );
					if ( $conditions_json ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'conditions', wp_slash( $conditions_json ) );
					}

					// Custom Code
					$custom_code = $opt->getCustomCode( 'custom-code' ) ?: $out->getCustomCode( 'custom-code' );
					if ( $custom_code ) {
						update_post_meta( $new_ad_id, Constants::META_PREFIX . 'custom_ad_code', $custom_code );
					}
				}
			}
		}
		return $imported_count;
	}

	private function map_ad_type( string $a2_type ): string {
		switch ( $a2_type ) {
			case 'image':
				return 'image';
			case 'dummy':
				return 'dummy';
			case 'adsense':
				return 'html';
			default:
				return 'html';
		}
	}

	/**
	 * Maps Advanced Ads conditions (visitors & display) to AdPresso's JSON format.
	 *
	 * @param array $a2_visitors           The A2 visitor conditions array.
	 * @param array $a2_display_conditions The A2 display conditions array.
	 *
	 * @return string|null The AdPresso JSON string, or null if no conditions exist.
	 */
	private function map_conditions( array $a2_visitors, array $a2_display_conditions ): ?string {
		$ap_conditions = [];

		$all_a2_conditions = array_merge( $a2_visitors, $a2_display_conditions );

		if ( empty( $all_a2_conditions ) ) {
			return null;
		}

		// A2 String Operators to AdPresso Operators Mapping
		$string_operator_map = [
			'contain'     => 'contains',
			'contain_not' => 'not_contains',
			'start'       => 'starts_with',
			'start_not'   => 'not_starts_with',
			'end'         => 'ends_with',
			'end_not'     => 'not_ends_with',
			'match'       => 'equals',
			'match_not'   => 'not_equals',
			'regex'       => 'regex',
			'regex_not'   => 'not_regex',
		];

		foreach ( $all_a2_conditions as $a2_cond ) {
			if ( ! is_array( $a2_cond ) || empty( $a2_cond['type'] ) ) {
				continue;
			}

			$type     = $a2_cond['type'];
			$operator = $a2_cond['operator'] ?? 'is';
			$value    = $a2_cond['value'] ?? '';

			$ap_type     = '';
			$ap_operator = $operator;
			$ap_value    = is_array( $value ) ? array_values( $value ) : [ $value ];

			switch ( $type ) {
				case 'browser_lang':
					$ap_type = 'browser_language';
					break;

				case 'mobile':
					$ap_type     = 'device';
					$ap_operator = 'is';

					$mapped_devices = [];
					foreach ( $ap_value as $dev ) {
						if ( $dev === 'tablet' || $dev === 'mobile' ) {
							$mapped_devices[] = 'mobile';
						} elseif ( $dev === 'desktop' ) {
							$mapped_devices[] = 'desktop';
						}
					}
					$ap_value = array_values( array_unique( $mapped_devices ) );
					break;

				case 'role':
					$ap_type = 'user_role';
					break;

				case 'author':
					$ap_type = 'author';
					break;

				case 'content_age':
					$ap_type  = 'content_age';
					$ap_value = is_array( $value ) ? reset( $value ) : $value;
					break;

				case 'general':
					$ap_type     = 'general_page_type';
					$ap_operator = ( $operator === 'is_not' ) ? 'is_not_on_any_selected' : 'is_on_any_selected';
					break;

				case 'page_template':
					$ap_type = 'page_template';
					break;

				case 'sub_page':
					$ap_type = 'parent_page';
					break;

				case 'post_content':
					$ap_type = 'post_content';
					// String Operatoren übersetzen (contain -> contains, match -> equals)
					$ap_operator = $string_operator_map[ $operator ] ?? $operator;
					$ap_value    = is_array( $value ) ? reset( $value ) : $value;
					break;

				case 'posttypes':
					$ap_type = 'post_type';
					break;

				case 'postids':
					$ap_type = 'post';
					break;

				case 'device_width':
				case 'loggedin':
					continue 2;

				default:
					if ( str_starts_with( $type, 'taxonomy_' ) ) {
						$ap_type = str_replace( 'taxonomy_', '', $type );
					} else {
						$ap_type = $type;
					}
					break;
			}

			if ( ! empty( $ap_type ) ) {
				$ap_conditions[] = [
					'type'     => $ap_type,
					'id'       => 'item_' . substr( md5( wp_rand() . $ap_type ), 0, 7 ),
					'operator' => $ap_operator,
					'value'    => $ap_value,
				];
			}
		}

		if ( empty( $ap_conditions ) ) {
			return null;
		}

		// Advanced Ads ANDs all its display conditions together. AdPresso's tree
		// only ANDs across groups (the inner connector is always the opposite of
		// the outer one), so emit one single-condition group per condition.
		$conditions_array = [
			'outer_connector' => 'AND',
			'groups'          => array_map(
				static function ( $condition ) {
					return [
						'inner_connector' => 'OR',
						'conditions'      => [ $condition ],
					];
				},
				array_values( $ap_conditions )
			),
		];

		return wp_json_encode( $conditions_array );
	}

	private function import_groups(): int {
		$imported_count = 0;

		$terms = get_terms( [
			'taxonomy'   => 'advanced_ads_groups',
			'hide_empty' => false,
		] );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return 0;
		}

		foreach ( $terms as $term ) {
			$existing_id = $this->get_already_imported_post_id( 'group', $term->term_id );
			if ( $existing_id > 0 ) {
				$this->id_map['groups'][ $term->term_id ] = $existing_id;
				continue;
			}

			// Get the original dates from the term_meta of A2
			$publish_date  = get_term_meta( $term->term_id, 'publish_date', true );
			$modified_date = get_term_meta( $term->term_id, 'modified_date', true );

			$post_args = [
				'post_title'    => $term->name,
				'post_status'   => 'publish',
				'post_type'     => Constants::POST_TYPE_GROUP,
				'post_date'     => $publish_date,
				'post_modified' => $modified_date,
			];

			$new_group_id = wp_insert_post( $post_args );

			if ( $new_group_id && ! is_wp_error( $new_group_id ) ) {
				$this->mark_as_imported( $new_group_id, 'group', $term->term_id );
				$this->id_map['groups'][ $term->term_id ] = $new_group_id;
				$this->group_map[ $term->term_id ]        = $new_group_id;
				$imported_count++;

				// get Options
				$a2_options_raw = get_term_meta( $term->term_id, 'advanced_ads_group_options', true );

				if ( is_array( $a2_options_raw ) ) {
					$opt         = new ParamsHandler( $a2_options_raw );
					$grid_opt    = new ParamsHandler( $a2_options_raw['options']['grid'] ?? [] );
					$refresh_opt = new ParamsHandler( $a2_options_raw['options']['refresh'] ?? [] );

					// Type & Random Mapping ---
					$a2_type   = $opt->getString( 'type', 'default' );
					$ap_output = 'default'; // Sequence in AdPresso
					$ap_random = 1;

					if ( $a2_type === 'grid' ) {
						$ap_output = 'grid';
					} elseif ( $a2_type === 'ordered' ) {
						// Ordered means "not random"
						$ap_random = 0;
					}

					update_post_meta( $new_group_id, Constants::META_PREFIX . 'output', $ap_output );
					update_post_meta( $new_group_id, Constants::META_PREFIX . 'random', $ap_random );

					// Visible Ads ---
					$ad_count = $a2_options_raw['ad_count'] ?? 1;
					if ( $ad_count === 'all' ) {
						$ad_count = 999;
					}
					update_post_meta( $new_group_id, Constants::META_PREFIX . 'visible_ads', (int) $ad_count );

					// Grid Settings ---
					if ( isset( $a2_options_raw['options']['grid'] ) ) {
						$columns = $grid_opt->getInt( 'columns' );
						if ( $columns > 0 ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'columns', $columns );
						}

						$rows = $grid_opt->getInt( 'rows' );
						if ( $rows > 0 ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'rows', $rows );
						}

						if ( isset( $a2_options_raw['options']['grid']['inner_margin'] ) ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'inner_margin', $grid_opt->getInt( 'inner_margin' ) );
						}
						if ( isset( $a2_options_raw['options']['grid']['min_width'] ) ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'min_width', $grid_opt->getInt( 'min_width' ) );
						}
						if ( isset( $a2_options_raw['options']['grid']['full_width_breakpoint'] ) ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'full_width', $grid_opt->getInt( 'full_width_breakpoint' ) );
						}
					}

					// Refresh Interval ---
					$refresh_interval = $refresh_opt->getInt( 'interval' );
					if ( $refresh_interval > 0 ) {
						update_post_meta( $new_group_id, Constants::META_PREFIX . 'refresh', 1 );
						update_post_meta( $new_group_id, Constants::META_PREFIX . 'refresh_interval', $refresh_interval );
					} else {
						update_post_meta( $new_group_id, Constants::META_PREFIX . 'refresh', 0 );
					}

					// Ad Weights assignments ---
					$ad_weights = $a2_options_raw['ad_weights'] ?? [];

					// Second way: Check for ad group assignments in postmeta ---
					if ( empty( $ad_weights ) ) {
						$ad_weights_global = get_option( 'advads-ad-weights', [] );
						if ( is_array( $ad_weights_global ) && isset( $ad_weights_global[ $term->term_id ] ) ) {
							$ad_weights = $ad_weights_global[ $term->term_id ];
						}
					}

					// Third way: Check for ads with the group ID in meta ---
					if ( empty( $ad_weights ) ) {
						$ads_in_group = get_posts( [
							'post_type'      => 'advanced_ads',
							'post_status'    => 'any',
							'posts_per_page' => -1,
							'meta_query'     => [
								[
									'key'     => 'advanced_ads_ad_group_ids',
									'value'   => serialize( [ (int) $term->term_id ] ),
									'compare' => 'LIKE',
								],
							],
						] );

						foreach ( $ads_in_group as $ad_post ) {
							$ad_weights[ $ad_post->ID ] = 10; // Default weight
						}
					}

					if ( is_array( $ad_weights ) && ! empty( $ad_weights ) ) {
						$mapped_weights = [];
						foreach ( $ad_weights as $old_ad_id => $weight ) {
							if ( isset( $this->id_map['ads'][ $old_ad_id ] ) ) {
								$new_ad_id                    = $this->id_map['ads'][ $old_ad_id ];
								$mapped_weights[ $new_ad_id ] = (int) $weight;
							}
						}
						if ( ! empty( $mapped_weights ) ) {
							update_post_meta( $new_group_id, Constants::META_PREFIX . 'ads_with_weights', $mapped_weights );
						}
					}
				}
			}
		}
		return $imported_count;
	}

	private function import_placements(): int {
		$imported_count = 0;
		$keep_status    = ! empty( Params::post()->getArray( 'import_options' )['keep_status'] );

		// Get the global A2-Settings
		$a2_general = get_option( 'advanced-ads', [] );
		$opt_global = new ParamsHandler( $a2_general );

		// Map 'Secondary Queries' (Logic inversion!)
		$disabled_ads     = $opt_global->getArray( 'disabled-ads' );
		$inject_secondary = ! empty( $disabled_ads['secondary'] ) ? 0 : 1;

		// Map 'Injection Depth'
		$level_disabled = $opt_global->getBool( 'content-injection-level-disabled' );
		$depth_search   = $level_disabled ? 'top_level' : 'automatic';

		$posts = get_posts( [
			'post_type'      => 'advanced_ads_plcmnt',
			'post_status'    => $this->allowed_post_statuses,
			'posts_per_page' => -1,
		] );

		foreach ( $posts as $post ) {
			$existing_id = $this->get_already_imported_post_id( 'placement', $post->ID );
			if ( $existing_id > 0 ) {
				$this->id_map['placements'][ $post->ID ] = $existing_id;
				continue;
			}

			$post_args = [
				'post_title'    => $post->post_title,
				'post_status'   => $keep_status ? $post->post_status : 'draft',
				'post_type'     => Constants::POST_TYPE_PLACEMENT,
				'post_author'   => $this->author_for_import( (int) $post->post_author ),
				'post_date'     => $post->post_date,
				'post_modified' => $post->post_modified,
			];

			$new_placement_id = wp_insert_post( $post_args );

			if ( $new_placement_id && ! is_wp_error( $new_placement_id ) ) {
				$this->mark_as_imported( $new_placement_id, 'placement', $post->ID );
				$this->id_map['placements'][ $post->ID ] = $new_placement_id;
				$this->placement_map[ $post->ID ]        = $new_placement_id;

				// Store the A2 slug in the placement map as well
				if ( ! empty( $post->post_name ) ) {
					$this->placement_map[ $post->post_name ] = $new_placement_id;
				}

				$imported_count++;

				// Placement Item
				$a2_item = get_post_meta( $post->ID, 'item', true );
				$this->map_placement_item( $new_placement_id, $a2_item );

				// Get the placement options
				$a2_options_raw = get_post_meta( $post->ID, 'options', true );

				if ( is_array( $a2_options_raw ) ) {
					$opt = new ParamsHandler( $a2_options_raw );

					// Inline CSS
					$inline_css = $opt->getSafeCss( 'inline-css' );
					if ( $inline_css ) {
						update_post_meta( $new_placement_id, Constants::META_PREFIX . 'inline_css', $inline_css );
					}

					// Repeat Min Words
					$repeat_min = $opt->getInt( 'words_between_repeats' );
					if ( $repeat_min > 0 ) {
						update_post_meta( $new_placement_id, Constants::META_PREFIX . 'repeat_min_words', $repeat_min );
					}

					// Conditions
					$a2_visitors   = $opt->getArray( 'visitors' );
					$a2_conditions = $opt->getArray( 'display' );

					$conditions_json = $this->map_conditions( $a2_visitors, $a2_conditions );
					if ( $conditions_json ) {
						update_post_meta( $new_placement_id, Constants::META_PREFIX . 'conditions', wp_slash( $conditions_json ) );
					}

					// Layout & Margin ---
					$margins = $opt->getArray( 'margin', 'intval' );
					$a2_pos  = $opt->getString( 'placement_position', 'none' );

					$ap_position = 'none';
					if ( $a2_pos === 'center' ) {
						$ap_position = 'center_nofloat';
					}
					if ( $a2_pos === 'left' ) {
						$ap_position = 'left_nofloat';
					}
					if ( $a2_pos === 'right' ) {
						$ap_position = 'right_nofloat';
					}

					$layout_settings = [
						'margin'   => [
							'top'    => $margins['top'] ?? 0,
							'right'  => $margins['right'] ?? 0,
							'bottom' => $margins['bottom'] ?? 0,
							'left'   => $margins['left'] ?? 0,
						],
						'position' => $ap_position,
					];
					update_post_meta( $new_placement_id, Constants::META_PREFIX . 'layout_settings', $layout_settings );
				}

				// Map global settings to the placement
				update_post_meta( $new_placement_id, Constants::META_PREFIX . 'inject_in_secondary_queries', $inject_secondary );
				update_post_meta( $new_placement_id, Constants::META_PREFIX . 'automatic_depth_search', $depth_search );

				// Placement Type
				$a2_type = get_post_meta( $post->ID, 'type', true );
				if ( ! empty( $a2_type ) ) {
					update_post_meta( $new_placement_id, Constants::META_PREFIX . 'placement_type', $this->map_placement_type( $a2_type ) );
				}
			}
		}
		return $imported_count;
	}

	private function map_placement_item( int $new_placement_id, string $a2_item ): void {
		if ( empty( $a2_item ) ) {
			return;
		}

		$parts = explode( '_', $a2_item );
		if ( count( $parts ) !== 2 ) {
			return;
		}

		$item_type   = $parts[0];
		$old_item_id = (int) $parts[1];
		$new_item_id = 0;

		if ( $item_type === 'ad' && isset( $this->id_map['ads'][ $old_item_id ] ) ) {
			$new_item_id = $this->id_map['ads'][ $old_item_id ];
		} elseif ( $item_type === 'group' && isset( $this->id_map['groups'][ $old_item_id ] ) ) {
			$new_item_id = $this->id_map['groups'][ $old_item_id ];
		}

		if ( $new_item_id > 0 ) {
			update_post_meta( $new_placement_id, Constants::META_PREFIX . 'placement_item_id', $new_item_id );
			update_post_meta( $new_placement_id, Constants::META_PREFIX . 'placement_item_type', sanitize_text_field( $item_type ) );
		}
	}

	private function map_placement_type( string $a2_type ): string {
		switch ( $a2_type ) {
			case 'header':
				return 'header';
			case 'footer':
				return 'footer';
			case 'post_top':
				return 'post_top';
			case 'post_bottom':
				return 'post_bottom';
			case 'archive_pages':
			case 'post_list':
				return 'post_lists';
			case 'post_content':
				return 'content';
			case 'manual':
			case 'default':
				return 'manual';
			default:
				return 'manual';
		}
	}

	private function import_settings(): int {
		$imported_count = 0;

		$a2_gen     = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads', [] ) );
		$a2_adsense = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-adsense', [] ) );
		$a2_track   = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-tracking', [] ) );
		$a2_pro     = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-pro', [] ) );
		$a2_privacy = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-privacy', [] ) );
		$a2_adblock = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-adblocker', [] ) );
		$a2_ads_txt = new \AdPresso\Infrastructure\ParamsHandler( get_option( 'advanced-ads-txt', [] ) );

		// ==========================================
		// 1. GENERAL SETTINGS
		// ==========================================
		$ap_general = [];

		// Frontend Prefix
		$front_prefix = $a2_gen->getString( 'front-prefix' );
		if ( $front_prefix ) {
			$ap_general['frontend_prefix'] = sanitize_text_field( $front_prefix );
		}

		// Labels
		$labels = $a2_gen->getArray( 'custom-label' );
		if ( ! empty( $labels['enabled'] ) && $labels['enabled'] === '1' ) {
			$ap_general['ad_label']            = 1;
			$ap_general['ad_label_text']       = sanitize_text_field( $labels['text'] ?? 'Advertisement' );
			$ap_general['ad_label_allow_html'] = ! empty( $labels['html_enabled'] ) ? 1 : 0;
		}

		if ( $a2_gen->getString( 'target-blank' ) === '1' ) {
			$ap_general['target_blank'] = 1;
		}

		// Tracking/Link Attributes
		$link_attrs = [];
		if ( $a2_track->getString( 'nofollow' ) === 'on' ) $link_attrs[] = 'add_nofollow';
		if ( $a2_track->getString( 'sponsored' ) === 'on' ) $link_attrs[] = 'add_sponsored';
		if ( ! empty( $link_attrs ) ) $ap_general['add_link_attributes'] = $link_attrs;

		if ( $linkbase = $a2_track->getString( 'linkbase' ) ) {
			$ap_general['linkbase'] = $linkbase;
		}

		// Activate Ads Logik (inkl. A2 PRO Post-Type Blockierung & Global Disable)
		$disabled_ads    = $a2_gen->getArray( 'disabled-ads' );
		$ap_activate_ads = [
			'all_ads'           => '1',
			'posts'             => '1',
			'static'            => '1',
			'pages'             => '1',
			'404'               => '1',
			'home'              => '1',
			'media'             => '1',
			'search'            => '1',
			'archive'           => '1',
			'custom_post_types' => '1',
			'feeds_api'         => '1',
			'rss'               => '0',
			'rest'              => '1',
		];

		if ( ! empty( $disabled_ads['all'] ) )      $ap_activate_ads['all_ads'] = '0';
		if ( ! empty( $disabled_ads['404'] ) )      $ap_activate_ads['404'] = '0';

		// A2 'archives' betrifft meist alle Non-Singular Pages
		if ( ! empty( $disabled_ads['archives'] ) ) {
			$ap_activate_ads['archive'] = '0';
			$ap_activate_ads['home']    = '0';
			$ap_activate_ads['search']  = '0';
		}

		if ( ! empty( $disabled_ads['feed'] ) )     $ap_activate_ads['rss'] = '0';
		if ( ! empty( $disabled_ads['rest-api'] ) ) $ap_activate_ads['rest'] = '0';

		// Post-Type Deaktivierung (A2 speichert diese teils im Haupt-Array unter 'pro', teils im Pro-Array)
		$a2_gen_pro          = $a2_gen->getArray( 'pro' );
		$a2_pro_opt_general  = $a2_pro->getArray( 'general' );
		$disabled_post_types = array_merge(
			$a2_gen_pro['general']['disable-by-post-types'] ?? [],
			$a2_pro_opt_general['disable-by-post-types'] ?? []
		);
		$disabled_post_types = array_unique( $disabled_post_types );

		foreach ( $disabled_post_types as $pt ) {
			if ( $pt === 'post' ) {
				$ap_activate_ads['posts'] = '0';
			} elseif ( $pt === 'page' ) {
				$ap_activate_ads['static'] = '0';
			} elseif ( $pt === 'attachment' ) {
				$ap_activate_ads['media'] = '0';
			} else {
				// Falls Custom Post Types (z.B. 'product') in A2 deaktiviert waren
				$ap_activate_ads[ $pt ] = '0';
			}
		}

		$ap_general['activate_ads'] = $ap_activate_ads;

		// User Roles (A2 Blacklist -> AdPresso Whitelist)
		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		$all_roles    = array_keys( $wp_roles->get_names() );
		$hidden_roles = $a2_gen->getArray( 'hide-for-user-role' );

		if ( ! empty( $hidden_roles ) ) {
			$ap_general['enable_for_user_roles'] = array_values( array_diff( $all_roles, $hidden_roles ) );
		} else {
			$ap_general['enable_for_user_roles'] = $all_roles;
		}

		// IP-Adressen
		$hide_ips = $a2_gen->getArray( 'hide-for-ip-address' );
		if ( ! empty( $hide_ips['enabled'] ) && ! empty( $hide_ips['ips'] ) ) {
			$ap_general['hide_for_ip_addresses'] = sanitize_textarea_field( $hide_ips['ips'] );
		}

		if ( $this->safe_update_option( 'adpresso_settings_general', $ap_general ) ) {
			$imported_count++;
		}

		// ==========================================
		// 2. ADSENSE SETTINGS
		// ==========================================
		$pub_id = $a2_adsense->getString( 'adsense-id' );
		if ( $pub_id ) {
			$ap_adsense = [];
			$ap_adsense['enable_module_adsense']   = 1;
			$ap_adsense['adsense_publisher_id']    = str_starts_with( $pub_id, 'pub-' ) ? $pub_id : 'pub-' . $pub_id;
			$ap_adsense['adsense_enable_auto_ads'] = $a2_adsense->getString( 'page-level-enabled' ) === '1' ? 1 : 0;

			if ( $this->safe_update_option( 'adpresso_settings_adsense', $ap_adsense ) ) {
				$imported_count++;
			}

			// ==========================================
			// 3. ADS.TXT SETTINGS
			// ==========================================
			$ap_ads_txt = [];
			$a2_ads_txt_content = $a2_ads_txt->getString( 'content' );

			if ( $a2_ads_txt_content || $pub_id ) {
				$ap_ads_txt['enable_module_ads_txt'] = 1;
				$ap_ads_txt['ads_txt_source']        = 'virtual';

				if ( $a2_ads_txt_content ) {
					$ap_ads_txt['ads_txt_custom_lines'] = sanitize_textarea_field( $a2_ads_txt_content );
				} else {
					$ap_ads_txt['ads_txt_custom_lines'] = sprintf( 'google.com, %s, DIRECT, f08c47fec0942fa0', $ap_adsense['adsense_publisher_id'] );
				}

				if ( $this->safe_update_option( 'adpresso_settings_ads_txt', $ap_ads_txt ) ) {
					$imported_count++;
				}
			}
		}

		// ==========================================
		// 4. ADBLOCKER & COUNTER SETTINGS
		// ==========================================
		if ( $a2_adblock->getString( 'use-adblocker' ) === '1' ) {
			$ap_adblocker = [];
			$ap_adblocker['enable_module_adblocker_counter'] = 1;

			if ( $a2_adblock->getString( 'method' ) !== 'nothing' ) {
				$ap_adblocker['enable_module_adblocker'] = 1;
			}

			if ( $this->safe_update_option( 'adpresso_settings_adblocker', $ap_adblocker ) ) {
				$imported_count++;
			}
		}

		// ==========================================
		// 5. TRACKING SETTINGS
		// ==========================================
		if ( $a2_track->getString( 'method' ) === 'frontend' ) {
			$ap_tracking = [];
			$ap_tracking['enable_module_tracking'] = 1;
			$ap_tracking['activate_tracking'] = [ 'frontend', 'activate_active_view' ];

			$ga_uid = $a2_track->getString( 'ga-UID' ) ?: $a2_adblock->getString( 'ga-UID' );
			if ( $ga_uid ) {
				$ap_tracking['activate_external'] = [ 'external', 'google_analytics' ];
				$ap_tracking['analytics_ids']     = $ga_uid;
			}

			if ( $this->safe_update_option( 'adpresso_settings_tracking', $ap_tracking ) ) {
				$imported_count++;
			}
		}

		// ==========================================
		// 6. PRIVACY SETTINGS
		// ==========================================
		if ( $a2_privacy->getString( 'enabled' ) === 'on' ) {
			$ap_privacy = [];
			$ap_privacy['enable_module_privacy'] = 1;

			$consent_method = $a2_privacy->getString( 'consent-method' );
			if ( $consent_method === 'iab_tcf_20' ) {
				$ap_privacy['privacy_consent_method'] = 'tcf';
			} elseif ( $consent_method === 'cookie' ) {
				$ap_privacy['privacy_consent_method'] = 'custom_cookie';
				$ap_privacy['cookie_name']  = $a2_privacy->getString( 'custom-cookie-name' );
				$ap_privacy['cookie_value'] = $a2_privacy->getString( 'custom-cookie-value' );
			} else {
				$ap_privacy['privacy_consent_method'] = 'plugin_mode';
			}

			if ( $a2_privacy->getString( 'show-non-personalized-adsense' ) === 'on' ) {
				$ap_privacy['tcf_personalized_purpose'] = 1;
			}

			if ( $this->safe_update_option( 'adpresso_settings_privacy', $ap_privacy ) ) {
				$imported_count++;
			}
		}

		// ==========================================
		// 7. PRO: LAZY LOAD SETTINGS
		// ==========================================
		$a2_lazy = $a2_pro->getArray( 'lazy-load' );
		if ( ! empty( $a2_lazy['enabled'] ) && $a2_lazy['enabled'] === '1' ) {
			$ap_pro_main = get_option( 'adpresso_settings_pro', [] );
			$ap_pro_main['enable_module_lazy_loading'] = 1;
			$this->safe_update_option( 'adpresso_settings_pro', $ap_pro_main );

			$ap_lazy_settings = [];
			if ( isset( $a2_lazy['offset'] ) ) {
				$ap_lazy_settings['default_threshold'] = (int) $a2_lazy['offset'];
			}

			if ( $this->safe_update_option( 'adpresso_pro_lazy_load_module_settings', $ap_lazy_settings ) ) {
				$imported_count++;
			}
		}

		return $imported_count;
	}

	/**
	 * Preloads all previously imported items into the ID map.
	 * This guarantees that dependencies (like groups requiring ads) work
	 * even if the user only selects "Groups" for the current import run.
	 */
	private function preload_id_map(): void {
		global $wpdb;
		$results = $wpdb->get_results( $wpdb->prepare( "
			SELECT pm.post_id, pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_adpresso_import_uid'
			AND pm.meta_value LIKE %s
			AND p.post_status != 'trash'
		", $this->get_id() . '_%' ) );

		foreach ( $results as $row ) {
			$parts  = explode( '_', $row->meta_value );
			$old_id = (int) end( $parts );

			if ( str_contains( $row->meta_value, '_ad_' ) ) {
				$this->id_map['ads'][ $old_id ] = (int) $row->post_id;
				if ( ! isset( $this->ad_map[ $old_id ] ) ) {
					$this->ad_map[ $old_id ] = (int) $row->post_id;
				}
			} elseif ( str_contains( $row->meta_value, '_group_' ) ) {
				$this->id_map['groups'][ $old_id ] = (int) $row->post_id;
				if ( ! isset( $this->group_map[ $old_id ] ) ) {
					$this->group_map[ $old_id ] = (int) $row->post_id;
				}
			} elseif ( str_contains( $row->meta_value, '_placement_' ) ) {
				$this->id_map['placements'][ $old_id ] = (int) $row->post_id;
				if ( ! isset( $this->placement_map[ $old_id ] ) ) {
					$this->placement_map[ $old_id ] = (int) $row->post_id;
				}

				// For placements, also try to recover the slug if possible
				$a2_post = get_post( $old_id );
				if ( $a2_post && $a2_post->post_type === 'advanced_ads_plcmnt' && ! empty( $a2_post->post_name ) ) {
					$this->placement_map[ $a2_post->post_name ] = (int) $row->post_id;
				}
			}
		}
	}

	/**
	 * Ensures that the Advanced Ads post types and taxonomies are registered.
	 * This is necessary if the Advanced Ads plugin is deactivated.
	 */
	private function ensure_advanced_ads_registered(): void {
		if ( ! \post_type_exists( 'advanced_ads' ) ) {
			\register_post_type( 'advanced_ads', [ 'public' => false ] );
		}
		if ( ! \post_type_exists( 'advanced_ads_plcmnt' ) ) {
			\register_post_type( 'advanced_ads_plcmnt', [ 'public' => false ] );
		}
		if ( ! \taxonomy_exists( 'advanced_ads_groups' ) ) {
			\register_taxonomy( 'advanced_ads_groups', [ 'advanced_ads' ], [ 'public' => false ] );
		}
	}
}
