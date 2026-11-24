<?php

namespace AdPresso\Frontend;

use AdPresso\Entities\Ad;
use AdPresso\Entities\Entity;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Infrastructure\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps an in-flow placement's height free while its ad loads, so the content below doesn't jump (CLS).
 * Automatic for ads with a fixed size, off or a custom desktop/mobile height per placement.
 */
class SpaceReservation {

	/** Viewport width from which the desktop height applies (a 728 px leaderboard fits). */
	public const BREAKPOINT = 768;

	/** Overlays and code-only types take no room in the content. */
	private const SKIPPED_TYPES = [ 'popup', 'ad_bar', 'background', 'header', 'footer' ];

	/**
	 * Fixed ad size stated in ad code: an <ins> or <iframe> with a pixel size, or a GPT defineSlot().
	 * Twin: admin/assets/design/utils/adSize.js.
	 *
	 * @param string $html Ad code.
	 *
	 * @return array{0:int,1:int}|null [ width, height ]
	 */
	public static function detect_size( string $html ): ?array {
		if ( preg_match_all( '/<(?:ins|iframe)\b[^>]*>/i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				$size = self::tag_size( $tag );
				if ( $size ) {
					return $size;
				}
			}
		}

		// googletag.defineSlot('/123/slot', [300, 250], ...) or a size list: the tallest size.
		if ( preg_match( '/defineSlot\s*\(\s*[\'"][^\'"]*[\'"]\s*,\s*(\[[\d\s,\[\]]+\])/', $html, $slot ) && preg_match_all( '/(\d+)\s*,\s*(\d+)/', $slot[1], $pairs, PREG_SET_ORDER ) ) {
			$best = null;
			foreach ( $pairs as $pair ) {
				if ( (int) $pair[2] > 0 && ( ! $best || (int) $pair[2] > $best[1] ) ) {
					$best = [ (int) $pair[1], (int) $pair[2] ];
				}
			}
			return $best;
		}

		return null;
	}

	/**
	 * Pixel size of one tag from its style or width/height attributes; percentages and "auto" don't count.
	 *
	 * @param string $tag Opening tag.
	 *
	 * @return array{0:int,1:int}|null
	 */
	private static function tag_size( string $tag ): ?array {
		$read = static function ( string $prop ) use ( $tag ): int {
			if ( preg_match( '/\bstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $style ) && preg_match( '/(?:^|;)\s*' . $prop . '\s*:\s*(\d+)\s*px/i', $style[2], $m ) ) {
				return (int) $m[1];
			}
			return preg_match( '/\s' . $prop . '\s*=\s*["\']?(\d+)(?:px)?["\'\s>]/i', $tag, $m ) ? (int) $m[1] : 0;
		};

		$width  = $read( 'width' );
		$height = $read( 'height' );

		return $height > 0 ? [ $width, $height ] : null;
	}

	/**
	 * Height an ad keeps for itself: the saved one, else the one its code states. Images and HTML5 ads scale and
	 * carry their own aspect ratio, so they need none.
	 *
	 * @param Ad $ad
	 *
	 * @return int
	 */
	public static function ad_height( Ad $ad ): int {
		if ( $ad->get_type() !== 'html' ) {
			return 0;
		}

		$saved = (int) $ad->get_meta( 'ad_height', 0 );
		if ( $saved > 0 ) {
			return $saved;
		}

		$size = self::detect_size( $ad->get_content() );

		return $size ? $size[1] : 0;
	}

	/**
	 * Height for an item before an ad is chosen: an ad's own, the tallest ad of a group showing one ad at a time,
	 * 0 when unknown.
	 *
	 * @param Entity|null $item
	 *
	 * @return int
	 */
	public static function item_height( ?Entity $item ): int {
		if ( $item instanceof Ad ) {
			return self::ad_height( $item );
		}

		if ( $item instanceof Group ) {
			$single = (int) $item->get_meta( 'visible_ads', 1 ) <= 1 || $item->get_meta( 'output', 'default' ) === 'slider';
			if ( ! $single ) {
				return 0;
			}
			$heights = array_map( [ self::class, 'ad_height' ], array_values( $item->get_valid_ads() ) );

			return $heights ? max( $heights ) : 0;
		}

		return 0;
	}

	/**
	 * Whether a group keeps the ad it chose for the whole page view (one ad, no slider, no refresh), so the
	 * reservation can follow that ad instead of the tallest one.
	 *
	 * @param Group $group
	 *
	 * @return bool
	 */
	public static function follows_chosen_ad( Group $group ): bool {
		return (int) $group->get_meta( 'visible_ads', 1 ) <= 1
			&& $group->get_meta( 'output', 'default' ) !== 'slider'
			&& ! $group->get_meta( 'refresh', false );
	}

	/**
	 * Height for what was rendered: an ad (also a fallback) its own, a group the ad it chose if it keeps it.
	 *
	 * @param Entity|null $rendered
	 *
	 * @return int
	 */
	private static function rendered_height( ?Entity $rendered ): int {
		if ( $rendered instanceof Group && self::follows_chosen_ad( $rendered ) && count( $rendered->last_rendered_ads ) === 1 ) {
			return self::ad_height( reset( $rendered->last_rendered_ads ) );
		}

		return self::item_height( $rendered );
	}

	/**
	 * Whether the author switched the reservation off for this placement.
	 *
	 * @param Placement $placement
	 *
	 * @return bool
	 */
	public static function is_off( Placement $placement ): bool {
		return $placement->get_meta( 'reserve_space', 'auto' ) === 'off';
	}

	/**
	 * Heights to keep free for a placement, null for none.
	 *
	 * @param Placement   $placement
	 * @param Entity|null $rendered  What the server rendered into it; null before an ad is chosen.
	 *
	 * @return array{desktop:int,mobile:int}|null
	 */
	public static function get_heights( Placement $placement, ?Entity $rendered = null ): ?array {
		if ( in_array( $placement->get_type(), self::SKIPPED_TYPES, true ) || ! $placement->should_wrap() ) {
			return null;
		}

		if ( self::is_off( $placement ) ) {
			return null;
		}

		if ( $placement->get_meta( 'reserve_space', 'auto' ) === 'custom' ) {
			$desktop = max( 0, (int) $placement->get_meta( 'reserve_height', 0 ) );
			$mobile  = max( 0, (int) $placement->get_meta( 'reserve_height_mobile', 0 ) );
			if ( ! $desktop && ! $mobile ) {
				return null;
			}
			return [ 'desktop' => $desktop ?: $mobile, 'mobile' => $mobile ?: $desktop ];
		}

		$height = $rendered ? self::rendered_height( $rendered ) : self::item_height( $placement->get_item() );

		return $height > 0 ? [ 'desktop' => $height, 'mobile' => $height ] : null;
	}

	/**
	 * CSS declaration for the wrapper, e.g. "min-height:calc(250px + 1.2em + 4px)"; empty for none.
	 * Inline only (no stylesheet, works in cached pages): two heights switch at the breakpoint through clamp().
	 *
	 * @param Placement   $placement
	 * @param Entity|null $rendered  What the server rendered into it; null before an ad is chosen.
	 *
	 * @return string
	 */
	public static function get_css( Placement $placement, ?Entity $rendered = null ): string {
		return self::to_css( $placement, self::get_heights( $placement, $rendered ) );
	}

	/**
	 * Wrapper CSS per ad for the JS path, which builds the wrapper after choosing: only for automatic reservation
	 * of a group that keeps its choice. Null: every ad gets get_css().
	 *
	 * @param Placement $placement
	 *
	 * @return array<int, string>|null ad ID => CSS ("" for an ad without a known height)
	 */
	public static function get_css_by_ad( Placement $placement ): ?array {
		$group = $placement->get_item();
		if ( ! $group instanceof Group || ! self::follows_chosen_ad( $group ) || $placement->get_meta( 'reserve_space', 'auto' ) !== 'auto' || ! self::get_heights( $placement ) ) {
			return null;
		}

		$css = [];
		foreach ( $group->get_valid_ads() as $ad_id => $ad ) {
			$height         = self::ad_height( $ad );
			$css[ $ad_id ] = $height ? self::to_css( $placement, [ 'desktop' => $height, 'mobile' => $height ] ) : '';
		}

		return $css;
	}

	/**
	 * @param Placement                              $placement
	 * @param array{desktop:int,mobile:int}|null $heights
	 *
	 * @return string
	 */
	private static function to_css( Placement $placement, ?array $heights ): string {
		if ( ! $heights ) {
			return '';
		}

		$desktop = $heights['desktop'];
		$mobile  = $heights['mobile'];
		if ( $desktop === $mobile ) {
			$value = $desktop . 'px';
		} else {
			// (100vw - 767.98px) * 9999 is hugely negative below the breakpoint and hugely positive from it on,
			// so clamp() returns one of its two bounds, like a media query.
			$edge  = ( self::BREAKPOINT - 0.02 ) . 'px';
			$value = $desktop > $mobile
				? sprintf( 'clamp(%dpx, (100vw - %s) * 9999, %dpx)', $mobile, $edge, $desktop )
				: sprintf( 'clamp(%dpx, (%s - 100vw) * 9999, %dpx)', $desktop, $edge, $mobile );
		}

		// The label line sits inside the wrapper too.
		if ( Settings::get_setting( 'ad_label', false ) && ! $placement->is_inline_override ) {
			$value = sprintf( 'calc(%s + 1.2em + 4px)', $value );
		}

		return 'min-height:' . $value;
	}
}
