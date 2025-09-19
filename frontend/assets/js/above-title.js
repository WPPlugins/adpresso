const moveAdsAboveHeading = () => {
	const frontendPrefix = window.adpressoData?.frontendPrefix || 'adpresso';
	const adContainers = document.querySelectorAll( '.' + frontendPrefix + '-type-above_title' );
	const heading = document.querySelector( 'main h1, article h1, h1' );

	if ( !heading ) {
		return;
	}

	adContainers.forEach( container => {
		heading.before(container);
	} );
};
document.addEventListener('DOMContentLoaded', moveAdsAboveHeading);
