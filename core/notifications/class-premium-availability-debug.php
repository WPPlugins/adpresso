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
 */
class Premium_Availability_Debug {

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'admin_init', [ $this, 'maybe_register_notice' ] );
	}

	/**
	 * Registers whichever of the two admin notices applies (at most one at a
	 * time - they're mutually exclusive by definition).
	 *
	 * @return void
	 */
	public function maybe_register_notice(): void {
		if ( $this->should_notify_files_missing() ) {
			NotificationManager::get()->register(
				'adpresso-premium-files-missing',
				__( 'Your AdPresso license is Premium, but the Premium plugin files are not installed on this site. Ad features may not work correctly until this is resolved - please download the AdPresso Pro plugin from your account, install it, and deactivate this Free version (Pro is a separate plugin that replaces Free, not an in-place update to it).', 'adpresso' ),
				[
					'type'        => 'error',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => false,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
			return;
		}

		if ( $this->should_notify_license_available() ) {
			NotificationManager::get()->register(
				'adpresso-premium-license-available',
				__( 'You have an active AdPresso Pro license that is not being used on this site yet. Since WordPress.org does not allow plugins to install additional code automatically, please download the AdPresso Pro plugin from your account, install and activate it, then deactivate this Free version - AdPresso Pro replaces it, it does not run next to it.', 'adpresso' ),
				[
					'type'        => 'warning',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
			return;
		}

		if ( $this->should_notify_license_not_activated() ) {
			NotificationManager::get()->register(
				'adpresso-premium-license-not-activated',
				__( 'AdPresso Pro is installed, but no license is activated for this site yet - Pro features stay locked until you do. Go to your account and activate your license to unlock them.', 'adpresso' ),
				[
					'type'        => 'warning',
					'location'    => 'wp_notice',
					'context'     => 'all',
					'dismissible' => true,
					'link'        => adpresso_fs()->get_account_url(),
				]
			);
		}
	}

	/**
	 * True if this install's code believes it's running Premium, but the
	 * /pro/ boot file isn't actually present on disk.
	 *
	 * @return bool
	 */
	public function should_notify_files_missing(): bool {
		return adpresso_fs()->is_premium() && ! file_exists( ADPRESSO_ABSPATH . 'pro/class-plugin-pro.php' );
	}

	/**
	 * True if this install is genuinely running Free code, but the connected
	 * Freemius account has a valid, unused Premium license available.
	 *
	 * @return bool
	 */
	public function should_notify_license_available(): bool {
		if ( adpresso_fs()->is_premium() || ! adpresso_fs()->is_registered() ) {
			return false;
		}

		return false !== adpresso_fs()->_get_available_premium_license();
	}

	/**
	 * True if the Pro plugin is genuinely running here, but no seat from the
	 * account's license has been activated for this site yet.
	 *
	 * @return bool
	 */
	public function should_notify_license_not_activated(): bool {
		if ( ! adpresso_fs()->is_premium() || adpresso_fs()->can_use_premium_code() || ! adpresso_fs()->is_registered() ) {
			return false;
		}

		return false !== adpresso_fs()->_get_available_premium_license();
	}
}
