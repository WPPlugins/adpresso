<?php

namespace AdPresso\Groups\Types;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Group;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Infrastructure\Settings;

/**
 * Registers the Default Group Type.
 * We currently only support one group type.
 */
class DefaultGroup {

	public function get_id(): string {
		return 'default';
	}

	public function get_label(): string {
		return 'Default Group Type for all ads';
	}

	public function get_description(): string {
		return 'We currently do not support multiple group types.';
	}

	public function is_premium(): bool {
		return false;
	}

	public function get_order(): int {
		return 0;
	}

	public function register_fields(): void {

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
	 * Chooses the ads to be displayed based on weight, randomness, and limit.
	 * Filters out anything that has already hit its Display-Once limit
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

		$eligible_ads        = [];
		$weighted_candidates = [];

		foreach ( $valid_ads as $ad_id => $ad_object ) {
			if ( ! $ad_object->can_be_displayed() ) {
				$group->log_decision( $ad_id, 'rejected_display_once', 'Ad already rendered (Display Once limit reached).' );
				continue;
			}

			$eligible_ads[ $ad_id ]        = $ad_object;
			$weighted_candidates[ $ad_id ] = $raw_ad_data[ $ad_id ] ?? 1;
		}

		$ranked = self::rank_candidates( $weighted_candidates, $is_random, $limit );

		$selected_ads = [];

		foreach ( $ranked as $candidate ) {
			$ad_id = $candidate['id'];

			if ( $candidate['selected'] ) {
				$selected_ads[] = $eligible_ads[ $ad_id ];
				$group->log_decision( $ad_id, 'selected', $candidate['reason'] . ' -> Selected' );
			} else {
				$fail_status = $is_random ? 'rejected_lottery_loss' : 'rejected_low_priority';
				$fail_msg    = $is_random ? 'Lost weighted lottery (Number of visible ads reached)' : 'Priority too low (Number of visible ads reached)';
				$group->log_decision( $ad_id, $fail_status, $candidate['reason'] . ' -> ' . $fail_msg );
			}
		}

		$group->last_rendered_ads = $selected_ads;
		return $selected_ads;
	}

	/**
	 * Ranks weighted candidates using the Efraimidis–Spirakis algorithm (random mode) or weight+tie-break priority (deterministic mode)
	 *
	 * @param array<int|string, int> $weighted_candidates ad_id => weight (already
	 *                                                     filtered to eligible
	 *                                                     candidates, e.g. past a
	 *                                                     can_be_displayed() check).
	 * @param bool                   $is_random
	 * @param int                    $limit               <=0 means "no limit, every
	 *                                                     candidate is selected".
	 *
	 * @return array<int, array{id: int|string, score: float, reason: string, selected: bool}>
	 *         Ranked winner-first; `selected` marks whether each one falls within $limit.
	 */
	public static function rank_candidates( array $weighted_candidates, bool $is_random, int $limit ): array {
		$return_all = ( $limit <= 0 );
		$candidates = [];

		foreach ( $weighted_candidates as $ad_id => $weight ) {
			$weight = max( 1, $weight ); // secure against division by zero.

			if ( $is_random ) {
				// Efraimidis–Spirakis Algorithm ---
				// Generate uniform random number u in (0, 1)
				$u = wp_rand() / mt_getrandmax();

				// Key = u^(1/w)
				// the higher the weight, the closer 1/weight is to 0, and the larger u (or the score).
				$score        = pow( $u, 1 / $weight );
				$debug_reason = sprintf( 'Weighted Score: %.4f (Weight: %d)', $score, $weight );
			} else {
				// deterministic (sorted by weight) ---
				// score is simply the weight with an additional random factor to handle randomisation with same weights.
				$tie_breaker = wp_rand() / mt_getrandmax();
				$score       = $weight + ( $tie_breaker * 0.9999 );

				$debug_reason = sprintf( 'Fixed Priority: %d (Tie-Break: %.2f)', $weight, $tie_breaker );
			}

			$candidates[] = [
				'id'     => $ad_id,
				'score'  => $score,
				'reason' => $debug_reason,
			];
		}

		// Sorting (highest score wins)
		// if random, sort by random score.
		// if ordered, sort by weight.
		usort( $candidates, function( $a, $b ) {
			// spaceship operator: descending sort <=>
			return $b['score'] <=> $a['score'];
		} );

		foreach ( $candidates as $index => &$candidate ) {
			$candidate['selected'] = $return_all || $index < $limit;
		}
		unset( $candidate );

		return $candidates;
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
		$placement_id = $context['placement_id'] ?? 0;

		$placement = $context['placement'] ?? null;
		if ( ! $placement ) {
			$placement = $placement_id ? adpresso_get_placement_repository()->get( $placement_id ) : null;
		}

		$labels          = [];
		$global_label    = Settings::get_setting( 'ad_label_text', __( 'Advertisement', 'adpresso' ) );
		$placement_label = $placement ? $placement->get_meta( 'label_override', '' ) : '';

		foreach ( $selected_ads as $ad ) {
			$ad_label = $ad->get_meta( 'label_override', '' );
			if ( ! empty( $ad_label ) ) {
				$labels[ $ad->get_id() ] = $ad_label;
			} elseif ( ! empty( $placement_label ) ) {
				$labels[ $ad->get_id() ] = $placement_label;
			} else {
				$labels[ $ad->get_id() ] = $global_label;
			}
		}

		$unique_labels = array_unique( $labels );
		$is_mixed      = count( $unique_labels ) > 1;

		if ( $placement ) {
			if ( $is_mixed ) {
				$placement->suppress_label = true;
			} elseif ( count( $unique_labels ) === 1 ) {
				$placement->unified_label = reset( $unique_labels );
			}
		}

		$render_label_html = function( $ad_id ) use ( $is_mixed, $labels ) {
			if ( ! $is_mixed || ! Settings::get_setting( 'ad_label', false ) ) {
				return '';
			}
			$label = $labels[ $ad_id ] ?? '';
			if ( empty( $label ) ) {
				return '';
			}

			$allow_html = (bool) Settings::get_setting( 'ad_label_allow_html', false );
			$prefix     = sanitize_html_class( Settings::get_setting( 'frontend_prefix', \AdPresso\Constants::DEFAULT_FRONTEND_PREFIX ) );

			$label_output = $allow_html ? wp_kses_post( $label ) : esc_html( $label );
			return sprintf( '<div class="%s-label" style="margin-bottom:5px;">%s</div>', $prefix, $label_output );
		};

		$output_mode = $group->get_meta( 'output', 'default' );
		$output_html = '';
		$css_prefix  = self::get_prefix();

		switch ( $output_mode ) {
			case 'grid':
				$columns       = max( 1, (int) $group->get_meta( 'columns', 3 ) );
				$ads_to_render = array_slice( $selected_ads, 0, $group->get_grid_limit() );
				if ( empty( $ads_to_render ) ) {
					return '';
				}

				$margin = max( 0, (int) $group->get_meta( 'inner_margin', 2 ) );

				$output_html .= sprintf(
					'<div class="%1$s-group-grid %1$s-group-grid-%2$d" style="display:grid; grid-template-columns:repeat(%3$d, 1fr); gap:%4$d%%;">',
					$css_prefix,
					$group->get_id(),
					$columns,
					$margin
				);

				foreach ( $ads_to_render as $ad ) {
					$inner       = $render_label_html( $ad->get_id() ) . $this->render_single_ad( $ad, $context );
					$output_html .= '<div class="' . $css_prefix . '-grid-item">' . $inner . '</div>';
				}
				$output_html .= '</div>';

				$output_html .= $this->add_placement_asset( $context, 'group-grid-' . $group->get_id(), $this->get_grid_styles( $group ) );
				break;

			case 'flex':
			case 'slider':
				if ( empty( $selected_ads ) ) {
					return '';
				}

				$interval = max( 1000, (int) $group->get_meta( 'slider_interval', 3000 ) );

				$output_html .= sprintf( '<div class="%s-slider-wrapper">', $css_prefix );
				$output_html .= sprintf( '<div class="%s-slider-container" data-interval="%d">', $css_prefix, $interval );

				foreach ( $selected_ads as $ad ) {
					$inner       = $render_label_html( $ad->get_id() ) . $this->render_single_ad( $ad, $context );
					$output_html .= '<div class="' . $css_prefix . '-slider-slide">' . $inner . '</div>';
				}

				$output_html .= '</div>'; // End container
				$output_html .= '</div>'; // End wrapper

				$output_html .= $this->add_placement_asset( $context, 'group-slider', $this->get_slider_assets() );
				break;
			case 'default':
			default:
				// Default output as a sequence.
				foreach ( $selected_ads as $ad ) {
					$inner       = $render_label_html( $ad->get_id() ) . $this->render_single_ad( $ad, $context );
					$output_html .= '<div class="' . $css_prefix . '-group-item">' . $inner . '</div>';
				}
				break;
		}

		return $output_html;
	}

	/**
	 * Inline styles and Vanilla JS for the slider mode.
	 *
	 * @return string
	 */
	private function get_slider_assets(): string {
		$css_prefix = self::get_prefix();
		$inline_css = str_replace( '.adpresso-', '.' . $css_prefix . '-', '
			.adpresso-slider-wrapper { position: relative; width: 100%; overflow: hidden; }
			.adpresso-slider-container { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; -webkit-overflow-scrolling: touch; }
			.adpresso-slider-container::-webkit-scrollbar { display: none; }
			.adpresso-slider-slide { flex: 0 0 100%; scroll-snap-align: start; display: flex; justify-content: center; align-items: center; }
		' );

		// Printed once per request; the init guard keeps sliders inserted later from being started twice.
		$inline_js = "
			(function() {
				var init = function() {
					document.querySelectorAll('." . $css_prefix . "-slider-container:not([data-" . $css_prefix . "-slider-init])').forEach(function(slider) {
						slider.setAttribute('data-" . $css_prefix . "-slider-init', '1');
						var intervalId;
						var delay = parseInt(slider.getAttribute('data-interval') || 3000, 10);

						var startAutoPlay = function() {
							intervalId = setInterval(function() {
								var maxScroll = slider.scrollWidth - slider.clientWidth;
								if (slider.scrollLeft >= maxScroll - 10) {
									slider.scrollTo({ left: 0, behavior: 'smooth' });
								} else {
									slider.scrollBy({ left: slider.clientWidth, behavior: 'smooth' });
								}
							}, delay);
						};

						var stopAutoPlay = function() { clearInterval(intervalId); };
						slider.addEventListener('mouseenter', stopAutoPlay);
						slider.addEventListener('mouseleave', startAutoPlay);
						slider.addEventListener('touchstart', stopAutoPlay, {passive: true});
						slider.addEventListener('touchend', startAutoPlay, {passive: true});

						startAutoPlay();
					});
				};
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', init);
				} else {
					init();
				}
			})();
		";

		return '<style>' . $inline_css . '</style><script>' . $inline_js . '</script>';
	}

	/**
	 * Registers an inline asset with the placement being rendered, so it is only printed with that placement's
	 * output (see Runtime::add_placement_asset()). Without a placement in the context it is returned for inline use.
	 *
	 * @param array  $context
	 * @param string $asset_id
	 * @param string $html
	 *
	 * @return string HTML to append to the group markup (empty when handed to the placement).
	 */
	private function add_placement_asset( array $context, string $asset_id, string $html ): string {
		if ( '' === $html ) {
			return '';
		}

		$placement = $context['placement'] ?? null;
		if ( $placement instanceof \AdPresso\Entities\Placement ) {
			\AdPresso\Runtime::add_placement_asset( $placement->get_asset_key(), $asset_id, $html );
			return '';
		}

		return $html;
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
	 * The configurable frontend class prefix.
	 *
	 * @return string
	 */
	private static function get_prefix(): string {
		return sanitize_html_class( Settings::get_setting( 'frontend_prefix', \AdPresso\Constants::DEFAULT_FRONTEND_PREFIX ) );
	}

	/**
	 * Responsive inline styles for the grid mode, scoped to this group.
	 *
	 * @param Group $group
	 *
	 * @return string
	 */
	private function get_grid_styles( Group $group ): string {
		$inline_styles = $group->get_grid_css();

		// Integer values only - safecss_filter_attr() would strip the selector and @media rule.
		return '' === $inline_styles ? '' : '<style>' . $inline_styles . '</style>';
	}
}
