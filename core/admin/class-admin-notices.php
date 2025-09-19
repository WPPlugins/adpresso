<?php

namespace AdPresso\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the display of dismissible admin notices for AdPresso.
 */
final class AdminNotices {

/**
 * The meta key used to store the dismissal status for a user.
 */
const PRERELEASE_NOTICE_META_KEY = 'adpresso_prerelease_notice_dismissed';

/**
 * The nonce action for the dismiss AJAX request.
 */
const DISMISS_NONCE_ACTION = 'adpresso_dismiss_notice_nonce';

/**
 * Registers the necessary hooks.
 */
public function hooks(): void {
	add_action( 'admin_notices', [ $this, 'display_prerelease_notice' ] );
	// Add our custom AJAX handler for logged-in users.
	add_action( 'wp_ajax_adpresso_dismiss_prerelease_notice', [ $this, 'handle_dismiss_notice' ] );
}

/**
 * Handles the AJAX request to permanently dismiss the notice for the current user.
 */
public function handle_dismiss_notice(): void {
	// Security check: Verify the nonce.
	if ( ! check_ajax_referer( self::DISMISS_NONCE_ACTION, 'nonce', false ) ) {
		wp_send_json_error( [ 'message' => __( 'Security check failed.', 'adpresso' ) ], 403 );
	}

	// Security check: Verify user capability.
	if ( ! current_user_can( 'edit_posts' ) ) { // Or a more appropriate capability
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'adpresso' ) ], 403 );
	}

	// Save the dismissal status for the current user.
	update_user_meta( get_current_user_id(), self::PRERELEASE_NOTICE_META_KEY, true );

	wp_send_json_success();
}

/**
 * Displays the pre-release admin notice if the conditions are met.
 */
public function display_prerelease_notice(): void {
// 1. Check if the user has already dismissed this notice.
if ( get_user_meta( get_current_user_id(), self::PRERELEASE_NOTICE_META_KEY, true ) ) {
	return;
}

// 2. Check if we are on an AdPresso admin page.
if ( ! $this->is_adpresso_admin_screen() ) {
	return;
}

// 3. Prepare the notice content. (Content remains the same)
$contact_url = 'https://wpadpresso.com/contact';
$allowed_html = [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ], 'strong' => [], 'br' => [] ];
$message = sprintf(
	wp_kses(
		__( "<strong>Hey there!</strong><br>Thanks for being one of the first to check out AdPresso! This is a pre-release version, so you might notice a few things are still a bit rough around the edges—think of it as a sneak peek into what's coming. We're working hard to add all the awesome features and polish the UI that will make AdPresso a truly powerful tool.<br>Your feedback is super valuable to us as we build this out. If you have any suggestions or ideas, please reach out via our <a href='%s' target='_blank' rel='noopener'>contact form</a>.<br>Stay tuned for more updates!", 'adpresso' ),
		$allowed_html
	),
	esc_url( $contact_url )
);

// 4. Render the dismissible notice with a unique ID for our JavaScript.
?>
<div id="adpresso-prerelease-notice" class="notice notice-info is-dismissible">
	<p><?php echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Content is safe via wp_kses. ?></p>
</div>

<?php // 5. Add the inline JavaScript to handle the dismissal via AJAX. ?>
<script type="text/javascript">
	document.addEventListener( 'DOMContentLoaded', function () {
		// Find our specific notice and its dismiss button.
		const notice = document.getElementById( 'adpresso-prerelease-notice' );
		if ( notice ) {
			document.addEventListener( 'click', function ( event ) {
				const btn = event.target.closest( '#adpresso-prerelease-notice .notice-dismiss' );
				if ( !btn ) {
					return;
				}
				event.preventDefault();

				// Prepare data for the AJAX request
				const formData = new URLSearchParams();
				formData.append( 'action', 'adpresso_dismiss_prerelease_notice' );
				formData.append( 'nonce', '<?php echo esc_js( wp_create_nonce( self::DISMISS_NONCE_ACTION ) ); ?>' );

				// Send the request to the backend to save the dismissed state
				fetch( ajaxurl, {
					method: 'POST',
					body:   formData
				} )
					.then( response => response.json() )
					.then( result => {
						if ( !result.success ) {
							console.error( 'AdPresso: Failed to save notice dismissal state.', result.data.message );
						}
					} )
					.catch( error => {
						console.error( 'AdPresso: AJAX error while dismissing notice.', error );
					} );

				// The notice will be hidden by WordPress's default JS,
				// we just need to ensure the state is saved.
			} );
		}
	} );
</script>
	<?php
	}

	/**
	 * Checks if the current admin screen belongs to AdPresso.
	 * (This method remains unchanged)
	 *
	 * @return bool
	 */
	private function is_adpresso_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}

		// Check 1: CPT list tables and edit screens.
		$adpresso_post_types = [
			\AdPresso\Constants::POST_TYPE_AD,
			\AdPresso\Constants::POST_TYPE_GROUP,
			\AdPresso\Constants::POST_TYPE_PLACEMENT,
		];
		if ( in_array( $screen->post_type, $adpresso_post_types, true ) ) {
			return true;
		}

		// Check 2: Custom admin pages (like Settings, Tools, or the new React page).
		if ( strpos( $screen->id, 'adpresso' ) !== false ) {
			return true;
		}

		return false;
	}
	}

