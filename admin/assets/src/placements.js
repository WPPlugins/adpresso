// TODO: modal solution without react. Can be removed when react is used for modals.
document.addEventListener( 'DOMContentLoaded', () => {
	// Choices initialisation for placement item
	const selects = document.querySelectorAll( '.adpresso-select2' );
	selects.forEach( ( select ) => {
		// Hole den Platzhalter aus dem Dataset (oder leer, falls nicht gesetzt)
		const placeholder = select.dataset.placeholder || '';
		const unifiedSelect = document.getElementById( 'adpresso-placement-item-select' );
		if ( unifiedSelect === null ) {
			return;
		}
		const typeField = document.querySelector( unifiedSelect.dataset.typeTarget );

		if ( unifiedSelect && typeField ) {
			const choices = new Choices( unifiedSelect, {
				shouldSort:       false,
				searchEnabled:    true,
				placeholder:      true,   // Zeigt den Platzhalter an
				placeholderValue: placeholder,  // Wert aus dem data-Attribut
				removeItemButton: true
			} );

			unifiedSelect.addEventListener( 'change', ( e ) => {
				const selectedOption = unifiedSelect.options[unifiedSelect.selectedIndex];
				const itemType = selectedOption.dataset.type;
				if ( itemType ) {
					typeField.value = itemType;
				}
			} );
		}

	} );

	document.querySelectorAll( '.edit-placement' ).forEach( link => {
		link.addEventListener( 'click', async () => {
			const placementId = link.dataset.id;
			// Lade das komplette HTML-Formular dynamisch
			const response = await fetch( `/wp-json/adpresso/v1/placements/${placementId}/form`, {
				method:      'GET',
				headers:     {
					'Content-Type': 'application/json',
					'X-WP-Nonce':   adpressoApiSettings.nonce_rest
				},
				credentials: 'same-origin'
			} );
			const result = await response.json();

			AdPressoModal.open( {
				title:   'Placement bearbeiten',
				content: result.form,
				onSave:  async ( close ) => {
					const form = document.getElementById( 'edit-placement-form' );
					const formData = new FormData( form );
					const jsonData = {};
					formData.forEach( ( value, key ) => {
						key = 'adpresso_' + key;
						if ( key.endsWith( '[]' ) ) {
							key = key.replace( '[]', '' );
							jsonData[key] = jsonData[key] || [];
							jsonData[key].push( value );
						} else {
							jsonData[key] = value;
						}
					} );

					const updateResponse = await fetch( `/wp-json/wp/v2/adpresso_placement/${placementId}`, {
						method:      'POST',
						headers:     {
							'Content-Type': 'application/json',
							'X-WP-Nonce':   adpressoApiSettings.nonce_rest // WordPress Nonce für Authentifizierung
						},
						credentials: 'same-origin',
						body:        JSON.stringify( jsonData )
					} );

					if ( updateResponse.ok ) {
						// Erfolgreich gespeichert, UI aktualisieren
						close();

						const formData = new FormData();
						formData.append( 'action', 'adpresso_get_placement_row' );
						formData.append( 'post_id', placementId );
						formData.append( 'adpresso_nonce', adpressoApiSettings.nonce );

						const rowResponse = await fetch( adpressoApiSettings.ajax_url, {
							method:      'POST',
							body:        formData,
							credentials: 'same-origin'
						} );
						const rowResult = await rowResponse.json();

						if ( rowResult.success ) {
							document.querySelector( `#post-${placementId}` ).outerHTML = rowResult.data.html;
						}

					} else {
						// Fehlerbehandlung
						alert( 'Fehler beim Speichern des Placements.' );
					}
				}
			} );
		} );
	} );
} );
