(() => {
	let isAdblockEnabled = null;
	let isChecking = false;
	const callbacks = [];

	function testBaitMethod() {
		return new Promise( ( resolve ) => {
			const bait = Object.assign( document.createElement( 'div' ), {
				className: 'ad-unit ad_unit adsbox pub_300x250',
				style:     'width:1px;height:1px;position:absolute;left:-9999px;top:-9999px;overflow:hidden;'
			} );
			document.body.appendChild( bait );

			requestAnimationFrame( () => {
				const {display, visibility} = window.getComputedStyle( bait );
				const hidden = display === 'none' || visibility === 'hidden';
				bait.remove();
				resolve( hidden );
			} );
		} );
	}

	const testHoneypotScript = () => {
		return typeof window.adpresso_adblocker_test === 'undefined';
	};

	async function detectAdblock() {
		const baitBlocked = await testBaitMethod();
		return baitBlocked || testHoneypotScript();
	}

	const executeCallbacks = ( result ) => {
		while ( callbacks.length ) {
			callbacks.shift()( result );
		}
	};

	window.adpresso = window.adpresso || {};

	window.adpresso.checkAdblocker = function ( cb ) {
		if ( isAdblockEnabled !== null ) {
			if ( typeof cb === 'function' ) {
				cb( isAdblockEnabled );
			}
			return;
		}

		if ( typeof cb === 'function' ) {
			callbacks.push( cb );
		}

		if ( isChecking ) {
			return;
		}

		isChecking = true;

		detectAdblock().then( ( result ) => {
			isAdblockEnabled = result;
			isChecking = false;

			if ( result === true && window.adpresso.notifications?.add ) {
				window.adpresso.notifications.add( 'adblock-detected', 'Adblocker detected. Ads could be blocked.', {
					type: 'warning'
				} );
			}

			executeCallbacks( result );
		} );
	};
})();
