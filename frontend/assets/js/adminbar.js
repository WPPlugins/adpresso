/**
 * AdPresso Admin Bar Debugger Frontend Logic
 * ======================================
 *
 * Reads the debug data provided by the backend via wp_localize_script ('adpressoData').
 * Refreshes the WordPress Admin Bar entries for AdPresso Placements:
 * sets CSS classes based on the backend status (ssr, js, skipped, hook_fired).
 * Adds data attributes for skipped elements.
 * adds type badges for placements and items (Ads/Groups).
 * shows basic info about the linked item.
 * Lists candidate ads for groups.
 */
document.addEventListener( 'DOMContentLoaded', () => {

	if ( typeof window.adpressoData === 'undefined' ) {
		// Stop, when debug mode is not active or data is missing.
		return;
	}
	const {
		frontendPrefix: frontendPrefix = 'adpresso',
		adpressoDebugActive,
		adpressoDebugData:           data,
		adpressoFiredHookPlacements: firedHooks
	} = window.adpressoData;

	if ( !adpressoDebugActive || !data || !firedHooks ) {
		return;
	}
	const adminBar = document.getElementById( 'wp-admin-bar-adpresso-debug-default' );

	// Stop, when no admin bar found.
	if ( !adminBar ) {
		console.error( 'AdPresso Debug Bar JS: Could not find the main debug list (#wp-admin-bar-adpresso-debug-default).' );
		return;
	}

	console.log( 'AdPresso Debug Bar JS: Initializing...', {data, firedHooks} );

	/**
	 * Helper function to create a type badge span element.
	 *
	 * @param {string} type - the type (e.g. 'header', 'ad', 'group').
	 * @param {boolean} isItem - True, when it's an item badge
	 * @returns {HTMLElement|null} - The badge element.
	 */
	function createTypeBadge( type, isItem = false ) {
		if ( !type ) {
			return null;
		}
		const badge = document.createElement( 'span' );
		const className = type.toLowerCase().replace( /[^a-z0-9]+/g, '-' );
		// Set classes: base class, type-specific class, item marker
		badge.className = `adpresso-debug-badge adpresso-debug-type-badge adpresso-debug-type-${className}`;
		if ( isItem ) {
			badge.classList.add( 'adpresso-debug-item-badge' );
		} else {
			badge.classList.add( 'adpresso-debug-placement-badge' );
		}
		badge.textContent = type;
		return badge;
	}

	/**
	 * Creates an action icon span element (Dashicon) with classes instead of inline styles.
	 *
	 * @param {string} className - Additional class for the icon (e.g. 'adpresso-debug-edit-icon').
	 * @param {string} dashicon - The dashicon class name (e.g. 'dashicons-edit').
	 * @param {string} title - The tooltip title for the icon.
	 * @returns {HTMLElement} - The icon element.
	 */
	function createActionIcon( className, dashicon, title ) {
		const icon = document.createElement( 'span' );
		icon.className = `adpresso-debug-action-icon ${className} dashicons ${dashicon}`;
		icon.title = title;

		return icon;
	}

	/**
	 * Adds basic info to the successfully processed item (Ad/Group).
	 * @param {Element} parentLiNode - The <li> element of the Admin Bar.
	 * @param {object} item - debug data for the processed item.
	 * @param {Element} titleElement - The element (.ab-item > .adpresso-debug-title-area) to append info/badges to.
	 */
	function appendItemInfo( parentLiNode, item, titleElement ) {
		const infoSpan = document.createElement( 'span' );
		infoSpan.className = 'adpresso-debug-item-info adpresso-debug-col adpresso-debug-col-4';
		infoSpan.textContent = `➔ ${item.type === 'group' ? 'Group' : 'Ad'} #${item.id}: ${item.name || '(No Name)'}`;
		titleElement.appendChild( infoSpan );

		const itemBadge = createTypeBadge( item.type, true );
		if ( itemBadge ) {
			titleElement.appendChild( itemBadge );
		}

		// Anzeigenliste für Gruppen
		if ( item.type === 'group' && Array.isArray( item.candidate_ads ) && item.candidate_ads.length > 0 ) {
			parentLiNode.classList.add( 'adpresso-debug-group-item' );
			const adList = document.createElement( 'ul', {class: 'adpresso-debug-ad-list'} );
			item.candidate_ads.forEach( ad => {
				if ( !ad || typeof ad !== 'object' ) {
					return;
				}
				const listItem = document.createElement( 'li', {'data-ad-id': ad.id} );
				listItem.classList.add( 'adpresso-debug-ad-item', 'debug-ad-status-pending' );
				const textNode = document.createTextNode( `↳ Ad #${ad.id}: ${ad.name || '(No Name)'} ` );
				listItem.appendChild( textNode );
				const adBadge = createTypeBadge( ad.type, true );
				if ( adBadge ) {
					listItem.appendChild( adBadge );
				}
				// Add edit icon
				const actionsContainer = document.createElement( 'div' );
				actionsContainer.className = 'adpresso-debug-actions';
				const editIcon = createActionIcon( 'adpresso-debug-edit-icon', 'dashicons-edit', 'Edit Item' );
				editIcon.addEventListener( 'click', ( e ) => {
					e.preventDefault();
					e.stopPropagation();
					window.open( `/wp-admin/post.php?post=${ad.id}&action=edit`, '_blank' );
				} );
				actionsContainer.appendChild( editIcon );
				listItem.appendChild( actionsContainer );
				adList.appendChild( listItem );
			} );
			// Füge Liste nach dem Haupt-DIV (.ab-item) innerhalb des LI ein
			const abItemElement = parentLiNode.querySelector( '.adpresso-debug-content-wrapper' );
			if ( abItemElement && abItemElement.parentNode === parentLiNode ) {
				parentLiNode.insertBefore( adList, abItemElement.nextSibling );
			} else {
				parentLiNode.appendChild( adList );
			}
		}
	}

	/**
	 * Adds info to the skipped item (Ad/Group) in the Admin Bar.
	 *
	 * @param {Element} parentLiNode - The <li> element of the Admin Bar.
	 * @param {object} item - Debug data for the skipped item.
	 * @param {Element} titleElement - The element (.ab-item > .adpresso-debug-title-area) to append info/badges to.
	 */
	function appendSkippedItemInfo( parentLiNode, item, titleElement ) {
		const info = document.createElement( 'span', {class: 'adpresso-debug-item-info-skipped'} );
		info.textContent = `(Item: ${item.type === 'group' ? 'Group' : 'Ad'} #${item.id}: ${item.name || '(No Name)'})`;
		titleElement.appendChild( info );

		const badge = createTypeBadge( item.type, true );
		if ( badge ) {
			titleElement.appendChild( badge );
		}
	}

	// Update the Admin Bar entries for each placement
	for ( const placementId in data ) {
		if ( Object.hasOwnProperty.call( data, placementId ) ) {
			const placement = data[placementId];
			const nodeId = `wp-admin-bar-adpresso-debug-pl-${placementId}`;
			const nodeElement = document.getElementById( nodeId );

			if ( !nodeElement ) {
				continue;
			}

			const contentElement = nodeElement.querySelector( '.ab-item' );
			if ( !contentElement ) {
				continue;
			}

			nodeElement.classList.add( 'adpresso-debug-item' );
			if ( nodeElement.classList.contains( 'menupop' ) ) {
				nodeElement.classList.add( 'menupop' );
			}

			nodeElement.removeAttribute( 'data-reason' );
			const baseTitle = nodeElement.getAttribute( 'title' )?.split( '\nReason:' )[0].split( '\nNote:' )[0] || '';
			nodeElement.setAttribute( 'title', baseTitle );
			if ( contentElement ) {
				contentElement.setAttribute( 'title', baseTitle );
			}

			const outputMode = placement.output_mode || 'unknown';
			const hookDidFire = firedHooks.includes( Number( placementId ) ) || outputMode === 'js';
			let statusClass = `debug-status-${outputMode.toLowerCase()}`;
			let finalReason = placement.skip_reason || '';
			let isErrorState = (outputMode === 'skipped');
			const processed = (outputMode === 'ssr' || outputMode === 'js');

			if ( processed && !hookDidFire ) {
				statusClass = 'debug-status-hook-not-fired';
				isErrorState = true;
				finalReason = 'Note: Output hook did not fire.';
				nodeElement.classList.add( 'debug-hook-not-fired' );
			}

			const skipReason = nodeElement.getAttribute( 'data-reason' );
			if ( skipReason && !isErrorState && outputMode !== 'skipped' ) {
				statusClass = 'debug-status-skipped-frontend';
				isErrorState = true;
				finalReason = skipReason;
			}

			nodeElement.classList.add( statusClass );

			if ( finalReason ) {
				nodeElement.setAttribute( 'data-reason', finalReason );
				nodeElement.setAttribute( 'title', `${baseTitle}\nReason: ${finalReason}` );
				if ( contentElement ) {
					contentElement.setAttribute( 'title', `${baseTitle}\nReason: ${finalReason}` );
				}
			}

			if ( isErrorState ) {
				nodeElement.classList.add( 'debug-text-red', 'debug-strikethrough' );
			} else if ( processed && hookDidFire && !skipReason ) {
				nodeElement.classList.add( 'debug-text-green' );
			}

			// Remove potentially old dynamically added elements
			nodeElement.querySelectorAll( '.adpresso-debug-type-badge, .adpresso-debug-item-info, .adpresso-debug-item-info-skipped, .adpresso-debug-ad-list, .adpresso-debug-actions' ).forEach( el => el.remove() );

			const col2 = document.createElement( 'span' );
			col2.classList.add( 'adpresso-debug-col', 'adpresso-debug-col-2' );
			col2.appendChild( document.createTextNode( ' (' + outputMode.toUpperCase() + ')' ) );
			contentElement.appendChild( col2 );

			const col3 = document.createElement( 'span' );
			col3.classList.add( 'adpresso-debug-col', 'adpresso-debug-col-3' );
			const placementBadge = createTypeBadge( placement.type, false );
			if ( placementBadge ) {
				col3.appendChild( placementBadge );

			}
			contentElement.appendChild( col3 );

			if ( placement.item && processed && hookDidFire && !isErrorState ) {
				appendItemInfo( nodeElement, placement.item, contentElement );
			} else if ( placement.item && outputMode === 'skipped' ) {
				appendSkippedItemInfo( nodeElement, placement.item, contentElement );
			}

			const actionsContainer = document.createElement( 'div' );
			actionsContainer.className = 'adpresso-debug-actions';
			actionsContainer.style.marginLeft = 'auto';

			const editIcon = createActionIcon( 'adpresso-debug-edit-icon', 'dashicons-edit', 'Edit Placement' );
			actionsContainer.appendChild( editIcon );

			if ( processed && placement.data.frontend_config_data.should_wrap && placement.public_id ) {
				const jumpIcon = createActionIcon( 'adpresso-debug-jump-icon', 'dashicons-redo', 'Jump to Placement' );
				jumpIcon.setAttribute( 'data-jump-target-id', placement.public_id );
				actionsContainer.appendChild( jumpIcon );
			}
			nodeElement.appendChild( actionsContainer );

		}
	}

	// Listener for edit/jump icons
	adminBar.addEventListener( 'click', ( event ) => {
		const target = event.target;

		// Edit Icon Click
		if ( target.matches( '.adpresso-debug-edit-icon' ) ) {
			event.preventDefault();
			event.stopPropagation();
			const parentLi = target.closest( 'li.adpresso-debug-item' );
			const editUrl = parentLi?.dataset.editUrl;
			if ( editUrl ) {
				window.open( editUrl, '_blank' );
			} else {
				console.error( 'AdPresso Debug Bar JS: Edit URL not found on parent LI.' );
			}
		}

		// Jump Icon Click
		if ( target.matches( '.adpresso-debug-jump-icon' ) ) {
			event.preventDefault();
			event.stopPropagation();
			const publicId = target.dataset.jumpTargetId;
			if ( publicId ) {
				const wrapperSelector = `wpap-pl-${publicId}`;
				const placeholderSelector = `#adpresso-pl-${publicId}`;
				let targetElement = document.getElementById( wrapperSelector );
				if ( !targetElement ) {
					targetElement = document.getElementById( placeholderSelector.substring( 1 ) );
				}

				if ( targetElement ) {
					targetElement.scrollIntoView( {behavior: 'smooth', block: 'center'} );
					targetElement.style.transition = 'outline 0.1s ease-in-out';
					targetElement.style.outline = '3px solid blue';
					setTimeout( () => {
						if ( targetElement ) {
							targetElement.style.outline = '';
						}
					}, 1500 );
				} else {
					alert( `AdPresso: Placement element for #${publicId} not found on the page.` );
				}
			}
		}
	} );

	// Listener for Placement Toggle
	const placementToggle = document.getElementById( 'wp-admin-bar-adpresso-debug-toggle-placements' );
	if ( placementToggle ) {
		placementToggle.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			event.stopPropagation();
			const placements = document.querySelectorAll( 'li.debug-strikethrough' );
			placements.forEach( placement => {
				if ( placement.style.display === 'none' ) {
					placement.style.display = '';
				} else {
					placement.style.display = 'none';
				}
			} );
		} );
	}

	// Listener for Highlight Toggle
	const highlightToggle = document.getElementById( 'wp-admin-bar-adpresso-debug-highlight-toggle' );
	if ( highlightToggle ) {
		highlightToggle.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			event.stopPropagation();
			const isActive = highlightToggle.classList.toggle( 'active' );
			const placementElements = document.querySelectorAll(
				'[class*="' + frontendPrefix + '-placement-"], [id*="' + frontendPrefix + '-pl-"]'
			);

			placementElements.forEach( el => {
				if (
					el.matches( '[class*="' + frontendPrefix + '-placement-"]' ) ||
					el.matches( '[id*="' + frontendPrefix + '-pl-"]' )
				) {
					el.classList.toggle( 'adpresso-debug-highlight', isActive );
				}
			} );
		} );
	}

	console.log( 'AdPresso Debug Bar JS: Initialization complete.' );

} );
