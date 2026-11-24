/**
 * Ad blocker detection.
 *
 * Independent signals, so the result holds when a blocker runs only one kind of filter:
 * - cosmetic: a bait element carrying class names from EasyList's generic element-hiding rules gets hidden;
 * - network: bait scripts whose paths match EasyList's generic blocking rules fail to load. A control script with
 *   a neutral name tells a blocked request from a broken network, and a bait that "loaded" without running was
 *   swapped for a neutral stub (uBlock's redirect rules).
 * - frames: an HTML5 ad on the page (a same-origin frame) that a blocker stopped by its URL.
 * Everything is same-origin: no request leaves the site, so no consent is needed.
 *
 * API: window.adpresso.detectAdblocker() -> Promise<boolean>, window.adpresso.isAdblockerActive() -> boolean|null,
 * window.adpresso.checkAdblocker( cb ) (legacy callback form). Runs once per page, every caller gets the same result.
 */
(() => {
	// Each class is a generic rule in EasyList (##.ad-unit, ##.ad_unit, ...); several, so one removed rule changes nothing.
	const BAIT_CLASSES = 'ad-unit ad_unit ad-slot adslot ad-wrapper ad_wrapper ad-space adspace ad-holder adholder ad-frame adframe textad googlead ads-box adzone ad-leaderboard ad-rectangle';
	// Some blockers apply their cosmetic filters a moment after the DOM is ready.
	const SECOND_LOOK_MS = 150;
	// A probe that neither loads nor fails (e.g. a very slow network) counts as unknown, not as blocked.
	const PROBE_TIMEOUT_MS = 4000;

	let result = null;
	let pending = null;
	const callbacks = [];

	const config = () => window.adpressoAdblockConfig || {};
	const nextFrame = () => new Promise( ( resolve ) => ( window.requestAnimationFrame || window.setTimeout )( resolve ) );
	const wait = ( ms ) => new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );
	const whenBodyReady = () => new Promise( ( resolve ) => {
		if ( document.body ) {
			resolve();
		} else {
			document.addEventListener( 'DOMContentLoaded', () => resolve(), {once: true} );
		}
	} );

	/**
	 * Whether the bait is hidden. Box checks only where the browser lays out (document.body has a box), so a
	 * DOM without layout (tests) relies on the computed style alone.
	 */
	function isHidden( bait ) {
		if ( !bait.isConnected ) {
			return true;
		}
		const style = window.getComputedStyle( bait );
		if ( style.display === 'none' || style.visibility === 'hidden' ) {
			return true;
		}
		if ( document.body.getClientRects().length > 0 ) {
			return bait.getClientRects().length === 0 || bait.offsetHeight === 0 || bait.offsetWidth === 0;
		}
		return false;
	}

	async function testBait() {
		await whenBodyReady();
		const bait = document.createElement( 'div' );
		bait.className = BAIT_CLASSES;
		bait.setAttribute( 'aria-hidden', 'true' );
		bait.style.cssText = 'position:absolute;top:-1px;left:-1px;width:1px;height:1px;overflow:hidden;pointer-events:none;';
		bait.innerHTML = '&nbsp;';
		document.body.appendChild( bait );
		try {
			await nextFrame();
			if ( isHidden( bait ) ) {
				return true;
			}
			await wait( SECOND_LOOK_MS );
			return isHidden( bait );
		} finally {
			bait.remove();
		}
	}

	/**
	 * @returns {Promise<boolean|null>} true loaded, false blocked/failed, null unknown (timeout).
	 */
	function loadProbe( url ) {
		return new Promise( ( resolve ) => {
			const script = document.createElement( 'script' );
			let settled = false;
			const done = ( value ) => {
				if ( !settled ) {
					settled = true;
					window.clearTimeout( timer );
					script.remove();
					resolve( value );
				}
			};
			const timer = window.setTimeout( () => done( null ), PROBE_TIMEOUT_MS );
			script.async = true;
			script.onload = () => done( true );
			script.onerror = () => done( false );
			script.src = url;
			( document.head || document.documentElement ).appendChild( script );
		} );
	}

	const probeName = ( url ) => String( url ).split( '?' )[0].split( '/' ).pop();

	async function testProbes() {
		const {probes = [], control = ''} = config();
		if ( !probes.length ) {
			return false;
		}
		const [controlOk, ...results] = await Promise.all( [
			control ? loadProbe( control ) : Promise.resolve( true ),
			...probes.map( loadProbe )
		] );
		// The control script failed too: the network is broken, not filtered.
		if ( controlOk === false ) {
			return false;
		}
		const executed = window.adpressoBaitLoaded || {};
		return results.some( ( ok, i ) => ok === false || ( ok === true && !executed[probeName( probes[i] )] ) );
	}

	const whenPageLoaded = () => new Promise( ( resolve ) => {
		if ( document.readyState === 'complete' ) {
			resolve( true );
			return;
		}
		const timer = window.setTimeout( () => resolve( false ), PROBE_TIMEOUT_MS );
		window.addEventListener( 'load', () => {
			window.clearTimeout( timer );
			resolve( true );
		}, {once: true} );
	} );

	/**
	 * Our HTML5 ads are same-origin frames: one a blocker stopped shows its error page (cross-origin, so reading it
	 * throws) or stays about:blank once the page has loaded. A 404 still loads a document, so it never counts.
	 */
	function isFrameBlocked( frame, pageLoaded ) {
		try {
			const href = frame.contentWindow?.location?.href;
			return pageLoaded && ( !href || href === 'about:blank' );
		} catch ( e ) {
			return true;
		}
	}

	async function testHtml5Frames() {
		const {html5Path = ''} = config();
		if ( !html5Path ) {
			return false;
		}
		await whenBodyReady();
		const pageLoaded = await whenPageLoaded();
		return [...document.querySelectorAll( 'iframe[src]' )]
			.filter( ( frame ) => frame.getAttribute( 'src' ).includes( html5Path ) )
			.some( ( frame ) => isFrameBlocked( frame, pageLoaded ) );
	}

	function announce( blocked ) {
		callbacks.splice( 0 ).forEach( ( cb ) => cb( blocked ) );
		if ( blocked && window.adpresso.notifications?.add ) {
			window.adpresso.notifications.add( 'adblock-detected', 'Adblocker detected. Ads could be blocked.', {type: 'warning'} );
		}
		if ( window.AdPresso?.events?.dispatch ) {
			window.AdPresso.events.dispatch( 'adpresso:adblockerDetected', {blocked} );
		}
	}

	function detect() {
		if ( result !== null ) {
			return Promise.resolve( result );
		}
		if ( pending ) {
			return pending;
		}
		// Settles as soon as one signal is positive, else once both are negative.
		pending = new Promise( ( resolve ) => {
			let open = 3;
			const settle = ( blocked ) => {
				if ( blocked ) {
					resolve( true );
				} else if ( --open === 0 ) {
					resolve( false );
				}
			};
			testBait().then( settle, () => settle( false ) );
			testProbes().then( settle, () => settle( false ) );
			testHtml5Frames().then( settle, () => settle( false ) );
		} ).then( ( blocked ) => {
			result = blocked;
			pending = null;
			announce( blocked );
			return blocked;
		} );
		return pending;
	}

	window.adpresso = window.adpresso || {};
	window.adpresso.detectAdblocker = detect;
	window.adpresso.isAdblockerActive = () => result;
	window.adpresso.checkAdblocker = function ( cb ) {
		if ( typeof cb === 'function' ) {
			if ( result !== null ) {
				cb( result );
				return;
			}
			callbacks.push( cb );
		}
		detect();
	};
})();
