/**
 * AdPresso Global Gates
 * =====================
 *
 * "Show ads for specific user roles" and "Disable ads for bots" are global,
 * page-wide rules (like Privacy consent) - not per-placement conditions.
 *
 * @param {Object} AdPresso - The shared global AdPresso namespace object.
 */
(function ( AdPresso ) {
	'use strict';

	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	let gatesPromise = null;

	/**
	 * Returns the shared, memoized Promise for the current page load.
	 *
	 * @return {Promise<{allowed: boolean, reason?: string}>}
	 */
	function checkGlobalGates() {
		if ( gatesPromise ) {
			return gatesPromise;
		}

		if ( !window.adpressoData?.globalGatesActive ) {
			if ( IS_DEBUG_MODE ) {
				console.log( 'AdPresso Global Gates: No active gates, skipping AJAX check.' );
			}
			gatesPromise = Promise.resolve( { allowed: true } );
			return gatesPromise;
		}

		const formData = new URLSearchParams();
		formData.append( 'action', 'adpresso_check_global_gates' );
		formData.append( '_ajax_nonce', window.adpressoData?.conditionNonce || '' );

		gatesPromise = fetch( window.adpressoData?.ajaxURL, {
			method: 'POST',
			body:   formData
		} )
			.then( ( response ) => {
				if ( !response.ok ) {
					throw new Error( `Network response was not ok: ${response.statusText}` );
				}
				return response.json();
			} )
			.then( ( data ) => {
				if ( !data.success ) {
					throw new Error( data.data?.message || 'Unknown AJAX error from server' );
				}
				const result = { allowed: !!data.data.allowed };
				if ( IS_DEBUG_MODE ) {
					console.log( 'AdPresso Global Gates: Result received:', result );
				}
				return result;
			} )
			.catch( ( error ) => {
				if ( IS_DEBUG_MODE ) {
					console.error( 'AdPresso Global Gates: Check failed, blocking ads as a safe default.', error );
				}
				// Same fail-safe convention as performAjaxConditionCheck() in
				// condition-evaluator.js: treat an unverifiable check as "not met".
				return { allowed: false, reason: 'ajax_error' };
			} );

		return gatesPromise;
	}

	AdPresso.globalGates = {
		check: checkGlobalGates
	};

})( window.AdPresso = window.AdPresso || {} );
