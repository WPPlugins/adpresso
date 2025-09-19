/**
 * AdPresso Admin Accordion Settings
 * =================================
 *
 * TODO: Rework the whole file after the UI/UX is clear.
 * Steuert das dynamische Ein-/Ausklappen von Einstellungssektionen (Akkordeon-Effekt)
 * und das Aktivieren/Deaktivieren der Felder innerhalb dieser Sektionen,
 * basierend auf einer Master-Checkbox.
 *
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const ACCORDION_TRIGGER_SELECTOR = '.adpresso-accordion-trigger'; // Wird vom PHP an H2 gesetzt
	const CONTENT_CLOSED_CLASS = 'adpresso-accordion-closed';
	// const IS_DEBUG_MODE = window.adpressoData?.adpressoDebugActive || false;
	const IS_DEBUG_MODE = true;

	function initializeAccordions() {
		const triggers = document.querySelectorAll( ACCORDION_TRIGGER_SELECTOR );

		if ( triggers.length === 0 && IS_DEBUG_MODE ) {
			console.warn( 'AdPresso Accordion: No accordion triggers found with selector:', ACCORDION_TRIGGER_SELECTOR );
		}

		triggers.forEach( triggerElement => {
			const masterFieldId = triggerElement.dataset.controlledBy;
			// Das 'data-controls-content' Attribut wird jetzt verwendet, um einen Wrapper zu finden,
			// oder wir suchen die nächste form-table.
			const contentTargetId = triggerElement.dataset.controlsContent; // z.B. section-ad_label-content
			let contentElement = null;

			// Versuch 1: Finde ein Element mit der ID aus data-controls-content (falls du einen Wrapper setzt)
			if ( contentTargetId ) {
				contentElement = document.getElementById( contentTargetId );
			}

			// Versuch 2 (wahrscheinlicher für WP Settings API): Finde die nächste .form-table nach dem Trigger
			// oder nach dem .adpresso-accordion-content-marker, der direkt nach dem H2 kommen sollte.
			if ( !contentElement ) {
				const marker = triggerElement.nextElementSibling; // Annahme: Marker ist direkt nach H2
				if ( marker && marker.classList.contains( 'adpresso-accordion-content-marker' ) ) {
					contentElement = marker.nextElementSibling; // Die Tabelle nach dem Marker
				} else {
					// Fallback: Nimm direkt das nächste Element nach dem H2, wenn es eine Tabelle ist
					contentElement = triggerElement.nextElementSibling;
				}
				// Stelle sicher, dass es wirklich die form-table ist
				if ( contentElement && !contentElement.matches( 'table.form-table' ) ) {
					if ( IS_DEBUG_MODE ) {
						console.warn( 'AdPresso Accordion: Next sibling to trigger/marker is not a form-table for trigger:', triggerElement, 'Found:', contentElement );
					}
					contentElement = null; // Ungültig, wenn es nicht die Tabelle ist
				}
			}

			if ( !masterFieldId ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Accordion: Trigger missing data-controlled-by:', triggerElement );
				}
				return;
			}
			if ( !contentElement ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Accordion: Could not find content element for trigger:', triggerElement );
				}
				return;
			}

			contentElement.classList.add( 'adpresso-accordion-content' );

			const masterCheckbox = document.getElementById( masterFieldId );
			if ( !masterCheckbox ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Accordion: Master checkbox with ID '${masterFieldId}' not found.` );
				}
				return;
			}

			// Initialen Zustand setzen
			// Wichtig: Der contentElement ist jetzt die <table>. Die Klasse zum Verstecken muss darauf angewendet werden.
			// Die Felder sind *innerhalb* dieser Tabelle.
			updateSectionState( masterCheckbox, contentElement, triggerElement, true );

			triggerElement.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				contentElement.classList.toggle( CONTENT_CLOSED_CLASS );
				triggerElement.classList.toggle( 'is-open', !contentElement.classList.contains( CONTENT_CLOSED_CLASS ) );
			} );

			masterCheckbox.addEventListener( 'change', () => {
				updateSectionState( masterCheckbox, contentElement, triggerElement, false );
			} );
		} );
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Accordion Settings: Initialized. Found triggers:', triggers.length );
		}
	}

	function updateSectionState( masterCheckbox, contentElement, triggerElement, isInitialLoad ) {
		const isActive = masterCheckbox.checked;

		// Felder innerhalb der Sektion (contentElement ist jetzt die <table>) aktivieren/deaktivieren
		// Wir suchen nach input, select, textarea innerhalb dieser Tabelle.
		const fields = contentElement.querySelectorAll( 'input, select, textarea, button' );
		fields.forEach( field => {
			if ( field.id === masterCheckbox.id ) {
				return;
			}
			field.disabled = !isActive;
		} );

		if ( isActive ) {
			contentElement.classList.remove( CONTENT_CLOSED_CLASS );
			triggerElement.classList.add( 'is-open' );
		} else {
			contentElement.classList.add( CONTENT_CLOSED_CLASS );
			triggerElement.classList.remove( 'is-open' );
		}

		const statusIndicator = triggerElement.querySelector( '.adpresso-module-status-indicator' );
		if ( statusIndicator ) {
			statusIndicator.textContent = isActive ? (wp.i18n?.__ ? wp.i18n.__( 'Active', 'adpresso' ) : 'Active') : (wp.i18n?.__ ? wp.i18n.__( 'Inactive', 'adpresso' ) : 'Inactive');
			statusIndicator.className = isActive ? 'adpresso-module-status-indicator is-active' : 'adpresso-module-status-indicator is-inactive';
		}

		if ( IS_DEBUG_MODE && !isInitialLoad ) {
			console.log( `AdPresso Accordion: Section controlled by '${masterCheckbox.id}' state updated. Active: ${isActive}` );
		}
	}

	initializeAccordions();
} );
