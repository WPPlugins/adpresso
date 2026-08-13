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

	function handleAdRendered( event ) {
		const { adId, groupId, placementId } = event.detail || {};

		// Independent counters: an ad shown via a group counts for both scopes.
		[ adId, groupId, placementId ].forEach( ( scopeId ) => {
			if ( scopeId ) {
				recordImpression( scopeId );
			}
		} );
	}

	AdPresso.events.on( 'adpresso:adRendered', handleAdRendered );

	AdPresso.impressionCapping = { getCount, getLastTimestamp };
} )( window.AdPresso );
