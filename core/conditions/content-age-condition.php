<?php

namespace AdPresso\Conditions;

use WP_Post;
use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

class Content_Age_Condition extends AbstractCondition {

	public function get_id(): string {
		return 'content_age';
	}

	public function get_label(): string {
		return __( 'Content Age', 'adpresso' );
	}

	public function get_label_detailed(): string {
		return __( 'Age of the content (in days)', 'adpresso' );
	}

	public function get_group(): string {
		return 'display';
	}

	public function get_description(): string {
		return __( 'Show ads depending on the age of the content (e.g. only if older than 7 days).', 'adpresso' );
	}

	/**
	 * Diese Bedingung wird im Backend ausgewertet.
	 */
	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	/**
	 * Definiert die Operatoren (älter als / jünger als).
	 */
	public function get_supported_operators(): array {
		return [
			'older_than'   => __( 'older than', 'adpresso' ),
			'younger_than' => __( 'younger than', 'adpresso' ),
		];
	}

	/**
	 * Konfiguriert das Eingabefeld für das Alter (in Tagen) im Admin UI.
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		return [
			'type'        => 'number', // Besser als Text für Zahlen
			'placeholder' => __( 'Days', 'adpresso' ),
			'min'         => 0, // Mindestwert
			'step'        => 0.1, // Erlaube auch halbe Tage etc.
			'suffix'      => __( 'days', 'adpresso' ), // Einheit anzeigen
			'description' => __( 'Specify the age of the content in days.', 'adpresso' ),
		];
	}

	/**
	 * Formatiert den Wert für die Anzeige.
	 */
	public function format_value( mixed $raw ): string {
		$days = is_numeric( $raw ) ? (float) $raw : 0;
		// Translators: %s is the number of days.
		return sprintf( _n( '%s day', '%s days', $days, 'adpresso' ), number_format_i18n( $days, 1 ) );
	}

	/**
	 * Wertet die Bedingung aus: Ist der Inhalt älter/jünger als X Tage?
	 *
	 * @param string $operator 'older_than' oder 'younger_than'.
	 * @param mixed  $value    Die Anzahl der Tage (sollte numerisch sein).
	 * @param Entity $entity   Das Objekt (Ad/Group/Placement), für das geprüft wird.
	 *                         Wir erwarten, dass es ein Post-Objekt enthält.
	 *
	 * @return bool True, wenn die Bedingung erfüllt ist.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		// 1. Validiere den Wert
		if ( ! is_numeric( $value ) ) {
			return true; // Ungültiger Wert -> Bedingung ignoriert
		}
		$days_value = (float) $value;
		if ( $days_value <= 0 ) {
			return true; // 0 oder negativ -> Bedingung ignoriert/erfüllt
		}

		// 2. Hole das WP_Post Objekt aus der Entität
		// Annahme: Deine Entity-Klasse hat eine get_post() Methode
		if ( ! method_exists( $entity, 'get_post' ) ) {
			// Fehler loggen oder false zurückgeben? False ist restriktiver.
			// error_log("AdPresso ContentAgeCondition: Entity does not have get_post() method.");
			return false;
		}
		$post = $entity->get_post();

		// 3. Prüfe, ob wir ein gültiges WP_Post Objekt haben
		if ( ! $post instanceof WP_Post || $post->post_status !== 'publish' ) {
			// Kein gültiger, veröffentlichter Post -> Bedingung nicht anwendbar/nicht erfüllt?
			// Hängt von der Anforderung ab. False ist oft sicherer.
			return false;
		}

		// 4. Berechne das Alter
		$publish_timestamp = get_the_time( 'U', $post->ID );
		// Prüfe, ob Zeitstempel gültig ist
		if ( $publish_timestamp === false ) {
			return false; // Konnte Zeit nicht ermitteln
		}
		$current_timestamp = time();
		$age_in_seconds    = $current_timestamp - $publish_timestamp;
		$threshold_seconds = $days_value * DAY_IN_SECONDS;

		// 5. Wende den Operator an
		if ( $operator === 'younger_than' ) {
			// Ist das Alter *kleiner* als der Schwellenwert?
			return $age_in_seconds < $threshold_seconds;
		} elseif ( $operator === 'older_than' ) {
			// Ist das Alter *größer* als der Schwellenwert?
			// Beachte: '>' bedeutet strikt älter. Wenn 'älter oder gleich' gewünscht ist, >= verwenden.
			return $age_in_seconds > $threshold_seconds;
		}

		// Unbekannter Operator -> Sicherheitshalber false
		return false;
	}
}
