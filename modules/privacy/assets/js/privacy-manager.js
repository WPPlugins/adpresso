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
		allow_npa_fallback:        true,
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

	const debugFlags = {
		cookieCheckStarted:   false,
		cookieNotFound:       false,
		noPluginDetected:     false,
		lateWatcherStarted:   false
	};

	/**
	 * Update the internal consent state and fire an event.
	 * Write to sessionStorage only for definitive states or 'unknown'.
	 * A 'timeout' from getEffectiveConsentDetails should NOT overwrite sessionStorage if a better state (e.g. from TCF or Cookie) is already present.
	 */
	function updateConsentState( newStatus, source, reason = '', tcfSpecificData = null, allowNPA = false ) {
		const oldStatus = currentConsentDetails.status;
		const oldSource = currentConsentDetails.source;
		currentConsentDetails = {status: newStatus, renderNPA: allowNPA, source: source, reason: reason, tcfData: tcfSpecificData};

		const isDefinitiveUserOrCMPDecision =
			newStatus === 'accepted' ||
			newStatus === 'partial' ||
			newStatus === 'not_needed' ||
			(newStatus === 'rejected' && (source === 'tcf' || source === 'cookie' || source.startsWith( 'plugin' ) || source === 'tcf-init-timeout')); // Explizite Rejects

		if ( isDefinitiveUserOrCMPDecision || newStatus === 'unknown' ) {
			try {
				const detailsToStore = {...currentConsentDetails};
				// TCF Data is often huge and contains circular references or functions in some implementations.
				// We strip most of it for sessionStorage.
				if ( detailsToStore.tcfData ) {
					detailsToStore.tcfData = {
						eventStatus: detailsToStore.tcfData.eventStatus,
						gdprApplies: detailsToStore.tcfData.gdprApplies,
						purpose:     { consents: detailsToStore.tcfData.purpose?.consents ?? {} },
						vendor:      { consents: detailsToStore.tcfData.vendor?.consents ?? {} }
					};
				}
				sessionStorage.setItem( SESSION_CACHE_KEY, JSON.stringify( detailsToStore ) );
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
	 * Checks TCF API.
	 * @returns {boolean} True, if TCF API check was performed.
	 */
	function checkTCFAPI() {
		if ( typeof window.__tcfapi !== 'function' ) {
			if ( IS_DEBUG_MODE ) {
				console.log( 'AdPresso Privacy (TCF): __tcfapi not found.' );
			}
			if ( privacyConfig.consent_method === 'tcf' ) {
				updateConsentState( 'unknown', 'tcf-api-missing', 'TCF API function (__tcfapi) not found.' );
			}
			return false;
		}

		if ( IS_DEBUG_MODE ) {
			console.log( 'AdPresso Privacy (TCF): Adding TCF API event listener.' );
		}
		let tcfListenerHasFiredRelevantEvent = false;
		let tcfApiListenerCallback = null;

		tcfApiListenerCallback = ( tcData, success ) => {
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
					updateConsentState( 'not_needed', 'tcf', 'GDPR does not apply per TCF.' );
					// In this case we can stop listening.
					if ( window.__tcfapi && tcfApiListenerCallback ) {
						try { window.__tcfapi( 'removeEventListener', 2, tcfApiListenerCallback ); } catch ( e ) {}
					}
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

		window.__tcfapi( 'addEventListener', 2, tcfApiListenerCallback );

		// Timeout for the TCF API to ensure we don't wait indefinitely.
		setTimeout( () => {
			if ( !tcfListenerHasFiredRelevantEvent && (currentConsentDetails.status === 'unknown' && currentConsentDetails.source === 'initial') ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( 'AdPresso Privacy (TCF): Timeout waiting for TCF tcloaded/useractioncomplete. Assuming API not fully ready or no consent.' );
				}

				if ( privacyConfig.consent_method === 'tcf' ) {
					updateConsentState( 'rejected', 'tcf-init-timeout', 'TCF API did not provide consent status in time.' );
				}

				if ( window.__tcfapi && tcfApiListenerCallback ) {
					try { window.__tcfapi( 'removeEventListener', 2, tcfApiListenerCallback ); } catch ( e ) {}
				}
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
				if ( typeof window.BorlabsCookie === 'undefined' || typeof window.BorlabsCookie.checkConsent === 'undefined' ) {
					return false;
				}
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Privacy (Plugin): Borlabs Cookie detected.' );
				}
				if ( window.BorlabsCookie.checkConsent( 'marketing' ) ) {
					updateConsentState( 'accepted', 'plugin-borlabs', 'Borlabs: "marketing" consent given.' );
				} else {
					updateConsentState( 'rejected', 'plugin-borlabs', 'Borlabs: No required consent given.' );
				}
				return true;
			},
			complianz:            () => {
				if ( typeof window.cmplz_get_consent_type === 'function' || typeof window.complianz !== 'undefined' ) {
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy (Plugin): Complianz detected.' );
					}
					// Complianz uses events, but we can check the status directly.
					const status = window.complianz?.consent_status || 'unknown';
					if ( status === 'allow' ) {
						updateConsentState( 'accepted', 'plugin-complianz', 'Complianz: Consent status is "allow".' );
					} else {
						updateConsentState( 'rejected', 'plugin-complianz', `Complianz: Consent status is "${status}".` );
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
				// Checks if the group for "Targeting Cookies" (group 4) is enabled (0004:1)
				if ( cookieValue.includes( '0004:1' ) || cookieValue.includes( 'groups=...%2C4%3A1%2C...' ) ) { // URL encoded format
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
						// `cookie` is only populated when a matching service was actually found -
						// consentGiven alone can reportedly be true even without a match.
						if ( result && result.cookie && result.consentGiven ) {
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

		// --- Event Listeners for common CMPs ---

		// Borlabs Cookie
		document.addEventListener( 'borlabs-cookie-consent-saved', ( e ) => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Borlabs event "borlabs-cookie-consent-saved" detected.', e.detail );
			checkPluginConsent();
		} );

		// Complianz
		document.addEventListener( 'cmplz_status_change', ( e ) => {
			if ( IS_DEBUG_MODE ) console.log( `AdPresso Privacy: Complianz event "cmplz_status_change" detected: ${e.detail}` );
			checkPluginConsent();
		} );

		// Cookiebot
		window.addEventListener( 'CookiebotOnAccept', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookiebot event "CookiebotOnAccept" detected.' );
			checkPluginConsent();
		} );
		window.addEventListener( 'CookiebotOnDecline', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookiebot event "CookiebotOnDecline" detected.' );
			checkPluginConsent();
		} );

		// CookieNotice
		document.addEventListener( 'cookie-notice-closed', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Cookie Notice event "cookie-notice-closed" detected.' );
			checkPluginConsent();
		} );

		// Real Cookie Banner (actual events it dispatches - not "rcb_consent_updated", which doesn't exist)
		[ 'RCB/OptIn', 'RCB/OptIn/All', 'RCB/OptOut', 'RCB/Apply/Interactive' ].forEach( ( eventName ) => {
			document.addEventListener( eventName, () => {
				if ( IS_DEBUG_MODE ) console.log( `AdPresso Privacy: RCB event "${eventName}" detected.` );
				checkPluginConsent();
			} );
		} );

		// DSGVO Pixelmate
		document.addEventListener( 'pixelmate:consent', () => {
			if ( IS_DEBUG_MODE ) console.log( 'AdPresso Privacy: Pixelmate event "pixelmate:consent" detected.' );
			checkPluginConsent();
		} );

		// Polling as fallback
		lateConsentWatcherTimer = setInterval( () => {
			let stateChanged = false;

			if ( privacyConfig.consent_method === 'custom_cookie' ) {
				stateChanged = checkCookieConsent();
			} else if ( privacyConfig.consent_method === 'plugin_mode' ) {
				stateChanged = checkPluginConsent();
			} else if ( privacyConfig.consent_method === 'automatic' && !window.__tcfapi ) {
				stateChanged = checkPluginConsent() || checkCookieConsent();
			}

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

		try {
			const cachedStateRaw = sessionStorage.getItem( SESSION_CACHE_KEY );
			if ( cachedStateRaw ) {
				const cachedState = JSON.parse( cachedStateRaw );
				if ( cachedState.status === 'rejected' && (cachedState.source === 'timeout' || cachedState.source === 'getEffectiveTimeout' || cachedState.source === 'tcf-init-timeout') ) {
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Ignoring cached "timeout" rejection. Re-evaluating consent.' );
					}
					currentConsentDetails.status = 'unknown'; // Reset to unknown to trigger re-evaluation
					currentConsentDetails.source = 'cache-timeout-ignored';
					currentConsentDetails.reason = 'Previous timeout, re-evaluating.';
				} else {
					currentConsentDetails = cachedState;
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Loaded consent state from session cache.', currentConsentDetails );
					}
				}
				AdPresso.events.dispatch( 'adpresso:privacyStateChange', {...currentConsentDetails} );

				const isDefinitivePositiveState = currentConsentDetails.status === 'accepted' || currentConsentDetails.status === 'partial' || currentConsentDetails.status === 'not_needed';
				const isExplicitUserRejection = currentConsentDetails.status === 'rejected' && (currentConsentDetails.source === 'tcf' || currentConsentDetails.source === 'cookie' || currentConsentDetails.source.startsWith( 'plugin' ));
				// 'automatic' mode can dynamically involve TCF, same reasoning as the 'tcf' exclusion.
				const canEarlyExit = (isDefinitivePositiveState || isExplicitUserRejection) && privacyConfig.consent_method !== 'tcf' && privacyConfig.consent_method !== 'automatic';

				if ( canEarlyExit ) {
					if ( IS_DEBUG_MODE ) {
						console.log( 'AdPresso Privacy: Exiting early due to definitive cached state and non-dynamic method.' );
					}
					return;
				}
				if ( IS_DEBUG_MODE && !canEarlyExit ) {
					console.log( 'AdPresso Privacy: Cached state is not final or method is dynamic, proceeding with active checks.' );
				}
			}
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso Privacy: Could not read/parse consent state from sessionStorage.', e );
			}
		}

		let methodAttempted = false;
		switch ( privacyConfig.consent_method ) {
			case 'tcf':
				methodAttempted = checkTCFAPI();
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
				}
				if ( !methodAttempted || !window.__tcfapi ) { // Only if TCF API couldn't be initialized or is not available.
					if ( checkPluginConsent() ) {
						methodAttempted = true;
					} else if ( checkCookieConsent() ) {
						methodAttempted = true;
					}
				}
				break;
			default:
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Privacy: Unknown consent method: "${privacyConfig.consent_method}"` );
				}
				updateConsentState( 'unknown', 'config-error', `Unknown consent method: ${privacyConfig.consent_method}` );
		}

		if ( !methodAttempted && privacyConfig.consent_method === 'automatic' && currentConsentDetails.status === 'unknown' ) {
			updateConsentState( 'unknown', 'auto-no-method', 'No CMP or configured method detected/successful in auto mode.' );
		}

		if ( currentConsentDetails.status !== 'accepted' && currentConsentDetails.status !== 'partial' && currentConsentDetails.status !== 'not_needed' ) {
			startLateConsentWatcher();
		} else if ( privacyConfig.consent_method === 'automatic' || privacyConfig.consent_method === 'plugin_mode' ) {
			// Even if already accepted, we start the watcher to listen for changes (e.g. user revoking consent)
			startLateConsentWatcher();
		}
	}

	/**
	 * Returns the effective consent details as a Promise.
	 */
	async function getEffectiveConsentDetails( placementConfig, itemConfig ) {
		if ( !AdPresso.privacy.initialized ) {
			initializePrivacyManager();
		}

		if ( currentConsentDetails.status !== 'unknown' ) {
			return Promise.resolve( {...currentConsentDetails} );
		}

		return new Promise( ( resolve ) => {
			if ( currentConsentDetails.status !== 'unknown' ) {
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
				if ( event.detail.status !== 'unknown' ) {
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
		getCurrentConsentDetails:   () => ({...currentConsentDetails})
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', AdPresso.privacy.initialize );
	} else {
		AdPresso.privacy.initialize();
	}

})( window.AdPresso );
