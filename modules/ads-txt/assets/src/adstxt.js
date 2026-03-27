/**
 * ads.txt Backup Button handling.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	const backupButton = document.querySelector( '#ads-txt-backup-button' );

	backupButton?.addEventListener( 'click', async ( event ) => {
		event.preventDefault();
		backupButton.disabled = true;

		try {
			const response = await fetch( adpressoAdminAjax.ajaxUrl, {
				method:  'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body:    new URLSearchParams( {
					action:   'adpresso_ads_txt_backup',
					security: adpressoAdminAjax.adsTxtNonce
				} )
			} );

			if ( !response.ok ) {
				throw new Error( `HTTP error! status: ${response.status}` );
			}

			const result = await response.json();
			const message = result?.data?.message || result?.data || 'Backup action completed.';
			alert( message );

		} catch ( error ) {
			console.error( 'AdPresso Backup Error:', error );
			alert( 'A network or server error occurred. Please check the console.' );
		} finally {
			backupButton.disabled = false;
		}
	} );
} );
