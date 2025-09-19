/**
 * Handles the ads management on the AdPresso group edit page.
 * TODO: Needs rework after the UI/UX is clear.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const wrappers = document.querySelectorAll( '.adpresso-group-ads-wrapper' );

	wrappers.forEach( ( wrapper ) => {
		const adSelect = wrapper.querySelector( '.adpresso-ad-selector' );
		const weightSelect = wrapper.querySelector( '.adpresso-new-weight' );
		const addButton = wrapper.querySelector( '.adpresso-add-ad-to-group' );
		const tableBody = wrapper.querySelector( '.adpresso-group-ads-rows' );
		const namePrefix = wrapper.dataset.name;

		// Select2 init
		// if (window.jQuery && jQuery.fn.select2) {
		// 	jQuery(adSelect).select2({ width: '200px' });
		// }

		// Falls ein data-placeholder-Attribut vorhanden ist, kannst du diesen Wert nutzen:
		const adPlaceholder = adSelect.dataset.placeholder || '';

		new Choices( adSelect, {
			placeholder:      true,
			placeholderValue: adPlaceholder,
			removeItemButton: true,
			shouldSort:       false
			// Stelle über CSS sicher, dass die Breite z. B. 200px beträgt:
			// CSS: .adpresso-ad-selector.choices--single .choices__inner { width: 200px; }
		} );

		// Add ad row
		addButton.addEventListener( 'click', () => {
			const adId = adSelect.value;
			const adText = adSelect.options[adSelect.selectedIndex]?.text || '';
			const weight = weightSelect.value;

			if ( !adId || tableBody.querySelector( `input[value="${adId}"]` ) ) {
				return;
			}

			const row = document.createElement( 'tr' );
			row.innerHTML = `
				<td>
					${adText}
					<input type="hidden" name="${namePrefix}[${adId}][ad_id]" value="${adId}">
				</td>
				<td>
					<select name="${namePrefix}[${adId}][weight]" class="adpresso-weight-select">
						${Array.from( {length: 20}, ( _, i ) => {
				const val = i + 1;
				return `<option value="${val}" ${val == weight ? 'selected' : ''}>${val}</option>`;
			} ).join( '' )}
					</select>
				</td>
				<td><button type="button" class="button adpresso-remove-ad-row">x</button></td>
			`;

			tableBody.appendChild( row );
		} );

		// Remove ad row
		tableBody.addEventListener( 'click', ( e ) => {
			console.log(e.target.closest('button').classList);
			if ( e.target.classList.contains( 'adpresso-remove-ad-row' ) || e.target.closest('button').classList.contains('adpresso-remove-ad-row') ) {
				e.target.closest( 'tr' )?.remove();
			}
		} );
	} );

	const randomCheckbox = document.querySelector( '.adpresso-field-wrapper #random' );

	/**
	 * Aktualisiert die Anzeige für alle Gewichte in einer Tabelle (Weight vs. Percentage).
	 * @param {HTMLElement} wrapper - Der .adpresso-group-ads-wrapper der Tabelle.
	 * @param {boolean} isPercentageMode - Ob der Prozent-Modus aktiv ist.
	 */
	function updatePercentageView( wrapper, isPercentageMode ) {
		const weightHeader = wrapper.querySelector( 'thead th:nth-child(2)' ); // Die zweite Spaltenüberschrift
		const tableBody = wrapper.querySelector( '.adpresso-group-ads-rows' );
		const weightSelects = tableBody.querySelectorAll( '.adpresso-weight-select' );
		const percentageSpans = tableBody.querySelectorAll( '.adpresso-percentage-display' );

		if ( !weightHeader ) {
			return;
		}

		if ( isPercentageMode ) {
			// Modus: Prozentual
			weightHeader.textContent = 'Percentage';

			// 1. Gesamtsumme aller Gewichte berechnen
			let totalWeight = 0;
			weightSelects.forEach( select => {
				totalWeight += parseInt( select.value, 10 );
			} );

			// 2. Prozentanteil für jede Zeile berechnen und anzeigen
			weightSelects.forEach( select => {
				const weight = parseInt( select.value, 10 );
				const percentage = totalWeight > 0 ? Math.round( (weight / totalWeight) * 100 ) : 0;

				// Finde oder erstelle das Span-Element für die Prozentanzeige
				let percentageSpan = select.nextElementSibling;
				if ( !percentageSpan || !percentageSpan.classList.contains( 'adpresso-percentage-display' ) ) {
					percentageSpan = document.createElement( 'span' );
					percentageSpan.className = 'adpresso-percentage-display';
					// Füge das Span nach dem Select-Element ein
					select.parentNode.insertBefore( percentageSpan, select.nextSibling );
				}

				percentageSpan.textContent = `(${percentage}%)`;
			} );

		} else {
			// Modus: Absolut (Standard)
			weightHeader.textContent = 'Weight';
			// Entferne alle Prozentanzeigen
			percentageSpans.forEach( span => span.remove() );
		}
	}

	// --- Event Listeners ---

	if ( randomCheckbox ) {
		// Listener für die Haupt-Checkbox
		randomCheckbox.addEventListener( 'change', ( e ) => {
			const isChecked = e.target.checked;
			document.querySelectorAll( '.adpresso-group-ads-wrapper' ).forEach( wrapper => {
				updatePercentageView( wrapper, isChecked );
			} );
		} );

		// Event Listener für Änderungen an den Gewichten in den Tabellen
		// Wir fügen dies zu jedem Wrapper hinzu.
		document.querySelectorAll( '.adpresso-group-ads-wrapper' ).forEach( wrapper => {
			const tableBody = wrapper.querySelector( '.adpresso-group-ads-rows' );
			if ( tableBody ) {
				tableBody.addEventListener( 'change', ( e ) => {
					// Prüfen, ob ein Gewichts-Select geändert wurde UND der Prozent-Modus aktiv ist
					if ( e.target.classList.contains( 'adpresso-weight-select' ) && randomCheckbox.checked ) {
						updatePercentageView( wrapper, true );
					}
				} );
			}
		} );

		// Initialen Zustand beim Laden der Seite setzen
		document.querySelectorAll( '.adpresso-group-ads-wrapper' ).forEach( wrapper => {
			updatePercentageView( wrapper, randomCheckbox.checked );
		} );
	}

	const tooltipTriggers = document.querySelectorAll( '.adpresso-groups-show-conditions' );

	// TODO: Show tooltip correctly.
	tooltipTriggers.forEach( trigger => {
		trigger.addEventListener( 'click', () => {
			// 1. Gehe zum nächsten Element, dem ".tooltip-container"
			const tooltipContainer = trigger.nextElementSibling;
			console.log( tooltipContainer );

			if ( tooltipContainer && tooltipContainer.classList.contains( 'tooltip-container' ) ) {
				// 2. Finde den ".tooltip-content" INNERHALB des Containers
				const tooltip = tooltipContainer.querySelector( '.tooltip-content' );
				console.log( tooltip );

				if ( tooltip ) {
					console.log( 'hier irgendwie nicht' );
					// 3. Schalte die Klasse wie gewohnt um
					tooltip.classList.toggle( 'is-visible' );
				}
			}
		} );
	} );

	// Closes the tooltip against clicking outside.
	window.addEventListener( 'click', ( e ) => {
		if ( !e.target.closest( '.adpresso-groups-show-conditions' ) ) {
			document.querySelectorAll( '.tooltip-content.is-visible' ).forEach( tooltip => {
				tooltip.classList.remove( 'is-visible' );
			} );
		}
	} );
} );
