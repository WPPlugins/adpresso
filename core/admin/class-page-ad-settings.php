<?php

namespace AdPresso\Admin;

use AdPresso\Constants;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "Disable ads on this page/post" and "No automatic ads in the content" checkboxes to the post/page edit screen.
 */
class PageAdSettings {

	/**
	 * Meta key storing whether ads are disabled for a specific post.
	 */
	public const DISABLE_ADS_META_KEY = Constants::META_PREFIX . 'disable_ads';

	/**
	 * Meta key storing whether the automatic placements in the content are off for a specific post.
	 */
	public const DISABLE_INJECTION_META_KEY = Constants::META_PREFIX . 'disable_injection';

	/**
	 * Placement types the second checkbox turns off: the ones injected into or at the post content.
	 */
	public const CONTENT_PLACEMENT_TYPES = [ 'content', 'post_top', 'post_bottom', 'above_title' ];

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

		$disabled           = get_post_meta( $post->ID, self::DISABLE_ADS_META_KEY, true ) === '1';
		$injection_disabled = get_post_meta( $post->ID, self::DISABLE_INJECTION_META_KEY, true ) === '1';
		?>
		<p>
			<label>
				<input type="checkbox" name="adpresso_disable_ads" value="1" <?php checked( $disabled ); ?> />
				<?php esc_html_e( 'Disable ads on this page/post', 'adpresso' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="adpresso_disable_injection" value="1" <?php checked( $injection_disabled ); ?> />
				<?php esc_html_e( 'No automatic ads in the content', 'adpresso' ); ?>
			</label>
		</p>
		<p class="description">
			<?php esc_html_e( 'Turns off the placements Before Content, In Content, After Content and Above Title on this page/post. Shortcodes, blocks and all other placements stay.', 'adpresso' ); ?>
		</p>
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
		update_post_meta( $post_id, self::DISABLE_INJECTION_META_KEY, ! empty( $_POST['adpresso_disable_injection'] ) ? '1' : '0' );
	}

	/**
	 * Whether a placement of this type is off on the post being viewed, through its "No automatic ads" checkbox.
	 * Only on the post's own page: in an archive list the post is just one of many.
	 *
	 * @param string $placement_type Placement type ID.
	 * @param array  $context        Request context (Plugin::get()->context).
	 *
	 * @return bool
	 */
	public static function is_injection_disabled( string $placement_type, array $context ): bool {
		if ( empty( $context['is_singular'] ) || ! in_array( $placement_type, self::CONTENT_PLACEMENT_TYPES, true ) ) {
			return false;
		}
		$post_id = (int) ( $context['queried_object_id'] ?? 0 );

		return $post_id > 0 && get_post_meta( $post_id, self::DISABLE_INJECTION_META_KEY, true ) === '1';
	}
}
