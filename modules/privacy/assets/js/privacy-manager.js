/**
 * AdPresso Privacy Manager
 *
 */

window.AdPresso = window.AdPresso || {};

(function ( AdPresso ) {
	'use_strict';
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	if ( !AdPresso.events ) {
		if ( IS_DEBUG_MODE ) {
			console.error( 'AdPresso Privacy Manager: AdPresso.events (Event Bus) is not available. Privacy module cannot function.' );
		}
		return;
	}

	const SESSION_CACHE_KEY = 'adpresso_privacy_consent_details';

	const privacyConfig = {
		consent_method:            'automatic',
		tcf_purposes_personalized: [1, 3, 4],
		tcf_purposes_npa:          [1, 2, 7, 9, 10],
		tcf_npa_allow_legitimate_interest: false,
		cookie_name:               'cookie_consent',
		cookie_value_accepted:     'accepted',
		cookie_value_partial:      'partial',
		allow_npa_fallback:        false,
		rcb_marketing_service_ids: [],
		pixelmate_marketing_service_ids: [],
		consent_timeout:           5000, // Timeout for getEffectiveConsentDetails
		tcf_init_timeout:          3000, // shorter Timeout for the initial TCF API reply
		...(window.adpressoData?.privacyConfig || {})
	};

	let currentConsentDetails = {
		status:    'unknown',
		renderNPA: false,
		source:    'initial',
		reason:    'Awaiting initialization',
		tcfData:   null
	};

	// Consent per banner service (Pro "CMP Service ID"): the checker answers true/false, or null if the banner can't tell.
	let serviceChecker = null;
	const trackedServices = new Set();

	const debugFlags = {
		cookieCheckStarted:   false,
		cookieNotFound:       false,
		noPluginDetected:     false,
		lateWatcherStarted:   false
	};

	/**
	 * One tcfData shape for the dispatched and the cached state; strips CMP internals (often huge or circular).
	 *
	 * @param {object|null} tcData
	 * @returns {object|null}
	 */
	function normalizeTcfData( tcData ) {
		if ( !tcData || typeof tcData !== 'object' ) {
			return null;
		}
		const copy = ( map ) => ( map && typeof map === 'object' ? {...map} : {} );
		const data = {
			eventStatus: tcData.eventStatus ?? null,
			gdprApplies: typeof tcData.gdprApplies === 'boolean' ? tcData.gdprApplies : null,
			purpose:     { consents: copy( tcData.purpose?.consents ), legitimateInterests: copy( tcData.purpose?.legitimateInterests ) },
			vendor:      { consents: copy( tcData.vendor?.consents ), legitimateInterests: copy( tcData.vendor?.legitimateInterests ) }
		};
		if ( typeof tcData.tcString === 'string' ) {
			data.tcString = tcData.tcString;
		}
		return data;
	}

	/**
	 * Update the internal consent state and fire an event.
	 * Write to sessionStorage only for definitive states or 'unknown'.
	 * A 'timeout' from getEffectiveConsentDetails should NOT overwrite sessionStorage if a better state (e.g. from TCF or Cookie) is already present.
	 */
	function updateConsentState( newStatus, source, reason = '', tcfSpecificData = null, allowNPA = false ) {
		const oldStatus = currentConsentDetails.status;
		const oldSource = currentConsentDetails.source;
		currentConsentDetails = {status: newStatus, renderNPA: allowNPA, source: source, reason: reason, tcfData: normalizeTcfData( tcfSpecificData ), services: readServices()};

		const isDefinitiveUserOrCMPDecision =
			newStatus === 'accepted' ||
			newStatus === 'partial' ||
			newStatus === 'not_needed' ||
			(newStatus === 'rejected' && (source === 'tcf' || source === 'cookie' || source.startsWith( 'plugin' ) || source === 'tcf-init-timeout')); // Explizite Rejects

		if ( isDefinitiveUserOrCMPDecision || newStatus === 'unknown' ) {
			try {
				// tcfData is already normalized, so the cache holds the same shape as the event.
				sessionStorage.setItem( SESSION_CACHE_KEY, JSON.stringify( currentConsentDetails ) );
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Privacy: Definitive state '${newStatus}' (source: ${source}) written to sessionStorage.` );
				}
			} catch ( e ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Privacy: Could not write to sessionStorage.', e );
				}
			}
		} else if ( IS_DEBUG_MODE && newStatus === 'rejected' && (source === 'timeout' || source === 'getEffectiveTimeout') ) {
			// 'timeout' is the timeout from getEffectiveConsentDetails
			console.log( `AdPresso Privacy: Temporary "timeout" rejection (source: ${source}) not persisted in sessionStorage to allow re-check on next page/interaction.` );
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Privacy: State changed from '${oldStatus}' (source: ${oldSource}) to '${newStatus}' (Source: ${source}). Reason: ${reason}`, currentConsentDetails );
		}
		AdPresso.events.dispatch( 'adpresso:privacyStateChange', {...currentConsentDetails} );
	}

	/**
	 * The checker's answer for one service: true, false, or null (no checker, or the banner can't tell).
	 *
	 * @param {string} serviceId
	 * @returns {boolean|null}
	 */
	function serviceStatus( serviceId ) {
		if ( typeof serviceChecker !== 'function' ) {
			return null;
		}
		try {
			const answer = serviceChecker( serviceId );
			return answer === true || answer === false ? answer : null;
		} catch ( e ) {
			return false;
		}
	}

	/**
	 * Snapshot of the services items asked for, so a state change can tell that one of them changed.
	 *
	 * @returns {Object<string, boolean|null>}
	 */
	function readServices() {
		const services = {};
		trackedServices.forEach( ( id ) => {
			services[ id ] = serviceStatus( id );
		} );
		return services;
	}

	/**
	 * Re-reads the tracked services; announces the state again if one changed (the page-wide status may not).
	 */
	function refreshServices() {
		if ( trackedServices.size === 0 ) {
			return;
		}
		const services = readServices();
		if ( JSON.stringify( services ) === JSON.stringify( currentConsentDetails.services || {} ) ) {
			return;
		}
		currentConsentDetails = {...currentConsentDetails, services};
		AdPresso.events.dispatch( 'adpresso:privacyStateChange', {...currentConsentDetails} );
	}

	/**
	 * Consent for one item: an ad bound to a banner service follows that service alone, the rest the page-wide state.
	 * A banner that can't answer per service leaves the page-wide state in charge.
	 *
	 * @param {object} details State as dispatched (carries the services snapshot).
	 * @param {object|null} itemConfig
	 * @returns {object}
	 */
	function forItem( details, itemConfig ) {
		const serviceId = itemConfig?.privacy_custom_service_id;
		if ( !details || !serviceId || details.status === 'not_needed' ) {
			return details;
		}
		if ( !trackedServices.has( serviceId ) ) {
			trackedServices.add( serviceId );
		}
		const known = details.services && Object.prototype.hasOwnProperty.call( details.services, serviceId );
		const answer = known ? details.services[ serviceId ] : serviceStatus( serviceId );
		if ( answer === null || answer === undefined ) {
			return details;
		}
		return {
			...details,
			status:    answer ? 'accepted' : 'rejected',
			renderNPA: false,
			source:    'service',
			reason:    `Service "${serviceId}": ${answer ? 'consent given' : 'no consent'}.`
		};
	}

	let tcfLocatorProxy = null;

	/**
	 * The CMP's __tcfapi, else a postMessage proxy to a __tcfapiLocator frame (CMP in this or a parent window).
	 *
	 * @returns {Function|null}
	 */
	function getTcfApi() {
		if ( typeof window.__tcfapi === 'function' ) {
			return window.__tcfapi;
		}
		if ( !tcfLocatorProxy ) {
			const cmpWindow = findTcfLocatorWindow();
			if ( cmpWindow ) {
				tcfLocatorProxy = createTcfLocatorProxy( cmpWindow );
			}
		}
		return tcfLocatorProxy;
	}

	/**
	 * Walks up to the top window looking for the TCF locator frame, as the TCF spec describes.
	 *
	 * @returns {Window|null} The window that holds the locator frame.
	 */
	function findTcfLocatorWindow() {
		let frame = window;
		while ( frame ) {
			try {
				if ( frame.frames['__tcfapiLocator'] || frame.document.querySelector( 'iframe[name="__tcfapiLocator"]' ) ) {
					return frame;
				}
			} catch ( e ) {
				// Cross-origin: named frame access may still have worked above; nothing else to read.
			}
			if ( frame === window.top ) {
				break;
			}
			frame = frame.parent;
		}
		return null;
	}

	/**
	 * Standard TCF postMessage proxy: posts __tcfapiCall, routes __tcfapiReturn back to the callback.
	 *
	 * @param {Window} cmpWindow
	 * @returns {Function} __tcfapi-compatible function.
	 */
	function createTcfLocatorProxy( cmpWindow ) {
		const calls = {};
		let callCount = 0;

		window.addEventListener( 'message', ( event ) => {
			let data = event.data;
			if ( typeof data === 'string' ) {
				try { data = JSON.parse( data ); } catch ( e ) { return; }
			}
			const payload = data && data.__tcfapiReturn;
			const call = payload && calls[payload.callId];
			if ( !call ) {
				return;
			}
			if ( call.persistent ) {
				call.listenerId = payload.returnValue?.listenerId ?? call.listenerId;
			} else {
				delete calls[payload.callId];
			}
			call.callback( payload.returnValue, payload.success );
		} );

		return ( command, version, callback, parameter ) => {
			const callId = `adpresso-tcf-${++callCount}`;
			if ( command === 'removeEventListener' ) {
				// The event listener's own call answers repeatedly; drop it here.
				Object.keys( calls ).forEach( ( id ) => {
					if ( calls[id].persistent && calls[id].listenerId === parameter ) {
						delete calls[id];
					}
				} );
			}
			if ( typeof callback === 'function' ) {
				calls[callId] = {callback, persistent: command === 'addEventListener', listenerId: null};
			}
			cmpWindow.postMessage( {__tcfapiCall: {command, parameter, version, callId}}, '*' );
		};
	}

	/**
	 * Polls for a CMP loaded async/deferred (__tcfapi or the locator frame), up to tcf_init_timeout.
	 */
	function waitForTcfApi( onFound, onGiveUp ) {
		const interval = 100;
		let remaining = Math.ceil( privacyConfig.tcf_init_timeout / interval );
		const timer = setInterval( () => {
			if ( getTcfApi() ) {
				clearInterval( timer );
				onFound();
			} else if ( --remaining <= 0 ) {
				clearInterval( timer );
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (TCF): No TCF API appeared in time.' );
				}
				onGiveUp();
			}
		}, interval );
	}

	let tcfListening = false;
	let tcfListenerId = null;
	let tcfListenerRemoved = false;
	// The CMP's last answer and our handler, so a re-initialization can evaluate it again (no second listener).
	let lastTcfAnswer = null;
	let tcfAnswerHandler = null;

	/**
	 * Stops listening for TCF events; only once a final answer arrived.
	 */
	function removeTcfListener() {
		tcfListenerRemoved = true;
		const tcfApi = getTcfApi();
		if ( tcfApi && tcfListenerId !== null ) {
			try { tcfApi( 'removeEventListener', 2, () => {}, tcfListenerId ); } catch ( e ) {}
		}
	}

	/**
	 * Checks TCF API.
	 * @returns {boolean} True, if TCF API check was performed.
	 */
	function checkTCFAPI() {
		const tcfApi = getTcfApi();
		if ( !tcfApi ) {
			if ( IS_DEBUG_MODE ) {
				console.log( 'AdPresso Privacy (TCF): __tcfapi not found.' );
			}
			if ( privacyConfig.consent_method === 'tcf' ) {
				updateConsentState( 'unknown', 'tcf-api-missing', 'TCF API function (__tcfapi) not found.' );
			}
			return false;
		}
		if ( tcfListening ) {
			// Re-initialized (e.g. initialize( true )): a cached positive state was reset to unknown, so evaluate the last answer again.
			if ( tcfAnswerHandler && lastTcfAnswer ) {
				tcfAnswerHandler( lastTcfAnswer[0], lastTcfAnswer[1], true );
			}
			return true;
		}
		tcfListening = true;

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Privacy (TCF): Adding TCF API event listener.' );
		}
		let tcfListenerHasFiredRelevantEvent = false;

		const tcfApiListenerCallback = ( tcData, success, replay = false ) => {
			if ( tcfListenerRemoved && !replay ) {
				return;
			}
			if ( !replay ) {
				lastTcfAnswer = [ tcData, success ];
			}
			if ( tcfListenerId === null && tcData && tcData.listenerId !== undefined && tcData.listenerId !== null ) {
				tcfListenerId = tcData.listenerId;
			}
			if ( !success ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Privacy (TCF): API event listener callback failed (success=false).' );
				}
				// Only if TCF was explicitly chosen as method or in automatic mode with initial unknown state.
				if ( (privacyConfig.consent_method === 'tcf' || privacyConfig.consent_method === 'automatic') &&
					(currentConsentDetails.status === 'unknown' && currentConsentDetails.source === 'initial') ) {
					updateConsentState( 'unknown', 'tcf-listener-fail', 'TCF API event listener callback reported failure.' );
				}
				return;
			}

			if ( tcData.eventStatus === 'tcloaded' || tcData.eventStatus === 'useractioncomplete' || tcData.eventStatus === null ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Privacy (TCF): Received tcData (Event: ${tcData.eventStatus})`, tcData );
				}

				if ( typeof tcData.gdprApplies === 'boolean' && !tcData.gdprApplies ) {
					tcfListenerHasFiredRelevantEvent = true; // Received a relevant, resolvable event.
					updateConsentState( 'not_needed', 'tcf', 'GDPR does not apply per TCF.', tcData );
					// In this case we can stop listening.
					removeTcfListener();
					return;
				}

				if ( tcData.cmpStatus === 'error' || tcData.isServiceSpecific === false ) {
					if ( IS_DEBUG_MODE ) {
						console.warn( 'AdPresso Privacy (TCF): Ignoring tcData - CMP error status or non-service-specific (globally scoped) string.', tcData );
					}
					return;
				}

				tcfListenerHasFiredRelevantEvent = true; // Received a relevant, resolvable event.

				const purposesPersonalized = privacyConfig.tcf_purposes_personalized;
				const purposesNPA = privacyConfig.tcf_purposes_npa;

				let hasAllPersonalizedPurposes = purposesPersonalized.every( p => tcData.purpose?.consents?.[p] === true );
				// Purpose 1 (device storage) has no legitimate-interest basis under TCF and always requires actual consent.
				// Purposes 2/7/9/10 optionally accept legitimate interest too, per tcf_npa_allow_legitimate_interest.
				let hasAllNPAPurposes = purposesNPA.every( p => {
					if ( tcData.purpose?.consents?.[p] === true ) {
						return true;
					}
					if ( p === 1 || !privacyConfig.tcf_npa_allow_legitimate_interest ) {
						return false;
					}
					return tcData.purpose?.legitimateInterests?.[p] === true;
				} );

				if ( hasAllPersonalizedPurposes ) {
					updateConsentState( 'accepted', 'tcf', 'TCF: All required purposes consented.', tcData );
				} else if ( hasAllNPAPurposes && privacyConfig.allow_npa_fallback ) {
					updateConsentState( 'partial', 'tcf', 'TCF: Partial consent for NPA ads.', tcData, true );
				} else {
					updateConsentState( 'rejected', 'tcf', 'TCF: Required purposes not consented.', tcData );
				}
			}
		};

		tcfAnswerHandler = tcfApiListenerCallback;
		tcfApi( 'addEventListener', 2, ( tcData, success ) => tcfApiListenerCallback( tcData, success ) );

		// Timeout for the TCF API to ensure we don't wait indefinitely.
		setTimeout( () => {
			if ( !tcfListenerHasFiredRelevantEvent && currentConsentDetails.status === 'unknown' ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Privacy (TCF): Timeout waiting for TCF tcloaded/useractioncomplete. Assuming API not fully ready or no consent.' );
				}

				if ( privacyConfig.consent_method === 'tcf' ) {
					updateConsentState( 'rejected', 'tcf-init-timeout', 'TCF API did not provide consent status in time.' );
				}
				// The listener stays: a consent given after the timeout must still arrive.
			}
		}, privacyConfig.tcf_init_timeout );

		return true;
	}

	/**
	 * Checks Cookie Consent.
	 * @returns {boolean} True, if cookie consent check was performed.
	 */
	function checkCookieConsent() {
		// Important: only call updateConsentState if this check "wins"
		const cookieName = privacyConfig.cookie_name;
		if ( IS_DEBUG_MODE && !debugFlags.cookieCheckStarted ) {
			console.log( `AdPresso Privacy (Cookie): Starting check. Cookie: "${cookieName}", Accepted: "${privacyConfig.cookie_value_accepted}", Partial: "${privacyConfig.cookie_value_partial}"` );
			debugFlags.cookieCheckStarted = true;
		}
		if ( !cookieName ) {
			return false;
		}

		const cookies = document.cookie.split( ';' );
		let cookieFoundValue = null;
		for ( let c of cookies ) {
			c = c.trim();
			if ( c.startsWith( cookieName + '=' ) ) {
				try { cookieFoundValue = decodeURIComponent( c.substring( cookieName.length + 1 ) ); } catch ( e ) { cookieFoundValue = c.substring( cookieName.length + 1 ); }
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Privacy (Cookie): Found "${cookieName}", value: "${cookieFoundValue}"` );
				}
				break;
			}
		}

		if ( cookieFoundValue === null ) {
			if ( IS_DEBUG_MODE && !debugFlags.cookieNotFound ) {
				console.log( `AdPresso Privacy (Cookie): Cookie "${cookieName}" not found.` );
				debugFlags.cookieNotFound = true;
			}
			if ( currentConsentDetails.status === 'unknown' || currentConsentDetails.source === 'initial' ) {
				updateConsentState( 'unknown', 'cookie-not-found', `Cookie "${cookieName}" not found.` );
			}
		} else if ( cookieFoundValue === privacyConfig.cookie_value_accepted ) {
			updateConsentState( 'accepted', 'cookie', `Cookie "${cookieName}" has accepted value.` );
		} else if ( privacyConfig.cookie_value_partial && cookieFoundValue === privacyConfig.cookie_value_partial && privacyConfig.allow_npa_fallback ) {
			updateConsentState( 'partial', 'cookie', `Cookie "${cookieName}" has partial/NPA value.`, null, true );
		} else {
			if ( currentConsentDetails.status === 'unknown' || currentConsentDetails.source === 'cookie' || currentConsentDetails.source === 'initial' || currentConsentDetails.source === 'cookie-not-found' ) {
				updateConsentState( 'rejected', 'cookie', `Cookie "${cookieName}" value "${cookieFoundValue}" not recognized.` );
			}
		}
		return true;
	}

	/**
	 * A registry of checker functions for different plugins.
	 * Each checker should return true if it found its plugin and set a state, and false otherwise.
	 *
	 * @returns {boolean}
	 */
	function checkPluginConsent() {
		const pluginCheckers = {
			borlabs:              () => {
				// Borlabs Cookie 3: Consents.hasConsentForServiceGroup(); older versions: checkConsent().
				const borlabs = window.BorlabsCookie;
				const hasGroupApi = typeof borlabs?.Consents?.hasConsentForServiceGroup === 'function';
				if ( !hasGroupApi && typeof borlabs?.checkConsent !== 'function' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Borlabs Cookie detected.' );
				}
				if ( hasGroupApi ? borlabs.Consents.hasConsentForServiceGroup( 'marketing' ) : borlabs.checkConsent( 'marketing' ) ) {
					updateConsentState( 'accepted', 'plugin-borlabs', 'Borlabs: "marketing" consent given.' );
				} else {
					updateConsentState( 'rejected', 'plugin-borlabs', 'Borlabs: No required consent given.' );
				}
				return true;
			},
			complianz:            () => {
				if ( typeof window.cmplz_has_consent === 'function' || typeof window.cmplz_get_consent_type === 'function' || typeof window.complianz !== 'undefined' ) {
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy (Plugin): Complianz detected.' );
					}
					let hasMarketing;
					if ( typeof window.cmplz_has_consent === 'function' ) {
						hasMarketing = !!window.cmplz_has_consent( 'marketing' );
					} else {
						// Without the API: the category cookie, e.g. cmplz_marketing=allow.
						const cookieName = `${window.complianz?.prefix || 'cmplz_'}marketing`.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
						const match = document.cookie.match( new RegExp( `(?:^|;)\\s*${cookieName}\\s*=\\s*([^;]+)` ) );
						hasMarketing = !!match && match[1] === 'allow';
					}
					if ( hasMarketing ) {
						updateConsentState( 'accepted', 'plugin-complianz', 'Complianz: "marketing" consent given.' );
					} else {
						updateConsentState( 'rejected', 'plugin-complianz', 'Complianz: No "marketing" consent.' );
					}
					return true;
				}
				return false;
			},
			cookiebot:            () => {
				if ( typeof window.Cookiebot === 'undefined' || typeof window.Cookiebot.consented === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Cookiebot detected.' );
				}
				if ( window.Cookiebot.consented ) {
					if ( window.Cookiebot.consent.marketing ) {
						updateConsentState( 'accepted', 'plugin-cookiebot', 'Cookiebot: Marketing consent is true.' );
					} else {
						updateConsentState( 'rejected', 'plugin-cookiebot', 'Cookiebot: No required consent category is true.' );
					}
				} else {
					updateConsentState( 'rejected', 'plugin-cookiebot', 'Cookiebot: User has not consented.' );
				}
				return true;
			},
			cookieYes:            () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*cookieyes-consent\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): CookieYes detected.' );
				}
				if ( cookieValue.includes( 'consent:yes' ) && cookieValue.includes( 'advertisement:yes' ) ) {
					updateConsentState( 'accepted', 'plugin-cookieyes', 'CookieYes: Advertisement consent found.' );
				} else {
					updateConsentState( 'rejected', 'plugin-cookieyes', 'CookieYes: No advertisement consent found.' );
				}
				return true;
			},
			cookieFirst:          () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*cookiefirst-consent\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): CookieFirst detected.' );
				}
				// The value is URL encoded JSON, we check if it contains the string for advertising accepted
				if ( decodeURIComponent( cookieValue ).includes( '"advertising":true' ) ) {
					updateConsentState( 'accepted', 'plugin-cookiefirst', 'CookieFirst: Advertising consent found.' );
				} else {
					updateConsentState( 'rejected', 'plugin-cookiefirst', 'CookieFirst: No advertising consent found.' );
				}
				return true;
			},
			cookieNotice:         () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*cookie_notice_accepted\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Cookie Notice detected.' );
				}
				if ( cookieValue === 'true' ) {
					updateConsentState( 'accepted', 'plugin-cookienotice', 'Cookie Notice: Consent is true.' );
				} else {
					updateConsentState( 'rejected', 'plugin-cookienotice', 'Cookie Notice: Consent is not true.' );
				}
				return true;
			},
			cookiePro:            () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*OptanonConsent\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): CookiePro (Optanon) detected.' );
				}
				// URL-encoded query string, e.g. "...&groups=C0001%3A1%2CC0004%3A1&..."; C0004 (legacy: 4) is "Targeting Cookies".
				let decoded = cookieValue;
				if ( !/(^|&)groups=/.test( decoded ) ) {
					try { decoded = decodeURIComponent( decoded ); } catch ( e ) {}
				}
				const groups = ( new URLSearchParams( decoded ).get( 'groups' ) || '' ).split( ',' ).map( g => g.trim() );
				if ( groups.some( g => /^C?0*4:1$/.test( g ) ) ) {
					updateConsentState( 'accepted', 'plugin-cookiepro', 'CookiePro: Targeting Cookies (group 4) enabled.' );
				} else {
					updateConsentState( 'rejected', 'plugin-cookiepro', 'CookiePro: Targeting Cookies (group 4) not enabled.' );
				}
				return true;
			},
			gdprCookieCompliance: () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*moove_gdpr_popup\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): GDPR Cookie Compliance (Moove) detected.' );
				}
				// Checks if third-party cookies are allowed
				if ( cookieValue.includes( 'thirdparty' ) ) {
					updateConsentState( 'accepted', 'plugin-moove-gdpr', 'GDPR Cookie Compliance: Third-party cookies accepted.' );
				} else {
					updateConsentState( 'rejected', 'plugin-moove-gdpr', 'GDPR Cookie Compliance: Third-party cookies not accepted.' );
				}
				return true;
			},
			termly:               () => {
				const cookieValue = (document.cookie.match( /^(.*;)?\s*catAccCookies\s*=\s*([^;]+)/i ) || [])[2];
				if ( typeof cookieValue === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Termly detected.' );
				}
				// A value of '1' often means accepted.
				if ( cookieValue === '1' ) {
					updateConsentState( 'accepted', 'plugin-termly', 'Termly: Consent cookie has value "1".' );
				} else {
					updateConsentState( 'rejected', 'plugin-termly', 'Termly: Consent cookie not found or value is not "1".' );
				}
				return true;
			},
			realCookieBanner:     () => {
				if ( typeof window.consentApi === 'undefined' || typeof window.consentApi.consentSync !== 'function' ) {
					return false;
				}

				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Real Cookie Banner detected.' );
				}

				// RCB tracks consent per individual service, not per category.
				// A visitor can accept some "marketing" services and reject others.
				const serviceIds = privacyConfig.rcb_marketing_service_ids;
				if ( !Array.isArray( serviceIds ) || serviceIds.length === 0 ) {
					if ( IS_DEBUG_MODE ) {
						console.warn( 'AdPresso Privacy (RCB): No Service ID configured - cannot reliably determine ad consent. Configure it under Privacy settings.' );
					}
					return false;
				}

				let hasConsent = false;

				for ( const serviceId of serviceIds ) {
					try {
						const result = window.consentApi.consentSync( serviceId );
						// cookieOptIn is the per-service answer (consentGiven only means "decided", also "continue without consent");
						// it is also true when no service matched, so the matched `cookie` is required too.
						if ( result && result.cookie && result.cookieOptIn === true ) {
							hasConsent = true;
							break;
						}
					} catch ( e ) {
						if ( IS_DEBUG_MODE ) {
							console.warn( `AdPresso Privacy (RCB): Error checking consentSync for service "${serviceId}"`, e );
						}
					}
				}

				if ( hasConsent ) {
					updateConsentState( 'accepted', 'plugin-rcb', 'Real Cookie Banner: consent given for a configured service.' );
				} else {
					updateConsentState( 'rejected', 'plugin-rcb', 'Real Cookie Banner: No consent given for any configured service.' );
				}

				return true;
			},
			pixelmate:            () => {
				if ( typeof window.pixelmateConsent === 'undefined' || typeof window.pixelmateConsent.services === 'undefined' ) {
					return false;
				}

				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): DSGVO Pixelmate detected.' );
				}

				// Pixelmate tracks consent per individual service, not per category.
				const serviceIds = privacyConfig.pixelmate_marketing_service_ids;
				if ( !Array.isArray( serviceIds ) || serviceIds.length === 0 ) {
					if ( IS_DEBUG_MODE ) {
						console.warn( 'AdPresso Privacy (Pixelmate): No Service ID configured - cannot reliably determine ad consent. Configure it under Privacy settings.' );
					}
					return false;
				}

				const knownServices = window.pixelmateConfig?.activeServices || {};
				let hasConsent = false;

				for ( const serviceId of serviceIds ) {
					if ( knownServices[serviceId] && window.pixelmateConsent.services[serviceId] ) {
						hasConsent = true;
						break;
					}
				}

				if ( hasConsent ) {
					updateConsentState( 'accepted', 'plugin-pixelmate', 'DSGVO Pixelmate: consent given for a configured service.' );
				} else {
					updateConsentState( 'rejected', 'plugin-pixelmate', 'DSGVO Pixelmate: No consent given for any configured service.' );
				}

				return true;
			}
		};

		// Iterate through the checkers and stop when the first one succeeds.
		for ( const checker of Object.values( pluginCheckers ) ) {
			if ( checker() ) {
				return true; // A plugin was found and handled.
			}
		}

		if ( IS_DEBUG_MODE && !debugFlags.noPluginDetected ) {
			console.log( 'AdPresso Privacy (Plugin): No known CMP plugin detected.' );
			debugFlags.noPluginDetected = true;
		}
		return false; // No known plugin was detected.
	}

	let lateConsentWatcherTimer = null;

	/**
	 * Re-reads consent from the sources the configured method uses. A CMP event must not override TCF or the cookie.
	 *
	 * @returns {boolean} Whether a source answered.
	 */
	function recheckConsent() {
		const answered = recheckPageConsent();
		// Per-service consent can change while the page-wide state stays the same.
		refreshServices();
		return answered;
	}

	/**
	 * The page-wide part of recheckConsent().
	 *
	 * @returns {boolean} Whether a source answered.
	 */
	function recheckPageConsent() {
		if ( privacyConfig.consent_method === 'custom_cookie' ) {
			return checkCookieConsent();
		}
		if ( privacyConfig.consent_method === 'plugin_mode' ) {
			return checkPluginConsent();
		}
		if ( privacyConfig.consent_method === 'automatic' && !tcfListening ) {
			// A CMP that shows up late takes over via TCF.
			return checkTCFAPI() || checkPluginConsent() || checkCookieConsent();
		}
		return false;
	}

	/**
	 * Actively monitors non-TCF methods for late consent (e.g. user clicks accept later).
	 */
	function startLateConsentWatcher( force = false ) {
		if ( !force && lateConsentWatcherTimer ) {
			return;
		}
		if ( lateConsentWatcherTimer ) {
			clearInterval( lateConsentWatcherTimer );
		}

		if ( privacyConfig.consent_method === 'tcf' ) {
			return;
		}

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Privacy: Starting late consent watcher (Polling & Event Listeners)...' );
		}

		// Event Listeners for common CMPs ---

		// Borlabs Cookie
		document.addEventListener( 'borlabs-cookie-consent-saved', ( e ) => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Borlabs event "borlabs-cookie-consent-saved" detected.', e.detail );
			recheckConsent();
		} );

		// Complianz
		document.addEventListener( 'cmplz_status_change', ( e ) => {
			if ( IS_DEBUG_MODE ) console.log( `AdPresso Privacy: Complianz event "cmplz_status_change" detected: ${e.detail}` );
			recheckConsent();
		} );

		// Cookiebot
		window.addEventListener( 'CookiebotOnAccept', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookiebot event "CookiebotOnAccept" detected.' );
			recheckConsent();
		} );
		window.addEventListener( 'CookiebotOnDecline', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookiebot event "CookiebotOnDecline" detected.' );
			recheckConsent();
		} );

		// CookieNotice
		document.addEventListener( 'cookie-notice-closed', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookie Notice event "cookie-notice-closed" detected.' );
			recheckConsent();
		} );

		// Real Cookie Banner (actual events it dispatches - not "rcb_consent_updated", which doesn't exist)
		[ 'RCB/OptIn', 'RCB/OptIn/All', 'RCB/OptOut', 'RCB/Apply/Interactive' ].forEach( ( eventName ) => {
			document.addEventListener( eventName, () => {
				if ( IS_DEBUG_MODE ) console.log( `AdPresso Privacy: RCB event "${eventName}" detected.` );
				recheckConsent();
			} );
		} );

		// DSGVO Pixelmate
		document.addEventListener( 'pixelmate:consent', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Pixelmate event "pixelmate:consent" detected.' );
			recheckConsent();
		} );

		// Polling as fallback
		lateConsentWatcherTimer = setInterval( () => {
			recheckConsent();

			if ( currentConsentDetails.status === 'accepted' || currentConsentDetails.status === 'partial' ) {
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy: Positive consent detected by watcher.' );
				}
				// We no longer stop the watcher here, as we want to continue listening for potential changes/revocations.
			}
		}, 1000 );
	}

	/**
	 * Initialises the Privacy Manager.
	 * TCF is asynchronous, so in auto mode we shouldn't continue with other methods immediately.
	 * If TCF is not available, we check other methods.
	 * If no method is available, we set the state to 'unknown'.
	 * If a definitive state is found (accepted, partial, not_needed, rejected),
	 * we update the state and write it to sessionStorage.
	 * If the state is 'unknown', we wait for the timeout
	 * and then set the state to 'rejected' with a timeout source.
	 * If the state is 'rejected' due to a timeout, we do not write it to sessionStorage
	 * to allow re-evaluation on the next page load.
	 */
	function initializePrivacyManager( force = false ) {
		if ( !force && AdPresso.privacy && AdPresso.privacy.initialized ) {
			return;
		}
		if ( AdPresso.privacy ) {
			AdPresso.privacy.initialized = true;
		}

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Privacy Manager: Initializing...', privacyConfig );
		}

		// The source the cached state came from (this session), if any.
		let cachedSource = '';
		try {
			const cachedStateRaw = sessionStorage.getItem( SESSION_CACHE_KEY );
			if ( cachedStateRaw ) {
				const cachedState = JSON.parse( cachedStateRaw );
				cachedSource = String( cachedState.source || '' );
				const isPositive = cachedState.status === 'accepted' || cachedState.status === 'partial' || cachedState.status === 'not_needed';
				if ( cachedState.status === 'rejected' && (cachedState.source === 'timeout' || cachedState.source === 'getEffectiveTimeout' || cachedState.source === 'tcf-init-timeout') ) {
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Ignoring cached "timeout" rejection. Re-evaluating consent.' );
					}
					currentConsentDetails.status = 'unknown'; // Reset to unknown to trigger re-evaluation
					currentConsentDetails.source = 'cache-timeout-ignored';
					currentConsentDetails.reason = 'Previous timeout, re-evaluating.';
				} else if ( isPositive ) {
					// Consent may have been withdrawn since: a cached positive never releases ads, the live answer does.
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Cached positive state awaits live confirmation.', cachedState );
					}
					currentConsentDetails.status = 'unknown';
					currentConsentDetails.source = 'cache-awaiting-live';
					currentConsentDetails.reason = 'Cached consent awaits confirmation by the consent source.';
				} else {
					// A cached negative may block right away.
					currentConsentDetails = {...cachedState, tcfData: normalizeTcfData( cachedState.tcfData )};
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Loaded consent state from session cache.', currentConsentDetails );
					}
				}
				AdPresso.events.dispatch( 'adpresso:privacyStateChange', {...currentConsentDetails} );
			}
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso Privacy: Could not read/parse consent state from sessionStorage.', e );
			}
		}

		// Always check live and keep watching, so a withdrawal is noticed.
		let methodAttempted = false;
		switch ( privacyConfig.consent_method ) {
			case 'tcf':
				methodAttempted = checkTCFAPI();
				if ( !methodAttempted ) {
					// The CMP may load async/deferred.
					waitForTcfApi( checkTCFAPI, () => {} );
				}
				break;
			case 'custom_cookie':
				methodAttempted = checkCookieConsent();
				break;
			case 'plugin_mode':
				methodAttempted = checkPluginConsent();
				break;
			case 'automatic':
				if ( checkTCFAPI() ) {
					methodAttempted = true;
				} else if ( checkPluginConsent() ) {
					// A known CMP plugin answers without waiting; a TCF API appearing later still takes over via the watcher.
					methodAttempted = true;
				} else if ( cachedSource.startsWith( 'plugin' ) || cachedSource.startsWith( 'cookie' ) || cachedSource === 'auto-no-method' ) {
					// An earlier page of this session already waited for TCF in vain; the watcher still switches if one appears.
					methodAttempted = runAutomaticFallbackChecks();
				} else {
					// TCF wins over plugin/cookie detection, so give a late (async/deferred) CMP time first.
					waitForTcfApi(
						() => {
							checkTCFAPI();
							startLateConsentWatcher();
						},
						() => {
							runAutomaticFallbackChecks();
							startLateConsentWatcher();
						}
					);
					return;
				}
				break;
			default:
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Privacy: Unknown consent method: "${privacyConfig.consent_method}"` );
				}
				updateConsentState( 'unknown', 'config-error', `Unknown consent method: ${privacyConfig.consent_method}` );
		}

		// Also with consent given, to notice a withdrawal.
		startLateConsentWatcher();
	}

	/**
	 * Automatic mode without TCF: plugin, then cookie detection.
	 *
	 * @returns {boolean} Whether a method was found.
	 */
	function runAutomaticFallbackChecks() {
		const found = checkPluginConsent() || checkCookieConsent();
		if ( !found && currentConsentDetails.status === 'unknown' ) {
			updateConsentState( 'unknown', 'auto-no-method', 'No CMP or configured method detected/successful in auto mode.' );
		}
		return found;
	}

	/**
	 * Returns the effective consent details as a Promise.
	 */
	async function getEffectiveConsentDetails( placementConfig, itemConfig ) {
		if ( !AdPresso.privacy.initialized ) {
			initializePrivacyManager();
		}

		// An item bound to a service: track it and read it fresh, so the returned state carries its current answer.
		const serviceId = itemConfig?.privacy_custom_service_id;
		if ( serviceId ) {
			trackedServices.add( serviceId );
			refreshServices();
		}
		const decided = ( details ) => forItem( details, itemConfig ).status !== 'unknown';

		if ( decided( currentConsentDetails ) ) {
			return Promise.resolve( {...currentConsentDetails} );
		}

		return new Promise( ( resolve ) => {
			if ( decided( currentConsentDetails ) ) {
				resolve( {...currentConsentDetails} );
				return;
			}
			const timeoutDuration = privacyConfig.consent_timeout;
			let eventListener = null;
			let timer = null;

			const resolvePromise = ( details ) => {
				clearTimeout( timer );
				AdPresso.events.off( 'adpresso:privacyStateChange', eventListener );
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Privacy (getEffective): Resolving with details for P#${placementConfig?.id}:`, details );
				}
				resolve( details );
			};

			timer = setTimeout( () => {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Privacy (getEffective): Timeout for P#${placementConfig?.id}. Current status: '${currentConsentDetails.status}'.` );
				}
				if ( currentConsentDetails.status === 'unknown' ) {
					updateConsentState( 'rejected', 'getEffectiveTimeout', `Timeout waiting for consent signal for P#${placementConfig?.id}.` );
				}
				resolvePromise( {...currentConsentDetails} );
			}, timeoutDuration );

			eventListener = ( event ) => {
				if ( decided( event.detail ) ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Privacy (getEffective): privacyStateChange received for P#${placementConfig?.id}, resolving. Status: ${event.detail.status}` );
					}
					resolvePromise( {...event.detail} );
				}
			};
			AdPresso.events.on( 'adpresso:privacyStateChange', eventListener );
		} );
	}

	AdPresso.privacy = {
		initialized:                false,
		initialize:                 initializePrivacyManager,
		getEffectiveConsentDetails: getEffectiveConsentDetails,
		getCurrentConsentDetails:   () => ({...currentConsentDetails}),
		forItem:                    forItem,
		/**
		 * Registers the per-service consent check (Pro). Returns true/false, or null if the banner can't tell.
		 *
		 * @param {function(string): (boolean|null)} checker
		 */
		registerServiceChecker:     ( checker ) => {
			serviceChecker = typeof checker === 'function' ? checker : null;
			refreshServices();
		}
	};

	if ( document.readyState === 'loading' ) {
		// Not passed directly: the event object would arrive as `force` and re-initialize an already running manager.
		document.addEventListener( 'DOMContentLoaded', () => AdPresso.privacy.initialize() );
	} else {
		AdPresso.privacy.initialize();
	}

})( window.AdPresso );
