<?php

namespace AdPresso\Groups\Types;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Interfaces\GroupTypeInterface;
use AdPresso\Ads\AdTypeRegistry;

/**
 * Registers the Default Group Type.
 * We currently only support one group type.
 */
class DefaultGroup implements GroupTypeInterface {

	public function get_id(): string {
		return 'default';
	}

	public function get_label(): string {
		return __( 'Default Group Type for all ads)', 'adpresso' );
	}

	public function get_description(): string {
		return __( 'We currently do not support multiple group types.', 'adpresso' );
	}

	public function is_premium(): bool {
		return false;
	}

	public function get_order(): int {
		return 0;
	}

	public function register_fields(): void {
		// Keine speziellen Felder nötig.
	}

	public function requires_js_rendering(): bool {
		return false;
	}

	public function get_frontend_config( Group $group ): array {
		return [];
	}

	public function output( Group $group, array $valid_ads ): ?string {
		// TODO: optimize and refactor this method to be more efficient and readable. Complexity is too high.
		if ( empty( $valid_ads ) ) {
			return null;
		}

		$output_mode  = $group->get_meta( 'output', 'default' );
		$is_random    = (bool) $group->get_meta( 'random', false );
		$limit        = (int) $group->get_meta( 'visible_ads', 1 );
		$selected_ads = [];

		// Prepare data for weighted output.
		$weighted_pool = [];
		$raw_ad_data   = $group->get_raw_ad_data();
		if ( $is_random ) { // it's only relevant for random output.
			foreach ( $valid_ads as $ad_id => $ad_object ) {
				$weight = $raw_ad_data[ $ad_id ] ?? 1;
				for ( $i = 0; $i < $weight; $i++ ) {
					$weighted_pool[] = $ad_object;
				}
			}
		} else {
			// For ordered output we need the weight to sort the ads.
			$ads_with_weights = [];
			foreach ( $valid_ads as $ad_id => $ad_object ) {
				$ads_with_weights[] = [
					'ad'     => $ad_object,
					'weight' => $raw_ad_data[ $ad_id ] ?? 1,
				];
			}
			// Sort by weight descending.
			usort( $ads_with_weights, fn( $a, $b ) => $b['weight'] <=> $a['weight'] );
			$valid_ads = array_column( $ads_with_weights, 'ad' );
		}

		if ( $is_random ) {
			if ( empty( $weighted_pool ) ) {
				return null;
			}
			shuffle( $weighted_pool ); // Shuffle the weighted pool.
			$limit        = ( $limit <= 0 ) ? count( $weighted_pool ) : $limit;
			$selected_ads = array_slice( $weighted_pool, 0, $limit );
			// Remove duplicates if more than one ad is selected.
			if ( $limit > 1 ) {
				$unique_ads = [];
				foreach ( $selected_ads as $ad ) {
					$unique_ads[ $ad->get_id() ] = $ad;
				}
				$selected_ads = array_values( $unique_ads );
			}
		} else { // Ordered
			// $valid_ads is already sorted by weight.
			$limit        = ( $limit <= 0 ) ? count( $valid_ads ) : $limit;
			$selected_ads = array_slice( $valid_ads, 0, $limit );
		}

		if ( empty( $selected_ads ) ) {
			return null;
		}

		$output_html = '';

		switch ( $output_mode ) {
			case 'grid':
				$columns = max( 1, (int) $group->get_meta( 'grid_columns', 3 ) );
				$rows    = max( 1, (int) $group->get_meta( 'grid_rows', 1 ) );
				// Grid limit overwrites the global limit.
				$grid_limit   = $columns * $rows;
				$selected_ads = array_slice( $selected_ads, 0, $grid_limit );

				if ( empty( $selected_ads ) ) {
					return null;
				}

				$margin     = max( 0, (int) $group->get_meta( 'grid_margin', 2 ) );
				$min_width  = max( 0, (int) $group->get_meta( 'grid_min_width', 0 ) );
				$full_width = max( 0, (int) $group->get_meta( 'grid_full_width', 0 ) );

				// Open the grid wrapper.
				$output_html .= sprintf(
					'<div class="adpresso-group-grid" style="display:grid; grid-template-columns:repeat(%d, 1fr); gap:%d%%;">',
					$columns,
					$margin
				);

				foreach ( $selected_ads as $ad ) {
					if ( $ad instanceof Ad ) {
						$ad_type = AdTypeRegistry::get()->get_by_id( $ad->get_type() );
						if ( $ad_type && method_exists( $ad_type, 'output' ) ) {
							$inner_html = $ad_type->output( $ad );
							if ( $inner_html !== '' ) {
								$output_html .= '<div class="adpresso-grid-item">' . $inner_html . '</div>';
							}
						}
					}
				}
				$output_html .= '</div>';

				// Add inline styles for responsiveness.
				$inline_styles = '';
				if ( $full_width > 0 ) {
					$inline_styles .= '@media(max-width:' . $full_width . 'px){.adpresso-group-grid{grid-template-columns:1fr!important}}';
				}
				if ( $min_width > 0 ) {
					$inline_styles .= '.adpresso-grid-item{min-width:' . $min_width . 'px}';
				}
				if ( ! empty( $inline_styles ) ) {
					wp_add_inline_style( 'adpresso-frontend', safecss_filter_attr( $inline_styles ) );
				}
				break;

			case 'flex':
			case 'slider':
			case 'default':
			default:
				// Renders the selected ads one after another.
				foreach ( $selected_ads as $ad ) {
					if ( $ad instanceof Ad ) {
						$ad_type = AdTypeRegistry::get()->get_by_id( $ad->get_type() );
						if ( $ad_type && method_exists( $ad_type, 'output' ) ) {
							$inner_html = $ad_type->output( $ad );
							if ( $inner_html !== '' ) {
								$output_html .= '<div class="adpresso-group-item">' . $inner_html . '</div>';
							}
						}
					}
				}
				break;
		}

		return $output_html;
	}

}
