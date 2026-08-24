<?php

namespace AdPresso\Admin;

use AdPresso\Installation\Uninstall;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a confirmation prompt to the "Delete" link on the Plugins screen when AdPresso's "Keep Ad Setup Data" toggle is off.
 */
final class UninstallWarning {

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_footer-plugins.php', [ $this, 'maybe_render_confirmation_script' ] );
	}

	/**
	 * Outputs the click-intercepting script for our plugin row.
	 *
	 * @return void
	 */
	public function maybe_render_confirmation_script(): void {
		if ( Uninstall::keep_data_is_enabled() ) {
			return;
		}

		$message = __( 'AdPresso is set to permanently delete all Ads, Groups, Placements, and settings on uninstall - this cannot be undone. To keep your data instead, enable "Keep Ad Setup Data" under AdPresso → Settings → General first. Delete anyway?', 'adpresso' );
		?>
		<script>
		document.addEventListener( 'DOMContentLoaded', function () {
			var row = document.querySelector( 'tr[data-plugin="<?php echo esc_js( ADPRESSO_PLUGIN_BASENAME ); ?>"]' );
			if ( ! row ) {
				return;
			}
			var deleteLink = row.querySelector( 'a.delete, span.delete a' );
			if ( ! deleteLink ) {
				return;
			}
			deleteLink.addEventListener( 'click', function ( event ) {
				if ( ! window.confirm( <?php echo wp_json_encode( $message ); ?> ) ) {
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			}, true );
		} );
		</script>
		<?php
	}
}
