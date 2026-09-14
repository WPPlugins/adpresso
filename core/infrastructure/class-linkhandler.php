<?php

namespace AdPresso\Infrastructure;

use AdPresso\Constants;
use AdPresso\Entities\Ad;

/**
 * Link Handler class to handle the generation of links for ads.
 */
class LinkHandler {

	/**
	 * Builds the final URL for an ad, handling cloaking and custom bases.
	 *
	 * @param Ad $ad The ad entity.
	 *
	 * @return string The final URL (cloaked or raw).
	 */
	public static function get_final_url( Ad $ad ): string {
		$raw_link   = trim( (string) $ad->get_meta( 'target_url', '' ) );
		$is_cloaked = false;

		if ( empty( $raw_link ) ) {
			return '';
		}

		if ( Util::pro_class_available( LinkRedirector::class ) ) {
			$is_cloaked = (bool) Util::get_effective_setting( $ad, 'link_masking' );

			/**
			 * Filter to force link masking/cloaking on or off for a specific ad
			 *
			 * @param bool $is_cloaked Whether the ad's link should be cloaked.
			 * @param Ad   $ad         The ad entity.
			 */
			$is_cloaked = (bool) apply_filters( 'adpresso_ad_link_masking_enabled', $is_cloaked, $ad );
		}

		if ( ! $is_cloaked ) {
			return $raw_link;
		}

		$global_base = Settings::get_setting( 'linkbase', Constants::LINK_MASKING_LINKBASE );
		$ad_base     = trim( (string) $ad->get_meta( 'linkbase_override', '' ) );
		$base        = ! empty( $ad_base ) ? $ad_base : $global_base;

		$custom_slug = trim( (string) $ad->get_meta( 'custom_link_slug', '' ) );
		$identifier  = ! empty( $custom_slug ) ? $custom_slug : $ad->get_id();

		return home_url( '/' . trailingslashit( sanitize_title( $base ) ) . sanitize_title( $identifier ) );
	}

	/**
	 * The link's target attribute value.
	 *
	 * @param Ad $ad The ad entity.
	 *
	 * @return string
	 */
	public static function get_target( Ad $ad ): string {
		return Util::get_effective_setting( $ad, 'target_blank' ) ? '_blank' : '_self';
	}

	/**
	 * The link's rel attribute value.
	 *
	 * @param Ad $ad The ad entity.
	 *
	 * @return string
	 */
	public static function get_rel( Ad $ad ): string {
		$sponsored = Util::get_effective_setting( $ad, 'add_sponsored', 'add_link_attributes' ) ? ' sponsored' : '';
		$nofollow  = Util::get_effective_setting( $ad, 'add_nofollow', 'add_link_attributes' ) ? ' nofollow' : '';

		return 'noopener noreferrer' . $sponsored . $nofollow;
	}

	/**
	 * Builds the dynamic link attributes (target, rel).
	 *
	 * @param Ad $ad The ad entity.
	 *
	 * @return string The link attributes.
	 */
	public static function get_link_attributes( Ad $ad ): string {
		return sprintf(
			'target="%s" rel="%s"',
			self::get_target( $ad ),
			self::get_rel( $ad )
		);
	}

	/**
	 * Whether this ad's click should be counted at the redirect itself rather than by the frontend's click listener.
	 *
	 * @param Ad     $ad
	 * @param string $final_url The already-resolved return value of get_final_url().
	 *
	 * @return bool
	 */
	public static function is_redirect_tracked( Ad $ad, string $final_url ): bool {
		if ( ! (bool) $ad->get_meta( 'redirect_click_tracking', false ) ) {
			return false;
		}

		$raw_link = trim( (string) $ad->get_meta( 'target_url', '' ) );

		return $final_url !== '' && $final_url !== $raw_link;
	}

	/**
	 * The magic wrapper. Takes the content and wraps it based on the settings.
	 *
	 * @param Ad     $ad              The ad entity.
	 * @param string $inner_content   The inner content of the ad.
	 * @param string $item_attributes The attributes of the ad item.
	 * @param bool   $is_inline       True for an inline-overridden placement/shortcode
	 *
	 * @return string The wrapped content.
	 */
	public static function wrap( Ad $ad, string $inner_content, string $item_attributes = '', bool $is_inline = false ): string {
		$url = self::get_final_url( $ad );
		$tag = $is_inline ? 'span' : 'div';

		if ( ! empty( $url ) && str_contains( $inner_content, '%link%' ) ) {
			$inner_content = str_replace( '%link%', esc_url( $url ), $inner_content );

			if ( str_contains( $inner_content, '%link_attributes%' ) ) {
				$inner_content = str_replace( '%link_attributes%', self::get_link_attributes( $ad ), $inner_content );
			}

			return sprintf( '<%1$s %2$s>%3$s</%1$s>', $tag, $item_attributes, $inner_content );
		}

		if ( empty( $url ) ) {
			return sprintf( '<%1$s %2$s>%3$s</%1$s>', $tag, $item_attributes, $inner_content );
		}

		// %link%-placeholder content (handled above) can't get this attribute - the
		// anchor tag around it is author-written HTML, not something we build here.
		$click_src_attr = '';
		if ( self::is_redirect_tracked( $ad, $url ) ) {
			$prefix         = sanitize_html_class( Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ) );
			$click_src_attr = sprintf( ' data-%s-click-src="redirect"', $prefix );
		}

		return sprintf(
			'<a href="%s" %s %s%s%s>%s</a>',
			esc_url( $url ),
			self::get_link_attributes( $ad ),
			$item_attributes,
			$is_inline ? '' : ' style="display:block;"',
			$click_src_attr,
			$inner_content
		);
	}
}
