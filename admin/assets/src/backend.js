/**
 * AdPresso Settings Form Control
 * Main handle for localisation.
 * ==============================
 *
 * Handles:
 * - settings accordions
 * - conditional settings fields
 * - button groups
 * - checkbox UI sync
 * - hierarchy toggle locking
 * - anchor highlighting
 * - last tab restore
 */

( function () {
	'use strict';

	const SELECTORS = {
		accordionTrigger: '.adpresso-accordion-trigger',
		accordionContent: 'table.form-table, .adpresso-accordion-content',
		accordionStop: '.adpresso-accordion-trigger, .adpresso-accordion-triggerer',
		accordionMarker: '.adpresso-accordion-content-marker',

		dependentFieldWrapper: '.adpresso-field-wrapper[data-dependency-config]',
		buttonGroupButton: '.adpresso-button-group__button',
		buttonGroupWrapper: '.adpresso-button-group-wrapper',
		buttonGroupInput: '.adpresso-button-group-input',

		checkboxInput: '.adpresso-checkbox-input',
		checkboxButton: '.adpresso-checkbox-button',

		hierarchyItem: '.adpresso-hierarchy-item',
		hierarchyChildren: '.adpresso-hierarchy-children',
		hierarchyToggle: '.adpresso-toggle-input[data-has-children="true"]',

		statusIndicator: '.adpresso-module-status-indicator',
		fieldInputs: 'input, select, textarea, button',
	};

	const CLASSES = {
		accordionOpen: 'is-open',
		accordionClosed: 'adpresso-accordion-closed',
		accordionContent: 'adpresso-accordion-content',
		fieldHidden: 'adpresso-field-hidden-by-dependency',
		highlight: 'setting-field-highlight',
		active: 'is-active',
		inactive: 'is-inactive',
		checked: 'is-checked',
		locked: 'is-locked',
	};

	const EVENTS = {
		fieldShown: 'adpresso:fieldShown',
		fieldHidden: 'adpresso:fieldHidden',
	};

	const SETTINGS = {
		highlightDelay: 100,
		highlightDuration: 3000,
		debugLevelThreshold: 2,
	};

	const state = {
		isDebugMode: false,
		dependentFields: [],
		masterFieldIds: new Set(),
	};

	/**
	 * Bootstrap
	 */
	document.addEventListener( 'DOMContentLoaded', init );
	setTimeout( processAnchorLink, SETTINGS.highlightDelay );

	function init() {
		state.isDebugMode = getDebugMode();

		restoreLastTab();

		initializeAccordions();
		initializeConditionalFields();
		initializeButtonGroups();
		initializeCheckboxUiSync();
		initializeHierarchyToggles();
	}

	/**
	 * Core helpers
	 */
	function getDebugMode() {
		return Number( window.adpressoData?.adpressoDebugActive ) >= SETTINGS.debugLevelThreshold;
	}

	function debugLog( ...args ) {
		if ( state.isDebugMode ) {
			console.log( ...args );
		}
	}

	function debugWarn( ...args ) {
		if ( state.isDebugMode ) {
			console.warn( ...args );
		}
	}

	function debugError( ...args ) {
		if ( state.isDebugMode ) {
			console.error( ...args );
		}
	}

	function qs( selector, context = document ) {
		return context.querySelector( selector );
	}

	function qsa( selector, context = document ) {
		return Array.from( context.querySelectorAll( selector ) );
	}

	function getFieldByIdOrName( fieldId ) {
		return document.getElementById( fieldId ) || document.querySelector( `[name*="[${fieldId}]"]` );
	}

	// The checkboxes of a checkbox_button_group (name "id[]" in metaboxes, "option[id][]" in settings).
	function getCheckboxGroupInputs( fieldId ) {
		return qsa( 'input.adpresso-checkbox-input[type="checkbox"]' ).filter(
			( input ) => input.name === `${fieldId}[]` || input.name.endsWith( `[${fieldId}][]` )
		);
	}

	// Checked keys of a checkbox group value: a key list or a legacy flags object.
	function getCheckedKeys( value ) {
		if ( Array.isArray( value ) ) {
			return value.map( String );
		}
		if ( value && typeof value === 'object' ) {
			return Object.keys( value ).filter( ( key ) => {
				const flag = value[ key ];
				return flag === true || flag === 1 || ( typeof flag === 'string' && [ '1', 'true', 'on' ].includes( flag.toLowerCase() ) );
			} );
		}
		return [];
	}

	function getFieldIdFromElement( element ) {
		if ( ! element ) {
			return null;
		}

		if ( element.id && ! element.name?.includes( '[' ) ) {
			return element.id;
		}

		if ( element.name ) {
			const match = element.name.match( /\[([^\]]+)\](?:\[\])?$/ ) || element.name.match( /^([^\[\]]+)\[\]$/ );
			if ( match?.[1] ) {
				return match[1];
			}
		}

		return element.id || element.name || null;
	}

	function getFieldValue( element ) {
		if ( ! element ) {
			return null;
		}

		switch ( element.type ) {
			case 'checkbox':
				return element.checked ? '1' : '0';

			case 'select-multiple':
				return Array.from( element.selectedOptions ).map( ( opt ) => opt.value );

			case 'radio': {
				const checkedRadio = document.querySelector( `input[name="${element.name}"]:checked` );
				return checkedRadio ? checkedRadio.value : null;
			}

			default:
				return element.value;
		}
	}

	function dispatchFieldVisibilityEvent( element, eventName, detailElement ) {
		element.dispatchEvent(
			new CustomEvent( eventName, {
				bubbles: true,
				detail: { element: detailElement },
			} )
		);
	}

	function setDisplayState( element, isVisible ) {
		element.style.display = isVisible ? '' : 'none';
	}

	/**
	 * Last tab restore
	 */
	function restoreLastTab() {
		const lastTab = sessionStorage.getItem( 'adpresso_last_tab' ) ?? false;

		if ( lastTab ) {
			window.AdPresso = window.AdPresso || {};
			window.AdPresso.last_tab = lastTab;
		}
	}

	/**
	 * Anchor highlighting
	 */
	function processAnchorLink() {
		const hash = window.location.hash;
		if ( ! hash ) {
			return;
		}

		const targetId = hash.substring( 1 );

		try {
			const targetField = document.getElementById( targetId );
			if ( ! targetField ) {
				return;
			}

			const targetRow = targetField.closest( 'tr' );
			if ( ! targetRow ) {
				return;
			}

			targetRow.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			targetRow.classList.add( CLASSES.highlight );

			window.setTimeout( () => {
				targetRow.classList.remove( CLASSES.highlight );
			}, SETTINGS.highlightDuration );
		} catch ( error ) {
			console.error( 'AdPresso Highlight: Error processing anchor link.', error );
		}
	}

	/**
	 * Accordions
	 */
	function initializeAccordions() {
		const triggers = qsa( SELECTORS.accordionTrigger );

		if ( ! triggers.length ) {
			debugWarn( 'AdPresso Accordion: Keine Sektionen (Trigger) gefunden.' );
			return;
		}

		triggers.forEach( ( triggerElement ) => {
			const contentElement = findAccordionContentElement( triggerElement );

			if ( ! contentElement ) {
				debugWarn( 'AdPresso Accordion: Konnte kein Inhalts-Element für Trigger finden:', triggerElement );
				return;
			}

			contentElement.classList.add( CLASSES.accordionContent );

			triggerElement.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				toggleAccordion( contentElement, triggerElement );
			} );

			const masterFieldId = triggerElement.dataset.controlledBy;
			if ( ! masterFieldId ) {
				openAccordion( contentElement, triggerElement );
				return;
			}

			const masterCheckbox = document.getElementById( masterFieldId );
			if ( ! masterCheckbox ) {
				debugWarn( `AdPresso Accordion: Master-Checkbox mit ID '${masterFieldId}' nicht gefunden.` );
				return;
			}

			setInitialAccordionVisibility( masterCheckbox, contentElement, triggerElement );
			updateAccordionFieldState( masterCheckbox, contentElement, triggerElement );

			masterCheckbox.addEventListener( 'change', () => {
				updateAccordionFieldState( masterCheckbox, contentElement, triggerElement );
			} );
		} );
	}

	function findAccordionContentElement( triggerElement ) {
		const contentTargetId = triggerElement.dataset.controlsContent;

		if ( contentTargetId ) {
			const target = document.getElementById( contentTargetId );
			if ( target ) {
				return target;
			}
		}

		let element = triggerElement.nextElementSibling;

		while ( element ) {
			if ( element.matches?.( SELECTORS.accordionMarker ) ) {
				return element.nextElementSibling || null;
			}

			if ( element.matches?.( SELECTORS.accordionContent ) ) {
				return element;
			}

			if ( element.matches?.( SELECTORS.accordionStop ) ) {
				break;
			}

			element = element.nextElementSibling;
		}

		return null;
	}

	function openAccordion( contentElement, triggerElement ) {
		if ( triggerElement.classList.contains( CLASSES.accordionOpen ) ) {
			return;
		}

		triggerElement.classList.add( CLASSES.accordionOpen );
		contentElement.classList.add( CLASSES.accordionOpen );
		contentElement.classList.remove( CLASSES.accordionClosed );
		contentElement.style.maxHeight = `${contentElement.scrollHeight}px`;
	}

	function closeAccordion( contentElement, triggerElement ) {
		if ( ! triggerElement.classList.contains( CLASSES.accordionOpen ) ) {
			return;
		}

		triggerElement.classList.remove( CLASSES.accordionOpen );
		contentElement.classList.remove( CLASSES.accordionOpen );
		contentElement.classList.add( CLASSES.accordionClosed );
		contentElement.style.maxHeight = '0px';
	}

	function toggleAccordion( contentElement, triggerElement ) {
		const isClosed = ! triggerElement.classList.contains( CLASSES.accordionOpen );

		if ( isClosed ) {
			openAccordion( contentElement, triggerElement );
			return;
		}

		closeAccordion( contentElement, triggerElement );
	}

	function setInitialAccordionVisibility( masterCheckbox, contentElement, triggerElement ) {
		if ( masterCheckbox.checked ) {
			openAccordion( contentElement, triggerElement );
			return;
		}

		closeAccordion( contentElement, triggerElement );
	}

	function updateAccordionFieldState( masterCheckbox, contentElement, triggerElement ) {
		const isActive = masterCheckbox.checked;
		const fields = qsa( SELECTORS.fieldInputs, contentElement );

		fields.forEach( ( field ) => {
			if ( field.id === masterCheckbox.id ) {
				return;
			}
			field.disabled = ! isActive;
		} );

		updateAccordionStatusIndicator( triggerElement, isActive );

		debugLog(
			`AdPresso Accordion: Sektion von '${masterCheckbox.id}' aktualisiert. Felder Aktiv: ${isActive}`
		);
	}

	function updateAccordionStatusIndicator( triggerElement, isActive ) {
		const statusIndicator = qs( SELECTORS.statusIndicator, triggerElement );
		if ( ! statusIndicator ) {
			return;
		}

		const activeText = wp.i18n?.__ ? wp.i18n.__( 'Active', 'adpresso' ) : 'Active';
		const inactiveText = wp.i18n?.__ ? wp.i18n.__( 'Inactive', 'adpresso' ) : 'Inactive';

		statusIndicator.textContent = isActive ? activeText : inactiveText;
		statusIndicator.className = `adpresso-module-status-indicator ${isActive ? CLASSES.active : CLASSES.inactive}`;
	}

	/**
	 * Conditional fields
	 */
	function initializeConditionalFields() {
		const elements = qsa( SELECTORS.dependentFieldWrapper );

		elements.forEach( ( wrapperElement ) => {
			const dependencies = parseDependencyConfig( wrapperElement );
			if ( ! dependencies ) {
				return;
			}

			state.dependentFields.push( {
				element: wrapperElement,
				dependencies,
			} );

			dependencies.forEach( ( dependency ) => {
				if ( dependency.field_id ) {
					state.masterFieldIds.add( dependency.field_id );
				}
			} );
		} );

		bindConditionalFieldMasterListeners();
		runInitialConditionalFieldVisibilityCheck();

		debugLog(
			'AdPresso Conditional Fields: Initialized. Watching master fields:',
			Array.from( state.masterFieldIds )
		);
	}

	function parseDependencyConfig( wrapperElement ) {
		try {
			const configString = wrapperElement.dataset.dependencyConfig;
			if ( ! configString ) {
				return null;
			}

			const dependencies = JSON.parse( configString );
			if ( ! Array.isArray( dependencies ) || dependencies.length === 0 ) {
				return null;
			}

			return dependencies;
		} catch ( error ) {
			debugError( 'AdPresso Conditional Fields: Error parsing dependency config', error, wrapperElement );
			return null;
		}
	}

	function bindConditionalFieldMasterListeners() {
		state.masterFieldIds.forEach( ( fieldId ) => {
			const groupInputs = getCheckboxGroupInputs( fieldId );
			if ( groupInputs.length ) {
				groupInputs.forEach( ( input ) => input.addEventListener( 'change', handleConditionalMasterFieldChange ) );
				return;
			}

			const masterElement = getFieldByIdOrName( fieldId );

			if ( ! masterElement ) {
				debugWarn( `AdPresso Conditional Fields: Master field with ID/Namepart '${fieldId}' not found.` );
				return;
			}

			const elementsToBind = masterElement.type === 'radio'
				? qsa( `input[name="${masterElement.name}"]` )
				: [ masterElement ];

			elementsToBind.forEach( ( element ) => {
				element.addEventListener( 'change', handleConditionalMasterFieldChange );

				if ( isLiveInputElement( element ) ) {
					element.addEventListener( 'input', handleConditionalMasterFieldChange );
				}
			} );
		} );
	}

	function isLiveInputElement( element ) {
		return [ 'text', 'textarea', 'number' ].includes( element.type );
	}

	function runInitialConditionalFieldVisibilityCheck() {
		debugLog( 'AdPresso Conditional Fields: Performing initial visibility check for all dependent fields.' );

		state.dependentFields.forEach( ( dependent ) => {
			if ( document.body.contains( dependent.element ) ) {
				updateDependentFieldVisibility( dependent.element, dependent.dependencies );
			}
		} );
	}

	function handleConditionalMasterFieldChange( event ) {
		const changedMasterElement = event.target;
		const masterFieldId = getFieldIdFromElement( changedMasterElement );

		debugLog(
			`AdPresso Conditional Fields: Master field '${masterFieldId}' changed. New value: '${getFieldValue( changedMasterElement )}'`
		);

		state.dependentFields.forEach( ( dependent ) => {
			const isAffected = dependent.dependencies.some( ( dependency ) => dependency.field_id === masterFieldId );
			if ( isAffected ) {
				updateDependentFieldVisibility( dependent.element, dependent.dependencies );
			}
		} );
	}

	function shouldDependentFieldBeVisible( dependencies ) {
		for ( const dependency of dependencies ) {
			const groupInputs = getCheckboxGroupInputs( dependency.field_id );
			const masterInputElement = groupInputs.length ? groupInputs[ 0 ] : getFieldByIdOrName( dependency.field_id );

			if ( ! masterInputElement ) {
				debugWarn(
					`AdPresso Conditional Fields: Master input field '${dependency.field_id}' for dependency check not found.`
				);
				return false;
			}

			const actualValue = groupInputs.length
				? groupInputs.filter( ( input ) => input.checked ).map( ( input ) => input.value )
				: getFieldValue( masterInputElement );
			const expectedValue = dependency.value;
			const operator = dependency.operator;

			if ( ! evaluateDependencyCondition( operator, actualValue, expectedValue ) ) {
				return false;
			}
		}

		return true;
	}

	function evaluateDependencyCondition( operator, actualValue, expectedValue ) {
		switch ( operator ) {
			case 'is':
				return Array.isArray( actualValue )
					? actualValue.includes( String( expectedValue ) )
					: String( actualValue ) === String( expectedValue );

			case 'is_not':
				return Array.isArray( actualValue )
					? ! actualValue.includes( String( expectedValue ) )
					: String( actualValue ) !== String( expectedValue );

			case 'is_one_of':
				return Array.isArray( expectedValue )
					? expectedValue.map( String ).includes( String( actualValue ) )
					: false;

			case 'is_not_one_of':
				return Array.isArray( expectedValue )
					? ! expectedValue.map( String ).includes( String( actualValue ) )
					: false;

			case 'is_checked':
				return String( actualValue ) === '1';

			case 'contains':
				return actualValue && typeof actualValue === 'object'
					? getCheckedKeys( actualValue ).includes( String( expectedValue ) )
					: String( actualValue ) === String( expectedValue );

			case 'not_empty':
				return actualValue !== null && actualValue !== '';

			case 'is_greater_than':
				return parseFloat( actualValue ) > parseFloat( expectedValue );

			case 'is_smaller_than':
				return parseFloat( actualValue ) < parseFloat( expectedValue );

			default:
				debugWarn( `AdPresso Conditional Fields: Unknown operator '${operator}'` );
				return true;
		}
	}

	function updateDependentFieldVisibility( dependentFieldInnerWrapper, dependencies ) {
		const shouldBeVisible = shouldDependentFieldBeVisible( dependencies );
		const tableRowElement = dependentFieldInnerWrapper.closest( 'tr' );

		if ( tableRowElement ) {
			tableRowElement.classList.toggle( CLASSES.fieldHidden, ! shouldBeVisible );
			setDisplayState( tableRowElement, shouldBeVisible );

			dispatchFieldVisibilityEvent(
				dependentFieldInnerWrapper,
				shouldBeVisible ? EVENTS.fieldShown : EVENTS.fieldHidden,
				tableRowElement
			);
			return;
		}

		dependentFieldInnerWrapper.classList.toggle( CLASSES.fieldHidden, ! shouldBeVisible );
		setDisplayState( dependentFieldInnerWrapper, shouldBeVisible );

		dispatchFieldVisibilityEvent(
			dependentFieldInnerWrapper,
			shouldBeVisible ? EVENTS.fieldShown : EVENTS.fieldHidden,
			dependentFieldInnerWrapper
		);

		debugWarn(
			'AdPresso Conditional Fields: Could not find parent <tr> for field. Hiding inner wrapper only.',
			dependentFieldInnerWrapper
		);
	}

	/**
	 * Button groups
	 */
	function initializeButtonGroups() {
		document.body.addEventListener( 'click', handleButtonGroupClick );
	}

	function handleButtonGroupClick( event ) {
		const button = event.target.closest( SELECTORS.buttonGroupButton );
		if ( ! button ) {
			return;
		}

		const wrapper = button.closest( SELECTORS.buttonGroupWrapper );
		if ( ! wrapper ) {
			return;
		}

		event.preventDefault();

		const newValue = button.dataset.value;
		const input = qs( SELECTORS.buttonGroupInput, wrapper );

		if ( input ) {
			input.value = newValue;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		qsa( SELECTORS.buttonGroupButton, wrapper ).forEach( ( siblingButton ) => {
			siblingButton.classList.remove( CLASSES.active );
			siblingButton.setAttribute( 'aria-pressed', 'false' );
		} );

		button.classList.add( CLASSES.active );
		button.setAttribute( 'aria-pressed', 'true' );
	}

	/**
	 * Checkbox UI sync
	 */
	function initializeCheckboxUiSync() {
		document.addEventListener( 'change', handleCheckboxUiSync );
	}

	function handleCheckboxUiSync( event ) {
		if ( ! event.target.classList.contains( 'adpresso-checkbox-input' ) ) {
			return;
		}

		const label = event.target.closest( SELECTORS.checkboxButton );
		if ( ! label ) {
			return;
		}

		label.classList.toggle( CLASSES.checked, event.target.checked );
	}

	/**
	 * Hierarchy toggles
	 */
	function initializeHierarchyToggles() {
		qsa( SELECTORS.hierarchyToggle ).forEach( updateHierarchyState );

		document.body.addEventListener( 'change', ( event ) => {
			if ( event.target.matches( SELECTORS.hierarchyToggle ) ) {
				updateHierarchyState( event.target );
			}
		} );
	}

	function updateHierarchyState( parentInput ) {
		const wrapper = parentInput.closest( SELECTORS.hierarchyItem );
		if ( ! wrapper ) {
			return;
		}

		const childrenContainer = qs( SELECTORS.hierarchyChildren, wrapper );
		if ( ! childrenContainer ) {
			return;
		}

		childrenContainer.classList.toggle( CLASSES.locked, ! parentInput.checked );
	}
}() );
