document.addEventListener( 'DOMContentLoaded', () => {

	(function () {
		const STORAGE_KEY = 'adpresso_adblock_check_done';

		// Checks if already counted. Without storage (it throws where the browser denies it) nothing is counted.
		try {
			if ( sessionStorage.getItem( STORAGE_KEY ) ) {
				return;
			}
		} catch ( e ) {
			return;
		}

		// Checks if honey pot is available.
		if ( typeof window.adpresso === 'undefined' || typeof window.adpresso.checkAdblocker !== 'function' ) {
			console.warn( 'AdPresso: Adblocker detection not available.' );
			return;
		}

		window.adpresso.checkAdblocker( function ( isEnabled ) {
			fetch( adpresso_adblocker_counter_config.rest_url, {
				method:  'POST',
				headers: {
					'Content-Type':       'application/json',
					'X-ADPRESSO-Request': '1'
				},
				body:    JSON.stringify( {
					is_blocked: isEnabled
				} )
			} )
				.then( ( res ) => {
					if ( !res.ok ) {
						throw new Error( 'Network response was not ok' );
					}
					return res.json();
				} )
				.then( () => {
					sessionStorage.setItem( STORAGE_KEY, '1' );
				} )
				.catch( ( err ) => {
					console.error( 'AdPresso Adblocker Counter: Request failed.', err );
				} );

		} );
	})();
} );
