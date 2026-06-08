(function ( AdPresso ) {
	'use strict';

	const trackedImpressions = new Set();

	function handleAdRendered( event ) {
		const {adElement, adId, groupId, placementId} = event.detail;

		if ( !adElement || adElement.nodeType !== 1 ) {
			return;
		}

		const trackKey = `${placementId}-${adId}`;

		if ( trackedImpressions.has( trackKey ) || adElement.hasAttribute('data-adpresso-tracked') ) {
			return;
		}

		trackedImpressions.add( trackKey );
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
