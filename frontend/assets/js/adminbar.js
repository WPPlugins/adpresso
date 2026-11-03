/**
 * AdPresso Admin Bar Debugger
 */
document.addEventListener( 'DOMContentLoaded', () => {

	const w = window;
	if ( typeof w.adpressoData === 'undefined' ) {
		return;
	}

	const {
		frontendPrefix = 'wpap',
		adpressoDebugData:           debugData,
		adpressoDebugActive:         debugLevel,
		adpressoFiredHookPlacements: firedHooks = []
	} = w.adpressoData;

	if ( !debugData || debugLevel < 1 ) {
		return;
	}

	// Helper Functions ---
	const el = ( tag, className = '', text = '' ) => {
		const element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( text ) {
			element.textContent = text;
		}
		return element;
	};

	const icon = ( iconClass, tooltip = '' ) => {
		const i = el( 'span', `dashicons ${iconClass}` );
		if ( tooltip ) {
			i.title = tooltip;
		}
		return i;
	};

	const createEditBtn = ( url, tooltip = 'Edit in Backend' ) => {
		if ( !url ) {
			return null;
		}
		const a = el( 'a', 'adpresso-edit-link' );
		a.href = url;
		a.target = '_blank';
		a.append( icon( 'dashicons-edit', tooltip ) );
		a.onclick = ( e ) => e.stopPropagation();
		return a;
	};

	/**
	 * Check if the output hook was fired.
	 */
	const hasHookFired = ( entry ) => {
		// Check db_id and uid for virtual items.
		const id = entry.db_id || entry.uid;
		return firedHooks.includes( id ) || firedHooks.includes( parseInt( id ) ) || firedHooks.includes( String( id ) );
	};

	/**
	 * Creates the tooltip for the entity.
	 *
	 * @param entry
	 * @param liveStatus
	 */
	const buildTooltip = ( entry, liveStatus = null ) => {
		let lines = [];
		lines.push( `Placement #${entry.db_id || entry.uid}: ${entry.title}` );

		const exec = entry.execution || {};
		const status = liveStatus || exec.status;
		const hookFired = hasHookFired( entry );
		const isSkipped = exec.status === 'skipped';

		// Check status.
		const isManual = entry.badge && entry.badge.type === 'manual';
		if ( isSkipped ) {
			lines.push( `❌ SKIPPED: ${exec.skip_reason || entry.data.skip_reason || 'Condition check failed (Unknown reason)'}` );
		} else if ( exec.status === 'success' && !hookFired && !liveStatus && !isManual ) {
			lines.push( `⚠️ WARNING: Output Hook did not fire!` );
			lines.push( `   The placement is valid and active, but the theme hook` );
			lines.push( `   was not called on this page.` );
		} else if ( exec.status === 'success' || status === 'rendered' ) {
			lines.push( `✅ Status: Success (${exec.output_mode || 'SSR'})` );
			if ( exec.output_mode === 'js' ) {
				lines.push( `🧩 Why JS?` );
				const reasons = exec.js_reasons && exec.js_reasons.length ? exec.js_reasons : [ 'No specific reason recorded (forced by a custom filter or an unlisted source).' ];
				reasons.forEach( reason => lines.push( `   - ${reason}` ) );
			}
		} else if ( status === 'fallback' ) {
			lines.push( `⚠️ FALLBACK: Primary item failed. Using fallback.` );
		} else {
			lines.push( `ℹ️ Status: ${exec.status}` );
		}

		if ( entry.payload ) {
			const p = entry.payload;
			if ( p.info ) {
				const i = p.info;
				lines.push( `⚙️ Group Config: Mode=${i.output}, Visible ads=${i.visible_ads}, Random=${i.random}` );
			}
			const pType = ( p.type || 'unknown' ).toUpperCase();
			const pId = p.id || '0';
			const pStatus = p.status || 'unknown';
			lines.push( `📦 Payload: ${pType} #${pId} (${pStatus})` );
			if ( p.status && p.status !== 'valid' && p.checks ) {
				const failed = Object.entries( p.checks ).filter( ( [k, v] ) => !v ).map( ( [k] ) => k ).join( ', ' );
				if ( failed ) {
					lines.push( `   Failed Checks: ${failed}` );
				}
			}
		}

		return lines.join( '\n' );
	};

	const getReasonBadgeData = ( status, reason, hookFired = true ) => {
		if ( ! status || status === 'valid' || status === 'rendered' || status === 'displayed_js' ) {
			return null;
		}

		// Hook wasn't fired
		if ( status === 'success' && ! hookFired ) {
			return { label: 'Not Triggered', class: 'reason-not-triggered' };
		}

		if ( status === 'success' ) {
			return null;
		}

		// In-progress/informational live statuses (initialized_js, lazy_init, consent-accepted, ...) get no reason badge.
		if ( status !== 'skipped' && status !== 'error' && ! status.includes( 'rejected' ) ) {
			return null;
		}

		const r = ( reason || '' ).toLowerCase();

		if ( status === 'consent-rejected' || r.includes( 'privacy' ) || r.includes( 'consent' ) ) {
			return { label: 'Privacy', class: 'reason-privacy' };
		}
		if ( r.includes( 'draft' ) ) {
			return { label: 'Draft', class: 'reason-draft' };
		}
		if ( r.includes( 'limit reached' ) || r.includes( 'only once' ) || r.includes( 'invalid' ) ) {
			return { label: 'Once', class: 'reason-limit' };
		}
		if ( r.includes( 'no item' ) || r.includes( 'no ad found' ) ) {
			return { label: 'No Item', class: 'reason-no-item' };
		}
		if ( r.includes( 'adblock' ) ) {
			return { label: 'AdBlock', class: 'reason-adblock' };
		}
		if ( r.includes( 'condition' ) || r.includes( 'evaluator' ) ) {
			return { label: 'Conditions', class: 'reason-conditions' };
		}
		if ( r.includes( 'not triggered' ) || r.includes( 'hook did not fire' ) ) {
			return { label: 'Not Triggered', class: 'reason-not-triggered' };
		}
		if ( r.includes( 'context' ) || r.includes( 'archive' ) ) {
			return { label: 'Context', class: 'reason-skipped' };
		}

		if ( reason ) {
			return { label: 'Skipped', class: 'reason-skipped' };
		}

		if ( status === 'skipped' ) {
			return { label: 'Skipped', class: 'reason-skipped' };
		}

		return null;
	};

	// Render Components ---
	const renderHeader = ( entry, li ) => {
		const header = el( 'div', 'adpresso-debug-header' );
		const virtual = !entry.db_id;
		const exec = entry.execution || {};

		// ID & Title
		if ( virtual ) {
			header.append( el( 'span', 'adpresso-id', `#Virtual` ) );
		} else {
			header.append( el( 'span', 'adpresso-id', `#${entry.db_id}` ) );
			header.append( el( 'span', 'adpresso-title', entry.title || '(No Title)' ) );
		}

		// Badges
		const hookFired = hasHookFired( entry );
		const reasonBadge = getReasonBadgeData( exec.status, entry.payload?.skip_reason || exec.skip_reason, hookFired );
		if ( reasonBadge ) {
			const b = el( 'span', `adpresso-badge ${reasonBadge.class}`, reasonBadge.label );
			const displayReason = entry.payload?.skip_reason || exec.skip_reason;
			if ( displayReason ) {
				b.title = displayReason;
			}
			header.append( b );
		}

		// A. Placement Type Badge (Header, Content, Footer...)
		if ( entry.badge && entry.badge.type && !virtual ) {
			const typeClass = entry.badge.type.toLowerCase().replace( /[^a-z0-9]/g, '-' );
			header.append( el( 'span', `adpresso-badge type-${typeClass}`, entry.badge.label || entry.badge.type ) );
		}

		// B. Privacy Badge
		if ( exec.status && exec.status.includes( 'consent-rejected' ) && ! reasonBadge ) {
			header.append( el( 'span', 'adpresso-badge is-privacy-blocked', 'Privacy Blocked' ) );
		}

		if ( entry.payload && entry.payload.ignore_privacy ) {
			header.append( el( 'span', 'adpresso-badge is-privacy-ignored', 'Privacy Ignored' ) );
		}

		// C. Output Mode Badge
		if ( exec.output_mode ) {
			const mode = exec.output_mode.toUpperCase();
			header.append( el( 'span', `adpresso-badge is-${exec.output_mode}`, mode ) );

			if ( exec.output_mode === 'js' ) {
				const reasons = exec.js_reasons && exec.js_reasons.length ? exec.js_reasons : [ 'No specific reason recorded (forced by a custom filter or an unlisted source).' ];
				const reasonsTooltip = `Why JS?\n${reasons.map( r => `- ${r}` ).join( '\n' )}`;
				const reasonsIcon = icon( 'dashicons-info-outline', reasonsTooltip );
				reasonsIcon.classList.add( 'adpresso-js-reasons-icon' );
				header.append( reasonsIcon );
			}
		}

		// C. Trigger Badge (Shortcode/Block)
		if ( exec.trigger && !['ssr', 'unknown'].includes( exec.trigger ) ) {
			let triggerLabel = exec.trigger.replace( 'manual_', '' );
			header.append( el( 'span', `adpresso-badge is-trigger`, triggerLabel ) );
		}

		// 3. Actions
		const actions = el( 'div', 'adpresso-actions' );
		const nodeId = `wp-admin-bar-adpresso-debug-pl-${entry.uid}`;

		if ( entry.edit_url ) {
			const editBtn = createEditBtn( entry.edit_url, 'Edit Placement' );
			actions.append( editBtn );
		}

		// Jump Icon
		if ( entry.public_id && exec.status === 'success' && hasHookFired( entry ) ) {
			const jumpBtn = icon( 'dashicons-visibility', 'Scroll to element' );
			jumpBtn.onclick = ( e ) => {
				e.preventDefault();
				const selector = `[data-${frontendPrefix}-wrap="${entry.public_id}"], .${frontendPrefix}-w-${entry.public_id}`;
				const el = document.querySelector( selector );
				if ( el ) {
					el.scrollIntoView( {behavior: 'smooth', block: 'center'} );
					el.classList.add( 'adpresso-debug-highlight' );
					setTimeout( () => el.classList.remove( 'adpresso-debug-highlight' ), 2000 );
				} else {
					alert( 'Element not found in DOM. It might be hidden via CSS or not rendered yet.' );
				}
			};
			actions.append( jumpBtn );
		}

		header.append( actions );
		return header;
	};

	/**
	 * Renders the payload of an entity.
	 *
	 * @param payload
	 * @returns {*|null}
	 */
	const renderPayload = ( payload ) => {
		if ( !payload ) {
			return null;
		}

		const statusIcon = payload.status === 'valid' ? 'dashicons-yes' : 'dashicons-warning';

		const wrapper = el( 'div', `adpresso-debug-payload status-${payload.status}` );
		wrapper.append( icon( statusIcon ) );

		const typeLabel = payload.type === 'group' ? 'Group' : 'Ad';
		wrapper.append( el( 'span', 'adpresso-payload-title', `${typeLabel} #${payload.id}: ${payload.title}` ) );

		if ( payload.info ) {
			const infoText = `Mode: ${payload.info.output} | Visible ads: ${payload.info.visible_ads}`;
			wrapper.append( el( 'span', 'adpresso-group-info', infoText ) );
			if ( payload.info.static_refresh ) {
				wrapper.append( el( 'span', 'adpresso-group-info adpresso-group-warning', 'Refresh has no effect: fixed priorities always pick the same ads' ) );
			}
		}

		if ( payload.edit_url ) {
			const editBtn = createEditBtn( payload.edit_url, `Edit ${typeLabel}` );
			editBtn.style.marginLeft = '8px';
			wrapper.append( editBtn );
		}

		if(payload.skip_reason) {
			wrapper.append( el( 'span', 'adpresso-skip-reason', `Skip reason: ${payload.skip_reason}` ) );
		}

		return wrapper;
	};

	/**
	 * Render group candidates.
	 *
	 * @param logic
	 * @param placementUid
	 * @returns {*|null}
	 */
	const renderCandidates = ( logic, placementUid ) => {
		if ( !logic || !logic.candidates || !logic.candidates.length ) {
			return null;
		}

		const ul = el( 'ul', 'adpresso-candidate-list' );
		ul.id = `adpresso-candidates-${placementUid}`;

		logic.candidates.forEach( ad => {
			const isRejected = ad.status.startsWith( 'rejected' );
			const li = el( 'li', isRejected ? 'status-rejected' : 'status-selected' );
			li.id = `adpresso-candidate-${placementUid}-${ad.id}`;

			const ico = isRejected ? '❌' : '✅';
			li.append( el( 'span', 'candidate-icon', ico ) );

			li.append( el( 'span', 'candidate-title', `#${ad.id} ${ad.title}` ) );

				if ( ad.reason ) {
					let reasonText = ad.reason;
					if ( !isRejected ) {
						reasonText = reasonText.replace( ' -> Selected', '' );
					}

					const reasonSpan = el( 'span', 'candidate-reason', reasonText );
					if ( ad.status === 'selected' || ad.status === 'valid' ) {
						reasonSpan.classList.add( 'is-success' );
					}
					li.append( reasonSpan );
				}

			if ( ad.edit_url ) {
				li.append( createEditBtn( ad.edit_url, 'Edit Ad' ) );
			}

			li.title = `Status: ${ad.status}`;
			ul.append( li );
		} );

		return ul;
	};

	/**
	 * Update a debug node.
	 *
	 * @param entry
	 */
	const updateDebugNode = ( entry ) => {
		const nodeId = `wp-admin-bar-adpresso-debug-pl-${entry.id}`;
		let li = document.getElementById( nodeId );

		if ( !li ) {
			const debugMenuRoot = document.querySelector( '#wp-admin-bar-adpresso-debug' );
			const parentList = debugMenuRoot ? debugMenuRoot.querySelector( '.ab-submenu' ) : null;
			if ( parentList ) {
				li = el( 'li', 'adpresso-debug-item' );
				li.id = nodeId;
				li.append( el( 'div', 'ab-item' ) );
				parentList.append( li );
			} else { return; }
		}

		const container = li.querySelector( '.ab-item' );
		container.innerHTML = '';
		container.className = 'ab-item adpresso-debug-container';
		container.title = buildTooltip( entry );
		li.classList.remove( 'is-skipped', 'is-error', 'is-success', 'is-warning', 'hook-not-fired', 'is-rejected-triggered' );

		let visualStatus = 'is-success'; // Default
		const exec = entry.execution || {};
		const hookFired = hasHookFired( entry );

		// The status is 'pending' initially, when the output mode is 'js'
		if ( exec.output_mode === 'js' ) {
			visualStatus = 'is-pending';
		}

		const isManual = entry.badge && entry.badge.type === 'manual';
		const isUnused = ( ( exec.status === 'skipped' || exec.status?.includes( 'rejected' ) ) && ! hookFired && ! isManual ) || ( exec.status === 'success' && ! hookFired && ! isManual );

		if ( exec.status === 'skipped' || ( exec.status && exec.status.includes( 'rejected' ) ) ) {
			if ( hookFired || isManual ) {
				visualStatus = 'is-rejected-triggered';
			} else {
				visualStatus = 'is-skipped';
			}
		} else if ( exec.status === 'error' ) {
			visualStatus = 'is-error';
		} else if ( exec.status === 'success' && ! hookFired && exec.output_mode !== 'js' && ! isManual ) {
			// Warn when successfully processed but not fired.
			visualStatus = 'is-warning';
			li.classList.add( 'hook-not-fired' );
		}

		if ( isUnused || ( isManual && ! hookFired ) ) {
			li.classList.add( 'is-unused' );
		}

		li.classList.add( visualStatus );

		// Rendering
		container.append( renderHeader( entry, li ) );

		if ( entry.payload ) {
			const plNode = renderPayload( entry.payload );
			if ( plNode ) {
				container.append( plNode );
			}

			if ( entry.payload.type === 'group' && entry.payload.group_logic ) {
				const cNode = renderCandidates( entry.payload.group_logic, entry.uid );
				if ( cNode ) {
					container.append( cNode );
				}
			}
		}
	};

	// Execution ---
	const renderSearch = () => {
		const debugMenuRoot = document.querySelector( '#wp-admin-bar-adpresso-debug' );
		const parentList = debugMenuRoot ? debugMenuRoot.querySelector( '.ab-submenu' ) : null;
		if ( ! parentList ) {
			return;
		}

		const wrap = el( 'div', 'adpresso-debug-search-wrap' );
		const input = el( 'input' );
		input.type = 'text';
		input.placeholder = 'Search placements, ads or groups...';

		input.addEventListener( 'input', ( e ) => {
			const term = e.target.value.toLowerCase();
			const items = parentList.querySelectorAll( '.adpresso-debug-item' );
			const toggleUnusedBtn = document.getElementById( 'wp-admin-bar-adpresso-debug-toggle-placements' );

			if ( term.length > 0 ) {
				parentList.classList.add( 'is-searching' );
				if ( toggleUnusedBtn ) {
					toggleUnusedBtn.classList.add( 'adpresso-disabled' );
					toggleUnusedBtn.style.opacity = '0.5';
					toggleUnusedBtn.style.pointerEvents = 'none';
				}
			} else {
				parentList.classList.remove( 'is-searching' );
				if ( toggleUnusedBtn ) {
					toggleUnusedBtn.classList.remove( 'adpresso-disabled' );
					toggleUnusedBtn.style.opacity = '';
					toggleUnusedBtn.style.pointerEvents = '';
				}
			}

			items.forEach( item => {
				const title = item.querySelector( '.adpresso-title' )?.textContent.toLowerCase() || '';
				const payloadTitle = item.querySelector( '.adpresso-debug-payload .adpresso-payload-title' )?.textContent.toLowerCase() || '';
				const candidateTitles = Array.from( item.querySelectorAll( '.candidate-title' ) ).map( t => t.textContent.toLowerCase() ).join( ' ' );

				const matches = title.includes( term ) || payloadTitle.includes( term ) || candidateTitles.includes( term );

				if ( term.length > 0 ) {
					if ( matches ) {
						item.style.removeProperty( 'display' );
						item.classList.add( 'force-show' );
					} else {
						item.style.display = 'none';
						item.classList.remove( 'force-show' );
					}
				} else {
					item.style.removeProperty( 'display' );
					item.classList.remove( 'force-show' );
				}
			} );

			// Open the menu if searching
			if ( term.length > 0 ) {
				debugMenuRoot.classList.add( 'hover' );
			}
		} );

		wrap.append( input );
		parentList.prepend( wrap );
	};

	renderSearch();

	Object.values( debugData ).forEach( entry => {
		if ( entry && entry.uid ) {
			updateDebugNode( entry );
		}
	} );

	const initLiveListeners = () => {
		if ( !w.AdPresso || !w.AdPresso.events ) {
			return;
		}

		// 1. Placement Status Updates (Processing, Skipped, Rendered, Fallback)
		w.AdPresso.events.on( 'adpresso:debugStatusUpdate', ( e ) => {
			const {placementId, status, reason, hookFired, placementType} = e.detail;

			console.log( `📨 AdminBar received PLACEMENT update: #${placementId} -> ${status}`, reason );

			// Find the correct li element (we are looking for ID or UID)
			const li = document.querySelector( `li[id$="-pl-${placementId}"], li[id$="-pl-virtual_${placementId}"]` );

			if ( !li ) {
				console.warn( `⚠️ AdminBar: LI for Placement #${placementId} not found in DOM.` );
				return;
			}

			const isManual = placementType === 'manual';

			if ( hookFired || isManual ) {
				if ( ! isManual || hookFired ) {
					li.classList.remove( 'is-unused' );
				}

				const container = li.querySelector( '.adpresso-debug-container' );
				if ( container ) {
					let currentTitle = container.getAttribute( 'title' ) || '';
					currentTitle = currentTitle.replace( /⚠️ WARNING: Output Hook did not fire![\s\S]*?(?=📦 Payload:)/, '' );
					container.setAttribute( 'title', currentTitle );
				}
			}

			if ( status ) {
				// Update status badge in the header
				const header = li.querySelector( '.adpresso-debug-header' );
				if ( header ) {
					// Remove existing reason/privacy badges
					header.querySelectorAll( '.reason-privacy, .reason-draft, .reason-limit, .reason-no-item, .reason-adblock, .reason-conditions, .reason-not-triggered, .reason-skipped, .is-privacy-blocked' ).forEach( b => b.remove() );

					const hookFiredNow = hookFired || ( li && ! li.classList.contains( 'hook-not-fired' ) );
					const reasonBadgeData = getReasonBadgeData( status, reason, hookFiredNow );
					if ( reasonBadgeData ) {
						const b = el( 'span', `adpresso-badge ${reasonBadgeData.class}`, reasonBadgeData.label );
						if ( reason ) {
							b.title = reason;
						}
						header.prepend( b );
					} else if ( status.includes( 'consent-rejected' ) ) {
						const privacyBadge = el( 'span', 'adpresso-badge is-privacy-blocked', 'Privacy Blocked' );
						header.prepend( privacyBadge );
					}
				}
			}

		// Update Class
		li.classList.remove( 'is-pending', 'is-success', 'is-error', 'is-skipped', 'is-fallback', 'is-rejected-triggered' );

		if ( status === 'skipped' || ( status && status.includes( 'rejected' ) ) ) {
			const hookFiredNow = hookFired || ( li && ! li.classList.contains( 'hook-not-fired' ) );
			if ( hookFiredNow || isManual ) {
				li.classList.add( 'is-rejected-triggered' );
			} else {
				li.classList.add( 'is-skipped' );
			}
				// Update skip reason in payload
				const skipReasonSpan = li.querySelector( '.adpresso-skip-reason' );
				if ( skipReasonSpan && reason ) {
					skipReasonSpan.textContent = `Skip reason: ${reason}`;
				} else if ( reason ) {
					// add span if it's not there already
					const payload = li.querySelector( '.adpresso-debug-payload' );
					if ( payload ) {
						payload.append( el( 'span', 'adpresso-skip-reason', `Skip reason: ${reason}` ) );
					}
				}
				const titleSpan = li.querySelector( '.adpresso-title' );
				if ( titleSpan ) {
					titleSpan.style.textDecoration = 'line-through';
				}

			} else if ( status === 'error' ) {
				li.classList.add( 'is-error' );
			} else if ( status === 'rendered' || status === 'displayed_js' ) {
				li.classList.add( 'is-success' );
			} else if ( status === 'processing_frontend' ) {
				li.classList.add( 'is-pending' );
			} else if ( status === 'rendered_fallback' ) {
				// FALLBACK DETECTED!
				li.classList.add( 'is-fallback' );
				const header = li.querySelector( '.adpresso-debug-header' );
				if ( header && ! header.querySelector( '.fallback-badge' ) ) {
					const badge = el( 'span', 'adpresso-badge is-fallback-badge', 'Fallback' );
					badge.style.backgroundColor = '#d63638';
					badge.style.color = '#fff';
					header.append( badge );
				}
			}

			// Tooltip Update (append reason)
			const container = li.querySelector( '.ab-item' );
			if ( container ) {
				let currentTitle = container.title || '';
				if ( ! currentTitle.includes( `[JS Live]: ${status.toUpperCase()}` ) ) {
					container.title = `${currentTitle}\n[JS Live]: ${status.toUpperCase()} - ${reason}`;
				}
			}
		} );

		// Ad Status Updates (Validation, conditions, selection)
		w.AdPresso.events.on( 'adpresso:debugAdStatusUpdate', ( e ) => {
			const {placementId, adId, statusSuffix, reason} = e.detail;

			console.log( `📨 AdminBar received AD update: P#${placementId} / Ad#${adId} -> ${statusSuffix}` );

			// Find the placement li
			const potentialUlIds = [
				`adpresso-candidates-${placementId}`,          // Exact Match (e.g. for DB-IDs or when JS "virtual_" already have)
				`adpresso-candidates-virtual_${placementId}`   // Fallback: When JS only sends hash but PHP added "virtual_" already
			];

			let ul = null;
			for ( const id of potentialUlIds ) {
				const found = document.getElementById( id );
				if ( found ) {
					ul = found;
					break;
				}
			}

			if ( !ul ) {
				const placementLi = document.querySelector( `li[id*="-pl-${placementId}"], li[id*="-pl-virtual_${placementId}"]` );
				if ( placementLi ) {
					ul = placementLi.querySelector( 'ul.adpresso-candidate-list' );
				}
			}

			if ( !ul ) {
				console.warn( '⚠️ AdminBar: Candidate list UL not found.' );
				return;
			}

			let candidateLi = ul.querySelector( `li[id$="-${adId}"]` );

			if ( !candidateLi ) {
				// FALLBACK: If not found, we add it.
				console.log( '   Creating new LI for Ad', adId );
				candidateLi = el( 'li', 'status-rejected' );
				candidateLi.id = `adpresso-candidate-dynamic-${adId}`;
				candidateLi.append( el( 'span', 'candidate-icon', '❓' ) );
				candidateLi.append( el( 'span', 'candidate-title', `Ad #${adId} (JS)` ) );
				ul.append( candidateLi );
			}

			// Update Icon & Class
			const isSelected = statusSuffix === 'selected';
			const isSkipped = statusSuffix.includes( 'skipped' ) || statusSuffix.includes( 'rejected' );

			candidateLi.className = isSelected ? 'status-selected' : (isSkipped ? 'status-rejected' : '');

			const iconSpan = candidateLi.querySelector( '.candidate-icon' );
			if ( iconSpan ) {
				iconSpan.textContent = isSelected ? '✅' : (isSkipped ? '❌' : 'ℹ️');
			}

			// Update Reason Text
			let reasonSpan = candidateLi.querySelector( '.candidate-reason' );
			if ( !reasonSpan ) {
				reasonSpan = el( 'span', 'candidate-reason' );
				candidateLi.append( reasonSpan );
			}

			reasonSpan.textContent = reason;
			reasonSpan.classList.add( 'is-live-update' );

			// Tooltip update
			candidateLi.title = `[JS Live]: ${statusSuffix} - ${reason}`;
		} );
	};

	// Start Listening
	initLiveListeners();

	// Toggles ---
	const highlightBtn = document.getElementById( 'wp-admin-bar-adpresso-debug-highlight-toggle' );
	if ( highlightBtn ) {
		highlightBtn.onclick = ( e ) => {
			e.preventDefault();
			highlightBtn.classList.toggle( 'active' );
			const isActive = highlightBtn.classList.contains( 'active' );
			document.querySelectorAll( `[data-${frontendPrefix}-wrap], [class*="${frontendPrefix}-w-"]` ).forEach( el => {
				el.classList.toggle( 'adpresso-debug-highlight', isActive );
			} );
		};
	}

	// Show Unused
	const toggleUnusedBtn = document.getElementById( 'wp-admin-bar-adpresso-debug-toggle-placements' );
	const listContainer = document.getElementById( 'wp-admin-bar-adpresso-debug-default' );

	if ( toggleUnusedBtn && listContainer ) {
		// Change Text & Icon initial
		const link = toggleUnusedBtn.querySelector( 'a' );
		// Initial state: Hidden by default -> Button says "Show unused"
		listContainer.classList.add( 'hide-unused-mode' );

		if ( link ) {
			link.innerHTML = '<span class="dashicons dashicons-visibility" style="margin-top:2px;"></span> Show unused placements';
		}

		toggleUnusedBtn.onclick = ( e ) => {
			e.preventDefault();
			// Toggle Class
			listContainer.classList.toggle( 'hide-unused-mode' );

			const isHiddenNow = listContainer.classList.contains( 'hide-unused-mode' );

			// Update Button Text/Icon
			if ( link ) {
				if ( isHiddenNow ) {
					link.innerHTML = '<span class="dashicons dashicons-visibility" style="margin-top:2px;"></span> Show unused placements';
					toggleUnusedBtn.classList.remove( 'active' );
				} else {
					link.innerHTML = '<span class="dashicons dashicons-hidden" style="margin-top:2px;"></span> Hide unused placements';
					toggleUnusedBtn.classList.add( 'active' );
				}
			}
		};
	}
} );
