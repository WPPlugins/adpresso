/**
 * AdPresso Admin Conditional Fields
 * =================================
 *
 * Controls the dynamic visibility of settings fields or metabox fields (with the non-react version)
 * based on the values of other (“parent”) fields.
 *
 * Required:
 * - Parent fields must be identifiable (e.g., via their ID or name).
 * - Dependent fields (or their wrappers) must have a `data-dependency-config` attribute
 *   with the JSON-encoded array of dependency definitions.
 * - The CSS class `adpresso-field-hidden-by-dependency` (or similar) for hiding.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;
	const dependentFields = []; // Save all fields with dependencies.
	const masterFieldIds = new Set(); // Set to save all IDs of all parent fields.

	// Selector for the wrappers of dependent fields.
	const DEPENDENT_FIELD_WRAPPER_SELECTOR = '.adpresso-field-wrapper[data-dependency-config]';
	const HIDING_CLASS = 'adpresso-field-hidden-by-dependency';

	/**
	 * Initialises the system by finding all dependent fields and their master fields.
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

				// Saves the element and its dependencies.
				dependentFields.push( {
					element:      wrapperElement, // The wrapper element to save/hide.
					dependencies: dependencies
				} );

				// Gather IDs of the master fields.
				dependencies.forEach( dep => {
					if ( dep.field_id ) {
						masterFieldIds.add( dep.field_id );
					}
				} );
			} catch ( e ) {
				if ( IS_DEBUG_MODE ) {
					console.error( 'AdPresso Conditional Fields: Error parsing dependency config', e, wrapperElement );
				}
			}
		} );

		// Adds event listeners for all master fields.
		masterFieldIds.forEach( fieldId => {
			const masterElement = document.getElementById( fieldId ) || document.querySelector( `[name*="[${fieldId}]"]` );

			if ( masterElement ) {
				// 'input' für text inputs, 'change' for selects, checkboxes, radios
				(masterElement.type === 'radio'
						? document.querySelectorAll( `input[name="${masterElement.name}"]` )
						: [masterElement]
				).forEach( el => {
					el.addEventListener( 'change', handleMasterFieldChange );
					if ( el.type === 'text' || el.type === 'textarea' || el.type === 'number' ) {
						el.addEventListener( 'input', handleMasterFieldChange );
					}
				} );
				// Check the initial status and show/hide dependent fields accordingly.
				// Should already be handled correctly from server side.
				// evaluateDependenciesForMaster(masterElement);
			} else {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Conditional Fields: Master field with ID/Namepart '${fieldId}' not found.` );
				}
			}
		} );

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Conditional Fields: Performing initial visibility check for all dependent fields.' );
		}
		dependentFields.forEach( dependent => {
			// Make sure the element is still in the DOM.
			if ( document.body.contains( dependent.element ) ) {
				updateDependentFieldVisibility( dependent.element, dependent.dependencies );
			}
		} );

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Conditional Fields: Initialized. Watching master fields:', Array.from( masterFieldIds ) );
		}
	}

	/**
	 * Event listener for a master field.
	 * Checks every dependent field and updates visibility accordingly.
	 */
	function handleMasterFieldChange( event ) {
		const changedMasterElement = event.target;
		const masterFieldId = getFieldIdFromElement( changedMasterElement );

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Conditional Fields: Master field '${masterFieldId}' changed. New value: '${getCurrentValue( changedMasterElement )}'` );
		}

		// Iterate through all dependent fields and check if they need to be shown/hidden.
		dependentFields.forEach( dependent => {
			const isAffected = dependent.dependencies.some( dep => dep.field_id === masterFieldId );
			if ( isAffected ) {
				updateDependentFieldVisibility( dependent.element, dependent.dependencies );
			}
		} );
	}

	/**
	 * Helper function to get the ID from a field.
	 */
	function getFieldIdFromElement( element ) {
		if ( element.id && !element.name?.includes( '[' ) ) {
			return element.id;
		} // Direct ID.
		if ( element.name ) {
			const match = element.name.match( /\[([^\]]+)\](?:\[\])?$/ ); // searches for [key] or [key][]
			if ( match && match[1] ) {
				return match[1];
			}
		}
		return element.id || element.name || null; // Fallback
	}

	/**
	 * Get the current value of a field.
	 */
	function getCurrentValue( element ) {
		if ( !element ) {
			return null;
		}

		switch ( element.type ) {
			case 'checkbox':
				return element.checked ? '1' : '0';
			case 'select-multiple':
				return Array.from( element.selectedOptions ).map( opt => opt.value );
			case 'radio':
				const checkedRadio = document.querySelector( `input[name="${element.name}"]:checked` );
				return checkedRadio ? checkedRadio.value : null;
			default:
				return element.value;
		}
	}

	/**
	 * Evaluates the visibility of a dependent field based on its dependencies.
	 */
	function shouldBeVisible( dependencies ) {
		for ( const dep of dependencies ) {
			const masterInputElement = document.getElementById( dep.field_id ) || document.querySelector( `[name*="[${dep.field_id}]"]` );

			if ( !masterInputElement ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Conditional Fields: Master input field '${dep.field_id}' for dependency check not found.` );
				}
				return false; // If Master-Input not there, dependency can't be fulfilled.
			}

			const actualValue = getCurrentValue( masterInputElement );
			const expectedValue = dep.value;
			const operator = dep.operator;
			let conditionMet = false;

			switch ( operator ) {
				case 'is':
					if ( Array.isArray( actualValue ) ) { // e.g. multiple select options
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
				case 'is_one_of':
					if ( Array.isArray( expectedValue ) ) {
						conditionMet = expectedValue.map( String ).includes( String( actualValue ) );
					}
					break;
				case 'is_not_one_of':
					if ( Array.isArray( expectedValue ) ) {
						conditionMet = !expectedValue.map( String ).includes( String( actualValue ) );
					}
					break;
				case 'is_checked':
					conditionMet = (String( actualValue ) === '1');
					break;
				case 'not_empty':
					conditionMet = actualValue !== null && actualValue !== '';
					break;
				case 'is_greater_than':
					conditionMet = parseFloat( actualValue ) > parseFloat( expectedValue );
					break;
				case 'is_smaller_than':
					conditionMet = parseFloat( actualValue ) < parseFloat( expectedValue );
					break;
				default:
					if ( IS_DEBUG_MODE ) {
						console.warn( `AdPresso Conditional Fields: Unknown operator '${operator}'` );
					}
					return true; // unknown Operator -> Show field.
			}

			if ( !conditionMet ) {
				return false; // One not fulfilled -> Field is hidden.
			}
		}
		return true; // All dependencies fulfilled -> Field is shown.
	}

	/**
	 * Updates the visibility of a dependent field based on its dependencies.
	 * Tries to find the wrapping <tr> element in the settings API table.
	 *
	 * @param {HTMLElement} dependentFieldInnerWrapper - The .adpresso-field-wrapper Element.
	 * @param {array} dependencies - The dependency definitions.
	 */
	function updateDependentFieldVisibility( dependentFieldInnerWrapper, dependencies ) {
		const tableRowElement = dependentFieldInnerWrapper.closest( 'tr' );

		if ( tableRowElement ) {
			if ( shouldBeVisible( dependencies ) ) {
				tableRowElement.classList.remove( HIDING_CLASS );
				tableRowElement.style.display = ''; // Set to default display.
				dependentFieldInnerWrapper.dispatchEvent( new CustomEvent( 'adpresso:fieldShown', {bubbles: true, detail: {element: tableRowElement}} ) );
			} else {
				tableRowElement.classList.add( HIDING_CLASS );
				tableRowElement.style.display = 'none'; // Hide.
				dependentFieldInnerWrapper.dispatchEvent( new CustomEvent( 'adpresso:fieldHidden', {bubbles: true, detail: {element: tableRowElement}} ) );
			}
		} else {
			// Fallback.
			if ( shouldBeVisible( dependencies ) ) {
				dependentFieldInnerWrapper.classList.remove( HIDING_CLASS );
				dependentFieldInnerWrapper.style.display = '';
				dependentFieldInnerWrapper.dispatchEvent( new CustomEvent( 'adpresso:fieldShown', {bubbles: true, detail: {element: dependentFieldInnerWrapper}} ) );
			} else {
				dependentFieldInnerWrapper.classList.add( HIDING_CLASS );
				dependentFieldInnerWrapper.style.display = 'none';
				dependentFieldInnerWrapper.dispatchEvent( new CustomEvent( 'adpresso:fieldHidden', {bubbles: true, detail: {element: dependentFieldInnerWrapper}} ) );
			}
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso Conditional Fields: Could not find parent <tr> for field. Hiding inner wrapper only.', dependentFieldInnerWrapper );
			}
		}
	}

	initializeConditionalFields();

} );
