document.addEventListener( 'DOMContentLoaded', () => {

	(function () {
		const STORAGE_KEY = 'adpresso_adblock_check_done';

		// Checks if already counted.
		if ( sessionStorage.getItem( STORAGE_KEY ) ) {
			console.log( 'Already counted' );
			return;
		}

		// Checks if honey pot is available.
		if ( typeof window.adpresso === 'undefined' || typeof window.adpresso.checkAdblocker !== 'function' ) {
			console.warn( 'AdPresso: Adblocker detection not available.' );
			return;
		}

		window.adpresso.checkAdblocker( function ( isEnabled ) {
			const formData = new FormData();
			formData.append( 'action', 'adpresso_adblock_counter' );
			formData.append( 'is_blocked', isEnabled ? '1' : '0' );
			formData.append( 'nonce', adpresso_adblock_ajax.nonce );

			fetch( adpresso_adblock_ajax.ajax_url, {
				method:      'POST',
				credentials: 'same-origin',
				headers:     {
					'X-ADPRESSO-Request': '1'
				},
				body:        formData
			} )
				.then( ( res ) => res.json() )
				.then( ( data ) => {
					if ( data.success ) {
						console.info( 'AdPresso Adblocker Counter: Counted' );
						sessionStorage.setItem( STORAGE_KEY, '1' );
					} else {
						console.warn( 'AdPresso Adblocker Counter: Issue with counting.', data );
					}
				} )
				.catch( ( err ) => {
					console.error( 'AdPresso Adblocker Counter: AJAX issue.', err );
				} );
		} );
	})();
} );
