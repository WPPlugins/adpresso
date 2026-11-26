<?php
/**
 * Leads a Pro buyer to the license field.
 *
 * @package AdPresso
 */

namespace AdPresso\Admin;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;
use AdPresso\Notifications\Premium_Availability_Debug;

defined( 'ABSPATH' ) || exit;

/**
 * Pro without a license meets one of two states, and neither asks for the key on its own:
 *
 * - Pro on a site that never ran the free version: Freemius' opt-in is skipped (anonymous mode), so Pro runs
 *   like the free version. The license dialog only exists on the Plugins screen.
 * - Pro activated over the free version: Freemius requires the license (activation mode), removes the
 *   AdPresso submenus and shows its license screen on the main slug, but doesn't send the buyer there.
 *
 * So: one redirect to the license field after Pro first runs without a license, a menu that leads there
 * while Freemius locks the plugin, and one URL for notices to link to.
 */
class License_Prompt {

	/**
	 * Query argument on the Plugins screen that opens the license dialog of Freemius.
	 */
	public const DIALOG_ARG = 'adpresso-activate-license';

	/**
	 * Set once the buyer has been sent to the license field, removed again when a license is active.
	 */
	public const PROMPTED_OPTION = 'adpresso_license_prompted';

	/**
	 * Pages Freemius serves below the AdPresso slug (adpresso-account, ...): never redirected.
	 */
	private const FREEMIUS_PAGES = [ 'account', 'pricing', 'contact', 'affiliation', 'addons' ];

	/**
	 * @return void
	 */
	public function hooks(): void {
		// After every submenu is registered (Notifications and the statistics come at PHP_INT_MAX - 1).
		add_action( 'admin_menu', [ $this, 'lead_menu_to_license_screen' ], PHP_INT_MAX );
		add_action( 'admin_init', [ $this, 'maybe_redirect_once' ] );
		add_action( 'admin_footer-plugins.php', [ $this, 'open_license_dialog' ], 99 );
		adpresso_fs()->add_filter( 'is_pricing_page_visible', [ $this, 'hide_pricing_from_buyers' ] );
	}

	/**
	 * True if this is the Pro plugin and no license (or trial) unlocks it on this site.
	 *
	 * @return bool
	 */
	public static function needs_license(): bool {
		// pro-gate: license-diagnostics
		return adpresso_fs()->is_premium() && ! adpresso_fs()->can_use_premium_code();
	}

	/**
	 * Where the license key is entered: Freemius' license screen while it locks the plugin, otherwise the
	 * Plugins screen with the license dialog open (the only other place Freemius offers one).
	 *
	 * @return string
	 */
	public static function get_entry_url(): string {
		if ( adpresso_fs()->is_activation_mode() ) {
			return adpresso_fs()->get_activation_url();
		}

		return add_query_arg( [ self::DIALOG_ARG => '1' ], admin_url( 'plugins.php' ) );
	}

	/**
	 * True on Freemius' own opt-in or license screen.
	 *
	 * @return bool
	 */
	public static function is_entry_screen(): bool {
		return adpresso_fs()->is_activation_mode() && Params::get()->getKey( 'page' ) === Constants::ADPRESSO_SLUG;
	}

	/**
	 * While Freemius waits for an answer it removes the AdPresso submenus and renders its screen on the main
	 * slug. Submenus registered after that would become the target of the top-level menu, and the screens
	 * behind the removed ones would open empty: drop the late ones too and send every AdPresso screen to
	 * Freemius' screen.
	 *
	 * @return void
	 */
	public function lead_menu_to_license_screen(): void {
		if ( ! adpresso_fs()->is_activation_mode() ) {
			return;
		}

		global $submenu;
		unset( $submenu[ Constants::ADPRESSO_SLUG ] );

		$page = (string) Params::get()->getKey( 'page' );
		if ( ! str_starts_with( $page, Constants::ADPRESSO_SLUG . '-' ) || ! $this->is_plain_page_load() ) {
			return;
		}
		if ( in_array( substr( $page, strlen( Constants::ADPRESSO_SLUG ) + 1 ), self::FREEMIUS_PAGES, true ) ) {
			return;
		}

		wp_safe_redirect( adpresso_fs()->get_activation_url() );
		exit;
	}

	/**
	 * Sends the buyer to the license field once, on the first admin page after Pro ran without a license.
	 * Not tied to the activation hook: activated over the free version, that request still runs the free code.
	 *
	 * @return void
	 */
	public function maybe_redirect_once(): void {
		if ( ! self::needs_license() ) {
			// A later activation without a license (new site, license moved) asks again.
			if ( false !== get_option( self::PROMPTED_OPTION ) ) {
				delete_option( self::PROMPTED_OPTION );
			}
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress' own marker for a bulk activation.
		if ( get_option( self::PROMPTED_OPTION ) || isset( $_GET['activate-multi'] ) || ! $this->is_plain_page_load() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		// An expired license is renewed in the shop; the key on this site stays the same.
		if ( ( new Premium_Availability_Debug() )->has_expired_license() ) {
			return;
		}

		update_option( self::PROMPTED_OPTION, ADPRESSO_VERSION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the current screen.
		if ( self::is_entry_screen() || isset( $_GET[ self::DIALOG_ARG ] ) ) {
			return;
		}

		wp_safe_redirect( self::get_entry_url() );
		exit;
	}

	/**
	 * Clicks the "Activate License" link of the plugin row for a visitor coming from get_entry_url().
	 * Printed after Freemius' own footer script, so its click handler is already bound.
	 *
	 * @return void
	 */
	public function open_license_dialog(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a dialog, changes nothing.
		if ( ! isset( $_GET[ self::DIALOG_ARG ] ) || ! current_user_can( 'activate_plugins' ) ) {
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
	 * Someone who installed Pro and has no Freemius account on this site yet bought it and needs the license
	 * field, not "Upgrade" in the menu and the plugin row.
	 *
	 * @param mixed $visible Freemius' decision.
	 *
	 * @return bool
	 */
	public function hide_pricing_from_buyers( $visible ): bool {
		if ( self::needs_license() && ! adpresso_fs()->is_registered() ) {
			return false;
		}

		return (bool) $visible;
	}

	/**
	 * A person opening an admin screen: no AJAX, cron or network admin request, nothing that submits data.
	 *
	 * @return bool
	 */
	private function is_plain_page_load(): bool {
		if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() ) {
			return false;
		}

		return 'get' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
	}
}
