<?php

namespace AdPresso\Groups\Types;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Ads\AdTypeRegistry;

/**
 * Registers the Default Group Type.
 * We currently only support one group type.
 */
class DefaultGroup {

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

	/**
	 * Main output method. Chooses ads and give them to the renderer.
	 *
	 * @param Group $group
	 * @param array $context
	 * @param array $valid_ads
	 *
	 * @return string|null
	 */
	public function output( Group $group, array $context, array $valid_ads = [] ): ?string {
		$valid_ads = empty( $valid_ads ) ? $group->get_valid_ads() : $valid_ads;
		if ( empty( $valid_ads ) ) {
			return null;
		}

		// Select the ads.
		$selected_ads = $this->select_ads_for_output( $group, $valid_ads );

		if ( empty( $selected_ads ) ) {
			return null;
		}

		// Render them.
		return $this->render_ads_html( $selected_ads, $group, $context );
	}

	/**
	 * Chooses the ads to be displayed based on weight, randomness and limit.
	 * Uses the Efraimidis–Spirakis algorithm for weighted random sampling.
	 *
	 * @param Group $group
	 * @param array $valid_ads
	 *
	 * @return Ad[] Ein Array der final ausgewählten Ad-Objekte.
	 */
	private function select_ads_for_output( Group $group, array $valid_ads ): array {
		$is_random   = (bool) $group->get_meta( 'random', false );
		$limit       = (int) $group->get_meta( 'visible_ads', 1 );
		$raw_ad_data = $group->get_raw_ad_data(); // [ id => weight ]

		// If limit <= 0 or limit >= number of ads, return all ads (sorted)
		$return_all = ( $limit <= 0 );
		$candidates = [];

		// Calculate the score.
		foreach ( $valid_ads as $ad_id => $ad_object ) {
			$weight = (int) ( $raw_ad_data[ $ad_id ] ?? 1 );
			$weight = max( 1, $weight ); // secure against division by zero.

			if ( $is_random ) {
				// --- Efraimidis–Spirakis Algorithm ---
				// Generate uniform random number u in (0, 1)
				// We use  mt_rand() / mt_getrandmax() for better randomness than rand()
				$u = wp_rand() / mt_getrandmax();

				// Key = u^(1/w)
				// the higher the weight, the closer 1/weight is to 0, and the larger u (or the score).
				$score        = pow( $u, 1 / $weight );
				$debug_reason = sprintf( 'Weighted Score: %.4f (Weight: %d)', $score, $weight );
			} else {
				// --- deterministic (sorted by weight) ---
				// score is simply the weight with an additional random factor to handle randomisation with same weights.
				$tie_breaker = wp_rand() / mt_getrandmax();
				$score       = $weight + ( $tie_breaker * 0.9999 );

				$debug_reason = sprintf( 'Fixed Priority: %d (Tie-Break: %.2f)', $weight, $tie_breaker );
			}

			$candidates[] = [
				'ad'       => $ad_object,
				'id'       => $ad_id,
				'score'    => $score,
				'reason'   => $debug_reason,
				'edit_url' => admin_url( sprintf( 'admin.php?page=adpresso-list-tables&tab=ads&action=edit&entity_type=ads&entity_id=%s', $ad_id ) ),
			];
		}

		// Sorting (highest score wins)
		// if random, sort by random score.
		// if ordered, sort by weight.
		usort( $candidates, function( $a, $b ) {
			// spaceship operator: descending sort <=>
			return $b['score'] <=> $a['score'];
		} );

		// selection and logging
		$selected_ads = [];
		$count        = 0;

		foreach ( $candidates as $candidate ) {
			$ad_id = $candidate['id'];

			// check if we have any spots left.
			if ( $return_all || $count < $limit ) {
				// WINNER
				$selected_ads[] = $candidate['ad'];

				// Log: Ad was chosen why?
				$status_msg = $is_random ? 'selected_lottery_win' : 'selected_priority';
				$group->log_decision( $ad_id, 'selected', $candidate['reason'] . ' -> Selected' );

				$count++;
			} else {
				// LOSER
				// Number of visible ads reached, Ad is dropped.
				$fail_status = $is_random ? 'rejected_lottery_loss' : 'rejected_low_priority';
				$fail_msg    = $is_random ? 'Lost weighted lottery (Number of visible ads reached)' : 'Priority too low (Number of visible ads reached)';
				// here we log exactly why it wasn't selected'.
				// we add the score to see how close it was to the next one.
				$group->log_decision( $ad_id, $fail_status, $candidate['reason'] . ' -> ' . $fail_msg );
			}
		}

		return $selected_ads;
	}

	/**
	 * Creates the final HTML for the selected ads based on the output mode.
	 *
	 * @param Ad[]  $selected_ads
	 * @param Group $group
	 * @param array $context
	 *
	 * @return string
	 */
	private function render_ads_html( array $selected_ads, Group $group, array $context ): string {
		$output_mode = $group->get_meta( 'output', 'default' );
		$output_html = '';

		switch ( $output_mode ) {
			case 'grid':
				$columns    = max( 1, (int) $group->get_meta( 'columns', 3 ) );
				$rows       = max( 1, (int) $group->get_meta( 'rows', 1 ) );
				$grid_limit = $columns * $rows;

				$ads_to_render = array_slice( $selected_ads, 0, $grid_limit );
				if ( empty( $ads_to_render ) ) {
					return '';
				}

				$margin = max( 0, (int) $group->get_meta( 'inner_margin', 2 ) );

				$output_html .= sprintf(
					'<div class="adpresso-group-grid" style="display:grid; grid-template-columns:repeat(%d, 1fr); gap:%d%%;">',
					$columns,
					$margin
				);

				foreach ( $ads_to_render as $ad ) {
					$output_html .= '<div class="adpresso-grid-item">' . $this->render_single_ad( $ad, $context ) . '</div>';
				}
				$output_html .= '</div>';

				$this->enqueue_grid_styles( $group );
				break;

			case 'flex':
			case 'slider':
			case 'default':
			default:
				// Default output as a sequence.
				foreach ( $selected_ads as $ad ) {
					$output_html .= '<div class="adpresso-group-item">' . $this->render_single_ad( $ad, $context ) . '</div>';
				}
				break;
		}

		return $output_html;
	}

	/**
	 * Helper method to render a single ad.
	 *
	 * @param Ad    $ad
	 * @param array $context
	 *
	 * @return string|null
	 */
	private function render_single_ad( Ad $ad, array $context ): ?string {
		$ad_type = AdTypeRegistry::get()->get_by_id( $ad->get_type() );
		if ( $ad_type && method_exists( $ad_type, 'output' ) ) {
			return $ad_type->output( $ad, $context );
		}
		return null;
	}

	/**
	 * Adds the responsive inline styles for the grid mode.
	 *
	 * @param Group $group
	 */
	private function enqueue_grid_styles( Group $group ): void {
		$min_width  = max( 0, (int) $group->get_meta( 'min_width', 0 ) );
		$full_width = max( 0, (int) $group->get_meta( 'full_width', 0 ) );

		$inline_styles = '';
		if ( $full_width > 0 ) {
			$inline_styles .= '@media(max-width:' . $full_width . 'px){.adpresso-group-grid{grid-template-columns:1fr!important}}';
		}
		if ( $min_width > 0 ) {
			// Make sure that the grid stays responsive even if min_width is larger than the column width.
			$inline_styles .= '.adpresso-group-grid{grid-template-columns:repeat(auto-fit, minmax(' . $min_width . 'px, 1fr))!important}';
		}

		if ( ! empty( $inline_styles ) ) {
			wp_add_inline_style( 'adpresso-main-frontend', safecss_filter_attr( $inline_styles ) );
		}
	}

}
