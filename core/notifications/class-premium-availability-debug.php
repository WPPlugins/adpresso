<?php

namespace AdPresso\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Detects three distinct "you own Premium but aren't benefiting from it here" states and tells the admin what to actually do about each.
 *
 * 1. should_notify_files_missing(): Install premium, if you have a license.
 * 2. should_notify_license_available(): This site is genuinely running the Free plugin,
 *    but the connected Freemius account already has a valid, unused Premium license.
 * 3. should_notify_license_not_activated(): The Pro plugin itself is already running here,
 *    but no seat from the account's license is activated for this site yet.
 *
 * Re-evaluated on every admin_init, so whichever of the three stops applying (e.g. the
 * license just got activated) is resolved for every user, not left stuck until dismissed.
 */
class Premium_Availability_Debug {

	private const SLUG_FILES_MISSING         = 'adpresso-premium-files-missing';
	private const SLUG_LICENSE_AVAILABLE     = 'adpresso-premium-license-available';
	private const SLUG_LICENSE_NOT_ACTIVATED = 'adpresso-premium-license-not-activated';
	private const SLUG_LICENSE_NOT_ENTERED   = 'adpresso-premium-license-not-entered';

	/**
	 * Query argument on the Plugins screen that opens the license dialog of Freemius.
	 */
	public const LICENSE_DIALOG_ARG = 'adpresso-activate-license';

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_init', [ $this, 'maybe_register_notice' ] );
		add_action( 'admin_footer-plugins.php', [ $this, 'open_license_dialog' ], 99 );
	}

	/**
	 * The Plugins screen with the license dialog open. Freemius only offers that dialog there, behind
	 * the "Activate License" link of the plugin row.
	 *
	 * @return string
	 */
	public static function get_license_dialog_url(): string {
		return add_query_arg( self::LICENSE_DIALOG_ARG, '1', admin_url( 'plugins.php' ) );
	}

	/**
	 * Clicks the "Activate License" link of the plugin row for a visitor coming from the notice.
	 * Printed after Freemius' own footer script, so its click handler is already bound.
	 *
	 * @return void
	 */
	public function open_license_dialog(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a dialog, changes nothing.
		if ( ! isset( $_GET[ self::LICENSE_DIALOG_ARG ] ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		// pro-gate: license-diagnostics
		$selector = 'span.activate-license.' . adpresso_fs()->get_unique_affix() . ' a';
		?>
		<script>
			jQuery( function( $ ) {
				$( <?php echo wp_json_encode( $selector ); ?> ).first().trigger( 'click' );
			} );
		</script>
		<?php
	}

	/**
	 * Registers whichever of the three admin notices applies.
	 *
	 * @return void
	 */
	public function maybe_register_notice(): void {
		$all_slugs = [ self::SLUG_FILES_MISSING, self::SLUG_LICENSE_AVAILABLE, self::SLUG_LICENSE_NOT_ACTIVATED, self::SLUG_LICENSE_NOT_ENTERED ];

		$applicable_slug = null;

		if ( $this->should_notify_files_missing() ) {
			$applicable_slug = self::SLUG_FILES_MISSING;
			NotificationManager::get()->register(
				self::SLUG_FILES_MISSING,
				__( 'Your AdPresso license is Premium, but the Premium plugin files are not installed on this site. Ad features may not work correctly until this is resolved - please download the AdPresso Pro plugin from your account, install it, and deactivate this Free version (Pro is a separate plugin that replaces Free, not an in-place update to it).', 'adpresso' ),
				[
					'type'        => 'error',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
		} elseif ( $this->should_notify_license_available() ) {
			$applicable_slug = self::SLUG_LICENSE_AVAILABLE;
			NotificationManager::get()->register(
				self::SLUG_LICENSE_AVAILABLE,
				__( 'You have an active AdPresso Pro license that is not being used on this site yet. Since WordPress.org does not allow plugins to install additional code automatically, please download the AdPresso Pro plugin from your account, install and activate it, then deactivate this Free version - AdPresso Pro replaces it, it does not run next to it.', 'adpresso' ),
				[
					'type'        => 'warning',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
		} elseif ( $this->should_notify_license_not_activated() ) {
			$applicable_slug = self::SLUG_LICENSE_NOT_ACTIVATED;
			NotificationManager::get()->register(
				self::SLUG_LICENSE_NOT_ACTIVATED,
				__( 'AdPresso Pro is installed, but no license is activated for this site yet - Pro features stay locked until you do. Go to your account and activate your license to unlock them.', 'adpresso' ),
				[
					'type'        => 'warning',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
		} elseif ( $this->should_notify_license_not_entered() ) {
			$applicable_slug = self::SLUG_LICENSE_NOT_ENTERED;
			$url             = self::get_license_dialog_url();
			NotificationManager::get()->register(
				self::SLUG_LICENSE_NOT_ENTERED,
				sprintf(
					/* translators: %s: link that opens the license dialog. */
					__( 'AdPresso Pro is installed, but no license key has been entered for this site yet - Pro features stay locked until you do. %s', 'adpresso' ),
					sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Enter your license key', 'adpresso' ) )
				),
				[
					'type'        => 'warning',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => $url,
				]
			);
		}

		foreach ( $all_slugs as $slug ) {
			if ( $slug !== $applicable_slug ) {
				Notification_Center::get()->resolve( $slug );
			}
		}
	}

	/**
	 * True if this install's code believes it's running Premium, but the
	 * /pro/ boot file isn't actually present on disk.
	 *
	 * @return bool
	 */
	public function should_notify_files_missing(): bool {
		// pro-gate: license-diagnostics
		return adpresso_fs()->is_premium() && ! file_exists( ADPRESSO_ABSPATH . 'pro/class-plugin-pro.php' );
	}

	/**
	 * True if this install is genuinely running Free code, but the connected
	 * Freemius account has a valid, unused Premium license available.
	 *
	 * @return bool
	 */
	public function should_notify_license_available(): bool {
		// pro-gate: license-diagnostics
		if ( adpresso_fs()->is_premium() || ! adpresso_fs()->is_registered() ) {
			return false;
		}

		return false !== adpresso_fs()->_get_available_premium_license();
	}

	/**
	 * True while Pro features are off only because the activated license has expired.
	 *
	 * @return bool
	 */
	public function has_expired_license(): bool {
		// pro-gate: license-diagnostics.
		if ( adpresso_fs()->can_use_premium_code() || ! adpresso_fs()->is_registered() ) {
			return false;
		}
		// pro-gate: license-diagnostics.
		$license = adpresso_fs()->_get_license();

		return is_object( $license ) && method_exists( $license, 'is_expired' ) && $license->is_expired();
	}

	/**
	 * True if the Pro plugin is genuinely running here, but no seat from the
	 * account's license has been activated for this site yet.
	 *
	 * @return bool
	 */
	public function should_notify_license_not_activated(): bool {
		// pro-gate: license-diagnostics
		if ( ! adpresso_fs()->is_premium() || adpresso_fs()->can_use_premium_code() || ! adpresso_fs()->is_registered() ) {
			return false;
		}

		return false !== adpresso_fs()->_get_available_premium_license();
	}

	/**
	 * True if the Pro plugin runs here without any Freemius connection: no opt-in, no license key.
	 * Since the opt-in screen is skipped, nothing else asks a Pro customer for the key.
	 *
	 * @return bool
	 */
	public function should_notify_license_not_entered(): bool {
		// pro-gate: license-diagnostics
		return adpresso_fs()->is_premium() && ! adpresso_fs()->can_use_premium_code() && ! adpresso_fs()->is_registered();
	}
}
