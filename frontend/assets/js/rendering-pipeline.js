/**
 * AdPresso Main Frontend Orchestration (Event-Driven)
 * ================================================
 *
 * Initialises the AdPresso system in the frontend using an event-driven approach.
 * Uses AdPresso.events, AdPresso.utils, AdPresso.evaluateConditionsJS, and AdPresso.AdPlacementController.
 * Finds all ad placeholders in the DOM.
 * Creates an AdPlacementController for each placeholder.
 * Implements a Core Renderer that listens to events to render ads.
 */

(function ( AdPresso ) {
	'use strict';

	const {
		frontendPrefix:      prefix = 'wpap',
		adpressoDebugActive: debugActiveRaw
	} = window.adpressoData;
	const adpressoDebugActive = Number( debugActiveRaw );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;
	const PLACEHOLDER_SELECTOR = `script[type="text/${prefix}-tmpl"]`;
	const claimedPlaceholders = new WeakSet();

	/**
	 * Reads window.adpressoData.placementConfig fresh on every call instead of
	 * capturing it once at script-load time.
	 *
	 * @returns {object}
	 */
	function getPlacementConfig() {
		return window.adpressoData?.placementConfig || {};
	}

	// Configs read from placeholders, by public_id.
	const inlineConfigs = new Map();

	/**
	 * The config a placeholder carries in its body (Placement::get_placeholder_html()), or null.
	 *
	 * @param {HTMLScriptElement} placeholder
	 * @returns {object|null}
	 */
	function readInlineConfig( placeholder ) {
		const json = placeholder.textContent.trim();
		if ( !json ) {
			return null;
		}
		try {
			const config = JSON.parse( json );
			if ( config && config.public_id ) {
				inlineConfigs.set( config.public_id, config );
			}
			return config;
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso Main: Unreadable config in placeholder, falling back to adpressoData.', e );
			}
			return null;
		}
	}

	/**
	 * A placement's config by public_id: from its placeholder, else from adpressoData.
	 *
	 * @param {string} publicId
	 * @returns {object|null}
	 */
	function getConfig( publicId ) {
		return inlineConfigs.get( publicId )
			|| Object.values( getPlacementConfig() ).find( c => c.public_id === publicId )
			|| null;
	}

	/**
	 * Every placement config this page knows: adpressoData plus those read from placeholders.
	 *
	 * @returns {object[]}
	 */
	function getConfigs() {
		const configs = new Map();
		Object.values( getPlacementConfig() ).forEach( c => configs.set( c.public_id || c.id, c ) );
		inlineConfigs.forEach( ( c, publicId ) => configs.set( publicId, c ) );
		return Array.from( configs.values() );
	}

	/**
	 * CoreRenderer Modul is responsible for rendering ads based on events.
	 * The AdPlacementController will signal when placements are ready to render.
	 *
	 * @type {{init: CoreRenderer.init, handlePlacementReady: CoreRenderer.handlePlacementReady}}
	 */
	const CoreRenderer = {
		init: function () {
			if ( !AdPresso.events ) {
				if ( IS_DEBUG_MODE ) {
					console.error( 'AdPresso CoreRenderer: AdPresso.events (Event Bus) is not available.' );
				}
				return;
			}
			// Listening to the event that signals that a placement is ready for render.
			AdPresso.events.on( 'adpresso:placementReadyToRender', this.handlePlacementReady.bind( this ) );
		},

		/**
		 * Parses the placement code and records it on the controller, so a consent withdrawal can remove it again.
		 *
		 * @returns {Node[]} Detached nodes.
		 */
		buildPlacementCode: function ( config, controller, prefix ) {
			const nodes = AdPresso.utils.parseHtmlToNodes( config.custom_placement_code );
			nodes.forEach( node => {
				if ( node.nodeType === 1 ) {
					node.classList.add( `${prefix}-placement-code` );
				}
			} );
			controller.placementCodeNodes = nodes;
			controller.placementCodeInserted = nodes.length > 0;
			return nodes;
		},

		/**
		 * Will be called, when the AdPlacementController signaled that ads can be rendered.
		 *
		 * @param {CustomEvent} event - The Event-Object.
		 * @param {string} event.detail.placementId - ID of the placement.
		 * @param {AdPlacementController} event.detail.controller - The AdPlacementController instance for this placement.
		 * @param {object[]} event.detail.adsToRenderConfigs - Array of ad configurations to render.
		 * @param {HTMLScriptElement} event.detail.placeholderElement - The original placeholder element that was used to trigger the rendering.
		 */
		handlePlacementReady: function ( event ) {
			if ( IS_DEBUG_MODE ) {
				console.log( 'Placement Ready' );
			}
			const {placementId, controller, placeholderElement, isRefresh = false} = event.detail;
			const config = controller.config; // Placement-Config
			// The item actually rendered (a fallback brings its own layout), else the placement's primary item.
			const itemConfig = event.detail.itemConfig || controller.itemConfig;
			const prefix = window.adpressoData?.frontendPrefix || 'wpap';
			const isGrid = itemConfig && itemConfig.output_mode === 'grid';
			// 'flex' is the legacy key of the slider (DefaultGroup handles both alike).
			const isSlider = itemConfig && ( itemConfig.output_mode === 'slider' || itemConfig.output_mode === 'flex' );
			// Grid shows at most columns x rows ads, like SSR (DefaultGroup); cut before any impression is counted.
			const adsToRenderConfigs = isGrid && itemConfig.grid_limit > 0 && Array.isArray( event.detail.adsToRenderConfigs )
				? event.detail.adsToRenderConfigs.slice( 0, itemConfig.grid_limit )
				: event.detail.adsToRenderConfigs;

			if ( !AdPresso.utils || typeof AdPresso.utils.renderAdNode !== 'function' ) {
				if ( IS_DEBUG_MODE ) {
					console.error( `AdPresso CoreRenderer [P#${placementId}]: AdPresso.utils.renderAdNode is not available.` );
				}
				if ( controller && typeof controller.dispatchError === 'function' ) {
					controller.dispatchError( 'Render utilities (AdPresso.utils.renderAdNode) not found.' );
				}
				return;
			}

			// If lazy loading is active and the element is not visible,
			// the Lazy Loader should take care of rendering or re-trigger the controller later.
			// The controller itself should not render if it is lazy-managed and not visible.
			if ( controller.isLazyManaged && !controller.isVisible ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso CoreRenderer [P#${placementId}]: Rendering deferred by Lazy Loader.` );
				}
				return;
			}

			// Popups handle their own rendering via popup-placement.js but we want them to use the core logic
			const isPopup = config.placement_type === 'popup';
			// Background placements apply their ad as a CSS background-image
			const isBackground = config.placement_type === 'background';

			if ( !adsToRenderConfigs || adsToRenderConfigs.length === 0 ) {
				if ( controller && typeof controller.skipProcessing === 'function' ) {
					controller.skipProcessing( 'CoreRenderer: No ads to render (received empty list).' );
				}
				return;
			}

			if ( !isRefresh && (!placeholderElement || !placeholderElement.parentNode) && !isPopup ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso CoreRenderer [P#${placementId}]: Placeholder not found in DOM for rendering.` );
				}
				if ( controller && typeof controller.dispatchError === 'function' ) {
					controller.dispatchError( 'CoreRenderer: Placeholder not in DOM.' );
				}
				return;
			}

			if ( isBackground ) {
				// Only a single Image ad is supported
				const bgAdConfig = adsToRenderConfigs[0];
				AdPresso.events.dispatch( 'adpresso:backgroundFragmentReady', {
					placementId: placementId,
					config:      config,
					adConfig:    bgAdConfig,
					// background-placement.js dispatches adRendered once the background is applied.
					controller:  controller,
					groupId:     bgAdConfig?.groupId || ( itemConfig?.type === 'group' ? itemConfig.id : 0 )
				} );
				if ( typeof controller.markAsRendered === 'function' ) {
					controller.markAsRendered( 1 );
				}
				if ( typeof controller.removePlaceholder === 'function' && !isRefresh ) {
					controller.removePlaceholder();
				}
				return;
			}

			controller.status = 'rendering';

			const adLabelEnabled = !!config.ad_label_enabled;
			const globalLabelText = ( adLabelEnabled && config.ad_label_text ) || '';
			const allowHtml = config.ad_label_allow_html || false;
			const placementLabelOverride = ( adLabelEnabled && config.label_override ) || '';
			const getAdLabel = ( adConf ) => adLabelEnabled ? ( adConf.label_override || placementLabelOverride || globalLabelText ) : '';

			let isMixedLabels = false;
			let unifiedLabel = globalLabelText;

			if ( adsToRenderConfigs && adsToRenderConfigs.length > 0 ) {
				const firstLabel = getAdLabel( adsToRenderConfigs[0] );
				unifiedLabel = firstLabel;

				for ( let i = 1; i < adsToRenderConfigs.length; i ++ ) {
					if ( getAdLabel( adsToRenderConfigs[i] ) !== firstLabel ) {
						isMixedLabels = true;
						break;
					}
				}
			}

			// Wir merken uns den Originalwert, falls ein Refresh kommt
			const originalLabelText = config.ad_label_text;

			if ( isMixedLabels ) {
				config.ad_label_text = false; // Haupt-Wrapper ruhigstellen
			} else {
				config.ad_label_text = unifiedLabel; // Unified Label dem Wrapper geben
			}

			let mainPlacementWrapper = null;

			if ( isRefresh && !isPopup ) {
				// Own wrapper only: repeated placements share one public_id, a lookup would hit the first copy.
				if ( controller.wrapperElement ) {
					mainPlacementWrapper = controller.wrapperElement.isConnected ? controller.wrapperElement : null;
				} else {
					mainPlacementWrapper = document.querySelector( `[data-${prefix}-wrap="${config.public_id}"]` );
				}
				if ( mainPlacementWrapper ) {
					const oldContent = mainPlacementWrapper.querySelectorAll( `.${prefix}-item, .${prefix}-group-grid, .${prefix}-slider-wrapper, .${prefix}-mixed-label-wrap, .${prefix}-custom-code` );
					oldContent.forEach( node => node.remove() );
				}
			} else {
				// A popup's own live DOM (once shown) is owned entirely by the popup JS.
				mainPlacementWrapper = AdPresso.utils.createPlacementWrapper( config, prefix, adsToRenderConfigs || [] );
			}

			config.ad_label_text = originalLabelText;

			let cellContainer = null;

			if ( isGrid ) {
				const cols = parseInt( itemConfig.columns ) || 3;
				const gap = parseInt( itemConfig.inner_margin ) || 2;
				const groupId = itemConfig.id || 0;

				cellContainer = AdPresso.utils.createElement( 'div', {
					class:                         `${prefix}-group-grid ${prefix}-group-grid-${groupId}`, // Same markup as DefaultGroup (SSR).
					style:                         `display:grid; grid-template-columns:repeat(${cols}, 1fr); gap:${gap}%;`,
					[`data-${prefix}-collection`]: groupId
				} );

				// Same responsive rules as SSR (Group::get_grid_css()); a <style> child takes no grid cell and is replaced with the grid on refresh.
				if ( itemConfig.grid_css ) {
					const gridStyle = document.createElement( 'style' );
					gridStyle.textContent = itemConfig.grid_css;
					cellContainer.appendChild( gridStyle );
				}

				if ( mainPlacementWrapper ) {
					mainPlacementWrapper.appendChild( cellContainer );
				}
			} else if ( isSlider ) {
				// Same markup as DefaultGroup (SSR); the slides are the cells below.
				const sliderWrapper = AdPresso.utils.createElement( 'div', {class: `${prefix}-slider-wrapper`} );
				cellContainer = AdPresso.utils.createElement( 'div', {
					class:                         `${prefix}-slider-container`,
					'data-interval':               String( parseInt( itemConfig.slider_interval ) || 3000 ),
					[`data-${prefix}-collection`]: itemConfig.id || 0
				} );
				if ( itemConfig.slider_css ) {
					const sliderStyle = document.createElement( 'style' );
					sliderStyle.textContent = itemConfig.slider_css;
					sliderWrapper.appendChild( sliderStyle );
				}
				sliderWrapper.appendChild( cellContainer );

				if ( mainPlacementWrapper ) {
					mainPlacementWrapper.appendChild( sliderWrapper );
				}
			}
			const cellClass = isSlider ? `${prefix}-slider-slide` : `${prefix}-grid-item`;
			const fragment = document.createDocumentFragment();
			let renderedCount = 0;
			// For popups, "rendered into a fragment" does not mean "shown to the user" - the trigger can still prevent the popup from ever actually appearing.
			// Defer the impression dispatch until popup-placement.js confirms the popup was actually shown.
			const pendingAdRenderedEvents = [];

			adsToRenderConfigs.forEach( adConfig => {
				// Give the context so the Utility can set the tracking attributes correctly.
				const context = {
					placementId: placementId,
					groupId:     adConfig.groupId || ( itemConfig?.type === 'group' ? itemConfig.id : 0 ),
					isRawOutput: config.raw_items ?? !config.should_wrap,
					isInline:    !!config.is_inline_override
				};

				const innerAdNode = AdPresso.utils.renderAdNode( adConfig, context );

				if ( innerAdNode ) {
					const uuid = (window.crypto && window.crypto.randomUUID)
						? window.crypto.randomUUID()
						: Date.now() + '_' + Math.random().toString(36).substr(2, 9);

					const adId = adConfig.id || adConfig.adId || 0;
					const rid  = `${placementId}_${adId}_${uuid}`;

					// make sure that it's a real DOM element (not a fragment)
					if ( innerAdNode.nodeType === 1 ) {
						innerAdNode.setAttribute( `data-${prefix}-rid`, rid );
					}
					let finalNodeToAppend = innerAdNode;

					if ( isMixedLabels ) {
						const adLabelText = getAdLabel( adConfig );
						if ( adLabelText ) {
							const labelDiv = AdPresso.utils.createElement( 'div', {class: `${prefix}-label`, style: 'margin-bottom:5px;'} );
							if ( allowHtml ) {
								labelDiv.innerHTML = adLabelText;
							} else {
								labelDiv.textContent = adLabelText;
							}

							// Wrap image and label in a container
							const wrapDiv = AdPresso.utils.createElement( 'div', {class: `${prefix}-mixed-label-wrap`} );
							wrapDiv.appendChild( labelDiv );
							wrapDiv.appendChild( innerAdNode );
							finalNodeToAppend = wrapDiv;
						}
					}

					// Custom Ad Code: appended as an extra sibling after the ad's own content.
					const customAdCodeNodes = adConfig.custom_ad_code
						? AdPresso.utils.parseHtmlToNodes( adConfig.custom_ad_code )
						: [];
					customAdCodeNodes.forEach( node => {
						if ( node.nodeType === 1 ) {
							node.classList.add( `${prefix}-custom-code` );
						}
					} );

					const appendTarget = ( isRefresh && mainPlacementWrapper )
						? (cellContainer || mainPlacementWrapper)
						: (cellContainer || mainPlacementWrapper || fragment);

					// Grid cells get the same item container as the SSR grid.
					const cellTarget = cellContainer
						? appendTarget.appendChild( AdPresso.utils.createElement( 'div', {class: cellClass} ) )
						: appendTarget;
					cellTarget.appendChild( finalNodeToAppend );
					customAdCodeNodes.forEach( node => cellTarget.appendChild( node ) );

					if ( isRefresh && !isPopup && mainPlacementWrapper ) {
						// appendTarget is already live (mainPlacementWrapper was found via querySelector, not freshly created), so scripts can run right away.
						// Excludes isPopup: its mainPlacementWrapper is always freshly built and detached here (see above), even on refresh - never live yet.
						AdPresso.utils.executeInlineScripts( finalNodeToAppend );
						customAdCodeNodes.forEach( node => {
							if ( node.nodeType === 1 ) {
								AdPresso.utils.executeInlineScripts( node );
							}
						} );
					}

					// Initial render: appendTarget still sits inside the detached fragment - scripts can't run yet, executed once inserted below.
					const adRenderedEvent = {
						adElement:   innerAdNode, // The node is our tracked element.
						placementId: placementId,
						groupId:     context.groupId,
						adId:        adId,
						rid:         rid,
						instance:    controller, // Impressions are counted once per instance, so a refresh rotation doesn't recount.
						viewId:      controller.viewId || 'page',
						fallback:    controller.renderedFallbackReason || null // Why a fallback stands in; null for the primary item.
					};

					// Only a live wrapper (refresh) is on the page already; everything else waits for the insertion below.
					if ( isRefresh && !isPopup && mainPlacementWrapper ) {
						AdPresso.events.dispatch( 'adpresso:adRendered', adRenderedEvent );
					} else {
						pendingAdRenderedEvents.push( adRenderedEvent );
					}
					renderedCount ++;
				}
			} );

			// Placement code withheld while the privacy fallback showed: output it once the item is back (late consent).
			if ( isRefresh && !isPopup && mainPlacementWrapper && renderedCount > 0 && config.custom_placement_code
				&& !controller.showingPrivacyFallback && !controller.placementCodeInserted ) {
				const codeNodes = this.buildPlacementCode( config, controller, prefix );
				mainPlacementWrapper.after( ...codeNodes );
				codeNodes.forEach( node => {
					if ( node.nodeType === 1 ) {
						AdPresso.utils.executeInlineScripts( node );
					}
				} );
			}

			// Popups never have a live-DOM wrapper to patch in place (their content
			// sits detached in PopupPlacement.renderedFragment - or inside the
			// popup's own DOM once shown - never at the original placeholder
			// position), so "refresh" for them can only mean "hand off a fresh
			// fragment", never the patch-the-live-wrapper path should_wrap:true/
			// false placements use. Gating this whole block on !isRefresh used to
			// mean a popup blocked by rejected consent, then granted later (isRefresh:
			// true, same as Group refresh), silently never got its popupFragmentReady
			// dispatch at all - built, then discarded, no error. popup-placement.js's
			// own instance-reuse logic (see its handleRefresh()) decides whether an
			// already-shown popup actually uses a refreshed fragment.
			if ( renderedCount > 0 && ( isPopup || !isRefresh ) ) {
				if ( mainPlacementWrapper ) {
					fragment.appendChild( mainPlacementWrapper );
				}
				// Placement code counts as consent-requiring (ConsentPolicy), so never with the privacy fallback.
				if ( config.custom_placement_code && !isRefresh && !controller.showingPrivacyFallback ) {
					this.buildPlacementCode( config, controller, prefix )
						.forEach( node => fragment.appendChild( node ) );
				}

				if ( isPopup ) {
					// For popups, we dispatch an event with the rendered fragment.
					// The impression events are deferred until the popup is actually shown, and popup-placement.js runs executeInlineScripts() itself.
					AdPresso.events.dispatch( 'adpresso:popupFragmentReady', {
						placementId: placementId,
						controller:  controller,
						fragment:    fragment,
						isRefresh:   isRefresh,
						renderedCount: renderedCount,
						pendingAdRenderedEvents: pendingAdRenderedEvents
					} );
				} else if ( placeholderElement && placeholderElement.parentNode ) {
					// Scripts inside the fragment (mainPlacementWrapper's own content/ custom_ad_code, plus custom_placement_code's top-level nodes) can't
					// run until actually attached to the live document.
					const topLevelNodes = Array.from( fragment.childNodes );
					placeholderElement.parentNode.insertBefore( fragment, placeholderElement );
					controller.wrapperElement = mainPlacementWrapper;
					topLevelNodes.forEach( node => {
						if ( node.nodeType === 1 ) {
							AdPresso.utils.executeInlineScripts( node );
						}
					} );
					pendingAdRenderedEvents.forEach( adRenderedEvent => AdPresso.events.dispatch( 'adpresso:adRendered', adRenderedEvent ) );
				}
			}

			// Autoplay needs the live slider (initial insert or refreshed in place).
			if ( isSlider && cellContainer && cellContainer.isConnected ) {
				AdPresso.utils.startSlider( cellContainer, prefix );
			}

			if ( typeof controller.removePlaceholder === 'function' && !isRefresh ) {
				controller.removePlaceholder();
			}

			// For popups, "fragment built" isn't "shown to the user".
			if ( !isPopup ) {
				controller.markAsRendered( renderedCount );
			}
		}
	};

	/**
	 * Initializes the AdPresso Main Frontend System.
	 */
	function initialize() {
		// Check if all core components are loaded.
		if ( !AdPresso.events || !AdPresso.AdPlacementController || !AdPresso.utils || typeof AdPresso.evaluateConditionsJS !== 'function' ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Main: One or more core components (Events, AdPlacementController, Utils, ConditionEvaluator) not found. Aborting.' );
			}
			return;
		}

		CoreRenderer.init(); // Start the core renderer to listen for events.

		if ( document.querySelectorAll( PLACEHOLDER_SELECTOR ).length === 0 && IS_DEBUG_MODE ) {
			console.error( 'AdPresso Debug: No JS placeholders found for event-driven system.' );
		}
		initPlaceholders( document );
	}

	/**
	 * Creates a controller for every placeholder below root - also for markup inserted after page load.
	 *
	 * @param {ParentNode} root
	 */
	/**
	 * @param {ParentNode} root
	 * @param {object}     [options]
	 * @param {string}     [options.viewId='page']         View the placements belong to (see dynamic-content.js).
	 * @param {boolean}    [options.skipPageScoped=false]  Leave header/bar/overlay placeholders alone, e.g. in loaded content.
	 * @returns {AdPlacementController[]} The controllers created by this call.
	 */
	function initPlaceholders( root, options = {} ) {
		const {viewId = 'page', skipPageScoped = false} = options;
		const controllers = [];

		AdPresso.utils.queryAll( root, PLACEHOLDER_SELECTOR ).forEach( placeholder => {
			// A placeholder kept in the DOM (lazy, waiting for consent) must not get a second controller on a re-scan.
			if ( claimedPlaceholders.has( placeholder ) ) {
				return;
			}
			// Get the placements public ID.
			const publicId = placeholder.getAttribute( `data-${prefix}-wrap` );

			if ( !publicId ) {
				return;
			}

			// Markup rendered in another request (e.g. an AJAX-loaded stream) carries a different public_id - fall back to the placement ID.
			const placementId = placeholder.getAttribute( `data-${prefix}-pl` );
			const configs     = Object.values( getPlacementConfig() );
			const config      = readInlineConfig( placeholder )
				|| configs.find( c => c.public_id === publicId )
				|| ( placementId && configs.find( c => String( c.id ) === placementId ) );

			if ( config && skipPageScoped && config.page_scoped ) {
				// The page's own copy of a header/bar/overlay placement already runs; this one would be a duplicate.
				claimedPlaceholders.add( placeholder );
				placeholder.remove();
				return;
			}

			if ( config ) {
				claimedPlaceholders.add( placeholder );
				const controller = new AdPresso.AdPlacementController( placeholder, config );
				controller.viewId = viewId;
				controllers.push( controller );

				if ( controller.status === 'initialized' && !controller.isLazyManaged ) {
					controller.process().catch( error => {
						if ( IS_DEBUG_MODE ) {
							console.error( `AdPresso Main: Error during controller.process():`, error );
						}
					} );
				}
			} else {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Main: No config for placeholder with public_id "${publicId}". Removing.` );
				}
				placeholder.remove();
			}
		} );

		return controllers;
	}

	AdPresso.initPlaceholders = initPlaceholders;
	AdPresso.content = AdPresso.content || {};
	AdPresso.content.getConfig = getConfig;
	AdPresso.content.getConfigs = getConfigs;

	// Make sure the DOM is ready before initializing.
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initialize );
	} else {
		// DOM is already ready, initialize immediately.
		initialize();
	}

})( window.AdPresso );
