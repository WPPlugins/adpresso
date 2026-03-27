/**
 * AdPresso Admin Placement Metabox Enhancements
 * ============================================
 *
 * - Handles dynamic loading of placement type specific fields via AJAX.
 * - Re-initializes conditional field logic for newly loaded fields.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// Selektor für das "Placement Type" Dropdown-Feld.
	// Annahme: Das Feld hat die ID 'placement_type' oder einen eindeutigen Namen/Klasse.
	// Dies ist oft der Name des Meta-Feldes.
	const placementTypeSelect = document.getElementById( 'placement_type' ) || document.querySelector( 'select[name^="placement_type"]' ); // Passe Selektor ggf. an

	// Selektor für den Container, in den die typspezifischen Felder geladen werden.
	// Dieser Container muss im HTML der Placement-Metabox vorhanden sein.
	const typeSpecificFieldsContainer = document.getElementById( 'adpresso-placement-type-options-container' );

	// Nonce und AJAX URL (werden oft via wp_localize_script übergeben)
	// Annahme: Du hast ein Objekt wie `adpressoAdminAjax` mit `nonce` und `ajaxUrl`.
	const ajaxNonce = window.adpressoAdminAjax?.loadPlacementFieldsNonce || ''; // Passe Nonce-Namen an
	const ajaxUrl = window.adpressoAdminAjax?.ajaxUrl || '';
	const ajaxAction = 'adpresso_get_placement_type_fields'; // Muss mit PlacementFieldsHandler::AJAX_ACTION übereinstimmen
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	if ( !placementTypeSelect ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Placement Metabox JS: Placement type select field not found.' );
		}
		return;
	}

	if ( !typeSpecificFieldsContainer ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Placement Metabox JS: Type-specific fields container not found.' );
		}
		return;
	}

	if ( !ajaxNonce || !ajaxUrl ) {
		if ( IS_DEBUG_MODE ) {
			console.error( 'AdPresso Placement Metabox JS: AJAX Nonce or URL not available. Please localize them.' );
		}
		return;
	}

	/**
	 * Lädt und rendert die typspezifischen Felder für den ausgewählten Placement-Typ.
	 * @param {string} selectedType - Der ausgewählte Placement-Typ (Slug).
	 * @param {number} postId - Die ID des aktuellen Posts (0 für neue Posts).
	 */
	async function loadTypeSpecificFields( selectedType, postId ) {
		if ( !selectedType ) {
			typeSpecificFieldsContainer.innerHTML = ''; // Leere den Container, wenn kein Typ ausgewählt ist
			return;
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Placement Metabox JS: Loading fields for type "${selectedType}", Post ID: ${postId}` );
		}

		// Zeige einen Ladeindikator (optional)
		typeSpecificFieldsContainer.innerHTML = `<p>${wp.i18n && wp.i18n.__ ? wp.i18n.__( 'Loading options...', 'adpresso' ) : 'Loading options...'}</p>`;

		const formData = new URLSearchParams();
		formData.append( 'action', ajaxAction );
		formData.append( '_ajax_nonce', ajaxNonce );
		formData.append( 'placement_type', selectedType );
		formData.append( 'post_id', postId );

		try {
			const response = await fetch( ajaxUrl, {
				method: 'POST',
				body:   formData
			} );

			if ( !response.ok ) {
				throw new Error( `Network response was not ok: ${response.statusText}` );
			}

			const data = await response.json();

			if ( data.success && typeof data.data.html !== 'undefined' ) {
				typeSpecificFieldsContainer.innerHTML = data.data.html;
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Placement Metabox JS: Fields for "${selectedType}" loaded.` );
				}

				// WICHTIG: Nachdem neuer HTML-Inhalt eingefügt wurde,
				// müssen Skripte, die auf diese neuen Elemente angewendet werden sollen,
				// ggf. neu initialisiert werden.
				// Hier rufen wir die Initialisierung für abhängige Felder erneut auf,
				// aber idealerweise sollte die Funktion so gestaltet sein, dass sie
				// nur für einen bestimmten Bereich (den Container) neu initialisiert.
				if ( window.AdPresso && typeof window.AdPresso.initializeConditionalFieldsForScope === 'function' ) {
					// Annahme: Du hast eine modifizierte initializeConditionalFields, die einen Scope akzeptiert
					window.AdPresso.initializeConditionalFieldsForScope( typeSpecificFieldsContainer );
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Placement Metabox JS: Conditional fields re-initialized for new scope.' );
					}
				} else if ( typeof initializeConditionalFields === 'function' && dependentFields && masterFieldIds ) {
					// Fallback: Globale Re-Initialisierung (weniger ideal, wenn viele Felder auf der Seite)
					// Dies setzt voraus, dass initializeConditionalFields so geschrieben ist, dass es sicher mehrfach aufgerufen werden kann
					// und die globalen Arrays dependentFields/masterFieldIds neu aufbaut oder intelligent updated.
					// Besser ist eine Scope-basierte Initialisierung.
					// console.warn('AdPresso Placement Metabox JS: Re-initializing all conditional fields globally. Consider a scoped initialization.');
					// initializeConditionalFields(); // Dies könnte zu Problemen führen, wenn nicht korrekt implementiert
				}

				// Feuere ein Event, damit andere Skripte (z.B. Color Picker, Select2)
				// auf die neuen Felder reagieren können.
				const event = new CustomEvent( 'adpresso:placementTypeFieldsLoaded', {
					bubbles: true,
					detail:  {
						container:     typeSpecificFieldsContainer,
						placementType: selectedType,
						postId:        postId
					}
				} );
				typeSpecificFieldsContainer.dispatchEvent( event );

			} else {
				throw new Error( data.data?.message || __( 'Unknown error loading fields.', 'adpresso' ) );
			}
		} catch ( error ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Placement Metabox JS: Error loading type-specific fields:', error );
			}
			typeSpecificFieldsContainer.innerHTML = `<p style="color:red;">${wp.i18n && wp.i18n.__ ? wp.i18n.__( 'Error loading options.', 'adpresso' ) : 'Error loading options.'} ${error.message}</p>`;
		}
	}

	/**
	 * Event-Handler für Änderungen am Placement-Typ-Dropdown.
	 */
	function handlePlacementTypeChange() {
		const selectedType = placementTypeSelect.value;
		// Die Post-ID ist oft im globalen `pagenow` oder `typenow` Kontext verfügbar,
		// oder man liest sie aus einem versteckten Feld oder der URL.
		// Für Metaboxen ist `wp.data.select('core/editor').getCurrentPostId()` (im Gutenberg-Kontext)
		// oder `document.querySelector('#post_ID').value` (im klassischen Editor) gängig.
		const postIdInput = document.querySelector( '#post_ID' );
		const postId = postIdInput ? parseInt( postIdInput.value, 10 ) : 0;

		loadTypeSpecificFields( selectedType, postId );
	}

	// Event-Listener hinzufügen
	placementTypeSelect.addEventListener( 'change', handlePlacementTypeChange );

	// Initial einmal laden für den aktuell ausgewählten Typ (beim Bearbeiten eines Posts)
	// Stelle sicher, dass dies nicht zu früh passiert, bevor andere Skripte ggf. den initialen Wert setzen.
	// Ein kleiner Timeout kann helfen, ist aber nicht immer die eleganteste Lösung.
	// Besser ist, wenn der Server das initiale HTML für den gespeicherten Typ direkt rendert,
	// und dieses JS nur auf Änderungen reagiert.
	// Für den Anfang: Wir laden es initial.
	if ( placementTypeSelect.value ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Placement Metabox JS: Initial load for type:', placementTypeSelect.value );
		}
		// Kurzer Timeout, um sicherzustellen, dass andere Skripte (z.B. die Conditional Fields)
		// die Seite initialisiert haben, bevor wir neuen Content laden, der sie beeinflussen könnte.
		setTimeout( () => {
			loadTypeSpecificFields( placementTypeSelect.value, document.querySelector( '#post_ID' ) ? parseInt( document.querySelector( '#post_ID' ).value, 10 ) : 0 );
		}, 100 ); // Kleine Verzögerung
	}

	if ( IS_DEBUG_MODE ) {
		console.log( 'AdPresso Placement Metabox JS: Initialized.' );
	}
} );
