/**
 * AdPresso JavaScript Condition Evaluator
 * ====================================
 *
 * Evaluates conditions defined in JSON format for placements and items.
 * Contains a map of checkers for specific condition types.
 */

window.AdPresso = window.AdPresso || {};

(() => {
	const AdPresso = window.AdPresso = window.AdPresso || {};
	'use strict';

	const {
		adpressoDebugActive: debugActiveRaw,
		ajaxURL:             ajaxURL
	} = window.adpressoData || {};

	const adpressoDebugActive = Number( debugActiveRaw );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;
	const conditionCache = window.adpressoConditionCache || {};
	const SESSION_STORAGE_REFERRER_KEY = 'adpresso_initial_external_referrer';
	// Global condition cache for storing results of AJAX checks
	window.adpressoConditionCache = conditionCache;

	// Modules can register their own condition checkers here.
	AdPresso.jsConditionCheckers = AdPresso.jsConditionCheckers || {};

	storeInitialExternalReferrer();

	/**
	 * Derives the external referrer from document.referrer for the current page load only,
	 * without touching storage - '' if there is no referrer or it's internal.
	 */
	function getLiveExternalReferrer() {
		const referrer = document.referrer;
		if ( !referrer ) {
			return '';
		}
		try {
			const referrerHostname = new URL( referrer ).hostname;
			if ( referrerHostname !== window.location.hostname ) {
				return referrer;
			}
		} catch ( e ) {

		}
		return '';
	}

	/**
	 * Save the initial external referrer in sessionStorage. Gate on privacy consent.
	 */
	function storeInitialExternalReferrer() {
		// Reading sessionStorage throws where the browser denies storage (cookies blocked, sandboxed iframe).
		try {
			if ( sessionStorage.getItem( SESSION_STORAGE_REFERRER_KEY ) !== null ) {
				return;
			}
		} catch ( e ) {
			return;
		}
		writeReferrerWhenConsentAllows( getLiveExternalReferrer() );
	}

	/**
	 * document.referrer stays valid for the lifetime of the document, so it's safe to defer
	 * the actual storage write until a definitive consent decision is available.
	 */
	function writeReferrerWhenConsentAllows( externalReferrer ) {
		const isAllowedStatus = ( status ) => status === 'accepted' || status === 'partial' || status === 'not_needed';
		// Timeout rejections are re-evaluated by privacy-manager.js, not a decision (same sources it does not persist).
		const isDefinitiveRejection = ( details ) => details.status === 'rejected'
			&& ![ 'timeout', 'getEffectiveTimeout', 'tcf-init-timeout' ].includes( details.source );

		const privacyLoaded = AdPresso.privacy && typeof AdPresso.privacy.getCurrentConsentDetails === 'function';
		if ( !privacyLoaded && !window.adpressoData?.privacyConfig ) {
			sessionStorage.setItem( SESSION_STORAGE_REFERRER_KEY, externalReferrer ); // Privacy module inactive - nothing to gate on.
			return;
		}

		// Privacy module active but privacy-manager.js not loaded yet: pending, wait for its first state.
		const current = privacyLoaded ? AdPresso.privacy.getCurrentConsentDetails() : {status: 'unknown'};
		if ( isAllowedStatus( current.status ) ) {
			sessionStorage.setItem( SESSION_STORAGE_REFERRER_KEY, externalReferrer );
			return;
		}
		if ( isDefinitiveRejection( current ) ) {
			return; // Consent declined - do not store.
		}

		if ( AdPresso.events && typeof AdPresso.events.on === 'function' ) {
			const listener = ( event ) => {
				const details = event.detail || {};
				if ( !isAllowedStatus( details.status ) && !isDefinitiveRejection( details ) ) {
					return; // Still pending (unknown or a timeout), keep waiting.
				}
				AdPresso.events.off( 'adpresso:privacyStateChange', listener );
				if ( isAllowedStatus( details.status ) ) {
					sessionStorage.setItem( SESSION_STORAGE_REFERRER_KEY, externalReferrer );
				}
			};
			AdPresso.events.on( 'adpresso:privacyStateChange', listener );
		}
	}

	/**
	 * Performs a standardized AJAX request to check a condition.
	 * @param {string} action - The WordPress AJAX action to call.
	 * @param {object} params - Object with parameters for the AJAX request.
	 * @param {string} cacheKey - Cache key to store the result in session storage.
	 * @returns {Promise<boolean>} - Result of the condition check, true or false.
	 */
	async function performAjaxConditionCheck( action, params, cacheKey ) {
		// Check the cache first
		if ( typeof conditionCache[cacheKey] !== 'undefined' ) {
			if ( IS_DEBUG_MODE ) {
				console.log( `AdPresso AJAX Check: Returning cached result for key "${cacheKey}": ${conditionCache[cacheKey]}` );
			}
			return conditionCache[cacheKey];
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso AJAX Check: No cache. Performing request for action "${action}" with key "${cacheKey}".`, params );
		}

		const formData = new URLSearchParams();
		formData.append( 'action', action );

		for ( const key in params ) {
			if ( Object.hasOwnProperty.call( params, key ) ) {
				const paramValue = params[key];
				if ( Array.isArray( paramValue ) ) {
					paramValue.forEach( value => formData.append( `${key}[]`, value ) );
				} else {
					formData.append( key, paramValue );
				}
			}
		}

		try {
			const response = await fetch( ajaxURL, {
				method: 'POST',
				body:   formData
			} );

			if ( !response.ok ) {
				throw new Error( `Network response was not ok: ${response.statusText}` );
			}

			const data = await response.json();

			if ( data.success ) {
				const result = !!data.data.match;
				conditionCache[cacheKey] = result;
				return result;
			} else {
				throw new Error( data.data?.message || 'Unknown AJAX error from server' );
			}
		} catch ( error ) {
			if ( IS_DEBUG_MODE ) {
				console.error( `AdPresso AJAX Check: Request for action "${action}" failed.`, error );
			}
			// Fallback when AJAX fails: treat condition as not met (safe default).
			conditionCache[cacheKey] = false;
			return false;
		}
	}

	AdPresso.jsConditionCheckers.browser_language = function ( operator, selectedLangs, cache, placementId, itemId ) {
		if ( !Array.isArray( selectedLangs ) || selectedLangs.length === 0 ) {
			return true;
		}
		const browserLanguagesRaw = navigator.languages || [navigator.language || navigator.userLanguage];
		if ( !browserLanguagesRaw || browserLanguagesRaw.length === 0 ) {
			return true;
		}
		const browserLanguages = browserLanguagesRaw.map( lang => lang.toLowerCase().trim() );
		const matchFound = selectedLangs.some( selected =>
			browserLanguages.some( browser =>
				browser === selected.toLowerCase().trim() ||
				browser.startsWith( selected.toLowerCase().trim() + '-' )
			)
		);
		return (operator === 'is_not') ? !matchFound : matchFound;
	};

	/**
	 * Checks the user role of the current logged-in user in an asynchronous manner with an AJAX request.
	 * @param {string} operator - 'is' oder 'is_not'.
	 * @param {string[]} selectedRoles - Die im Backend ausgewählten Rollen-Slugs.
	 * @returns {Promise<boolean>} - Ein Promise, das zu true oder false resolved.
	 */
	AdPresso.jsConditionCheckers.user_role = async function ( operator, selectedRoles ) {
		if ( !Array.isArray( selectedRoles ) || selectedRoles.length === 0 ) {
			return true; // No user roles selected, condition is trivially true.
		}

		const cacheKey = `user_role_${operator}_${[...selectedRoles].sort().join('-')}`;
		const params = {
			operator:       operator,
			selected_roles: selectedRoles
		};

		return performAjaxConditionCheck( 'adpresso_check_user_role', params, cacheKey );
	};

	/**
	 * Checks the device type of the visitor (mobile vs. desktop).
	 * @param {string} operator - 'is' oder 'is_not'.
	 * @param {string} expectedDevice - Der erwartete Gerätetyp ('mobile' oder 'desktop').
	 * @returns {boolean} - True, wenn die Bedingung erfüllt ist.
	 */
	AdPresso.jsConditionCheckers.device = function ( operator, expectedDevice ) {

		/**
		 * Internal helper function to determine if the device is mobile.
		 * Uses a prioritized chain of checks for best accuracy.
		 * @returns {boolean}
		 */
		const isMobileDevice = (() => {
			if ( 'userAgentData' in navigator && typeof navigator.userAgentData.mobile !== 'undefined' ) {
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Device Check: Using navigator.userAgentData.mobile' );
				}
				return navigator.userAgentData.mobile;
			}

			// The primary input decides: a touchscreen laptop (any-pointer coarse, but a fine pointer that hovers) is a desktop.
			if ( window.matchMedia && window.matchMedia( '(pointer: coarse) and (hover: none)' ).matches ) {
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Device Check: Using window.matchMedia (pointer: coarse, hover: none)' );
				}
				return true;
			}

			const userAgent = navigator.userAgent || navigator.vendor || window.opera;
			if ( IS_DEBUG_MODE ) {
				console.log( 'AdPresso Device Check: Falling back to User Agent string check.' );
			}

			return (/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|rim)|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino|android|ipad|playbook|silk/i.test( userAgent ) || /1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i.test( userAgent.substr( 0, 4 ) ));
		})();

		let match = false;

		if ( expectedDevice === 'mobile' ) {
			match = isMobileDevice;
		} else if ( expectedDevice === 'desktop' ) {
			match = !isMobileDevice;
		}

		return (operator === 'is_not') ? !match : match;
	};

	AdPresso.jsConditionCheckers.referrer_url = function ( operator, valueToMatch, cache, placementId, itemId ) {
		// sessionStorage only gets written once consent allows it (see storeInitialExternalReferrer).
		// Without a stored value (no consent yet, or declined), fall back to a live, unstored check so the condition still works on the current page load
		const persisted     = sessionStorage.getItem( SESSION_STORAGE_REFERRER_KEY );
		const storedReferrer = persisted !== null ? persisted : getLiveExternalReferrer();
		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso referrer URL check. Stored Referrer: ' + storedReferrer );
		}
		if ( storedReferrer === null || storedReferrer === '' ) {
			return (operator === 'not_contains' || operator === 'not_equals' || operator === 'not_starts_with' || operator === 'not_ends_with' || operator === 'not_regex') ? (valueToMatch || '') !== '' : false;
		}
		const referrerForComparison = storedReferrer.toLowerCase();
		const needle = (valueToMatch || '').toLowerCase();
		let match = false;
		const operations = {
			contains:        () => referrerForComparison.includes( needle ),
			not_contains:    () => !referrerForComparison.includes( needle ),
			equals:          () => referrerForComparison === needle,
			not_equals:      () => referrerForComparison !== needle,
			starts_with:     () => referrerForComparison.startsWith( needle ),
			not_starts_with: () => !referrerForComparison.startsWith( needle ),
			ends_with:       () => referrerForComparison.endsWith( needle ),
			not_ends_with:   () => !referrerForComparison.endsWith( needle ),
			regex:           () => new RegExp( valueToMatch, 'i' ).test( storedReferrer ),
			not_regex:       () => !new RegExp( valueToMatch, 'i' ).test( storedReferrer )
		};
		try {
			if ( operations[operator] ) {
				match = operations[operator]();
			} else {
				if ( IS_DEBUG_MODE ) {

					console.warn( `AdPresso Condition Evaluator [P#${placementId}]: Unknown operator "${operator}" for referrer_url.` );
				}
				return false;
			}
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.error( `AdPresso Condition Evaluator [P#${placementId}]: Error in referrer_url (op: ${operator}, val: ${valueToMatch}):`, e );
			}
			return false;
		}
		return match;
	};

	/**
	 * Evaluates a single condition leaf node by calling the appropriate checker.
	 * @param {object} conditionNode - The condition object {type, operator, value}.
	 * @returns {Promise<boolean>}
	 */
	const evaluateSingleCondition = async ( conditionNode, placementId, itemId ) => {
		if ( !conditionNode || !conditionNode.type ) {
			return true; // Invalid node, don't block.
		}

		const {type: conditionId, operator = 'is', value} = conditionNode;

		// A backend condition PHP already evaluated for this page (ConditionEvaluator::resolve_tree()).
		if ( conditionId === '__resolved' ) {
			return value === true;
		}

		if ( typeof AdPresso.jsConditionCheckers[conditionId] === 'function' ) {
			try {
				const result = await AdPresso.jsConditionCheckers[conditionId]( operator, value, conditionCache, placementId, itemId );
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Condition Evaluator [P#${placementId}, I#${itemId || 'N/A'}]: Cond '${conditionId}' op '${operator}' -> ${result}` );
				}
				return result;
			} catch ( e ) {
				if ( IS_DEBUG_MODE ) {
					console.error( `AdPresso Condition Evaluator [P#${placementId}]: Error in checker for "${conditionId}":`, e );
				}
				return true; // Failsafe on error
			}
		}
		// An unknown JS checker means the condition was likely meant for the backend.
		// In the frontend context, we ignore it and let the ad pass this check.
		return true;
	};

	/**
	 * Evaluates all conditions within a single group.
	 * @param {object} groupNode - The group object {conditions}.
	 * @param {string} connector - 'AND' or 'OR', derived from the outer connector.
	 * @param placementId
	 * @param itemId
	 * @returns {Promise<boolean>}
	 */
	const evaluateGroup = async ( groupNode, connector, placementId, itemId ) => {
		if ( !groupNode || !Array.isArray( groupNode.conditions ) || groupNode.conditions.length === 0 ) {
			return true; // An empty group is considered true.
		}

		for ( const conditionNode of groupNode.conditions ) {
			const result = await evaluateSingleCondition( conditionNode, placementId, itemId );

			if ( connector === 'AND' && !result ) {
				return false; // For AND, the first false result is enough to fail the group.
			}
			if ( connector === 'OR' && result ) {
				return true; // For OR, the first true result is enough to pass the group.
			}
		}

		// If the loop completes:
		// For AND, it means all conditions were true.
		// For OR, it means no condition was true.
		return connector === 'AND';
	};

	/**
	 * Evaluates the entire "Mailchimp-style" condition tree.
	 * @param {string|null} conditionsJsonString - The JSON string of the tree.
	 * @param {number} placementId - ID of the placement for context.
	 * @param {number|null} itemId - ID of the item for context.
	 * @returns {Promise<boolean>} - True if all conditions are met.
	 */
	async function evaluateConditionsJS( conditionsJsonString, placementId, itemId = null ) {
		if ( !conditionsJsonString ) {
			return true;
		}

		let tree;
		try {
			tree = JSON.parse( conditionsJsonString );
			// Validate the new structure
			if ( !tree || typeof tree !== 'object' || !tree.outer_connector || !Array.isArray( tree.groups ) ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Condition Evaluator [P#${placementId}]: JSON is valid but has the wrong structure. Expected 'outer_connector' and 'groups'.`, tree );
				}
				return true; // Failsafe
			}
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.error( `AdPresso Condition Evaluator [P#${placementId}]: Failed to parse conditions JSON.`, e );
			}
			return true; // Failsafe
		}

		if ( tree.groups.length === 0 ) {
			return true; // No groups means no restrictions.
		}

		const outerConnector = tree.outer_connector.toUpperCase();
		// Inner connector is always the opposite of the outer one (see PHP
		// ConditionEvaluator) - any stored per-group value is ignored.
		const innerConnector = outerConnector === 'OR' ? 'AND' : 'OR';

		for ( const groupNode of tree.groups ) {
			const groupResult = await evaluateGroup( groupNode, innerConnector, placementId, itemId );

			if ( outerConnector === 'AND' && !groupResult ) {
				return false; // For AND, the first failed group fails everything.
			}
			if ( outerConnector === 'OR' && groupResult ) {
				return true; // For OR, the first passed group passes everything.
			}
		}

		return outerConnector === 'AND';
	}

	AdPresso.evaluateConditionsJS = evaluateConditionsJS;
	// Shared with the Pro checkers that need an uncached server answer (Logged-in Visitor).
	AdPresso.performAjaxConditionCheck = performAjaxConditionCheck;

})( window.AdPresso );
