/**
 * Delivery check on the AdSense settings tab: loads the homepage in a hidden frame and reports what Google did.
 */
( function ( window, document ) {
	'use strict';

	const LOADER = 'pagead2.googlesyndication.com/pagead/js/adsbygoogle.js';

	/**
	 * Same reading as the frontend reporter, for a frame in which that script did not load.
	 *
	 * @param {Document} doc
	 * @param {Window}   win
	 * @returns {object}
	 */
	function scan( doc, win ) {
		const units    = Array.from( doc.querySelectorAll( 'ins.adsbygoogle' ) );
		const status   = ( ins ) => ins.getAttribute( 'data-ad-status' );
		const filled   = units.filter( ( ins ) => status( ins ) === 'filled' ).length;
		const unfilled = units.filter( ( ins ) => status( ins ) === 'unfilled' ).length;

		return {
			scriptTag: !!doc.querySelector( `script[src*="${LOADER}"]` ),
			loaded:    !!( win.adsbygoogle && win.adsbygoogle.loaded === true ),
			units:     units.length,
			filled,
			unfilled,
			autoUnits: 0,
			delivered: filled > 0
		};
	}

	/**
	 * Reads the loaded frame: the reporter's inspect() when it is there, else our own scan.
	 *
	 * @param {HTMLIFrameElement} frame
	 * @returns {object|null}
	 */
	function inspectFrame( frame ) {
		const win = frame.contentWindow;
		const doc = win && win.document;
		if ( !doc || !doc.body ) {
			return null;
		}
		const reporter = win.AdPresso && win.AdPresso.adsenseDelivery;

		return reporter ? reporter.inspect( doc, win ) : scan( doc, win );
	}

	/**
	 * Turns a reading into a verdict key.
	 *
	 * @param {object|null} result
	 * @returns {string}
	 */
	function verdict( result ) {
		if ( !result ) {
			return 'unreachable';
		}
		if ( !result.scriptTag ) {
			return 'missing';
		}
		if ( !result.loaded ) {
			return 'blocked';
		}
		if ( result.delivered ) {
			return 'delivered';
		}
		if ( result.units > 0 && result.unfilled === result.units ) {
			return 'unfilled';
		}

		return 'silent';
	}

	/**
	 * Shows the verdict.
	 *
	 * @param {HTMLElement} output
	 * @param {string}      key
	 * @param {object|null} result
	 * @param {object}      config
	 */
	function render( output, key, result, config ) {
		const messages = config.messages || {};
		const tone     = {delivered: 'adpresso-success', blocked: 'adpresso-warning', missing: 'adpresso-warning', unreachable: 'adpresso-warning'}[key] || 'adpresso-error';
		let text       = messages[key] || key;
		if ( result ) {
			text = text.replace( '%1$d', result.filled ).replace( '%2$d', result.unfilled ).replace( '%3$d', result.autoUnits );
		}
		text = text.replace( '%d', Math.round( ( config.timeout || 0 ) / 1000 ) );

		output.className   = 'adpresso-notification-box ' + tone;
		output.textContent = text;
		output.hidden      = false;
		if ( window.wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( text );
		}
	}

	/**
	 * Loads the homepage in a hidden frame and waits for Google.
	 *
	 * @param {HTMLButtonElement} button
	 * @param {HTMLElement}       output
	 * @param {object}            config
	 */
	function run( button, output, config ) {
		button.disabled    = true;
		output.className   = 'adpresso-notification-box adpresso-info';
		output.textContent = config.messages.running;
		output.hidden      = false;

		const frame = document.createElement( 'iframe' );
		frame.setAttribute( 'aria-hidden', 'true' );
		frame.setAttribute( 'tabindex', '-1' );
		// Desktop width: a narrow frame changes what Google inserts.
		frame.style.cssText = 'position:absolute;left:-9999px;top:0;width:1200px;height:900px;border:0;';
		frame.src           = config.url;

		let done = false;
		const finish = ( key, result ) => {
			if ( done ) {
				return;
			}
			done = true;
			window.clearTimeout( deadline );
			frame.remove();
			button.disabled = false;
			render( output, key, result, config );
		};
		const started = Date.now();
		const poll    = () => {
			let result = null;
			try {
				result = inspectFrame( frame );
			} catch ( e ) {
				result = null;
			}
			if ( result && result.delivered ) {
				finish( 'delivered', result );
			} else if ( Date.now() - started >= config.timeout ) {
				finish( verdict( result ), result );
			} else {
				window.setTimeout( poll, 1000 );
			}
		};
		frame.addEventListener( 'load', () => window.setTimeout( poll, 1000 ) );
		// The frame never loaded (blocked, redirected elsewhere): give up a little after the timeout.
		const deadline = window.setTimeout( () => finish( 'unreachable', null ), config.timeout + 10000 );

		document.body.appendChild( frame );
	}

	window.AdPresso = window.AdPresso || {};
	window.AdPresso.adsenseCheck = {scan, verdict, render, run};

	document.addEventListener( 'DOMContentLoaded', () => {
		const config = window.adpressoAdSenseCheck;
		const button = document.getElementById( 'adpresso-adsense-check-btn' );
		const output = document.getElementById( 'adpresso-adsense-check-result' );
		if ( !config || !button || !output ) {
			return;
		}
		button.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			run( button, output, config );
		} );
	} );
} )( window, document );
