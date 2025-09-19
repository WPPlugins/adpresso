/**
 * AdPresso - Global "Command Palette" Search
 * ==========================================
 *
 * This script powers the global search bar in the AdPresso admin header.
 * It listens for user input, fetches search results via AJAX, and displays
 * them in a dynamic suggestion list with keyboard navigation.
 */
document.addEventListener( 'DOMContentLoaded', () => {

	const searchInput = document.getElementById( 'adpresso-global-search-input' );
	let resultsContainer = null;
	const ajaxNonce = window.adpressoAdminAjax?.globalSearchNonce || '';
	const ajaxUrl = window.ajaxurl || '';
	const ajaxAction = 'adpresso_global_search';
	const debounceTimeout = 300; // ms

	if ( !searchInput || !ajaxUrl || !ajaxNonce ) {
		console.warn( 'AdPresso Global Search: Required elements or config not found.' );
		return;
	}

	let debounceTimer;

	/**
	 * Debounce function to limit the rate at which a function gets called.
	 * @param {function} func The function to debounce.
	 * @param {number} delay The delay in milliseconds.
	 */
	const debounce = ( func, delay ) => {
		return function ( ...args ) {
			clearTimeout( debounceTimer );
			debounceTimer = setTimeout( () => func.apply( this, args ), delay );
		};
	};

	/**
	 * Fetches search results from the backend.
	 * @param {string} searchTerm The term to search for.
	 */
	const fetchResults = async ( searchTerm ) => {
		if ( searchTerm.length < 2 ) {
			closeResults();
			return;
		}

		showLoadingIndicator();

		const formData = new URLSearchParams();
		formData.append( 'action', ajaxAction );
		formData.append( '_ajax_nonce', ajaxNonce );
		formData.append( 's', searchTerm );

		try {
			const response = await fetch( ajaxUrl, {
				method: 'POST',
				body:   formData
			} );
			if ( !response.ok ) {
				throw new Error( `Network response was not ok: ${response.statusText}` );
			}
			const data = await response.json();
			if ( data.success ) {
				renderResults( data.data );
			} else {
				throw new Error( data.data?.message || 'Unknown error' );
			}
		} catch ( error ) {
			console.error( 'AdPresso Global Search: AJAX request failed.', error );
			showErrorMessage( 'Search request failed.' );
		}
	};

	/**
	 * Renders the search results in a dropdown list.
	 * @param {Array} results An array of result objects.
	 */
	function renderResults( results ) {
		if ( !resultsContainer ) {
			createResultsContainer();
		}
		resultsContainer.innerHTML = ''; // Clear previous results

		if ( results.length === 0 ) {
			const noResultsItem = document.createElement( 'li' );
			noResultsItem.className = 'adpresso-search-result-item no-results';
			noResultsItem.textContent = 'No results found.';
			resultsContainer.appendChild( noResultsItem );
			resultsContainer.style.display = 'block';
			return;
		}

		results.forEach( item => {
			const li = document.createElement( 'li' );
			li.className = `adpresso-search-result-item result-type--${item.type_slug}`;

			const link = document.createElement( 'a' );
			link.href = item.url;

			const titleSpan = document.createElement( 'span' );
			titleSpan.className = 'result-title';
			titleSpan.textContent = item.title;

			const contextSpan = document.createElement( 'span' );
			contextSpan.className = 'result-context';
			contextSpan.textContent = `${item.type}${item.context ? ' - ' + item.context : ''}`;

			link.appendChild( titleSpan );

			if ( item.description ) {
				const descriptionSpan = document.createElement( 'span' );
				descriptionSpan.className = 'result-description';
				descriptionSpan.textContent = item.description;
				link.appendChild( descriptionSpan );
			}

			link.appendChild( contextSpan );
			li.appendChild( link );
			resultsContainer.appendChild( li );
		} );

		resultsContainer.style.display = 'block';
	}

	/**
	 * Creates the container for the search results list if it doesn't exist.
	 */
	function createResultsContainer() {
		if ( resultsContainer ) {
			return;
		}
		resultsContainer = document.createElement( 'ul' );
		resultsContainer.id = 'adpresso-global-search-results';
		resultsContainer.className = 'adpresso-search-results';
		// Fügt die Liste IN den Container ein (die korrekte Lösung)
		searchInput.parentNode.appendChild( resultsContainer );
	}

	/**
	 * Displays a loading indicator in the results container.
	 */
	function showLoadingIndicator() {
		if ( !resultsContainer ) {
			createResultsContainer();
		}
		resultsContainer.innerHTML = '<li class="adpresso-search-result-item is-loading">Loading...</li>';
		resultsContainer.style.display = 'block';
	}

	/**
	 * Displays an error message in the results container.
	 */
	function showErrorMessage( message ) {
		if ( !resultsContainer ) {
			createResultsContainer();
		}
		resultsContainer.innerHTML = `<li class="adpresso-search-result-item is-error">${message}</li>`;
		resultsContainer.style.display = 'block';
	}

	/**
	 * Closes the results dropdown.
	 */
	function closeResults() {
		if ( resultsContainer ) {
			resultsContainer.style.display = 'none';
		}
	}

	/**
	 * Handles keyboard navigation within the results list.
	 * @param {KeyboardEvent} e The keyboard event.
	 */
	function handleKeyboardNavigation( e ) {
		if ( !resultsContainer || resultsContainer.style.display === 'none' ) {
			return;
		}

		const items = resultsContainer.querySelectorAll( '.adpresso-search-result-item a' );
		if ( items.length === 0 ) {
			return;
		}

		const activeItem = resultsContainer.querySelector( '.result-item-active' );
		let currentIndex = activeItem ? Array.from( items ).indexOf( activeItem.parentNode ) : - 1;

		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			currentIndex = (currentIndex + 1) % items.length;
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			currentIndex = (currentIndex - 1 + items.length) % items.length;
		} else if ( e.key === 'Enter' ) {
			e.preventDefault();
			if ( activeItem ) {
				activeItem.click();
			} else if ( items.length > 0 ) {
				items[0].click(); // Go to the first result if none is active
			}
			return;
		} else if ( e.key === 'Escape' ) {
			closeResults();
			return;
		} else {
			return;
		}

		if ( activeItem ) {
			activeItem.classList.remove( 'result-item-active' );
		}
		if ( items[currentIndex] ) {
			items[currentIndex].parentNode.classList.add( 'result-item-active' );
			items[currentIndex].focus(); // For accessibility
		}
	}

	// --- Event Listeners ---

	// Debounced fetch on input
	searchInput.addEventListener( 'input', debounce( ( e ) => {
		fetchResults( e.target.value );
	}, debounceTimeout ) );

	// Keyboard navigation
	searchInput.addEventListener( 'keydown', handleKeyboardNavigation );

	// Close on Escape key press
	searchInput.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Escape' ) {
			closeResults();
		}
	} );

	// Close when clicking outside
	document.addEventListener( 'click', ( e ) => {
		if ( !searchInput.contains( e.target ) && (!resultsContainer || !resultsContainer.contains( e.target )) ) {
			closeResults();
		}
	} );

	// Focus search on hotkey
	searchInput.addEventListener( 'focus', () => {
		if ( searchInput.value.length >= 2 ) {
			fetchResults( searchInput.value );
		}
	} );
} );
