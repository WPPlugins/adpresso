<?php

namespace AdPresso\Modules\AdblockerCounter;

use AdPresso\Constants;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Settings;
use Jaybizzle\CrawlerDetect\CrawlerDetect;

/**
 * Adblocker Counter Service works with SessionStorage to count visitors with and without adblockers.
 */
class AdblockerCounterService {

	public const OPTION_BLOCKER     = 'ab_counter_blocker';
	public const OPTION_NON_BLOCKER = 'ab_counter_non_blocker';

	/**
	 * Initializes the Adblocker Counter Service.
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_scripts' ] );
		add_action( 'wp_ajax_nopriv_adpresso_adblock_counter', [ self::class, 'handle_adblock_status' ] );
		add_action( 'wp_ajax_adpresso_adblock_counter', [ self::class, 'handle_adblock_status' ] );
		add_action( 'adpresso/settings/form/adblocker/after', [ self::class, 'show_adblocker_counter_stats' ] );
	}

	/**
	 * Enqueues the necessary scripts for the adblocker counter.
	 * @return void
	 */
	public static function enqueue_scripts(): void {
		wp_enqueue_script( 'adpresso-adblocker-counter', plugin_dir_url( __FILE__ ) . 'assets/js/adblocker-counter.js', [], '1.0', true );
		wp_localize_script( 'adpresso-adblocker-counter', 'adpresso_adblock_ajax', [
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'adpresso_adblock_nonce' ),
		] );
	}

	/**
	 * Handles the AJAX request to count adblocker status.
	 * @return void
	 */
	public static function handle_adblock_status(): void {
		check_ajax_referer( 'adpresso_adblock_nonce', 'nonce' );

		$is_blocked    = Params::post()->getBool( 'is_blocked', 'false' );
		$CrawlerDetect = new CrawlerDetect();
		if ( $CrawlerDetect->isCrawler() ) {
			wp_send_json_success( 'Bot skipped.' );
		}

		$option = $is_blocked ? self::OPTION_BLOCKER : self::OPTION_NON_BLOCKER;
		$count  = (int) Settings::get_direct_option( $option, 0 );
		Settings::update_direct_option( $option, ++$count, 'absint' );

		wp_send_json_success( 'Counted.' );
	}

	/**
	 * Displays the adblocker counter statistics in the admin area.
	 * @return void
	 */
	public static function show_adblocker_counter_stats(): void {
		$blocked    = Settings::get_direct_option( self::OPTION_BLOCKER, 0 );
		$unblocked  = Settings::get_direct_option( self::OPTION_NON_BLOCKER, 0 );
		$total      = $blocked + $unblocked;
		$percentage = $total > 0 ? round( ( $blocked / $total ) * 100, 2 ) : 0;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Adblocker Statistics', 'adpresso' ); ?></h1>
			<?php /* translators: %d is the number of visitors with AdBlocker. */ ?>
			<p><?php printf( __( 'Visitors with AdBlocker: %d', 'adpresso' ), absint( $blocked ) ); ?></p>
			<?php /* translators: %d is the number of visitors without AdBlocker. */ ?>
			<p><?php printf( __( 'Visitors without AdBlocker: %d', 'adpresso' ), absint( $unblocked ) ); ?></p>
			<?php /* translators: %2f is the rate of visitors with and without AdBlocker. */ ?>
			<p><?php printf( __( 'AdBlocker Usage Rate: %.2f %%', 'adpresso' ), (float) $percentage ); ?></p>
		</div>
		<?php
	}

}
