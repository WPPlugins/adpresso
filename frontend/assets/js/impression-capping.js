/**
 * AdPresso Impression Capping
 * ===========================
 */
window.AdPresso = window.AdPresso || {};

( function ( AdPresso ) {
	'use strict';

	// Generous upper bound so storage doesn't grow unbounded, independent of
	// whatever period a specific Max Impressions condition actually asks for.
	const MAX_TRACKED_WINDOW_MS = 32 * 24 * 60 * 60 * 1000; // ~1 month

	const storageKey = ( scopeId ) => `adpresso_mi_${ scopeId }`;

	// Reads and prunes the timestamp array for a scope id (entries older than maxAgeMs are dropped).
	function readTimestamps( scopeId, maxAgeMs ) {
		let timestamps;
		try {
			timestamps = JSON.parse(
				localStorage.getItem( storageKey( scopeId ) ) || '[]'
			);
		} catch ( e ) {
			timestamps = [];
		}

		if ( ! Array.isArray( timestamps ) ) {
			timestamps = [];
		}

		const cutoff = Date.now() - maxAgeMs;
		return timestamps.filter(
			( ts ) => typeof ts === 'number' && ts > cutoff
		);
	}

	// Appends the current timestamp for a scope id, pruning old entries first.
	function recordImpression( scopeId ) {
		const pruned = readTimestamps( scopeId, MAX_TRACKED_WINDOW_MS );
		pruned.push( Date.now() );
		try {
			localStorage.setItem(
				storageKey( scopeId ),
				JSON.stringify( pruned )
			);
		} catch ( e ) {
			// localStorage unavailable/full - fail silently, capping just won't apply.
		}
	}

	// Returns how many impressions were recorded for a scope id within periodMs.
	function getCount( scopeId, periodMs ) {
		return readTimestamps( scopeId, periodMs ).length;
	}

	// Returns the most recent recorded impression timestamp for a scope id, or null if none.
	function getLastTimestamp( scopeId ) {
		const timestamps = readTimestamps( scopeId, MAX_TRACKED_WINDOW_MS );
		return timestamps.length ? Math.max( ...timestamps ) : null;
	}

	// Same rule as the impression trackers: once per ad and placement instance, so a refresh rotation doesn't count again.
	const countedPerInstance = new WeakMap();

	function isRotationRepeat( detail ) {
		const prefix = window.adpressoData?.frontendPrefix || 'wpap';
		const element = detail.adElement && detail.adElement.nodeType === 1 ? detail.adElement : null;
		const instance = detail.instance || element?.closest( `[data-${ prefix }-wrap]` ) || element;
		if ( !instance ) {
			return false;
		}

		let counted = countedPerInstance.get( instance );
		if ( !counted ) {
			counted = new Set();
			countedPerInstance.set( instance, counted );
		}
		const key = String( detail.adId );
		if ( counted.has( key ) ) {
			return true;
		}
		counted.add( key );

		return false;
	}

	// Share of a slide that must be in its slider's view to count as shown.
	const SLIDE_SHOWN_RATIO = 0.5;

	// Off until a Max Impressions condition on the page asks for it (enable()): nothing stored without a reader.
	let recordingEnabled = false;

	function enable() {
		recordingEnabled = true;
	}

	function handleAdRendered( event ) {
		const { adId, groupId, placementId } = event.detail || {};

		// Independent of consent by design: capping protects the visitor from repeat exposure.
		if ( !recordingEnabled ) {
			return;
		}

		const record = () => {
			if ( isRotationRepeat( event.detail || {} ) ) {
				return;
			}

			// Independent counters: an ad shown via a group counts for both scopes.
			[ adId, groupId, placementId ].forEach( ( scopeId ) => {
				if ( scopeId ) {
					recordImpression( scopeId );
				}
			} );
		};

		// A slide counts once it is shown in its slider, same rule as impression-tracker.js.
		const element = event.detail?.adElement;
		const prefix = window.adpressoData?.frontendPrefix || 'wpap';
		const container = element?.nodeType === 1 && element.closest( `.${ prefix }-slider-slide` )
			? element.closest( `.${ prefix }-slider-container` )
			: null;
		if ( container && typeof IntersectionObserver === 'function' ) {
			const observer = new IntersectionObserver( ( entries ) => {
				if ( entries.some( entry => entry.isIntersecting && entry.intersectionRatio >= SLIDE_SHOWN_RATIO ) ) {
					observer.disconnect();
					record();
				}
			}, { root: container, threshold: SLIDE_SHOWN_RATIO } );
			observer.observe( element );
			return;
		}

		record();
	}

	AdPresso.events.on( 'adpresso:adRendered', handleAdRendered );

	AdPresso.impressionCapping = { getCount, getLastTimestamp, enable };
} )( window.AdPresso );
