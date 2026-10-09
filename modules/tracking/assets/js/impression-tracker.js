(function ( AdPresso, config ) {
	'use strict';

	const trackedImpressions = new Set();
	const trackedAttr = `data-${config?.prefix || 'adpresso'}-tracked`;

	function handleAdRendered( event ) {
		const {adElement, adId, groupId, placementId} = event.detail;

		if ( !adElement || adElement.nodeType !== 1 ) {
			return;
		}

		const trackKey = `${placementId}-${adId}`;

		if ( trackedImpressions.has( trackKey ) || adElement.hasAttribute( trackedAttr ) ) {
			return;
		}

		trackedImpressions.add( trackKey );
		adElement.setAttribute( trackedAttr, 'true' );

		AdPresso.tracking.pushEvent({
			type: 'impression',
			adId,
			groupId,
			placementId
		});
	}

	AdPresso.events.on( 'adpresso:adRendered', handleAdRendered );

})( window.AdPresso, window.adpressoTrackingConfig );
