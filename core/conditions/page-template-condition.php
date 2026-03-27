<?php

namespace AdPresso\Conditions;

use AdPresso\Plugin;
use WP_Post;
use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

class PageTemplateCondition extends AbstractCondition {

	public function get_id(): string {
		return 'page_template';
	}

	public function get_label(): string {
		return __( 'Page Template', 'adpresso' );
	}

	/**
	 * @return string
	 */
	public function get_label_detailed(): string {
		return __( 'Page Template condition', 'adpresso' );
	}

	public function get_group(): string {
		return __( 'Meta', 'adpresso' );
	}

	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is', 'adpresso' ),
			'is_not' => __( 'is not', 'adpresso' ),
		];
	}

	/**
	 * Konfiguriert das Auswahlfeld für Page Templates im Admin UI.
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		if ( ! function_exists( 'get_page_templates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
		}
		// Post-Typen, für die Templates gesucht werden sollen (standardmäßig 'page')
		// Erweiterungen können hier z.B. CPTs hinzufügen, die Templates unterstützen
		$relevant_post_types = apply_filters( 'adpresso_condition_page_template_post_types', [ 'page', 'post' ] );
		$all_options         = [];

		// Option für das Standard-Template hinzufügen
		// Der Wert '' wird von get_page_template_slug() für das Default-Template zurückgegeben.
		$all_options[] = [
			'value' => 0,
			'label' => __( '— Default Template —', 'adpresso' ),
		];

		foreach ( $relevant_post_types as $post_type ) {
			$templates = wp_get_theme()->get_page_templates( null, $post_type );
			if ( ! empty( $templates ) ) {
				// Füge eine Optgroup für jeden Post-Typ hinzu, wenn mehrere vorhanden sind
				$prefix = count( $relevant_post_types ) > 1 ? get_post_type_object( $post_type )->labels->singular_name . ': ' : '';
				foreach ( $templates as $template_name => $template_file ) {
					$all_options[] = [
						'value' => $template_file,
						'label' => $prefix . $template_name,
					];
				}
			}
		}

		// Füge ggf. bereits gespeicherte Werte hinzu, die nicht in der aktuellen Liste sind
		// (z.B. wenn ein Template entfernt wurde, aber noch in Conditions gespeichert ist)
		$current_values = isset( $stored_node_data['value'] ) ? (array) $stored_node_data['value'] : [];
		foreach ( $current_values as $template_file ) {
			if ( is_string( $template_file ) && ! isset( $all_options[ $template_file ] ) ) {
				// Versuche einen lesbaren Namen zu finden (schwierig ohne Kontext)
				$all_options[ $template_file ] = sprintf( '%s [%s]', basename( $template_file ), __( 'selected, possibly inactive', 'adpresso' ) );
			}
		}

		return [
			'type'        => 'token_select',
			'multiple'    => true,
			'options'     => $all_options,
			'placeholder' => __( 'Select page templates...', 'adpresso' ),
			'description' => __( 'Show ads based on selected page templates.', 'adpresso' ),
		];
	}

	/**
	 * Formatiert die ausgewählten Template-Dateinamen für die Anzeige.
	 */
	public function format_value( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			$raw = [ $raw ];
		}
		$all_template_options = $this->get_value_config()['options']; // Hole die generierten Optionen

		$names = array_map( function( $template_file ) use ( $all_template_options ) {
			if ( ! is_string( $template_file ) ) {
				return 'Invalid Value';
			}

			// Suche den Anzeigenamen aus den Optionen, falle zurück auf Dateinamen
			return $all_template_options[ $template_file ] ?? basename( $template_file );
		}, $raw );

		return implode( ', ', $names );
	}

	/**
	 * Wertet die Bedingung aus: Verwendet die aktuelle Seite eines der ausgewählten Templates?
	 *
	 * @param string $operator 'is' oder 'is_not'.
	 * @param mixed  $value    Die ausgewählten Template-Dateinamen (Array von Strings, kann '' enthalten).
	 * @param Entity $entity   Das Objekt (Ad/Group/Placement), für das geprüft wird.
	 *
	 * @return bool True, wenn die Bedingung erfüllt ist.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		// 1. Bedingung ist nur auf singulären Seiten relevant, die Templates haben können
		$context = Plugin::get()->context;
		if ( isset( $context['is_singular'] ) && ! $context['is_singular'] ) {
			// Auf Nicht-Singular-Seiten (Archive etc.) gibt es kein "Page Template" im klassischen Sinn.
			// Wie soll sich die Bedingung hier verhalten?
			// Option A: Immer false (schränkt ein, wenn "is" gewählt)
			// Option B: Immer true (schränkt nicht ein)
			// Option C: Nur true, wenn "Default Template" (value '') NICHT ausgewählt ist und Operator "is_not" ist.
			// Wir wählen hier A für "is" und C-ähnlich für "is_not".
			$selected_template_files = (array) $value;
			if ( $operator === 'is' ) {
				return false;
			} // Kann nicht "is" auf Archiv sein
			if ( $operator === 'is_not' ) {
				// Wenn "Default Template" ('') das einzige ist, was NICHT sein soll,
				// und wir sind auf einem Archiv, dann ist die Bedingung erfüllt.
				// Ansonsten ist es komplexer zu entscheiden.
				// Sicherer ist oft, die Bedingung als nicht zutreffend zu werten.
				return ! in_array( '', $selected_template_files, true ); // Wahr, wenn "Default" nicht verboten ist
			}

			return false; // Fallback
		}

		// 2. Hole das Template der aktuellen Seite/Post
		$current_post_id = get_queried_object_id();
		if ( $current_post_id <= 0 ) {
			return false; // Konnte Post ID nicht ermitteln
		}
		// get_page_template_slug() gibt den Dateinamen des Templates oder '' für Default zurück.
		$current_template_file = get_page_template_slug( $current_post_id );
		// WordPress speichert manchmal 'default' statt '', normalisiere das.
		if ( $current_template_file === 'default' ) {
			$current_template_file = '';
		}

		// 3. Validiere und bereinige die ausgewählten Template-Dateinamen
		$selected_template_files = array_map( 'strval', (array) $value );
		// Leere Strings sind valide (für Default Template)

		// 4. Prüfe, ob überhaupt Templates ausgewählt wurden
		if ( empty( $selected_template_files ) ) {
			return true; // Keine Templates ausgewählt -> Bedingung schränkt nicht ein
		}

		// 5. Führe den Vergleich durch
		$is_match = in_array( $current_template_file, $selected_template_files, true );

		if ( $operator === 'is' ) {
			return $is_match;
		}

		if ( $operator === 'is_not' ) {
			return ! $is_match;
		}

		// Unbekannter Operator
		return false;
	}
}
