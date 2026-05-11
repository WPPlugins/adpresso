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

		if ( adpresso_fs()->is_premium() ) {
			$is_cloaked = (bool) Util::get_effective_setting( $ad, 'link_masking' );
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
	 * Builds the dynamic link attributes (target, rel).
	 *
	 * @param Ad $ad The ad entity.
	 *
	 * @return string The link attributes.
	 */
	public static function get_link_attributes( Ad $ad ): string {
		$target    = Util::get_effective_setting( $ad, 'target_blank' ) ? '_blank' : '_self';
		$sponsored = Util::get_effective_setting( $ad, 'add_sponsored', 'add_link_attributes' ) ? ' sponsored' : '';
		$nofollow  = Util::get_effective_setting( $ad, 'add_nofollow', 'add_link_attributes' ) ? ' nofollow' : '';

		return sprintf(
			'target="%s" rel="noopener noreferrer%s%s"',
			$target,
			$sponsored,
			$nofollow
		);
	}

	/**
	 * The magic wrapper. Takes the content and wraps it based on the settings.
	 *
	 * @param Ad     $ad              The ad entity.
	 * @param string $inner_content   The inner content of the ad.
	 * @param string $item_attributes The attributes of the ad item.
	 *
	 * @return string The wrapped content.
	 */
	public static function wrap( Ad $ad, string $inner_content, string $item_attributes = '' ): string {
		$url = self::get_final_url( $ad );

		if ( ! empty( $url ) && str_contains( $inner_content, '%link%' ) ) {
			$inner_content = str_replace( '%link%', esc_url( $url ), $inner_content );

			if ( str_contains( $inner_content, '%link_attributes%' ) ) {
				$inner_content = str_replace( '%link_attributes%', self::get_link_attributes( $ad ), $inner_content );
			}

			return sprintf( '<div %s>%s</div>', $item_attributes, $inner_content );
		}

		if ( empty( $url ) ) {
			return sprintf( '<div %s>%s</div>', $item_attributes, $inner_content );
		}

		return sprintf(
			'<a href="%s" %s %s style="display:block;">%s</a>',
			esc_url( $url ),
			self::get_link_attributes( $ad ),
			$item_attributes,
			$inner_content
		);
	}
}
