/**
 * AdPresso Admin Accordion Settings
 * =================================
 *
 * Steuert das Ein-/Ausklappen von Einstellungssektionen (Akkordeon)
 * und (optional) das Aktivieren/Deaktivieren der Felder innerhalb dieser Sektionen,
 * basierend auf einer Master-Checkbox.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// --- Selektoren und Konstanten ---
	const ACCORDION_TRIGGER_SELECTOR = '.adpresso-accordion-trigger';
	const CONTENT_CLOSED_CLASS = 'adpresso-accordion-closed';
	const CONTENT_OPEN_CLASS = 'is-open';
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	/**
	 * Haupt-Initialisierungsfunktion
	 */
	function initializeAccordions() {
		const triggers = document.querySelectorAll( ACCORDION_TRIGGER_SELECTOR );
		if ( !triggers.length && IS_DEBUG_MODE ) {
			console.warn( 'AdPresso Accordion: Keine Sektionen (Trigger) gefunden.' );
		}

		triggers.forEach( triggerElement => {
			const contentElement = findContentElement( triggerElement );
			if ( !contentElement ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Accordion: Konnte kein Inhalts-Element für Trigger finden:', triggerElement );
				}
				return;
			}
			contentElement.classList.add( 'adpresso-accordion-content' );

			// --- 2. Klick-Verhalten (Toggle) IMMER hinzufügen ---
			triggerElement.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				toggleAccordion( contentElement, triggerElement );
			} );

			// --- 3. (Optional) Logik für die Master-Checkbox ---
			const masterFieldId = triggerElement.dataset.controlledBy;
			if ( !masterFieldId ) {
				// Sektion ohne Checkbox: Initial aufklappen
				openAccordion( contentElement, triggerElement );
				return;
			}

			const masterCheckbox = document.getElementById( masterFieldId );
			if ( !masterCheckbox ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Accordion: Master-Checkbox mit ID '${masterFieldId}' nicht gefunden.` );
				}
				return;
			}

			// --- 4. Logik an die Checkbox binden ---
			setInitialVisibility( masterCheckbox, contentElement, triggerElement );
			updateFieldState( masterCheckbox, contentElement, triggerElement );

			masterCheckbox.addEventListener( 'change', () => {
				updateFieldState( masterCheckbox, contentElement, triggerElement );
			} );
		} );
	}

	/**
	 * Findet das zugehörige Inhalts-Element (die <table>) für einen Trigger (die <h2>).
	 */
	function findContentElement( triggerElement ) {
		const contentTargetId = triggerElement.dataset.controlsContent;
		let contentElement = null;

		if ( contentTargetId ) {
			contentElement = document.getElementById( contentTargetId );
		}

		if ( !contentElement ) {
			let element = triggerElement.nextElementSibling;

			while ( element ) {
				if ( element.classList?.contains( 'adpresso-accordion-content-marker' ) ) {
					contentElement = element.nextElementSibling;
					break;
				}

				if ( element.matches?.( 'table.form-table, .adpresso-accordion-content' ) ) {
					contentElement = element;
					break;
				}

				// 3) Falls du NICHT über andere Akkordeon-Trigger hinauslaufen willst:
				if ( element.matches?.( '.adpresso-accordion-trigger, .adpresso-accordion-triggerer' ) ) {
					break;
				}

				element = element.nextElementSibling;
			}

			// Sicherstellen, dass wir das richtige Element haben
			if ( contentElement && !contentElement.matches( 'table.form-table, .adpresso-accordion-content' ) ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Accordion: Nächstes Element ist keine gültige form-table für Trigger:', triggerElement );
				}
				contentElement = null;
			}
		}
		return contentElement;
	}

	function openAccordion( contentElement, triggerElement ) {
		if ( triggerElement.classList.contains( CONTENT_OPEN_CLASS ) ) {
			return;
		} // Ist schon offen

		triggerElement.classList.add( CONTENT_OPEN_CLASS );
		contentElement.classList.add( CONTENT_OPEN_CLASS );
		contentElement.classList.remove( CONTENT_CLOSED_CLASS );
		// Setze max-height auf die tatsächliche Höhe des Inhalts
		contentElement.style.maxHeight = contentElement.scrollHeight + 'px';
	}

	/**
	 * Schließt eine Sektion sanft.
	 */
	function closeAccordion( contentElement, triggerElement ) {
		if ( !triggerElement.classList.contains( CONTENT_OPEN_CLASS ) ) {
			return;
		} // Ist schon zu

		triggerElement.classList.remove( CONTENT_OPEN_CLASS );
		contentElement.classList.remove( CONTENT_OPEN_CLASS );
		contentElement.classList.add( CONTENT_CLOSED_CLASS );
		// Setze max-height auf 0
		contentElement.style.maxHeight = '0px';
	}

	/**
	 * Schaltet das Akkordeon um (auf/zu)
	 */
	function toggleAccordion( contentElement, triggerElement ) {
		const isClosed = !triggerElement.classList.contains( CONTENT_OPEN_CLASS );

		if ( isClosed ) {
			openAccordion( contentElement, triggerElement );
		} else {
			closeAccordion( contentElement, triggerElement );
		}
	}

	/**
	 * Setzt NUR den initialen Sichtbarkeits-Status (offen/geschlossen)
	 * basierend auf der Checkbox. Wird nur beim Laden der Seite aufgerufen.
	 */
	function setInitialVisibility( masterCheckbox, contentElement, triggerElement ) {
		const isActive = masterCheckbox.checked;
		if ( isActive ) {
			openAccordion( contentElement, triggerElement );
		} else {
			closeAccordion( contentElement, triggerElement );
		}
	}

	/**
	 * Aktualisiert den Status der Felder (disabled/enabled) und den
	 * Status-Indikator (Aktiv/Inaktiv) basierend auf der Master-Checkbox.
	 */
	function updateFieldState( masterCheckbox, contentElement, triggerElement ) {
		const isActive = masterCheckbox.checked;

		// 1. Felder (de-)aktivieren
		const fields = contentElement.querySelectorAll( 'input, select, textarea, button' );
		fields.forEach( field => {
			if ( field.id === masterCheckbox.id ) {
				return;
			} // Die Master-Checkbox nie sich selbst deaktivieren
			field.disabled = !isActive;
		} );

		// 2. Status-Indikator Text/Klasse aktualisieren (falls vorhanden)
		const statusIndicator = triggerElement.querySelector( '.adpresso-module-status-indicator' );
		if ( statusIndicator ) {
			const newText = isActive ? (wp.i18n?.__ ? wp.i18n.__( 'Active', 'adpresso' ) : 'Active') : (wp.i18n?.__ ? wp.i18n.__( 'Inactive', 'adpresso' ) : 'Inactive');
			statusIndicator.textContent = newText;
			statusIndicator.className = isActive ? 'adpresso-module-status-indicator is-active' : 'adpresso-module-status-indicator is-inactive';
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Accordion: Sektion von '${masterCheckbox.id}' aktualisiert. Felder Aktiv: ${isActive}` );
		}
	}

	// Los geht's!
	initializeAccordions();
} );
