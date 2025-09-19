<?php

namespace AdPresso\Conditions;


use AdPresso\Plugin;
use WP_Post;
use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

class ParentPostCondition extends AbstractCondition {

	public function get_id(): string {
		return 'parent_page';
	}

	public function get_label(): string {
		return __( 'Parent Post / Page', 'adpresso' );
	}

	public function get_label_detailed(): string {
		return __( 'Parent Post / Page Condition', 'adpresso' );
	}

	public function get_group(): string {
		return __( 'Post', 'adpresso' );
	}

	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is child of', 'adpresso' ),
			'is_not' => __( 'is not child of', 'adpresso' ),
		];
	}

	/**
	 * Konfiguriert das Auswahlfeld für potenzielle Eltern-Seiten im Admin UI.
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		// Hole nur Seiten (oder andere hierarchische Post-Typen, falls gewünscht)
		$parent_post_types = apply_filters( 'adpresso_condition_parent_page_post_types', [ 'page', 'post' ] );

		$posts = get_posts( [
			'post_type'        => $parent_post_types,
			'post_status'      => 'publish',
			'posts_per_page'   => apply_filters( 'adpresso_condition_parent_page_select_limit', 200 ), // Limit für Dropdown
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		] );

		$options = [];
		// Option für "Kein Elter (Top-Level)" hinzufügen
		$options[0] = __( '— No Parent (Top-Level Page) —', 'adpresso' );

		if ( ! empty( $posts ) ) {
			foreach ( $posts as $p ) {
				$options[ $p->ID ] = sprintf( '%s (#%d)', esc_html( $p->post_title ), $p->ID );
			}
		}

		// Füge ggf. bereits gespeicherte Werte hinzu, die nicht in der aktuellen Liste sind
		// (besonders wichtig, wenn das Limit niedrig ist oder Posts nicht mehr 'publish' sind)
		$current_values = isset( $stored_node_data['value'] ) ? (array) $stored_node_data['value'] : [];
		foreach ( $current_values as $post_id ) {
			if ( is_numeric( $post_id ) && ! isset( $options[ $post_id ] ) ) {
				if ( (int) $post_id === 0 ) {
					continue;
				} // Option "No Parent" ist schon da
				$p = get_post( (int) $post_id );
				if ( $p ) {
					$options[ $p->ID ] = sprintf( '%s (#%d) - [%s]', esc_html( $p->post_title ), $p->ID, __( 'selected', 'adpresso' ) );
				}
			}
		}

		return [
			'type'        => 'select',
			'multiple'    => true, // Erlaube Auswahl mehrerer potenzieller Eltern
			'options'     => $options,
			'placeholder' => __( 'Select parent pages...', 'adpresso' ),
			'description' => __( 'Show if the current page is a child of ANY of the selected pages, or if it has no parent (top-level).', 'adpresso' ),
		];
	}

	/**
	 * Formatiert die ausgewählten Eltern-Seiten-IDs für die Anzeige.
	 */
	public function format_value( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			$raw = [ $raw ];
		}
		$names = array_map( function( $id ) {
			if ( ! is_numeric( $id ) ) {
				return "Invalid ID";
			}
			$id = (int) $id;
			if ( $id === 0 ) {
				return __( 'No Parent (Top-Level)', 'adpresso' );
			}
			$post = get_post( $id );
			return $post ? sprintf( '%s (#%d)', esc_html( $post->post_title ), $id ) : "ID $id";
		}, $raw );
		return implode( ', ', $names );
	}

	/**
	 * Wertet die Bedingung aus: Ist die aktuelle Seite ein Kind einer der ausgewählten Eltern?
	 *
	 * @param string $operator 'is' oder 'is_not'.
	 * @param mixed  $value    Die ausgewählten Eltern-Seiten-IDs (Array von Ints, kann 0 enthalten).
	 * @param Entity $entity   Das Objekt (Ad/Group/Placement), für das geprüft wird.
	 *
	 * @return bool True, wenn die Bedingung erfüllt ist.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		// 1. Hole den aktuellen Post (falls wir auf einer einzelnen Seite sind)
		//    Wir brauchen den Post, um dessen post_parent zu bekommen.
		$current_post = null;
		if ( Plugin::get()->context['is_singular'] || Plugin::get()->context['is_page'] ) { // Prüfe, ob wir einen eindeutigen Post-Kontext haben
			$current_post = get_queried_object();
		}

		// Wenn wir nicht auf einer einzelnen Seite sind oder kein Post-Objekt haben,
		// kann die Bedingung "ist Kind von" nicht zutreffen, außer wir prüfen auf "Top-Level".
		$current_post_parent_id = 0; // Standard: Top-Level
		if ( $current_post instanceof WP_Post ) {
			$current_post_parent_id = $current_post->post_parent;
		} elseif ( ! Plugin::get()->context['is_singular'] && ! Plugin::get()->context['is_page'] ) {
			// Wenn wir nicht auf einer singulären Seite sind,
			// kann die Bedingung nur erfüllt sein, wenn '0' (No Parent)
			// nicht ausgewählt wurde und der Operator 'is_not' ist.
			// Oder wenn '0' ausgewählt wurde und der Operator 'is' ist (was keinen Sinn ergibt).
			// Für Einfachheit: Wenn nicht singulär, ist es nie ein Kind einer bestimmten Seite.
			// Es *könnte* als "kein Parent" gelten, wenn $selected_parent_ids [0] enthält.
		}

		// 2. Validiere und bereinige die ausgewählten Eltern-IDs
		$selected_parent_ids = array_map( 'intval', (array) $value );
		// Hier filtern wir 0 nicht raus, da es eine valide Auswahl ("No Parent") ist.

		// 3. Prüfe, ob überhaupt Eltern-Seiten ausgewählt wurden
		if ( empty( $selected_parent_ids ) && ! in_array( 0, $selected_parent_ids, true ) ) {
			// Keine spezifischen Eltern ausgewählt UND "No Parent" ist nicht explizit ausgewählt
			return true; // Bedingung schränkt nicht ein
		}

		// 4. Führe den Vergleich durch
		// Ist der post_parent der aktuellen Seite in der Liste der ausgewählten Eltern-IDs?
		$is_match = in_array( $current_post_parent_id, $selected_parent_ids, true );

		if ( $operator === 'is' ) { // "is child of"
			return $is_match;
		}

		if ( $operator === 'is_not' ) { // "is not child of"
			return ! $is_match;
		}

		// Unbekannter Operator
		return false;
	}
}
