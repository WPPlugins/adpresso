(function ( AdPresso ) {
	'use strict';

	function handleAdRendered( event ) {
		const {adElement, adId, groupId, placementId} = event.detail;
		if ( adElement.hasAttribute('data-adpresso-tracked') ) {
			return;
		}
		adElement.setAttribute('data-adpresso-tracked', 'true');

		console.log( 'AdPresso: Standard Impression counted for Ad', adId );

		AdPresso.tracking.pushEvent({
			type: 'impression',
			adId,
			groupId,
			placementId
		});
	}

	AdPresso.events.on( 'adpresso:adRendered', handleAdRendered );

})( window.AdPresso );
