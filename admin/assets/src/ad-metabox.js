/**
 * AdPresso Admin Ad Metabox Enhancements
 * ======================================
 *
 * TODO: Rework the whole file after the UI/UX is clear.
 * - Handles dynamic loading of ad type specific fields via AJAX.
 * - Re-initializes conditional field logic for newly loaded fields.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// Selektor für das "Ad Type" Dropdown-Feld.
	// Annahme: Das Feld hat die ID 'ad_type' oder einen Namen wie 'adpresso_ad_meta[ad_type]'
	const adTypeSelect = document.getElementById( 'ad_type' ) || document.querySelector( 'select[name*="[ad_type]"]' ); // Passe Selektor ggf. an

	// Selektor für den Container, in den die typspezifischen Felder geladen werden.
	// Dieser Container muss im HTML der Ad-Metabox vorhanden sein.
	const typeSpecificFieldsContainer = document.getElementById( 'adpresso-ad-type-options-container' );

	// Nonce und AJAX URL (werden oft via wp_localize_script übergeben)
	const ajaxNonce = window.adpressoAdminAjax?.loadAdFieldsNonce || '';
	const ajaxUrl = window.adpressoAdminAjax?.ajaxUrl || '';
	const ajaxAction = 'adpresso_get_ad_type_fields';
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	if ( !adTypeSelect ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Ad Metabox JS: Ad type select field not found.' );
		}
		return;
	}

	if ( !typeSpecificFieldsContainer ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Ad Metabox JS: Type-specific fields container not found.' );
		}
		return;
	}

	if ( !ajaxNonce || !ajaxUrl ) {
		console.error( 'AdPresso Ad Metabox JS: AJAX Nonce or URL not available for ad fields. Please localize them.' );
		return;
	}

	/**
	 * Lädt und rendert die typspezifischen Felder für den ausgewählten Anzeigentyp.
	 * @param {string} selectedType - Der ausgewählte Anzeigentyp (Slug).
	 * @param {number} postId - Die ID des aktuellen Posts (0 für neue Posts).
	 */
	async function loadTypeSpecificFields( selectedType, postId ) {
		if ( !selectedType ) {
			typeSpecificFieldsContainer.innerHTML = ''; // Leere den Container
			return;
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Ad Metabox JS: Loading fields for type "${selectedType}", Post ID: ${postId}` );
		}
		typeSpecificFieldsContainer.innerHTML = `<p>${wp.i18n && wp.i18n.__ ? wp.i18n.__( 'Loading options...', 'adpresso' ) : 'Loading options...'}</p>`;

		const formData = new URLSearchParams();
		formData.append( 'action', ajaxAction );
		formData.append( '_ajax_nonce', ajaxNonce );
		formData.append( 'ad_type', selectedType );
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
					console.log( `AdPresso Ad Metabox JS: Fields for "${selectedType}" loaded.` );
				}

				// Re-initialisiere Conditional Fields für den neuen Bereich
				if ( window.AdPresso && typeof window.AdPresso.initializeConditionalFieldsForScope === 'function' ) {
					window.AdPresso.initializeConditionalFieldsForScope( typeSpecificFieldsContainer );
				}

				// Feuere ein Event für andere Skripte
				const event = new CustomEvent( 'adpresso:adTypeFieldsLoaded', {
					bubbles: true,
					detail:  {container: typeSpecificFieldsContainer, adType: selectedType, postId: postId}
				} );
				typeSpecificFieldsContainer.dispatchEvent( event );

			} else {
				throw new Error( data.data?.message || __( 'Unknown error loading ad fields.', 'adpresso' ) );
			}
		} catch ( error ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Ad Metabox JS: Error loading type-specific ad fields:', error );
			}
			typeSpecificFieldsContainer.innerHTML = `<p style="color:red;">${wp.i18n && wp.i18n.__ ? wp.i18n.__( 'Error loading options.', 'adpresso' ) : 'Error loading options.'} ${error.message}</p>`;
		}
	}

	/**
	 * Event-Handler für Änderungen am Ad-Typ-Dropdown.
	 */
	function handleAdTypeChange() {
		const selectedType = adTypeSelect.value;
		const postIdInput = document.querySelector( '#post_ID' );
		const postId = postIdInput ? parseInt( postIdInput.value, 10 ) : 0;
		loadTypeSpecificFields( selectedType, postId );
	}

	// Event-Listener hinzufügen
	adTypeSelect.addEventListener( 'change', handleAdTypeChange );

	// Initial einmal laden für den aktuell ausgewählten Typ (beim Bearbeiten eines Posts)
	if ( adTypeSelect.value ) {
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Ad Metabox JS: Initial load for ad type:', adTypeSelect.value );
		}
		setTimeout( () => { // Kurze Verzögerung für Stabilität
			loadTypeSpecificFields( adTypeSelect.value, document.querySelector( '#post_ID' ) ? parseInt( document.querySelector( '#post_ID' ).value, 10 ) : 0 );
		}, 100 );
	}

	if ( IS_DEBUG_MODE ) {
		console.log( 'AdPresso Ad Metabox JS: Initialized.' );
	}
} );
