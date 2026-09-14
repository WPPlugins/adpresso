window.AdPresso = window.AdPresso || {};

(function ( AdPresso, config ) {
	'use strict';

	if ( !config ) {
		console.error( 'AdPresso Tracking: Config object not found.' );
		return;
	}

	const batchQueue = [];
	let isSending = false;
	const lastClickTimes = new Map();	// debouncing for spam prevention
	const DEBOUNCE_TIME = 2000;				// Cooldown per ad
	let isSwiping = false;					// for touch/scroll detection

	/**
	 * Gathers an event and adds it to the queue.
	 *
	 * @param eventData
	 */
	function pushEvent( eventData ) {
		batchQueue.push( eventData );

		if ( AdPresso.events && typeof AdPresso.events.dispatch === 'function' ) {
			AdPresso.events.dispatch( 'adpresso:trackEvent', eventData );
		}
	}

	/**
	 * Sends via the opt-in fast-track.php SHORTINIT endpoint.
	 * Uses fetch+keepalive rather than navigator.sendBeacon() specifically so a failure can be detected here and the caller can fall
	 * back to the REST route.
	 *
	 * @param {string} body Pre-serialized JSON payload.
	 * @returns {Promise<boolean>} Whether the server accepted it.
	 */
	async function sendViaFastTrack( body ) {
		try {
			const response = await fetch( config.fast_track_url, {
				method: 'POST',
				body,
				headers: {'Content-Type': 'application/json'},
				keepalive: true,
				credentials: 'omit'
			} );
			return response.ok;
		} catch ( error ) {
			return false;
		}
	}

	/**
	 * Sends the current batch to the server.
	 *
	 * @returns {Promise<void>}
	 */
	async function sendBatch() {
		if ( isSending || batchQueue.length === 0 ) {
			return;
		}

		isSending = true;
		const eventsToSend = [...batchQueue];
		batchQueue.length = 0;

		const payloadObject = {
			events: eventsToSend
		};
		const body = JSON.stringify( payloadObject );

		try {
			if ( config.fast_track_url && await sendViaFastTrack( body ) ) {
				return;
			}

			// Either fast-track isn't configured, or it just failed.
			const blob = new Blob( [body], {type: 'application/json'} );
			if ( navigator.sendBeacon ) {
				navigator.sendBeacon( config.rest_url, blob );
			} else {
				await apiFetch( {
					path: config.rest_url, method: 'POST', data: payloadObject, parse: false
				} );
			}
		} catch ( error ) {
			console.error( 'AdPresso Tracking: Failed to send batch.', error );
		} finally {
			isSending = false;
		}
	}

	AdPresso.tracking = {pushEvent};

	/**
	 * Click processing.
	 *
	 * @param adWrapper
	 * @param targetUrl
	 */
	function processAdClick( adWrapper, targetUrl = '' ) {
		const prefix = config.prefix || 'adpresso';
		const adId = adWrapper.getAttribute( `data-${prefix}-item` );

		if ( !adId ) {
			return;
		}

		// 1. Client-Side Debouncing - first level Click-Spam / Fraud Protection
		const now = Date.now();
		if ( lastClickTimes.has( adId ) && (now - lastClickTimes.get( adId ) < DEBOUNCE_TIME) ) {
			return;
		}
		lastClickTimes.set( adId, now );

		const eventData = {
			type:        'click',
			adId:        adId,
			rid:         adWrapper.getAttribute( `data-${prefix}-rid` ) || 0,
			groupId:     adWrapper.getAttribute( `data-${prefix}-c-ctx` ) || 0,
			placementId: adWrapper.getAttribute( `data-${prefix}-w-ctx` ) || 0,
			targetUrl:   targetUrl
		};

		pushEvent( eventData );
	}

	/**
	 * Initializes DOM-dependent features, such as event listeners and batch sending.
	 */
	function initDomDependentFeatures() {
		const prefix = config.prefix || 'adpresso';
		// --- Click Tracking ---
		['click', 'auxclick'].forEach( eventType => {
			document.body.addEventListener( eventType, ( e ) => {

				// Track clicks with middle mouse button.
				if ( eventType === 'auxclick' && e.button !== 1 ) {
					return;
				}

				// Mobile swipe vs. click - Prevents tracking clicks when scrolling on mobile phones.
				if ( isSwiping ) {
					return;
				}

				const adWrapper = e.target.closest( `[data-${prefix}-t="1"]` );
				if ( !adWrapper ) {
					return;
				}

				// Only count clicks on real clickable targets inside the ad.
				const clickableTarget = e.target.closest( 'a, button' );
				const hasIframe = !! adWrapper.querySelector( 'iframe' );

				// No real clickable target clicked, and this is not an iframe ad.
				if ( !clickableTarget && ! hasIframe ) {
					return;
				}

				const targetUrl = clickableTarget?.href || '';

				// This link is counted at the redirect itself.
				const isRedirectTracked = clickableTarget?.hasAttribute( `data-${prefix}-click-src` );
				if ( !isRedirectTracked ) {
					processAdClick( adWrapper, targetUrl );
				}

				// Send batch when leaving site.
				if ( clickableTarget?.target !== '_blank' ) {
					sendBatch();
				}
			} );
		} );

		// Mobile Touch Events (set isSwiping state)
		document.addEventListener( 'touchstart', () => {
			isSwiping = false;
		}, {passive: true} );
		document.addEventListener( 'touchmove', () => {
			isSwiping = true;
		}, {passive: true} );

		// Cross-Origin Iframe Tracking (AdSense Hack)
		// Detect when the mouse is over an iframe
		let hoveredAdWrapper = null;

		// Mouse enters the ad.
		document.body.addEventListener( 'mouseover', ( e ) => {
			const adWrapper = e.target.closest( `[data-${prefix}-t="1"]` );
			if ( adWrapper && adWrapper.querySelector( 'iframe' ) ) {
				hoveredAdWrapper = adWrapper;
			}
		} );

		// Mouse leaves the ad.
		document.body.addEventListener( 'mouseout', ( e ) => {
			hoveredAdWrapper = null;
		} );

		// Mobile Fallback: Touch on the display equals hovering.
		document.body.addEventListener( 'touchstart', ( e ) => {
			const adWrapper = e.target.closest( `[data-${prefix}-t="1"]` );
			if ( adWrapper && adWrapper.querySelector( 'iframe' ) ) {
				hoveredAdWrapper = adWrapper;
			}
		}, {passive: true} );

		window.addEventListener( 'blur', () => {
			// True if the iframe get the focus.
			const isIframeFocused = document.activeElement && document.activeElement.tagName === 'IFRAME';

			// Was the mouse over the iframe during that?
			if ( isIframeFocused && hoveredAdWrapper ) {

				processAdClick( hoveredAdWrapper, '' );
				sendBatch(); // Send instantly.

				// Reset focus for further clicks.
				document.activeElement.blur();
				window.focus();
			}
		} );

		// Track SSR ad impressions.
		const ssrAds = document.querySelectorAll( `[data-${prefix}-t="1"]` );
		ssrAds.forEach( adElement => {
			if ( adElement.hasAttribute( `data-${prefix}-t-ssr` ) ) {
				return;
			}
			adElement.setAttribute( `data-${prefix}-t-ssr`, '1' );

			const adId = adElement.getAttribute( `data-${prefix}-item` );
			const groupId = adElement.getAttribute( `data-${prefix}-c-ctx` ) || 0;
			const placementId = adElement.getAttribute( `data-${prefix}-w-ctx` ) || 0;

			if ( !adId ) {
				return;
			}

			// Fire event for impression tracking, active view and other custom events.
			if ( AdPresso.events && typeof AdPresso.events.dispatch === 'function' ) {
				AdPresso.events.dispatch( 'adpresso:adRendered', {
					adElement,
					placementId: parseInt( placementId, 10 ) || 0,
					groupId:     parseInt( groupId, 10 ) || 0,
					adId:        parseInt( adId, 10 )
				} );
			}
		} );

		// --- Batch Sending ---
		setInterval( sendBatch, config.batch_time );
		window.addEventListener( 'pagehide', sendBatch, {capture: true} );

		console.log( 'AdPresso Tracking Orchestrator (DOM features) initialized.' );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initDomDependentFeatures );
	} else {
		initDomDependentFeatures();
	}

})( window.AdPresso, window.adpressoTrackingConfig );
