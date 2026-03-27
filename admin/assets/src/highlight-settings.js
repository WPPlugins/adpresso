/**
 * Checks the URL hash and triggers the highlight and scroll effect.
 */
function processAnchorLink() {
	const HIGHLIGHT_CLASS    = 'setting-field-highlight';
	const HIGHLIGHT_DURATION = 3000; // ms (3 seconds)
	const hash               = window.location.hash;
	if ( ! hash ) {
		return;
	}

	// Remove the '#' from the hash to get the ID
	const targetId = hash.substring( 1 );

	try {
		const targetField = document.getElementById( targetId );
		if ( ! targetField ) {
			return;
		}

		const targetRow = targetField.closest( 'tr' );
		if ( ! targetRow ) {
			return;
		}

		targetRow.scrollIntoView( {behavior: 'smooth', block: 'start'} );
		targetRow.classList.add( HIGHLIGHT_CLASS );

	} catch ( e ) {
		console.error( 'AdPresso Highlight: Error processing anchor link.', e );
	}
}

setTimeout( processAnchorLink, 100 );

document.addEventListener( 'DOMContentLoaded', () => {
	const last_tab = sessionStorage.getItem( 'adpresso_last_tab' ) ?? false;

	if ( last_tab ) {
		window.AdPresso.last_tab = last_tab;
	}
} );
