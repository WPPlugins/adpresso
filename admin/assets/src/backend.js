/**
 * ads.txt Backup Button handling.
 * TODO: Should be enqueued only on the ads.txt settings page by the ads.txt module.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	document.querySelector( '#ads-txt-backup-button' )?.addEventListener( 'click', async ( event ) => {
		event.preventDefault();
		const response = await fetch( adpressoApiSettings.ajax_url, {
			method:  'POST',
			headers: {'Content-Type': 'application/x-www-form-urlencoded'},
			body:    new URLSearchParams( {
				action:   'adpresso_ads_txt_backup',
				security: adpressoApiSettings2.nonce_ads_txt
			} )
		} );

		const result = await response.json();
		alert( result.data.message );
	} );
} );
