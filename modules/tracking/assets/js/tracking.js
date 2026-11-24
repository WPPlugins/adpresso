window.AdPresso = window.AdPresso || {};

(function ( AdPresso, config ) {
	'use strict';

	if ( !config ) {
		console.error( 'AdPresso Tracking: Config object not found.' );
		return;
	}

	const batchQueue = [];					// items: {event, attempts}
	let isSending = false;
	const MAX_EVENTS_PER_REQUEST = 300;		// = TrackingStorage::MAX_EVENTS_PER_BATCH, larger batches get a 413
	const MAX_SEND_ATTEMPTS = 3;
	const lastClickTimes = new Map();	// debouncing for spam prevention
	const DEBOUNCE_TIME = 2000;				// Cooldown per ad
	// Ad elements already announced via adRendered (JS renderer, popup, earlier scan); the SSR scan skips them.
	const announcedElements = new WeakSet();

	// No JS render is missed because rendering starts on DOMContentLoaded, after all footer scripts ran.
	// (The renderer's dependency on this script only exists without the bundles, see TrackingAdmin::add_tracking_dependency().)
	if ( AdPresso.events && typeof AdPresso.events.on === 'function' ) {
		AdPresso.events.on( 'adpresso:adRendered', ( event ) => {
			const adElement = event.detail?.adElement;
			if ( adElement && adElement.nodeType === 1 ) {
				announcedElements.add( adElement );
			}
		} );
	}

	/**
	 * Gathers an event and adds it to the queue.
	 *
	 * @param eventData
	 */
	function pushEvent( eventData ) {
		// "Local" off: listeners (external providers) still get the event, AdPresso's own statistics don't.
		if ( config.local !== false ) {
			batchQueue.push( {event: eventData, attempts: 0} );
		}

		if ( AdPresso.events && typeof AdPresso.events.dispatch === 'function' ) {
			AdPresso.events.dispatch( 'adpresso:trackEvent', eventData );
		}
	}

	/**
	 * Sends via the opt-in fast-track.php SHORTINIT endpoint.
	 * Uses fetch+keepalive rather than navigator.sendBeacon() specifically so a failure can be detected here and the caller can fall back to the REST route.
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
	 * Sends via the REST route. sendBeacon() first, as it survives page unloads;
	 * a keepalive fetch() when the browser has no beacon or refuses it (e.g. over its size limit).
	 *
	 * @param {string} body Pre-serialized JSON payload.
	 * @returns {Promise<boolean|null>} true = accepted, false = definitely rejected, null = unknown (network error).
	 */
	async function sendViaRest( body ) {
		if ( navigator.sendBeacon ) {
			try {
				if ( navigator.sendBeacon( config.rest_url, new Blob( [body], {type: 'application/json'} ) ) ) {
					return true;
				}
			} catch ( error ) {
				// Fall through to fetch().
			}
		}

		try {
			const response = await fetch( config.rest_url, {
				method: 'POST',
				body,
				headers: {'Content-Type': 'application/json'},
				keepalive: true
			} );
			return response.ok;
		} catch ( error ) {
			return null;
		}
	}

	/**
	 * Sends one chunk; re-queues it only on a definite rejection, as a network error may still have been stored and a resend would count twice.
	 * Re-queued events skip pushEvent(), so listeners don't see them again.
	 *
	 * @param {Array} chunk Queue items.
	 * @returns {Promise<void>}
	 */
	async function sendChunk( chunk ) {
		const body = JSON.stringify( {events: chunk.map( item => item.event )} );

		if ( config.fast_track_url && await sendViaFastTrack( body ) ) {
			return;
		}

		if ( await sendViaRest( body ) === false ) {
			const retry = chunk.filter( item => ++item.attempts < MAX_SEND_ATTEMPTS );
			batchQueue.unshift( ...retry );
		}
	}

	/**
	 * Sends the queued events, split into server-sized chunks.
	 *
	 * @param {boolean} force Send even while a previous send is in flight (page is being left).
	 * @returns {Promise<void>}
	 */
	async function sendBatch( force = false ) {
		if ( batchQueue.length === 0 || ( isSending && !force ) ) {
			return;
		}

		isSending = true;
		const chunks = [];
		while ( batchQueue.length ) {
			chunks.push( batchQueue.splice( 0, MAX_EVENTS_PER_REQUEST ) );
		}

		try {
			await Promise.all( chunks.map( sendChunk ) );
		} catch ( error ) {
			console.error( 'AdPresso Tracking: Failed to send batch.', error );
		} finally {
			isSending = false;
		}
	}

	/**
	 * true for an ad without an HTML5 frame, else a Promise: true once the frame loaded its creative, false when an
	 * ad blocker stopped it (error page, reading it throws; or about:blank after its load). Same rule as the detector.
	 *
	 * @param {Element} adElement
	 * @returns {true|Promise<boolean>}
	 */
	function whenAdLoaded( adElement ) {
		const path = config.html5_path;
		if ( !path || !adElement || typeof adElement.querySelectorAll !== 'function' ) {
			return true;
		}
		const isHtml5Frame = ( el ) => el.tagName === 'IFRAME' && ( el.getAttribute( 'src' ) || '' ).includes( path );
		const frame = [adElement, ...adElement.querySelectorAll( 'iframe[src]' )].find( isHtml5Frame );
		if ( !frame ) {
			return true;
		}
		const state = () => {
			try {
				const href = frame.contentWindow?.location?.href;
				return !href || href === 'about:blank' ? 'pending' : 'loaded';
			} catch ( e ) {
				return 'blocked';
			}
		};
		const now = state();
		if ( now !== 'pending' ) {
			return Promise.resolve( now === 'loaded' );
		}
		return new Promise( ( resolve ) => frame.addEventListener( 'load', () => resolve( state() === 'loaded' ), {once: true} ) );
	}

	AdPresso.tracking = {pushEvent, scanServerRendered, whenAdLoaded};

	/**
	 * Whether a clicked URL is the ad's masked redirect URL (query, hash and trailing slash ignored).
	 *
	 * @param {string} targetUrl
	 * @param {string|null} redirectUrl
	 * @returns {boolean}
	 */
	function isRedirectUrl( targetUrl, redirectUrl ) {
		if ( !targetUrl || !redirectUrl ) {
			return false;
		}
		const normalize = ( url ) => url.split( /[?#]/ )[0].replace( /\/+$/, '' );

		return normalize( targetUrl ) === normalize( redirectUrl );
	}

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

		// Client-Side Debouncing - first level Click-Spam / Fraud Protection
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
	 * Counts the impressions of server-rendered (SSR) ads below root - on load for the page, later for loaded content.
	 *
	 * @param {ParentNode} root
	 * @param {string}     [viewId='page']
	 */
	function scanServerRendered( root, viewId = 'page' ) {
		const prefix = config.prefix || 'adpresso';
		const selector = `[data-${prefix}-t="1"]`;
		// root itself counts too: loaded content may be a bare ad (no AdPresso.utils on SSR-only pages).
		const found = Array.from( root.querySelectorAll( selector ) );
		( typeof root.matches === 'function' && root.matches( selector ) ? [ root, ...found ] : found ).forEach( adElement => {
			// JS-rendered ads (announced by the renderer, or inside a -js wrapper) are counted by their own path.
			if ( adElement.hasAttribute( `data-${prefix}-t-ssr` ) || announcedElements.has( adElement ) || adElement.closest( `.${prefix}-js` ) ) {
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
					adId:        parseInt( adId, 10 ),
					viewId,
					// A fallback rendered on the server (FrontendAttributes); null for the assigned item.
					fallback:    adElement.getAttribute( `data-${prefix}-fb` ) || null
				} );
			}
		} );
	}

	/**
	 * Initializes DOM-dependent features, such as event listeners and batch sending.
	 */
	function initDomDependentFeatures() {
		const prefix = config.prefix || 'adpresso';
		// Click Tracking ---
		// Capture phase, so an ad script calling stopPropagation() can't hide the click from us.
		['click', 'auxclick'].forEach( eventType => {
			document.addEventListener( eventType, ( e ) => {

				// Track clicks with middle mouse button.
				if ( eventType === 'auxclick' && e.button !== 1 ) {
					return;
				}

				const adWrapper = e.target.closest( `[data-${prefix}-t="1"]` );
				if ( !adWrapper ) {
					return;
				}

				// Only count clicks on real clickable targets inside the ad.
				const clickableTarget = e.target.closest( 'a, button' );
				if ( !clickableTarget ) {
					return;
				}

				const targetUrl = clickableTarget?.href || '';

				// Counted at the redirect itself: our own link carries click-src, an author-written %link% matches the ad's url.
				const isRedirectTracked = clickableTarget.hasAttribute( `data-${prefix}-click-src` )
					|| isRedirectUrl( targetUrl, adWrapper.getAttribute( `data-${prefix}-rurl` ) );
				if ( !isRedirectTracked ) {
					processAdClick( adWrapper, targetUrl );
				}

				// Send batch when leaving site.
				if ( clickableTarget?.target !== '_blank' ) {
					sendBatch();
				}
			}, {capture: true} );
		} );

		// Detect when the mouse is over an iframe
		let hoveredAdWrapper = null;

		// HTML5 ads carry the tracking attributes on the iframe itself.
		const findIframeAd = ( target ) => {
			const adWrapper = target.closest( `[data-${prefix}-t="1"]` );
			return adWrapper && ( adWrapper.tagName === 'IFRAME' || adWrapper.querySelector( 'iframe' ) ) ? adWrapper : null;
		};

		// Mouse enters the ad. Also fires (emulated) for a tap into an iframe on touch devices
		document.body.addEventListener( 'mouseover', ( e ) => {
			hoveredAdWrapper = findIframeAd( e.target );
		} );

		// Mouse leaves the ad.
		document.body.addEventListener( 'mouseout', ( e ) => {
			hoveredAdWrapper = null;
		} );

		// Mobile Fallback: Touch on the display equals hovering.
		document.body.addEventListener( 'touchstart', ( e ) => {
			hoveredAdWrapper = findIframeAd( e.target );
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

		scanServerRendered( document, 'page' );

		// Batch Sending ---
		setInterval( () => sendBatch(), config.batch_time );
		window.addEventListener( 'pagehide', () => sendBatch( true ), {capture: true} );
		// Mobile browsers may freeze or discard a hidden tab without ever firing pagehide.
		document.addEventListener( 'visibilitychange', () => {
			if ( document.visibilityState === 'hidden' ) {
				sendBatch( true );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initDomDependentFeatures );
	} else {
		initDomDependentFeatures();
	}

})( window.AdPresso, window.adpressoTrackingConfig );
