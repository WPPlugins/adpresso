document.addEventListener( 'DOMContentLoaded', () => {

	console.log("hier2");
	const counter = document.querySelector( '.adpresso-adblocker-counter' );
	if ( !counter ) {
		return;
	}

	const section = document.querySelector( 'div[data-section-id="adblocker-counter"]' );
	if ( !section ) {
		return;
	}

	// nächstes table.adpresso-accordion-content finden
	let el = section.nextElementSibling;
	while ( el && !(el.tagName === 'TABLE' && el.classList.contains( 'adpresso-accordion-content' )) ) {
		el = el.nextElementSibling;
	}

	if ( !el ) {
		return;
	}

	const firstTd = el.querySelector( 'td' );
	if ( !firstTd ) {
		return;
	}

	// verschieben an den Anfang des ersten td
	firstTd.insertBefore( counter, firstTd.firstChild );

	// einblenden
	counter.style.display = 'flex';

} );
