(function ( AdPresso, config ) {
	'use strict';

	const prefix = config?.prefix || 'adpresso';
	// Ad IDs counted per placement instance: a refresh rotation keeps its instance, a repeated copy is a new one.
	const trackedImpressions = new WeakMap();
	const trackedAttr = `data-${prefix}-tracked`;
	const trackingOn = `[data-${prefix}-t="1"]`;
	const sliderContainer = `.${prefix}-slider-container`;
	const sliderSlide = `.${prefix}-slider-slide`;
	// Share of a slide that must be in its slider's view to count as shown.
	const SLIDE_SHOWN_RATIO = 0.5;

	// Only ads with tracking on, like the SSR scan: the renderer marks them, an event can say so itself (background <style>).
	function isTracked( detail ) {
		const el = detail.adElement;
		return detail.tracked === true || !!( el.matches( trackingOn ) || el.closest( trackingOn ) || el.querySelector( trackingOn ) );
	}

	function handleAdRendered( event ) {
		const {adElement, adId, groupId, placementId, instance} = event.detail;

		if ( !adElement || adElement.nodeType !== 1 || !isTracked( event.detail ) ) {
			return;
		}

		// JS path: the controller; SSR: the placement wrapper, or the ad itself for unwrapped output.
		const instanceKey = instance || adElement.closest( `[data-${prefix}-wrap]` ) || adElement;
		let trackedAds = trackedImpressions.get( instanceKey );
		if ( !trackedAds ) {
			trackedAds = new Set();
			trackedImpressions.set( instanceKey, trackedAds );
		}

		const trackKey = String( adId );

		if ( trackedAds.has( trackKey ) || adElement.hasAttribute( trackedAttr ) ) {
			return;
		}
		adElement.setAttribute( trackedAttr, 'true' );

		const count = () => {
			if ( trackedAds.has( trackKey ) ) {
				return;
			}
			trackedAds.add( trackKey );
			AdPresso.tracking.pushEvent({
				type: 'impression',
				adId,
				groupId,
				placementId
			});
		};

		const start = () => {
			// A slide counts once it is shown in its slider, like a refresh rotation, not every slide on load.
			const container = adElement.closest( sliderSlide ) ? adElement.closest( sliderContainer ) : null;
			if ( container && typeof IntersectionObserver === 'function' ) {
				const observer = new IntersectionObserver( ( entries ) => {
					if ( entries.some( entry => entry.isIntersecting && entry.intersectionRatio >= SLIDE_SHOWN_RATIO ) ) {
						observer.disconnect();
						count();
					}
				}, {root: container, threshold: SLIDE_SHOWN_RATIO} );
				observer.observe( adElement );
				return;
			}

			count();
		};

		// An HTML5 ad counts once its frame loaded, never when an ad blocker stopped it.
		const loaded = AdPresso.tracking.whenAdLoaded ? AdPresso.tracking.whenAdLoaded( adElement ) : true;
		if ( loaded === true ) {
			start();
		} else {
			loaded.then( ( ok ) => ok && start() );
		}
	}

	AdPresso.events.on( 'adpresso:adRendered', handleAdRendered );

})( window.AdPresso, window.adpressoTrackingConfig );
