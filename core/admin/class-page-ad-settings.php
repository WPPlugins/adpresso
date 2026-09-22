<?php

namespace AdPresso\Admin;

use AdPresso\Constants;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Disable ads on this page/post" checkbox to the native WordPress .post/page edit screen
 */
class PageAdSettings {

	/**
	 * Meta key storing whether ads are disabled for a specific post.
	 */
	public const DISABLE_ADS_META_KEY = Constants::META_PREFIX . 'disable_ads';

	/**
	 * Registers the necessary hooks.
	 */
	public function hooks(): void {
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post', [ $this, 'save' ] );
	}

	/**
	 * Registers the metabox on every applicable post type's edit screen.
	 */
	public function add_meta_box(): void {
		/**
		 * Filter which post types get the AdPresso "page ad settings" metabox.
		 */
		$post_types = apply_filters( 'adpresso_page_settings_post_types', [ 'post', 'page' ] );

		add_meta_box(
			'adpresso_page_ad_settings',
			__( 'AdPresso', 'adpresso' ),
			[ $this, 'render' ],
			$post_types,
			'side'
		);
	}

	/**
	 * Renders the metabox content.
	 *
	 * @param WP_Post $post The post being edited.
	 */
	public function render( WP_Post $post ): void {
		wp_nonce_field( 'adpresso_page_ad_settings', 'adpresso_page_ad_settings_nonce' );

		$disabled = get_post_meta( $post->ID, self::DISABLE_ADS_META_KEY, true ) === '1';
		?>
		<label>
			<input type="checkbox" name="adpresso_disable_ads" value="1" <?php checked( $disabled ); ?> />
			<?php esc_html_e( 'Disable ads on this page/post', 'adpresso' ); ?>
		</label>
		<?php
	}

	/**
	 * Persists the checkbox value.
	 *
	 * @param int $post_id The post being saved.
	 */
	public function save( int $post_id ): void {
		$nonce = isset( $_POST['adpresso_page_ad_settings_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['adpresso_page_ad_settings_nonce'] ) ) : '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'adpresso_page_ad_settings' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, self::DISABLE_ADS_META_KEY, ! empty( $_POST['adpresso_disable_ads'] ) ? '1' : '0' );
	}
}
