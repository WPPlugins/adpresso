<?php

namespace AdPresso\Infrastructure;

use AdPresso\Runtime;

/**
 * TODO: WIP, not ready for use.
 */
class CacheManager {

	/**
	 * Hängt die Cache-Löschfunktionen an die Aktualisierung der AdPresso-Optionen.
	 * Diese Methode sollte einmal beim Plugin-Start aufgerufen werden.
	 */
	public static function hooks(): void {
		// Hook für jede deiner Einstellungs-Optionsnamen
		// Annahme: Deine globalen Einstellungen sind in 'adpresso_global_display_settings'
		// Annahme: Die Einstellungen für den "Pro"-Tab sind in 'adpresso_pro_settings' (oder ähnlich)
		// Annahme: Die Einstellungen für das LazyLoading-Modul sind in 'adpresso_lazy_load_settings'
		$adpresso_options = [
			'adpresso_global_display_settings', // Deine Haupt-Optionsgruppe für globale Regeln
			// Füge hier die Namen aller Optionen hinzu, deren Änderung einen Cache-Flush erfordern:
			// 'adpresso_settings_general', // Wenn sich hier etwas auf die Anzeige auswirkt
			// 'adpresso_module_status',    // Wenn das Ändern des Modulstatus einen Flush braucht
			// 'adpresso_pro_lazy_load_settings', // Einstellungen des LazyLoad-Moduls
			// ... etc.
		];

		foreach ( $adpresso_options as $option_name ) {
			add_action( "update_option_{$option_name}", [ self::class, 'clear_all_known_caches' ], 10, 0 ); // 0 Argumente für den Callback
		}
	}

	/**
	 * Versucht, alle bekannten Seiten-Caches und den WordPress Object Cache zu leeren.
	 * Sollte aufgerufen werden, nachdem AdPresso-Einstellungen gespeichert wurden,
	 * die die Frontend-Anzeige beeinflussen könnten.
	 */
	public static function clear_all_known_caches(): void {
		// Nur ausführen, wenn wir im Admin-Bereich sind und der User die Berechtigung hat
		// (obwohl der Hook `update_option_...` nur feuert, wenn Settings gespeichert werden, was Berechtigungen erfordert)
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			// return; // Ggf. unnötig, da der Hook selbst schon Berechtigungen impliziert
		}

		// WordPress Object Cache (mit Vorsicht verwenden!)
		// wp_cache_flush(); // Flusht den gesamten Objekt-Cache. Oft nicht nötig für reine Optionsänderungen.

		// WP Rocket
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'rocket_clean_minify' ) ) { // CSS/JS
			rocket_clean_minify();
		}
		if ( function_exists( 'rocket_clean_cache_busting' ) ) { // Cache Busting Files
			rocket_clean_cache_busting();
		}

		// LiteSpeed Cache
		if ( class_exists( '\LiteSpeed\Purge' ) ) {
			\LiteSpeed\Purge::purge_all();
		} elseif ( function_exists( 'litespeed_purge_all' ) ) { // Ältere Versionen oder alternative Aufrufe
			litespeed_purge_all();
		}

		// WP Super Cache
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		// SG Optimizer (SiteGround)
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		// Kinsta Cache (Beispiel, falls spezifische Aktionen bekannt sind)
		if ( class_exists( 'Kinsta\Cache' ) && isset( $GLOBALS['kinsta_cache'] ) ) {
			if ( method_exists( $GLOBALS['kinsta_cache'], 'kinsta_cache_purge' ) ) { // Methode kann variieren
				$GLOBALS['kinsta_cache']->kinsta_cache_purge(); // Oder spezifischere Purge-Aktion
			}
		}

		// WP Engine
		if ( class_exists( 'WPECommon' ) ) {
			if ( method_exists( 'WPECommon', 'purge_memcached' ) ) {
				\WPECommon::purge_memcached();
			}
			if ( method_exists( 'WPECommon', 'clear_all_cache' ) ) { // Methode kann variieren
				\WPECommon::clear_all_cache();
			}
			if ( method_exists( 'WPECommon', 'purge_varnish_cache' ) ) { // Methode kann variieren
				\WPECommon::purge_varnish_cache();
			}
		}

		// Generischer Hook, den andere Caching-Plugins nutzen könnten
		do_action( 'adpresso_clear_page_cache' );

		if ( Runtime::is_debug_mode_active() ) {
			error_log( 'AdPresso: Attempted to clear known page caches due to settings change.' );
		}
	}
}
