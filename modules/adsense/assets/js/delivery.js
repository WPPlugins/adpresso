/**
 * Reports once per page view whether the AdSense code loaded and delivered an ad.
 *
 * Two booleans to the site's own REST API, a few seconds after load: no cookie, no storage, no visitor data.
 * Pages without the AdSense loader (no AdSense here, or the Privacy module still waits for consent) report nothing.
 * The inspection is shared with the delivery check on the AdSense settings tab.
 */
( function ( window, document ) {
	'use strict';

	const LOADER      = 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js';
	const CHECK_PARAM = 'adpresso_delivery_check';

	/**
	 * What Google did on this page.
	 *
	 * @param {Document} doc
	 * @param {Window}   win
	 * @returns {{scriptTag: boolean, loaded: boolean, units: number, filled: number, unfilled: number, autoUnits: number, delivered: boolean}}
	 */
	function inspect( doc = document, win = window ) {
		const prefix    = ( win.adpressoData && win.adpressoData.frontendPrefix ) || 'adpresso';
		const scriptTag = !!doc.querySelector( `script[src*="${LOADER}"]` );
		const loaded    = !!( win.adsbygoogle && win.adsbygoogle.loaded === true );
		const units     = Array.from( doc.querySelectorAll( 'ins.adsbygoogle' ) );
		// Google sets data-ad-status on every unit it answered; an iframe alone says nothing (unfilled units get one too).
		const status    = ( ins ) => ins.getAttribute( 'data-ad-status' );
		const filled    = units.filter( ( ins ) => status( ins ) === 'filled' ).length;
		const unfilled  = units.filter( ( ins ) => status( ins ) === 'unfilled' ).length;
		// Units Google inserted itself (Auto Ads) sit outside our ads.
		const autoUnits = units.filter( ( ins ) => !ins.closest( `.${prefix}-item, .${prefix}-wrap` ) ).length;

		return {
			scriptTag,
			loaded,
			units:     units.length,
			filled,
			unfilled,
			autoUnits,
			delivered: filled > 0
		};
	}

	/**
	 * Sends this page view's result, unless it is not a visitor's.
	 */
	function report() {
		const config = window.adpressoAdSenseDeliveryConfig;
		if ( !config || !config.endpoint || config.skip ) {
			return;
		}
		// The settings-tab check loads the page itself; bots are not an audience.
		if ( new URLSearchParams( window.location.search ).has( CHECK_PARAM ) || window.navigator.webdriver ) {
			return;
		}

		const result = inspect();
		if ( !result.scriptTag ) {
			return;
		}

		window.fetch( config.endpoint, {
			method:    'POST',
			headers:   {'Content-Type': 'application/json'},
			body:      JSON.stringify( {loaded: result.loaded, delivered: result.delivered} ),
			keepalive: true
		} ).catch( () => {} );
	}

	window.AdPresso = window.AdPresso || {};
	window.AdPresso.adsenseDelivery = {inspect, report};

	const config   = window.adpressoAdSenseDeliveryConfig || {};
	const schedule = () => window.setTimeout( report, parseInt( config.delay, 10 ) || 8000 );
	if ( document.readyState === 'complete' ) {
		schedule();
	} else {
		window.addEventListener( 'load', schedule );
	}
} )( window, document );
