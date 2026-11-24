/**
 * AdPresso Core Utilities
 * =====================
 *
 * Contains general helper functions and base rendering logic for ad types.
 */

window.AdPresso = window.AdPresso || {};

(function ( AdPresso ) {
	'use strict';

	const prefix = window.adpressoData?.frontendPrefix || 'wpap';
	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	/**
	 * Generates an unique hash for repeatable instances.
	 *
	 * @returns {string}
	 */
	function generateInstanceHash() {
		return Math.random().toString( 36 ).substring( 2, 9 );
	}

	/**
	 * Loading-priority attributes for an ad image. Above-the-fold placements marked "prioritise" (Pro Lazy Loading) load eager with high fetch priority.
	 * Everything else keeps native lazy loading.
	 *
	 * @param {object} config - The ad config.
	 * @returns {object}
	 */
	function priorityImgAttrs( config ) {
		return config && config.prioritise
			? { fetchpriority: 'high' }
			: { loading: 'lazy' };
	}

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
	 * JS-equivalent for FrontendAttributes::get_standard_item_attributes()
	 * Bundles CSS classes, styles and hides tracking attributes for level 3 (item)
	 *
	 * @param {object} adConfig
	 * @param {string} prefix - Frontend Prefix
	 * @param {object} context - Contains e.g. placementId, groupId
	 * @returns {object} Attributes-Object
	 */
	function getStandardItemAttributes( adConfig, prefix, context = {} ) {
		if ( context.isRawOutput ) {
			return {};
		}
		const typeClass = `${prefix}-type-${adConfig.type || 'unknown'}`;
		const customClasses = adConfig.custom_classes || '';
		const adId = adConfig.id || adConfig.adId || 0;

		const cssClasses = [
			`${prefix}-item`,
			typeClass,
			`${prefix}-i-${adId}`,
			customClasses
		].filter( Boolean ).join( ' ' );

		const inlineCss = adConfig.inline_css || '';
		const alignment = adConfig.layout_styles || '';

		const attrs = {
			class:                   cssClasses,
			style:                   combineCss( inlineCss, alignment ),
			[`data-${prefix}-item`]: adId
		};

		if ( adConfig.custom_id ) {
			attrs.id = adConfig.custom_id;
		}

		// Tracking-Attributes
		if ( adConfig.tracking_enabled ) {
			attrs[`data-${prefix}-t`] = '1';

			if ( context.placementId ) {
				attrs[`data-${prefix}-w-ctx`] = context.placementId;
			}
			if ( context.groupId ) {
				attrs[`data-${prefix}-c-ctx`] = context.groupId;
			}
		}

		return attrs;
	}

	/**
	 * Renders a Dummy Ad
	 *
	 * @param config
	 * @param prefix
	 * @param context
	 * @returns {HTMLElement|null}
	 */
	function renderDummyAd( config, prefix, context ) {
		if ( !config.imageUrl ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing imageUrl for Dummy Ad', config );
			}
			return null;
		}

		const imgAttrs = {
			src:      config.imageUrl,
			alt:      config.altText || 'Dummy Ad',
			decoding: 'async',
			...priorityImgAttrs( config )
		};
		if ( config.width ) {
			imgAttrs.width = config.width;
		}
		if ( config.height ) {
			imgAttrs.height = config.height;
		}
		const img = createElement( 'img', imgAttrs );

		if ( context.isRawOutput ) {
			return img;
		}

		const itemAttrs = getStandardItemAttributes( config, prefix, context );
		const wrapper = createElement( context.isInline ? 'span' : 'div', itemAttrs );
		wrapper.appendChild( img );

		return wrapper;
	}

	/**
	 * Renders the HTML for an Image Ad.
	 *
	 * @param {object} config - The configuration data for the Image Ad.
	 * @param {string} prefix
	 * @param {object} context
	 * @returns {HTMLElement|null}
	 */
	function renderImageAd( config, prefix, context ) {
		if ( !config.imageUrl ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing imageUrl for Image Ad', config );
			}
			return null;
		}
		const itemAttrs = getStandardItemAttributes( config, prefix, context );

		const imgAttrs = {
			src:      config.imageUrl,
			alt:      config.altText || '',
			decoding: 'async',
			...priorityImgAttrs( config )
		};
		if ( config.width ) {
			imgAttrs.width = config.width;
		}
		if ( config.height ) {
			imgAttrs.height = config.height;
		}

		if ( config.srcset ) {
			imgAttrs.srcset = config.srcset;
		}
		if ( config.sizes ) {
			imgAttrs.sizes = config.sizes;
		}

		const img = createElement( 'img', imgAttrs );
		if ( config.targetUrl ) {
			const linkAttributes = {
				href: config.redirectTracked ? withClickContext( config.targetUrl, context ) : config.targetUrl,
				...itemAttrs
			};

			if ( config.linkRel ) {
				// Same target/rel as the SSR link (LinkHandler::get_link_attributes()).
				linkAttributes.target = config.linkTarget || '_self';
				linkAttributes.rel = config.linkRel;
			} else if ( config.openInNewTab ) {
				linkAttributes.target = '_blank';
				linkAttributes.rel = 'noopener noreferrer sponsored';
			} else {
				linkAttributes.rel = 'sponsored';
			}

			// Counted at the redirect itself instead (LinkRedirector); link preloaders skip data-no-instant links.
			if ( config.redirectTracked ) {
				linkAttributes[ `data-${prefix}-click-src` ] = 'redirect';
				linkAttributes[ 'data-no-instant' ] = '';
			}

			const link = createElement( 'a', linkAttributes );
			link.appendChild( img );
			return link;

		} else {
			Object.assign( imgAttrs, itemAttrs );
			return createElement( 'img', imgAttrs );
		}
	}

	/**
	 * Adds the placement/group context to a redirect-tracked link, like LinkHandler::with_click_context().
	 *
	 * @param {string} url
	 * @param {object} context
	 * @returns {string}
	 */
	function withClickContext( url, context ) {
		const placementId = parseInt( context?.placementId, 10 ) || 0;
		const groupId = parseInt( context?.groupId, 10 ) || 0;
		if ( !url || ( placementId <= 0 && groupId <= 0 ) ) {
			return url;
		}

		return `${url}${url.includes( '?' ) ? '&' : '?'}adp_ctx=${Math.max( 0, placementId )}-${Math.max( 0, groupId )}`;
	}

	/**
	 * Resolves %link%/%link_attributes% placeholders in an HTML ad's content.
	 *
	 * @param {object} config
	 * @param {object} context
	 * @returns {string}
	 */
	function resolveLinkPlaceholders( config, context = {} ) {
		let content = config.htmlContent;

		if ( config.linkUrl && content.includes( '%link%' ) ) {
			// The click context joins an author query after the placeholder (%link%?utm=x), like LinkHandler::resolve_placeholders().
			content = config.redirectTracked
				? content.replace( /%link%(\?[^"'\s<>#]*)?/g, ( match, query = '' ) => withClickContext( config.linkUrl + query, context ) )
				: content.replaceAll( '%link%', config.linkUrl );

			if ( config.linkAttributes ) {
				content = content.replaceAll( '%link_attributes%', config.linkAttributes );
			}
		}

		return content;
	}

	/**
	 * Renders the HTML for an HTML Ad.
	 *
	 * @param {object} config
	 * @param prefix
	 * @param context
	 * @returns {HTMLElement|null}
	 */
	function renderHtmlAd( config, prefix, context ) {
		if ( typeof config.htmlContent !== 'string' || config.htmlContent.trim() === '' ) {
			return null;
		}

		const resolvedContent = resolveLinkPlaceholders( config, context );

		if ( context.isRawOutput ) {
			const rawLinkAttrs = { href: config.redirectTracked ? withClickContext( config.wrapLinkUrl, context ) : config.wrapLinkUrl, target: config.wrapLinkTarget || '_self', rel: config.wrapLinkRel || 'noopener noreferrer' };
			if ( config.redirectTracked ) {
				rawLinkAttrs[ `data-${prefix}-click-src` ] = 'redirect';
				rawLinkAttrs[ 'data-no-instant' ] = '';
			}
			const container = config.wrapLinkUrl
				? createElement( 'a', rawLinkAttrs )
				: document.createDocumentFragment();
			const tempDiv = document.createElement( 'div' );

			try {
				tempDiv.innerHTML = resolvedContent;
				while ( tempDiv.firstChild ) {
					container.appendChild( tempDiv.firstChild );
				}
				return container;
			} catch ( e ) {
				if ( IS_DEBUG_MODE ) {
					console.error( 'AdPresso Utils: Error parsing raw HTML.', e );
				}
				return null;
			}
		}

		const itemAttrs = getStandardItemAttributes( config, prefix, context );

		// No %link% placeholder was in the content, but a target URL is set
		const wrapperTag = config.wrapLinkUrl ? 'a' : (context.isInline ? 'span' : 'div');
		const wrapperAttrs = config.wrapLinkUrl
			? { href: config.redirectTracked ? withClickContext( config.wrapLinkUrl, context ) : config.wrapLinkUrl, target: config.wrapLinkTarget || '_self', rel: config.wrapLinkRel || 'noopener noreferrer', ...itemAttrs }
			: itemAttrs;
		// Counted at the redirect itself instead (LinkRedirector)
		if ( config.wrapLinkUrl && config.redirectTracked ) {
			wrapperAttrs[ `data-${prefix}-click-src` ] = 'redirect';
			wrapperAttrs[ 'data-no-instant' ] = '';
		}
		// %link%: the author wrote the <a>, so tracking.js recognises it by URL (same as LinkHandler::wrap()).
		if ( config.linkUrl && config.redirectTracked ) {
			wrapperAttrs[ `data-${prefix}-rurl` ] = config.linkUrl;
		}

		// Prepended, so the ad's own inline CSS can still override it (same as LinkHandler::wrap()).
		if ( config.wrapLinkUrl && !context.isInline ) {
			wrapperAttrs.style = combineCss( 'display:block', wrapperAttrs.style || '' );
		}

		const wrapper = createElement( wrapperTag, wrapperAttrs );

		try {
			wrapper.innerHTML = resolvedContent;
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Error setting innerHTML for HTML content.', e, resolvedContent );
			}
			return null;
		}
		return wrapper;
	}

	/**
	 * Renders the HTML for an HTML5 Ad.
	 * @param {object} config
	 * @param prefix
	 * @param context
	 * @returns {HTMLElement|null}
	 */
	function renderHtml5Ad( config, prefix, context ) {
		if ( !config.url ) { // url or iframeSrc depending on backend payload
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Missing URL for HTML5 Ad', config );
			}
			return null;
		}

		const itemAttrs = getStandardItemAttributes( config, prefix, context );

		const iframeAttrs = {
			...itemAttrs,
			src:     config.url,
			width:   config.width || '100%',
			height:  config.height || '300',
			sandbox: config.sandboxAttributes || 'allow-scripts allow-same-origin allow-popups allow-forms',
			title:   config.title || 'Advertisement'
		};

		iframeAttrs.style = `border:0; ${iframeAttrs.style || ''}`.trim();

		if ( config.scrolling ) {
			iframeAttrs.scrolling = config.scrolling;
		}

		return createElement( 'iframe', iframeAttrs );
	}

	/**
	 * Main renderer function for a single ad node.
	 *
	 * @param {object} adConfig - Configuration of the ad.
	 * @param {object} context - Context data (placementId, groupId, etc.)
	 *
	 * @returns {Node|null}
	 */
	function renderAdNode( adConfig, context = {} ) {
		if ( !adConfig || !adConfig.type ) {
			return null;
		}
		let adNode;
		switch ( adConfig.type ) {
			case 'image':
				return renderImageAd( adConfig, prefix, context );
			case 'html':
				return renderHtmlAd( adConfig, prefix, context );
			case 'html5':
				return renderHtml5Ad( adConfig, prefix, context );
			case 'dummy':
				return renderDummyAd( adConfig, prefix, context );
			default:
				// Event for unknown ad types, so modules can add custom ad types.
				let customRendered = false;
				AdPresso.events.dispatch( `adpresso:renderCustomAdType:${adConfig.type}`, {
					adConfig:  adConfig,
					context:   context,
					prefix:    prefix,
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

	/**
	 * Creates a consistent placement wrapper. JS-equivalent of PHP's render_with_wrapper() function.
	 *
	 * @param {object} config - The controller.config (frontend_config_data)
	 * @param {string} prefix - The globale Frontend-Prefix
	 * @returns {HTMLElement} The outer wrapper, or (should_wrap:false) an
	 *   invisible display:contents anchor - never null, see below.
	 */
	function createPlacementWrapper( config, prefix, renderedAds = [] ) {
		const wrapperTag = config.is_inline_override ? 'span' : 'div';

		if ( !config.should_wrap ) {
			return AdPresso.utils.createElement( wrapperTag, {
				style:                   'display:contents;',
				[`data-${prefix}-wrap`]: config.public_id
			} );
		}
		const typeClass = `${prefix}-type-${config.placement_type || 'unknown'}`;
		const placementId = config.id;

		let customClasses = config.custom_classes || '';
		if ( config.classes_override ) {
			customClasses += ` ${config.classes_override}`;
		}

		// CSS-classes: %s-wrap %s-js %s %s-w-%d %s
		const cssClasses = [
			`${prefix}-wrap`,
			`${prefix}-js`,
			typeClass,
			`${prefix}-w-${placementId}`,
			customClasses
		].filter( Boolean ).join( ' ' );

		const alignment = config.layout_styles || '';
		const inlineCss = config.inline_css || '';
		const cssOverride = config.css_override || '';

		// Attributes of the Wrappers (Level 1)
		const attrs = {
			class:                       cssClasses,
			// The reserved height (CLS) first, so an author's own min-height wins, like the SSR wrapper.
			style:                       combineCss( getReserveCss( config, renderedAds ), inlineCss, alignment, cssOverride ),
			[`data-${prefix}-wrap`]:     config.public_id,
			[`data-${prefix}-instance`]: generateInstanceHash()
		};

		const wrapper = AdPresso.utils.createElement( wrapperTag, attrs );

		// Ad-Label - skipped for inline placements
		if ( config.ad_label_text && !config.is_inline_override ) {
			const labelDiv = AdPresso.utils.createElement( 'div', {class: `${prefix}-label`} );
			if ( config.ad_label_allow_html ) {
				labelDiv.innerHTML = config.ad_label_text;
			} else {
				labelDiv.textContent = config.ad_label_text;
			}
			wrapper.appendChild( labelDiv );
		}

		return wrapper;
	}

	/**
	 * Joins CSS declaration lists; JS twin of FrontendAttributes::combine_css().
	 *
	 * @param {...string} parts
	 * @returns {string}
	 */
	/**
	 * Reserved height for the wrapper: the chosen ad's when its group keeps it for the page view, else the tallest.
	 */
	function getReserveCss( config, renderedAds ) {
		const byAd = config.reserve_css_by_ad;
		if ( byAd && renderedAds.length === 1 ) {
			const adId = String( renderedAds[0].id || renderedAds[0].adId || '' );
			if ( Object.hasOwn( byAd, adId ) ) {
				return byAd[adId];
			}
		}
		return config.reserve_css || '';
	}

	function combineCss( ...parts ) {
		const cleaned = parts.map( part => String( part || '' ).trim().replace( /[;\s]+$/, '' ) ).filter( Boolean );
		return cleaned.length ? `${cleaned.join( '; ' )};` : '';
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
		const order = groupConfig.order || 'priority';
		let limit = parseInt( groupConfig.visible_ads, 10 );
		limit = (limit <= 0) ? Infinity : limit;

		let candidates = [];

		for ( const adId in candidateAdsData ) {
			if ( Object.hasOwn( candidateAdsData, adId ) ) {
				const adConfig = candidateAdsData[adId];
				if ( !adConfig ) {
					continue;
				}

				// Event for specific ad validation, e.g. for frequency capping or other checks
				const controller        = adSelectionEventData?.controller;
				const adValidationEvent = {placementId, adId, adConfig, controller, viewId: controller?.viewId || 'page', proceed: true, skipReason: ''};
				AdPresso.events.dispatch( 'adpresso:beforeSingleAdValidation', adValidationEvent );
				if ( !adValidationEvent.proceed ) {
					if ( IS_DEBUG_MODE && AdPresso.events ) {
						AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'skipped-module', reason: adValidationEvent.skipReason || `Skipped by module for Ad #${adId}`} );
					}
					continue;
				}

				// Same schedule gate as for a single-ad item (placement-controller.js evaluateItem).
				if ( adConfig.schedule && typeof AdPresso.isWithinSchedule === 'function' && !AdPresso.isWithinSchedule( adConfig.schedule ) ) {
					if ( IS_DEBUG_MODE && AdPresso.events ) {
						AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'skipped-schedule', reason: 'Outside its scheduled window'} );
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

				const rawWeight = groupConfig.weights ? groupConfig.weights[adId] : 1;
				const weight = Math.max( 1, parseInt( rawWeight, 10 ) || 1 );
				let score = 0;
				let reason = '';

				if ( order === 'random' ) {
					// Efraimidis–Spirakis
					const u = Math.random();
					score = Math.pow( u, 1 / weight );
					reason = `Weighted Score: ${score.toFixed( 4 )} (Weight: ${weight})`;
				} else {
					// Priority with Tie-Breaker
					const tieBreaker = Math.random();
					// 0.9999 factor to not have the next integer
					score = weight + (tieBreaker * 0.9999);
					reason = `Priority: ${weight} (Tie-Break: ${tieBreaker.toFixed( 2 )})`;
				}

				candidates.push( {
					config: adConfig,
					id:     adId,
					score:  score,
					reason: reason
				} );
				if ( IS_DEBUG_MODE && AdPresso.events ) {
					AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {placementId, adId, statusSuffix: 'passed-frontend', reason: 'Passed frontend checks'} );
				}
			}
		}

		if ( candidates.length === 0 ) {
			return [];
		}

		// Sorting (High Score wins)
		candidates.sort( ( a, b ) => b.score - a.score );

		const selectedAdConfigs = [];
		const failMsg = order === 'random' ? 'Lost weighted lottery (Number of visible ads reached)' : 'Priority too low (Number of visible ads reached)';

		candidates.forEach( ( candidate, index ) => {
			const isSelected = index < limit;
			const statusSuffix = isSelected ? 'selected' : (order === 'random' ? 'rejected_lottery_loss' : 'rejected_low_priority');

			if ( isSelected ) {
				selectedAdConfigs.push( candidate.config );
			}

			// Debug Event with updated reason.
			if ( IS_DEBUG_MODE && AdPresso.events ) {
				AdPresso.events.dispatch( 'adpresso:debugAdStatusUpdate', {
					placementId,
					adId:         candidate.id,
					statusSuffix: statusSuffix,
					reason:       `${candidate.reason} -> ${isSelected ? 'Selected' : failMsg}`
				} );
			}
		} );

		return selectedAdConfigs;
	}

	/**
	 * Browsers never execute <script> tags inserted via innerHTML or createContextualFragment()
	 * only a <script> created via document.createElement() and attached to an already-live document actually runs.
	 * Re-creates every <script> found inside container as a fresh element so it executes.
	 *
	 * @param {HTMLElement} container Must already be attached to the live document.
	 */
	function executeInlineScripts( container ) {
		// querySelectorAll() only matches descendants
		const scripts = ( container.nodeType === 1 && container.tagName === 'SCRIPT' )
			? [ container ]
			: container.querySelectorAll( 'script' );
		if ( !scripts.length ) {
			return;
		}

		const originalWrite = document.write;
		const originalWriteln = document.writeln;
		const blockedWrite = function () {
			if ( IS_DEBUG_MODE ) {
				console.warn( 'AdPresso: blocked a document.write() call from dynamically-inserted ad code - this ad tag is incompatible with JS rendering.' );
			}
		};
		document.write = blockedWrite;
		document.writeln = blockedWrite;

		try {
			scripts.forEach( oldScript => {
				const newScript = document.createElement( 'script' );
				for ( const attr of oldScript.attributes ) {
					newScript.setAttribute( attr.name, attr.value );
				}
				newScript.textContent = oldScript.textContent;
				oldScript.replaceWith( newScript );
			} );
		} finally {
			document.write = originalWrite;
			document.writeln = originalWriteln;
		}
	}

	/**
	 * Parses an HTML string into live-insertable nodes without executing any <script> tags yet.
	 *
	 * @param {string} htmlString
	 * @returns {Node[]} Top-level nodes, still detached.
	 */
	function parseHtmlToNodes( htmlString ) {
		if ( typeof htmlString !== 'string' || htmlString.trim() === '' ) {
			return [];
		}
		try {
			const fragment = document.createRange().createContextualFragment( htmlString );
			return Array.from( fragment.childNodes );
		} catch ( e ) {
			if ( IS_DEBUG_MODE ) {
				console.error( 'AdPresso Utils: Error parsing HTML string.', e, htmlString );
			}
			return [];
		}
	}

	/**
	 * Autoplay of a group slider, same behavior as the SSR slider script (DefaultGroup); started once per container.
	 * Stops itself once the container left the page (refresh, released content).
	 *
	 * @param {Element} container The {prefix}-slider-container.
	 * @param {string}  prefix
	 */
	function startSlider( container, prefix ) {
		const initAttr = `data-${prefix}-slider-init`;
		if ( !container || container.hasAttribute( initAttr ) ) {
			return;
		}
		container.setAttribute( initAttr, '1' );
		const delay = parseInt( container.getAttribute( 'data-interval' ) || 3000, 10 );
		let intervalId;

		const stop = () => clearInterval( intervalId );
		const start = () => {
			stop();
			intervalId = setInterval( () => {
				if ( !container.isConnected ) {
					stop();
					return;
				}
				const maxScroll = container.scrollWidth - container.clientWidth;
				if ( container.scrollLeft >= maxScroll - 10 ) {
					container.scrollTo( {left: 0, behavior: 'smooth'} );
				} else {
					container.scrollBy( {left: container.clientWidth, behavior: 'smooth'} );
				}
			}, delay );
		};

		container.addEventListener( 'mouseenter', stop );
		container.addEventListener( 'mouseleave', start );
		container.addEventListener( 'touchstart', stop, {passive: true} );
		container.addEventListener( 'touchend', start, {passive: true} );
		start();
	}

	/**
	 * Like root.querySelectorAll(), but root itself counts too (content inserted as a bare placeholder or ad).
	 *
	 * @param {ParentNode} root
	 * @param {string}     selector
	 * @returns {Element[]}
	 */
	function queryAll( root, selector ) {
		const found = Array.from( root.querySelectorAll( selector ) );
		return typeof root.matches === 'function' && root.matches( selector ) ? [ root, ...found ] : found;
	}

	AdPresso.utils = {
		createElement,
		renderImageAd,
		renderHtmlAd,
		renderHtml5Ad,
		renderAdNode,
		shuffleArray,
		selectAdsFromGroup,
		createPlacementWrapper,
		getStandardItemAttributes,
		executeInlineScripts,
		parseHtmlToNodes,
		withClickContext,
		startSlider,
		queryAll
	};

})( window.AdPresso );
