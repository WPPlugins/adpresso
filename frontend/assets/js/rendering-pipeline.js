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
		frontendPrefix:      prefix = 'adpresso',
		adpressoDebugActive: debugActiveRaw,
		placementConfig:     placementConfigRaw
	} = window.adpressoData;
	const PLACEMENT_CONFIG = placementConfigRaw || {};
	const adpressoDebugActive = Number( debugActiveRaw );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;
	const PLACEHOLDER_SELECTOR = `script[type="text/${prefix}-tmpl"]`;

	/**
	 * CoreRenderer Modul is responsible for rendering ads based on events.
	 * The AdPlacementController will signal when placements are ready to render.
	 *
	 * @type {{init: CoreRenderer.init, handlePlacementReady: CoreRenderer.handlePlacementReady, handleRenderFallback: CoreRenderer.handleRenderFallback}}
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
			// Listening to the event that signals, that a fallback should be rendered.
			AdPresso.events.on( 'adpresso:renderFallback', this.handleRenderFallback.bind( this ) );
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
			const {placementId, controller, adsToRenderConfigs, placeholderElement, isRefresh = false} = event.detail;
			const config = controller.config; // Placement-Config
			const itemConfig = controller.itemConfig;
			const prefix = window.adpressoData?.frontendPrefix || 'wpadp';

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

			if ( !adsToRenderConfigs || adsToRenderConfigs.length === 0 ) {
				if ( controller && typeof controller.skipProcessing === 'function' ) {
					controller.skipProcessing( 'CoreRenderer: No ads to render (received empty list).' );
				}
				return;
			}

			if ( !isRefresh && (!placeholderElement || !placeholderElement.parentNode) ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso CoreRenderer [P#${placementId}]: Placeholder not found in DOM for rendering.` );
				}
				if ( controller && typeof controller.dispatchError === 'function' ) {
					controller.dispatchError( 'CoreRenderer: Placeholder not in DOM.' );
				}
				return;
			}

			controller.status = 'rendering';

			const globalLabelText = config.ad_label_text || '';
			const allowHtml = config.ad_allow_html || false;
			const placementLabelOverride = config.label_override || '';

			let isMixedLabels = false;
			let unifiedLabel = globalLabelText;

			if ( adsToRenderConfigs && adsToRenderConfigs.length > 0 ) {
				const getAdLabel = ( adConf ) => adConf.label_override || placementLabelOverride || globalLabelText;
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

			// WENN REFRESH: Bestehenden Wrapper suchen und leeren
			if ( isRefresh ) {
				mainPlacementWrapper = document.querySelector( `[data-${prefix}-wrap="${config.public_id}"]` );
				if ( mainPlacementWrapper ) {
					const oldContent = mainPlacementWrapper.querySelectorAll( `.${prefix}-item, .${prefix}-grid, .${prefix}-mixed-label-wrap` );
					oldContent.forEach( node => node.remove() );
				}
			} else {
				mainPlacementWrapper = AdPresso.utils.createPlacementWrapper( config, prefix );
			}

			config.ad_label_text = originalLabelText;

			const isGrid = itemConfig && itemConfig.output_mode === 'grid';
			let gridContainer = null;

			if ( isGrid ) {
				const cols = parseInt( itemConfig.columns ) || 3;
				const gap = parseInt( itemConfig.inner_margin ) || 2;
				const groupId = itemConfig.id || 0;

				gridContainer = AdPresso.utils.createElement( 'div', {
					class:                         `${prefix}-grid`,
					style:                         `display:grid; grid-template-columns:repeat(${cols}, 1fr); gap:${gap}%;`,
					[`data-${prefix}-collection`]: groupId
				} );

				if ( itemConfig.min_width ) {
					gridContainer.style.gridTemplateColumns = `repeat(auto-fit, minmax(${itemConfig.min_width}px, 1fr))`;
				}

				if ( mainPlacementWrapper ) {
					mainPlacementWrapper.appendChild( gridContainer );
				}
			}
			const fragment = document.createDocumentFragment();
			let renderedCount = 0;

			adsToRenderConfigs.forEach( adConfig => {
				// Give the context so the Utility can set the tracking attributes correctly.
				const context = {
					placementId: placementId,
					groupId:     adConfig.groupId || itemConfig?.id || 0,
					isRawOutput: !config.should_wrap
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
						const adLabelText = adConfig.label_override || placementLabelOverride || globalLabelText;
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

					if ( isRefresh && mainPlacementWrapper ) {
						(gridContainer || mainPlacementWrapper).appendChild( finalNodeToAppend );
					} else {
						// Initial: in fragment for performance
						(gridContainer || mainPlacementWrapper || fragment).appendChild( finalNodeToAppend );
					}

					AdPresso.events.dispatch( 'adpresso:adRendered', {
						adElement:   innerAdNode, // The node is our tracked element.
						placementId: placementId,
						groupId:     context.groupId,
						adId:        adId,
						rid:         rid
					} );
					renderedCount ++;
				}
			} );

			if ( renderedCount > 0 && !isRefresh ) {
				if ( mainPlacementWrapper ) {
					fragment.appendChild( mainPlacementWrapper );
				}
				if ( config.custom_placement_code ) {
					try {
						const customCodeFragment = document.createRange().createContextualFragment( config.custom_placement_code );
						fragment.appendChild( customCodeFragment );
					} catch ( e ) {
						if ( IS_DEBUG_MODE ) {
							console.error( 'AdPresso CoreRenderer: Error parsing custom_placement_code', e );
						}
					}
				}

				placeholderElement.parentNode.insertBefore( fragment, placeholderElement );
			}

			if ( typeof controller.removePlaceholder === 'function' && !isRefresh ) {
				controller.removePlaceholder();
			}
			controller.markAsRendered( renderedCount );
		},

		handleRenderFallback: function ( event ) {
			const {placementId, controller, fallbackType, fallbackData, placeholderElement} = event.detail;
			if ( !placeholderElement || !placeholderElement.parentNode ) {
				return;
			}

			if ( IS_DEBUG_MODE ) {
				console.log( `AdPresso CoreRenderer [P#${placementId}]: Rendering fallback type "${fallbackType}"`, fallbackData );
			}

			// TODO: Implement the specific logic for different fallback types here.
			let fallbackContent = AdPresso.utils.createElement( 'div', {class: `adpresso-fallback adpresso-fallback-${fallbackType}`} );
			fallbackContent.textContent = `Fallback: ${fallbackType}`;

			placeholderElement.parentNode.replaceChild( fallbackContent, placeholderElement );
			// Inform the controller that the fallback was rendered.
			if ( controller && typeof controller.markAsRenderedFallback === 'function' ) {
				controller.markAsRenderedFallback( fallbackType );
			} else if ( controller && typeof controller.skipProcessing === 'function' ) {
				controller.skipProcessing( `Rendered fallback: ${fallbackType}` );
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

		const placeholders = document.querySelectorAll( PLACEHOLDER_SELECTOR );

		if ( placeholders.length === 0 && IS_DEBUG_MODE ) {
			console.error( 'AdPresso Debug: No JS placeholders found for event-driven system.' );
		}
		placeholders.forEach( placeholder => {
			// Get the placements public ID.
			const publicId = placeholder.getAttribute( `data-${prefix}-wrap` );

			if ( !publicId ) {
				return;
			}

			const config = Object.values( PLACEMENT_CONFIG ).find( c => c.public_id === publicId );

			if ( config ) {
				const controller = new AdPresso.AdPlacementController( placeholder, config );

				if ( controller.status === 'initialized' && !controller.isLazyManaged ) {
					controller.process().catch( error => {
						if ( IS_DEBUG_MODE ) {
							console.error( `AdPresso Main: Error during controller.process():`, error );
						}
					} );
				}
			} else {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Main: No config for placeholder. Removing.` );
				}
				placeholder.remove();
			}
		} );
	}

	// Make sure the DOM is ready before initializing.
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initialize );
	} else {
		// DOM is already ready, initialize immediately.
		initialize();
	}

})( window.AdPresso, window.adpressoData?.placementConfig || {} );
