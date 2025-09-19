/**
 * AdPresso Admin Conditional Fields
 * =================================
 *
 * TODO: Rework when the UI/UX is clear.
 * Steuert die dynamische Sichtbarkeit von Einstellungsfeldern oder Metabox-Feldern
 * basierend auf den Werten anderer ("Parent"-)Felder.
 *
 * Benötigt:
 * - Parent-Felder müssen identifizierbar sein (z.B. über ihre ID oder Name).
 * - Abhängige Felder (oder ihre Wrapper) müssen ein `data-dependency-config` Attribut
 * mit dem JSON-kodierten Array der Abhängigkeitsdefinitionen haben.
 * - Die CSS-Klasse `adpresso-field-hidden-by-dependency` (oder ähnlich) zum Verstecken.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const IS_DEBUG_MODE = true;
	const dependentFields = []; // Array zum Speichern aller Felder mit Abhängigkeiten
	const masterFieldIds = new Set(); // Set zum Speichern der IDs aller Parent-Felder

	// Selektor für die Wrapper der abhängigen Felder.
	// Annahme: Der FieldRenderer packt jedes Feld in einen Wrapper, der die Data-Attribute trägt.
	// Passe dies ggf. an deine Struktur an (z.B. 'tr[data-dependency-config]', 'div.form-field[data-dependency-config]').
	const DEPENDENT_FIELD_WRAPPER_SELECTOR = '.adpresso-field-wrapper[data-dependency-config]';
	const HIDING_CLASS = 'adpresso-field-hidden-by-dependency';

	/**
	 * Initialisiert das System: Findet alle abhängigen Felder und ihre Master-Felder.
	 */
	function initializeConditionalFields() {
		const elements = document.querySelectorAll( DEPENDENT_FIELD_WRAPPER_SELECTOR );
		elements.forEach( wrapperElement => {
			try {
				const configString = wrapperElement.dataset.dependencyConfig;
				if ( !configString ) {
					return;
				}

				const dependencies = JSON.parse( configString );
				if ( !Array.isArray( dependencies ) || dependencies.length === 0 ) {
					return;
				}

				// Speichere das Element und seine Abhängigkeiten
				dependentFields.push( {
					element:      wrapperElement, // Das Wrapper-Element, das versteckt/gezeigt wird
					dependencies: dependencies
				} );

				// Sammle die IDs der Master-Felder
				dependencies.forEach( dep => {
					if ( dep.field_id ) {
						masterFieldIds.add( dep.field_id );
					}
				} );
			} catch ( e ) {
				console.error( 'AdPresso Conditional Fields: Error parsing dependency config', e, wrapperElement );
			}
		} );

		// Füge Event-Listener zu allen Master-Feldern hinzu
		masterFieldIds.forEach( fieldId => {
			// Annahme: Die Master-Felder haben eine ID, die ihrer `field_id` entspricht.
			// WordPress Settings API Felder haben oft IDs wie `option_name[field_id]`.
			// Metabox-Felder haben oft IDs, die der `field_id` entsprechen.
			// Hier müssen wir ggf. flexibler werden oder uns auf eine Konvention einigen.
			// Für den Anfang gehen wir davon aus, dass das Feld direkt über seine ID gefunden werden kann.
			// Dies ist der *kritischste Punkt*, um die korrekten Master-Felder zu finden.
			const masterElement = document.getElementById( fieldId ) || document.querySelector( `[name*="[${fieldId}]"]` );

			if ( masterElement ) {
				// 'input' für Textfelder, 'change' für selects, checkboxes, radios
				(masterElement.type === 'radio'
						? document.querySelectorAll(`input[name="${masterElement.name}"]`)
						: [masterElement]
				).forEach(el => {
					el.addEventListener('change', handleMasterFieldChange);
					if (el.type === 'text' || el.type === 'textarea' || el.type === 'number') {
						el.addEventListener('input', handleMasterFieldChange);
					}
				});
				// Initialen Status prüfen und ggf. abhängige Felder direkt korrekt anzeigen
				// Das sollte serverseitig bereits geschehen sein, aber ein JS-Check schadet nicht.
				// evaluateDependenciesForMaster(masterElement);
			} else {
				console.warn( `AdPresso Conditional Fields: Master field with ID/Namepart '${fieldId}' not found.` );
			}
		} );

		// In initializeConditionalFields(), nach der masterFieldIds.forEach Schleife:

		if (IS_DEBUG_MODE) console.log('AdPresso Conditional Fields: Initialized. Watching master fields:', Array.from(masterFieldIds));

		// --- NEU: Führe eine initiale Überprüfung aller Abhängigkeiten direkt aus ---
		if (IS_DEBUG_MODE) console.log('AdPresso Conditional Fields: Performing initial visibility check for all dependent fields.');
		dependentFields.forEach(dependent => {
			// Stelle sicher, dass das Element noch im DOM ist (falls es zwischenzeitlich entfernt wurde)
			if (document.body.contains(dependent.element)) {
				updateDependentFieldVisibility(dependent.element, dependent.dependencies);
			}
		});

		// Optional: Initial einmal alle Abhängigkeiten prüfen, falls das serverseitige
		// Rendern der Klassen nicht immer zuverlässig ist oder JS die alleinige Kontrolle haben soll.
		// Fürs Erste verlassen wir uns auf die serverseitig gesetzte Klasse.
		console.log( 'AdPresso Conditional Fields: Initialized. Watching master fields:', Array.from( masterFieldIds ) );
	}

	/**
	 * Wird aufgerufen, wenn sich ein Master-Feld ändert.
	 * Wertet die Sichtbarkeit aller abhängigen Felder neu aus.
	 */
	function handleMasterFieldChange( event ) {
		const changedMasterElement = event.target;
		// Für Radio-Buttons ist das 'target' der geklickte Radio, aber wir brauchen den Namen der Gruppe
		const masterFieldId = getFieldIdFromElement( changedMasterElement );

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Conditional Fields: Master field '${masterFieldId}' changed. New value: '${getCurrentValue( changedMasterElement )}'` );
		}

		// Iteriere durch alle abhängigen Felder und prüfe, ob sie von diesem Master betroffen sind
		dependentFields.forEach( dependent => {
			const isAffected = dependent.dependencies.some( dep => dep.field_id === masterFieldId );
			if ( isAffected ) {
				updateDependentFieldVisibility( dependent.element, dependent.dependencies );
			}
		} );
	}

	/**
	 * Ermittelt die ID eines Feldes (vereinfacht).
	 * Annahme: Entweder direkte ID oder aus dem name-Attribut extrahiert.
	 */
	function getFieldIdFromElement( element ) {
		if ( element.id && !element.name?.includes( '[' ) ) {
			return element.id;
		} // Direkte ID, wenn nicht Teil eines Arrays im Namen
		if ( element.name ) {
			const match = element.name.match( /\[([^\]]+)\](?:\[\])?$/ ); // Sucht nach [key] oder [key][]
			if ( match && match[1] ) {
				return match[1];
			}
		}
		return element.id || element.name || null; // Fallback
	}

	/**
	 * Ermittelt den aktuellen Wert eines Formularfeldes.
	 */
	function getCurrentValue( element ) {
		if ( !element ) {
			return null;
		}

		switch ( element.type ) {
			case 'checkbox':
				return element.checked ? '1' : '0'; // Gib '1' oder '0' zurück für Konsistenz mit PHP
			case 'select-multiple':
				return Array.from( element.selectedOptions ).map( opt => opt.value );
			case 'radio':
				// Finde das ausgewählte Radio in der Gruppe
				const checkedRadio = document.querySelector( `input[name="${element.name}"]:checked` );
				return checkedRadio ? checkedRadio.value : null;
			default:
				return element.value;
		}
	}

	/**
	 * Wertet alle Abhängigkeiten für ein einzelnes abhängiges Feld aus
	 * und gibt zurück, ob es sichtbar sein soll.
	 */
	function shouldBeVisible( dependencies ) {
		// Hole aktuelle Werte aller Master-Felder (aufwändig, aber nötig für komplexe Szenarien)
		// Einfacher: Wir verlassen uns darauf, dass handleMasterFieldChange nur für relevante Master triggert
		// und werten hier nur die spezifische Abhängigkeit aus.

		for ( const dep of dependencies ) {
			// Finde das Master *Input/Select* Element
			const masterInputElement = document.getElementById( dep.field_id ) || document.querySelector( `[name*="[${dep.field_id}]"]` );

			if ( !masterInputElement ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Conditional Fields: Master input field '${dep.field_id}' for dependency check not found.` );
				}
				return false; // Wenn Master-Input nicht gefunden, Abhängigkeit kann nicht erfüllt sein
			}



			const actualValue = getCurrentValue( masterInputElement ); // Wert vom Input/Select holen
			const expectedValue = dep.value;
			const operator = dep.operator;
			let conditionMet = false;

			switch ( operator ) {
				case 'is':
					if ( Array.isArray( actualValue ) ) { // z.B. von Multi-Select
						conditionMet = actualValue.includes( String( expectedValue ) );
					} else {
						conditionMet = String( actualValue ) === String( expectedValue );
					}
					break;
				case 'is_not':
					if ( Array.isArray( actualValue ) ) {
						conditionMet = !actualValue.includes( String( expectedValue ) );
					} else {
						conditionMet = String( actualValue ) !== String( expectedValue );
					}
					break;
				case 'is_one_of': // Wert in 'value' ist ein Array
					if ( Array.isArray( expectedValue ) ) {
						conditionMet = expectedValue.map( String ).includes( String( actualValue ) );
					}
					break;
				case 'is_not_one_of': // Wert in 'value' ist ein Array
					if ( Array.isArray( expectedValue ) ) {
						conditionMet = !expectedValue.map( String ).includes( String( actualValue ) );
					}
					break;
				case 'is_checked': // Für einzelne Checkboxen, wenn value = '1'
					conditionMet = (String( actualValue ) === '1');
					break;
				case 'not_empty':
					conditionMet = actualValue !== null && actualValue !== '';
					break;
				case 'greater_than':
					conditionMet = parseFloat(actualValue) > parseFloat(expectedValue);
					break;
				case 'smaller_than':
					conditionMet = parseFloat(actualValue) < parseFloat(expectedValue);
					break;
				// TODO: Weitere Operatoren wie 'contains', 'greater_than' etc.
				default:
					if ( IS_DEBUG_MODE ) {
						console.warn( `AdPresso Conditional Fields: Unknown operator '${operator}'` );
					}
					return true; // Unbekannter Operator -> Feld sicherheitshalber anzeigen? Oder false?
			}

			if ( !conditionMet ) {
				return false; // Eine nicht erfüllte Abhängigkeit reicht (AND-Logik)
			}
		}
		return true; // Alle Abhängigkeiten sind erfüllt
	}

	/**
	 * Aktualisiert die Sichtbarkeit eines einzelnen abhängigen Feldes.
	 * Zielt jetzt auf das umschließende <tr> Element in der Settings API Tabelle.
	 * @param {HTMLElement} dependentFieldInnerWrapper - Das .adpresso-field-wrapper Element.
	 * @param {array} dependencies - Die Abhängigkeitskonfiguration.
	 */
	function updateDependentFieldVisibility(dependentFieldInnerWrapper, dependencies) {
		// Finde das umschließende <tr> Element.
		// WordPress Settings API packt jedes Feld in ein <tr>, das ein <label> in <th> und das Feld in <td> hat.
		// Dein .adpresso-field-wrapper ist innerhalb des <td>.
		const tableRowElement = dependentFieldInnerWrapper.closest('tr');

		if (tableRowElement) { // Nur fortfahren, wenn wir in einer Tabellenzeile sind
			if (shouldBeVisible(dependencies)) {
				tableRowElement.classList.remove(HIDING_CLASS);
				tableRowElement.style.display = ''; // Auf Standard-Display zurücksetzen (normalerweise 'table-row')
				dependentFieldInnerWrapper.dispatchEvent(new CustomEvent('adpresso:fieldShown', {bubbles: true, detail: {element: tableRowElement}}));
			} else {
				tableRowElement.classList.add(HIDING_CLASS);
				tableRowElement.style.display = 'none'; // Explizit verstecken
				dependentFieldInnerWrapper.dispatchEvent(new CustomEvent('adpresso:fieldHidden', {bubbles: true, detail: {element: tableRowElement}}));
			}
		} else {
			// Fallback, falls nicht in einer <tr> (z.B. in einer Metabox ohne Tabelle)
			// Hier wird nur der innere Wrapper gesteuert.
			if (shouldBeVisible(dependencies)) {
				dependentFieldInnerWrapper.classList.remove(HIDING_CLASS);
				dependentFieldInnerWrapper.style.display = '';
				dependentFieldInnerWrapper.dispatchEvent(new CustomEvent('adpresso:fieldShown', {bubbles: true, detail: {element: dependentFieldInnerWrapper}}));
			} else {
				dependentFieldInnerWrapper.classList.add(HIDING_CLASS);
				dependentFieldInnerWrapper.style.display = 'none';
				dependentFieldInnerWrapper.dispatchEvent(new CustomEvent('adpresso:fieldHidden', {bubbles: true, detail: {element: dependentFieldInnerWrapper}}));
			}
			if (IS_DEBUG_MODE) console.warn('AdPresso Conditional Fields: Could not find parent <tr> for field. Hiding inner wrapper only.', dependentFieldInnerWrapper);
		}
	}

	// Initialisiere das System
	initializeConditionalFields();

} );
