<?php

namespace AdPresso\Conditions;

use AdPresso\Conditions\Abstracts\AbstractCondition;
use AdPresso\Conditions\Interfaces\ConditionInterface;
use AdPresso\Entities\Entity;

class BrowserLanguageCondition extends AbstractCondition {


	/**
	 * List of language options.
	 *
	 * @return array
	 */
	private function get_language_options(): array {

		$languages = [
			'af'    => 'Afrikaans',
			'ar'    => 'Arabic',
			'ar-ae' => 'Arabic (U.A.E.)',
			'ar-bh' => 'Arabic (Bahrain)',
			'ar-dz' => 'Arabic (Algeria)',
			'ar-eg' => 'Arabic (Egypt)',
			'ar-iq' => 'Arabic (Iraq)',
			'ar-jo' => 'Arabic (Jordan)',
			'ar-kw' => 'Arabic (Kuwait)',
			'ar-lb' => 'Arabic (Lebanon)',
			'ar-ly' => 'Arabic (Libya)',
			'ar-ma' => 'Arabic (Morocco)',
			'ar-om' => 'Arabic (Oman)',
			'ar-qa' => 'Arabic (Qatar)',
			'ar-sa' => 'Arabic (Saudi Arabia)',
			'ar-sy' => 'Arabic (Syria)',
			'ar-tn' => 'Arabic (Tunisia)',
			'ar-ye' => 'Arabic (Yemen)',
			'an'    => 'Aragonese',
			'as'    => 'Assamese',
			'ast'   => 'Asturian',
			'az'    => 'Azerbaijani',
			'be'    => 'Belarusian',
			'bg'    => 'Bulgarian',
			'bn'    => 'Bengali',
			'br'    => 'Breton',
			'bs'    => 'Bosnian',
			'ca'    => 'Catalan',
			'ce'    => 'Chechen',
			'ch'    => 'Chamorro',
			'co'    => 'Corsican',
			'cr'    => 'Cree',
			'cs'    => 'Czech',
			'cv'    => 'Chuvash',
			'cy'    => 'Welsh',
			'da'    => 'Danish',
			'de'    => 'German',
			'de-at' => 'German (Austria)',
			'de-ch' => 'German (Switzerland)',
			'de-de' => 'German (Germany)',
			'de-li' => 'German (Liechtenstein)',
			'de-lu' => 'German (Luxembourg)',
			'el'    => 'Greek',
			'en'    => 'English',
			'en-au' => 'English (Australia)',
			'en-bz' => 'English (Belize)',
			'en-ca' => 'English (Canada)',
			'en-gb' => 'English (United Kingdom)',
			'en-ie' => 'English (Ireland)',
			'en-jm' => 'English (Jamaica)',
			'en-nz' => 'English (New Zealand)',
			'en-ph' => 'English (Philippines)',
			'en-tt' => 'English (Trinidad & Tobago)',
			'en-us' => 'English (United States)',
			'en-za' => 'English (South Africa)',
			'en-zw' => 'English (Zimbabwe)',
			'eo'    => 'Esperanto',
			'es'    => 'Spanish',
			'es-ar' => 'Spanish (Argentina)',
			'es-bo' => 'Spanish (Bolivia)',
			'es-cl' => 'Spanish (Chile)',
			'es-co' => 'Spanish (Colombia)',
			'es-cr' => 'Spanish (Costa Rica)',
			'es-do' => 'Spanish (Dominican Republic)',
			'es-ec' => 'Spanish (Ecuador)',
			'es-es' => 'Spanish (Spain)',
			'es-gt' => 'Spanish (Guatemala)',
			'es-hn' => 'Spanish (Honduras)',
			'es-mx' => 'Spanish (Mexico)',
			'es-ni' => 'Spanish (Nicaragua)',
			'es-pa' => 'Spanish (Panama)',
			'es-pe' => 'Spanish (Peru)',
			'es-pr' => 'Spanish (Puerto Rico)',
			'es-py' => 'Spanish (Paraguay)',
			'es-sv' => 'Spanish (El Salvador)',
			'es-uy' => 'Spanish (Uruguay)',
			'es-ve' => 'Spanish (Venezuela)',
			'et'    => 'Estonian',
			'eu'    => 'Basque',
			'fa-ir' => 'Persian/Iran',
			'fa'    => 'Farsi/Persian',
			'fi'    => 'Finnish',
			'fj'    => 'Fijian',
			'fo'    => 'Faeroese',
			'fr'    => 'French',
			'fr-be' => 'French (Belgium)',
			'fr-ca' => 'French (Canada)',
			'fr-ch' => 'French (Switzerland)',
			'fr-fr' => 'French (France)',
			'fr-lu' => 'French (Luxembourg)',
			'fr-mc' => 'French (Monaco)',
			'fur'   => 'Friulian',
			'fy'    => 'Frisian',
			'ga'    => 'Irish',
			'gd-ie' => 'Gaelic (Irish)',
			'gd'    => 'Gaelic (Scots)',
			'gl'    => 'Galacian',
			'gu'    => 'Gujurati',
			'he'    => 'Hebrew',
			'hi'    => 'Hindi',
			'hr'    => 'Croatian',
			'hsb'   => 'Upper Sorbian',
			'ht'    => 'Haitian',
			'hu'    => 'Hungarian',
			'hy'    => 'Armenian',
			'id'    => 'Indonesian',
			'is'    => 'Icelandic',
			'it'    => 'Italian',
			'it-ch' => 'Italian (Switzerland)',
			'iu'    => 'Inuktitut',
			'ja'    => 'Japanese',
			'ji'    => 'Yiddish',
			'ka'    => 'Georgian',
			'kk'    => 'Kazakh',
			'km'    => 'Khmer',
			'kn'    => 'Kannada',
			'ko'    => 'Korean',
			'ko-kp' => 'Korean (North Korea)',
			'ko-kr' => 'Korean (South Korea)',
			'ks'    => 'Kashmiri',
			'ky'    => 'Kirghiz',
			'la'    => 'Latin',
			'lb'    => 'Luxembourgish',
			'lt'    => 'Lithuanian',
			'lv'    => 'Latvian',
			'mi'    => 'Maori',
			'mk'    => 'FYRO Macedonian',
			'ml'    => 'Malayalam',
			'mo'    => 'Moldavian',
			'mr'    => 'Marathi',
			'ms'    => 'Malay',
			'mt'    => 'Maltese',
			'my'    => 'Burmese',
			'nb'    => 'Norwegian (Bokmal)',
			'ne'    => 'Nepali',
			'ng'    => 'Ndonga',
			'nl'    => 'Dutch',
			'nl-be' => 'Dutch (Belgian)',
			'nn'    => 'Norwegian (Nynorsk)',
			'no'    => 'Norwegian',
			'nv'    => 'Navajo',
			'oc'    => 'Occitan',
			'om'    => 'Oromo',
			'or'    => 'Oriya',
			'pa'    => 'Punjabi',
			'pa-in' => 'Punjabi (India)',
			'pa-pk' => 'Punjabi (Pakistan)',
			'pl'    => 'Polish',
			'pt'    => 'Portuguese',
			'pt-br' => 'Portuguese (Brazil)',
			'qu'    => 'Quechua',
			'rm'    => 'Rhaeto-Romanic',
			'ro'    => 'Romanian',
			'ro-mo' => 'Romanian (Moldavia)',
			'ru-mo' => 'Russian (Moldavia)',
			'ru'    => 'Russian',
			'sa'    => 'Sanskrit',
			'sb'    => 'Sorbian',
			'sc'    => 'Sardinian',
			'sd'    => 'Sindhi',
			'sg'    => 'Sango',
			'si'    => 'Singhalese',
			'sk'    => 'Slovak',
			'sl'    => 'Slovenian',
			'so'    => 'Somani',
			'sq'    => 'Albanian',
			'sr'    => 'Serbian',
			'sv'    => 'Swedish',
			'sv-fi' => 'Swedish (Finland)',
			'sv-sv' => 'Swedish (Sweden)',
			'sw'    => 'Swahili',
			'sx'    => 'Sutu',
			'sz'    => 'Sami (Lappish)',
			'ta'    => 'Tamil',
			'te'    => 'Teluga',
			'th'    => 'Thai',
			'tig'   => 'Tigre',
			'tk'    => 'Turkmen',
			'tlh'   => 'Klingon',
			'tn'    => 'Tswana',
			'tr'    => 'Turkish',
			'ts'    => 'Tsonga',
			'tt'    => 'Tatar',
			'uk'    => 'Ukrainian',
			'ur'    => 'Urdu',
			've'    => 'Venda',
			'vi'    => 'Vietnamese',
			'vo'    => 'Volapuk',
			'wa'    => 'Walloon',
			'xh'    => 'Xhosa',
			'zh'    => 'Chinese',
			'zh-cn' => 'Chinese (PRC)',
			'zh-hk' => 'Chinese (Hong Kong)',
			'zh-sg' => 'Chinese (Singapore)',
			'zh-tw' => 'Chinese (Taiwan)',
			'zu'    => 'Zulu',
		];

		/**
		 * Filter the language options for the browser language condition.
		 */
		$languages = apply_filters( 'adpresso_browser_lang_condition_languages', $languages );

		return array_map(
			fn( $label, $value ) => [
				'value' => $value,
				'label' => $label,
			],
			$languages,
			array_keys( $languages )
		);
	}

	public function get_id(): string {
		return 'browser_language';
	}

	public function get_label(): string {
		return __( 'Browser Language', 'adpresso' );
	}

	/**
	 * @return string
	 */
	public function get_label_detailed(): string {
		return __( 'Browser language condition', 'adpresso' );
	}

	public function get_group(): string {
		return __( 'Audience', 'adpresso' );
	}

	/**
	 * Diese Bedingung MUSS im Frontend JavaScript ausgewertet werden.
	 */
	public function get_execution_context(): string {
		return ConditionInterface::CONTEXT_FRONTEND_JS;
	}

	/**
	 * Definiert die Operatoren (ist / ist nicht).
	 */
	public function get_supported_operators(): array {
		return [
			'is'     => __( 'is', 'adpresso' ),
			'is_not' => __( 'is not', 'adpresso' ),
		];
	}

	/**
	 * Konfiguriert das Auswahlfeld für die Sprachen im Admin UI.
	 */
	public function get_value_config( array $stored_node_data = [] ): array {
		return [
			'type'        => 'token_select',
			'multiple'    => true, // Erlaube Auswahl mehrerer Sprachen
			'options'     => $this->get_language_options(),
			'placeholder' => __( 'Select languages...', 'adpresso' ),
			// Optional: Hinweis hinzufügen, dass dies im Browser geprüft wird
			'description' => __( 'Show ads based on selected browser languages.', 'adpresso' ),
		];
	}

	/**
	 * Formatiert die ausgewählten Sprachcodes für die Anzeige (z.B. im Debugger).
	 */
	public function format_value( mixed $raw ): string {
		if ( ! is_array( $raw ) ) {
			$raw = [ $raw ];
		}
		$all_options = $this->get_language_options();
		$names       = array_map(
			fn( $code ) => $all_options[ $code ] ?? strtoupper( (string) $code ), // Zeige Namen oder Code
			$raw
		);
		return implode( ', ', $names );
	}

	/**
	 * PHP Evaluate Methode.
	 * Da der Kontext FRONTEND_JS ist, wird diese Methode im Backend
	 * vom ConditionEvaluator ignoriert (er gibt 'true' zurück).
	 * Sie muss aber formal existieren.
	 *
	 * @param string $operator Der ausgewählte Operator.
	 * @param mixed  $value    Die gespeicherten Sprachcodes (Array).
	 * @param Entity $entity   Das Objekt (Ad/Group/Placement), für das geprüft wird.
	 *
	 * @return bool Gibt IMMER true zurück, da die Prüfung im JS stattfindet.
	 */
	public function evaluate( string $operator, mixed $value, Entity $entity ): bool {
		// Die eigentliche Logik passiert im Frontend JavaScript.
		// Im Backend-Kontext wird diese Bedingung als "pass" betrachtet,
		// da sie erst im Browser des Besuchers relevant wird.
		return true;
	}
}
