<?php

namespace AdPresso\Conditions;


use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

class GeneralPageTypeCondition extends AbstractCondition {

	private array $page_type_options;

	public function __construct() {

		// Definiere die verfügbaren Seitentypen und ihre korrespondierenden WP-Funktionen
		// Die Schlüssel hier werden als Wert für die Checkboxen gespeichert
		$this->page_type_options = [
			'is_front_page' => __( 'Home Page (Front Page)', 'adpresso' ), // is_front_page()
			'is_home'       => __( 'Blog Posts Index (Home)', 'adpresso' ), // is_home()
			'is_singular'   => __( 'Singular Pages (Posts, Pages, CPTs)', 'adpresso' ), // is_singular()
			'is_single'     => __( 'Single Post (any CPT)', 'adpresso' ), // is_single()
			'is_page'       => __( 'Specific Page (WP Page)', 'adpresso' ), // is_page() (ohne ID-Prüfung hier)
			'is_archive'    => __( 'Archive Pages (Category, Tag, Date, Author, CPT Archive)', 'adpresso' ), // is_archive()
			'is_category'   => __( 'Category Archive', 'adpresso' ), // is_category()
			'is_tag'        => __( 'Tag Archive', 'adpresso' ), // is_tag()
			'is_tax'        => __( 'Taxonomy Archive (any custom taxonomy)', 'adpresso' ), // is_tax()
			'is_author'     => __( 'Author Archive', 'adpresso' ), // is_author()
			'is_search'     => __( 'Search Results Page', 'adpresso' ), // is_search()
			'is_404'        => __( '404 Error Page', 'adpresso' ), // is_404()
			'is_attachment' => __( 'Attachment Page', 'adpresso' ), // is_attachment()
			// 'is_main_query'  => __('Is Main Query', 'adpresso' ), // is_main_query() - oft zu technisch für User
			// 'is_feed'        => __('Is RSS Feed', 'adpresso' ), // is_feed()
			// 'is_rest_api'    => __('Is REST API Request', 'adpresso' ), // WP_REST_REQUEST Konstante
		];
		// Filterbar machen, damit andere Typen hinzugefügt werden können
		$this->page_type_options = apply_filters( 'adpresso_condition_general_page_type_options', $this->page_type_options );
	}

	public function get_id(): string {
		return 'general_page_type';
	}

	public function get_label(): string {
		return __( 'General Page Types', 'adpresso' );
	}

	/**
	 * @return string
	 */
	public function get_label_detailed(): string {
		return __( 'General Page Type condition', 'adpresso' );
	}

	public function get_group(): string {
		return __( 'General', 'adpresso' );
	}

	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_BACKEND;
	}

	public function get_supported_operators(): array {
		return [
			'is_on_any_selected'     => __( 'Is on ANY of the selected page types', 'adpresso' ),
			'is_not_on_any_selected' => __( 'Is NOT on ANY of the selected page types', 'adpresso' ),
		];
	}

	public function get_value_config( array $stored_node_data = [] ): array {
		return [
			'type'        => 'select',
			'options'     => $this->page_type_options,
			'description' => __( 'Select the general page types where this item should be displayed or excluded.', 'adpresso' ),
			'multiple'    => true,
		];
	}

	public function format_value( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			return '';
		}
		$labels = [];
		foreach ( $raw as $type_key ) {
			$labels[] = $this->page_type_options[ $type_key ] ?? ucfirst( str_replace( '_', ' ', $type_key ) );
		}
		return implode( ', ', $labels );
	}

	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		// $value ist ein Array der ausgewählten Page-Type-Keys (z.B. ['is_front_page', 'is_singular'])
		$selected_page_types = (array) $value;

		// Wenn keine Typen ausgewählt sind, schränkt die Bedingung nicht ein
		if ( empty( $selected_page_types ) ) {
			return true;
		}

		$match_found = false;
		foreach ( $selected_page_types as $type_key ) {
			// Rufe die entsprechende WordPress Conditional Function auf
			// Wichtig: Stelle sicher, dass die Keys in $this->page_type_options
			// gültige Funktionsnamen sind oder hier gemappt werden.
			if ( function_exists( $type_key ) ) {
				if ( call_user_func( $type_key ) ) {
					$match_found = true;
					break; // Ein Treffer reicht für die "any of" Logik
				}
			} elseif ( $type_key === 'is_rest_api' ) { // Spezialfall
				if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
					$match_found = true;
					break;
				}
			}
			// Füge hier ggf. weitere Spezialfälle oder Mappings hinzu
		}

		if ( $operator === 'is_on_any_selected' ) {
			return $match_found;
		}

		if ( $operator === 'is_not_on_any_selected' ) {
			return ! $match_found; // Wahr, wenn KEINER der ausgewählten Typen zutrifft
		}

		return false; // Unbekannter Operator
	}
}
