/**
 * AdPresso Core Utilities
 * =====================
 *
 * Contains general helper functions and base rendering logic for ad types.
 */

window.AdPresso = window.AdPresso || {};

(function ( AdPresso ) {
	'use strict';

	const IS_DEBUG_MODE = window.adpressoData?.adpressoDebugActive ?? false;

	/**
	 * Creates an HTML element with attributes and content.
	 *
	 * @param {string} tag - HTML Tag Name
	 * @param {object} attributes - Key-Value-Pairs for attributes
	 * @param {string|Node|null} content - Inner content (text or Node)
	 * @returns {HTMLElement}
	 */
	function createElement( tag, attributes = {}, content = null ) {
		const el = document.createElement( tag );
		for ( const key in attributes ) {
			if ( Object.hasOwn( attributes, key ) ) {
				el.setAttribute( key, attributes[key] );
			}
		}
		if ( content !== null ) {
			if ( typeof content === 'string' ) {
				el.textContent = content;
			} else if ( content instanceof Node ) {
				el.appendChild( content );
			}
		}
		return el;
	}

	/**
	 * Renders a Dummy Ad
	 *
	 * @param config
	 * @returns {HTMLElement|null}
	 */
	function renderDummyAd( config ) {
		if ( !config.imageUrl ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing imageUrl or targetUrl for Dummy Ad', config );
			}
			return null;
		}

		const imgAttrs = {
			src:      config.imageUrl,
			alt:      config.altText || '',
			loading:  'lazy',
			decoding: 'async'
		};
		return createElement( 'img', imgAttrs );
	}

	/**
	 * Renders the HTML for an Image Ad.
	 *
	 * @param {object} config - The configuration data for the Image Ad.
	 * @returns {HTMLElement|null} - The <a> element containing the image, or null if required data is missing.
	 */
	function renderImageAd( config ) {
		if ( !config.imageUrl || !config.targetUrl ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing imageUrl or targetUrl for Image Ad', config );
			}
			return null;
		}
		const linkAttributes = {href: config.targetUrl || '#'};
		if ( config.openInNewTab ) {
			linkAttributes.target = '_blank';
			linkAttributes.rel = 'noopener noreferrer sponsored';
		} else {
			linkAttributes.rel = 'sponsored';
		}
		const link = createElement( 'a', linkAttributes );

		const imgAttrs = {
			src:      config.imageUrl,
			alt:      config.altText || '',
			loading:  'lazy',
			decoding: 'async'
		};
		if ( config.width ) {
			imgAttrs.width = config.width;
		}
		if ( config.height ) {
			imgAttrs.height = config.height;
		}

		if ( config.imageSizes && Object.keys( config.imageSizes ).length > 0 ) {
			const srcsetParts = [];
			for ( const [sizeKey, sizeValue] of Object.entries(config.imageSizes) ) {
				if ( typeof sizeValue === 'string' && sizeValue ) {
					// We expect sizeValue to be a widthDescriptor (e.g. 'image-300.jpg 300w') or just a URL.
					srcsetParts.push( sizeValue );
				}
			}
			if ( srcsetParts.length > 0 ) {
				imgAttrs.srcset = srcsetParts.join( ', ' );
				// imgAttrs.sizes = '(max-width: 600px) 90vw, 300px'; // Sizes can be set if needed
			}
		}
		const img = createElement( 'img', imgAttrs );
		link.appendChild( img );

		// Click tracking will be handled by a separate module.
		return link;
	}

	/**
	 * Renders the HTML for an HTML Ad.
	 *
	 * @param {object} config - The configuration data
	 * @returns {HTMLElement|null} - The container element with the HTML.
	 */
	function renderHtmlAd( config ) {
		const prefix = window.adpressoData?.frontendPrefix || 'adpresso';
		console.log(config);
		if ( typeof config.htmlContent !== 'string' || config.htmlContent.trim() === '' ) {
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso Utils: Missing or empty htmlContent for HTML Ad', config );
			}
			return null;
		}
		// TODO: unify container creation in a separate method with classes/styles etc. equivalent with PHP rendering
		const container = createElement( 'div', {
			id:   `${config.custom_id}`,
			class: `${prefix}-ad ${prefix}-ad-type-${config.type} ${prefix}-ad-${config.adId} ${config.custom_classes}`,
			style: `${config.inline_css} ${config.layout_styles}`,
		} );
		try {
			container.innerHTML = config.htmlContent;

		} catch ( e ) {
			console.error( 'AdPresso Utils: Error setting innerHTML for HTML content.', e, config.htmlContent );
			return null;
		}
		return container;
	}

	/**
	 * Renders the HTML for an HTML5 Ad.
	 * @param {object} config - The config data (e.g. iframeSrc, width, height).
	 * @returns {HTMLElement|null} - The iFrame-Element or null.
	 */
	function renderHtml5Ad( config ) {
		if ( !config.iframeSrc ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing iframeSrc for HTML5 Ad', config );
			}
			return null;
		}

		const iframeAttrs = {
			src:    config.url,
			width:  config.width || '100%',
			height: config.height || '300',
			style:  'border:0;',
			// Sandbox-Attributes for security
			sandbox: config.sandboxAttributes || 'allow-scripts allow-same-origin allow-popups allow-forms',
			title:   config.title || 'Advertisement' // for accessibility
		};
		if ( config.scrolling ) {
			iframeAttrs.scrolling = config.scrolling;
		}

		return createElement( 'iframe', iframeAttrs );
	}

	/**
	 * Main renderer function for a single ad node.
	 * @param {object} adConfig - Configuration of the ad.
	 * @returns {Node|null} - The rendered ad node or null if the ad type is not recognized or config is invalid.
	 */
	function renderAdNode( adConfig ) {
		if ( !adConfig || !adConfig.type ) {
			return null;
		}
		let adNode;
		switch ( adConfig.type ) {
			case 'image':
				return renderImageAd( adConfig );
			case 'html':
				return renderHtmlAd( adConfig );
			case 'html5':
				return renderHtml5Ad( adConfig );
			case 'dummy':
				return renderDummyAd( adConfig );
			default:
				// Event for unknown types so modules can handle custom ad types
				let customRendered = false;
				AdPresso.events.dispatch( `adpresso:renderCustomAdType:${adConfig.type}`, {
					adConfig:  adConfig,
					setAdNode: ( node ) => {
						adNode = node;
						customRendered = true;
					}
				} );
				if ( !customRendered && IS_DEBUG_MODE ) {
					console.warn( `AdPresso Utils: No core renderer for ad type "${adConfig.type}"` );
				}
				return adNode ?? null;
		}

	}

	function shuffleArray( array ) {
		for ( let i = array.length - 1; i > 0; i -- ) {
			const j = Math.floor( Math.random() * (i + 1) );
			[array[i], array[j]] = [array[j], array[i]];
		}
	}

	/**
	 * Selects ads from a group based on rules and frontend checks.
	 *
	 * @param {object} groupConfig - Configuration of the group.
	 * @param {number} placementId - ID of the placement where the ads will be shown.
	 * @param {object} adSelectionEventData - The event object from 'adpresso:beforeAdSelection' (can contain modified candidates).
	 * @returns {Promise<object[]>} - Array of configurations of selected ads.
	 */
	async function selectAdsFromGroup( groupConfig, placementId, adSelectionEventData ) {
		if ( !groupConfig || !groupConfig.ads || Object.keys( groupConfig.ads ).length === 0 ) {
			return [];
		}

		const candidateAdsData = adSelectionEventData?.candidateAdConfigs || groupConfig.ads;
		const order = groupConfig.order || 'random';
		let limit = parseInt( groupConfig.limit, 10 );
		limit = (limit <= 0) ? Infinity : limit;

		let validAdsForFrontend = [];

		for ( const adId in candidateAdsData ) {
			if ( Object.hasOwn( candidateAdsData, adId ) ) {
				const adConfig = candidateAdsData[adId];
				if ( !adConfig ) {
					continue;
				}

				// Event for specific ad validation, e.g. for frequency capping or other checks
				const adValidationEvent = {placementId, adId, adConfig, proceed: true, skipReason: ''};
				AdPresso.events.dispatch( 'adpresso:beforeSingleAdValidation', adValidationEvent );
				if ( !adValidationEvent.proceed ) {
					if ( IS_DEBUG_MODE && AdPresso.events ) {
						AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'skipped-module', reason: adValidationEvent.skipReason || `Skipped by module for Ad #${adId}`} );
					}
					continue;
				}

				// Evaluate conditions for the single ad.
				if ( !await AdPresso.evaluateConditionsJS( adConfig.conditions_json, placementId, adId ) ) {
					if ( IS_DEBUG_MODE && AdPresso.events ) {
						AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'skipped-vc', reason: 'Ad frontend conditions not met'} );
					}
					continue;
				}

				const weight = parseInt( adConfig.weight, 10 ) || 1;
				validAdsForFrontend.push( {config: adConfig, weight: weight} );
				if ( IS_DEBUG_MODE && AdPresso.events ) {
					AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'passed-frontend', reason: 'Passed frontend checks'} );
				}
			}
		}

		if ( validAdsForFrontend.length === 0 ) {
			return [];
		}

		let selectedAdConfigs = [];
		if ( order === 'random' ) {
			const weightedPool = [];
			validAdsForFrontend.forEach( item => {
				for ( let i = 0; i < item.weight; i ++ ) {
					weightedPool.push( item.config );
				}
			} );
			if ( weightedPool.length > 0 ) {
				shuffleArray( weightedPool );
				const uniqueSelectedMap = new Map();
				for ( const adConf of weightedPool ) {
					if ( uniqueSelectedMap.size >= limit ) {
						break;
					}
					if ( !uniqueSelectedMap.has( adConf.adId ) ) {
						uniqueSelectedMap.set( adConf.adId, adConf );
					}
				}
				selectedAdConfigs = Array.from( uniqueSelectedMap.values() );
			}
		} else {
			validAdsForFrontend.sort( ( a, b ) => b.weight - a.weight );
			selectedAdConfigs = validAdsForFrontend.slice( 0, limit ).map( item => item.config );
		}

		if ( IS_DEBUG_MODE && AdPresso.events ) {
			selectedAdConfigs.forEach( adConf => AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId: adConf.adId, statusSuffix: 'selected', reason: 'Selected for display'} ) );
		}
		return selectedAdConfigs;
	}

	AdPresso.utils = {
		createElement,
		renderImageAd,
		renderHtmlAd,
		renderAdNode,
		shuffleArray,
		selectAdsFromGroup
	};

})( window.AdPresso );
