/**
 * AdPresso Dynamic Content
 * ========================
 *
 * Ads in content that is inserted after page load: infinite scroll, "load more", AJAX page transitions,
 * community streams. Every placeholder carries its own config (Placement::get_placeholder_html()), so a
 * theme only inserts the HTML and lets AdPresso scan it:
 *
 *   AdPresso.content.insert( container, html, { view: 'new' } ); // insert + run its scripts + scan
 *   AdPresso.content.scan( container );                          // the theme inserted it itself
 *   document.dispatchEvent( new CustomEvent( 'adpresso:contentLoaded', { detail: { root, view } } ) );
 *
 * view: 'continue' (default) - the content belongs to what the visitor already sees (a stream, the next page
 * of a list); "display only once" keeps blocking ads already shown. 'new' - it counts like a new page view
 * (the next article); "display only once" starts fresh. Impressions count per copy either way.
 */

(function ( AdPresso ) {
	'use strict';

	if ( !AdPresso || !AdPresso.events || typeof AdPresso.initPlaceholders !== 'function' ) {
		return;
	}

	const prefix = window.adpressoData?.frontendPrefix || 'wpap';
	const IS_DEBUG_MODE = Number( window.adpressoData?.adpressoDebugActive ) >= 2;
	const PLACEHOLDER_TYPE = `text/${prefix}-tmpl`;

	// root -> {viewId, controllers}, for release() and for content inserted inside content loaded earlier.
	const scannedRoots = new Map();
	let viewCounter = 0;

	// controller -> its rendered ad elements: unwrapped placements have no wrapper to locate them by.
	const renderedAdElements = new WeakMap();
	AdPresso.events.on( 'adpresso:adRendered', event => {
		const {instance, adElement} = event.detail || {};
		if ( instance && adElement && adElement.nodeType === 1 ) {
			if ( !renderedAdElements.has( instance ) ) {
				renderedAdElements.set( instance, new Set() );
			}
			const nodes = renderedAdElements.get( instance );
			// Drop replaced ads (refresh); the newest stays, so a fully detached controller is still detected.
			nodes.forEach( node => {
				if ( !node.isConnected ) {
					nodes.delete( node );
				}
			} );
			nodes.add( adElement );
		}
	} );

	/**
	 * The DOM nodes a controller occupies: placeholder, wrapper, rendered ads.
	 *
	 * @param {object} controller
	 * @returns {Node[]}
	 */
	function controllerNodes( controller ) {
		return [ controller.placeholderElement, controller.wrapperElement, ...( renderedAdElements.get( controller ) || [] ) ]
			.filter( node => node && node.nodeType );
	}

	function destroyControllers( controllers ) {
		controllers.forEach( controller => {
			if ( typeof controller.destroy === 'function' ) {
				controller.destroy();
			}
		} );
	}

	/**
	 * Releases controllers whose content left the page without release() (e.g. a stream replaced its items).
	 *
	 * Reports one release per scanned root the controllers belonged to.
	 */
	function releaseDetached() {
		const releases = [];
		scannedRoots.forEach( ( entry, scannedRoot ) => {
			const released = [];
			entry.controllers = entry.controllers.filter( controller => {
				const nodes = controllerNodes( controller );
				const detached = nodes.length > 0 && nodes.every( node => !node.isConnected );
				if ( detached ) {
					released.push( controller );
				}
				return !detached;
			} );
			if ( !entry.controllers.length && !scannedRoot.isConnected ) {
				scannedRoots.delete( scannedRoot );
			}
			if ( released.length ) {
				releases.push( {root: scannedRoot, controllers: released} );
			}
		} );
		releases.forEach( detail => {
			destroyControllers( detail.controllers );
			AdPresso.events.dispatch( 'adpresso:contentReleased', detail );
		} );
	}

	/**
	 * The view a root continues: the nearest scanned ancestor's, else the page.
	 *
	 * @param {Node} root
	 * @returns {string}
	 */
	function inheritedViewId( root ) {
		for ( let node = root.parentNode; node; node = node.parentNode ) {
			if ( scannedRoots.has( node ) ) {
				return scannedRoots.get( node ).viewId;
			}
		}
		return 'page';
	}

	/**
	 * @param {Node}   root
	 * @param {string} [view]
	 * @returns {string} 'continue' or 'new'
	 */
	function resolveView( root, view ) {
		const detail = {root, view: view === 'new' ? 'new' : 'continue'};
		AdPresso.events.dispatch( 'adpresso:beforeContentScan', detail );
		return detail.view === 'new' ? 'new' : 'continue';
	}

	/**
	 * Server-rendered ads below root, by ad ID - display-once needs them even when tracking is off.
	 *
	 * @param {ParentNode} root
	 * @returns {number[]}
	 */
	function serverRenderedAdIds( root ) {
		return AdPresso.utils.queryAll( root, `[data-${prefix}-item]` )
			.filter( el => el.tagName !== 'SCRIPT' )
			.map( el => parseInt( el.getAttribute( `data-${prefix}-item` ), 10 ) )
			.filter( id => id > 0 );
	}

	/**
	 * Renders the ads in content below root. Safe to call again for the same root.
	 *
	 * @param {ParentNode} root
	 * @param {object}     [options]
	 * @param {'continue'|'new'} [options.view='continue']
	 * @returns {object[]} The placement controllers created.
	 */
	function scan( root, options = {} ) {
		if ( !root || typeof root.querySelectorAll !== 'function' ) {
			return [];
		}

		return scanRoot( root, resolveView( root, options.view ) );
	}

	/**
	 * @param {ParentNode}       root
	 * @param {'continue'|'new'} view   Already resolved.
	 * @param {string}           [viewId] Join this view instead of deriving one.
	 * @returns {object[]}
	 */
	function scanRoot( root, view, viewId = null ) {
		releaseDetached();
		const known = scannedRoots.get( root );
		viewId = viewId || ( known ? known.viewId : null );
		if ( !viewId ) {
			viewId = view === 'new' ? `view-${ ++viewCounter }` : inheritedViewId( root );
		}

		// Before any controller selects an ad: display-once must know the SSR ads of this content.
		AdPresso.events.dispatch( 'adpresso:serverAdsFound', {root, viewId, adIds: serverRenderedAdIds( root )} );
		if ( AdPresso.tracking && typeof AdPresso.tracking.scanServerRendered === 'function' ) {
			AdPresso.tracking.scanServerRendered( root, viewId );
		}

		const controllers = AdPresso.initPlaceholders( root, {viewId, skipPageScoped: root !== document} );

		if ( root !== document ) {
			const entry = known || {viewId, controllers: []};
			entry.controllers.push( ...controllers );
			scannedRoots.set( root, entry );
		}

		if ( IS_DEBUG_MODE ) {
			console.log( `AdPresso Dynamic Content: Scanned content (${view}, ${viewId}), ${controllers.length} placement(s).`, root );
		}
		AdPresso.events.dispatch( 'adpresso:contentScanned', {root, view, viewId, controllers} );

		return controllers;
	}

	/**
	 * Runs the scripts of inserted ad markup - innerHTML never executes them. Placeholders stay untouched.
	 *
	 * @param {Node[]} nodes
	 */
	function runScripts( nodes ) {
		nodes.forEach( node => {
			if ( node.nodeType !== 1 ) {
				return;
			}
			const scripts = node.tagName === 'SCRIPT' ? [ node ] : Array.from( node.querySelectorAll( 'script' ) );
			scripts
				.filter( script => script.type !== PLACEHOLDER_TYPE )
				.forEach( script => AdPresso.utils.executeInlineScripts( script ) );
		} );
	}

	/**
	 * Inserts HTML (or nodes) into target, runs its scripts and scans it.
	 *
	 * @param {Element}         target
	 * @param {string|Node[]}   content
	 * @param {object}          [options]
	 * @param {'continue'|'new'} [options.view='continue']
	 * @param {'append'|'prepend'|'before'|'after'} [options.position='append']
	 * @returns {Node[]} The inserted top-level nodes.
	 */
	function insert( target, content, options = {} ) {
		if ( !target ) {
			return [];
		}
		const nodes = typeof content === 'string'
			? AdPresso.utils.parseHtmlToNodes( content )
			: Array.from( content || [] );

		const fragment = document.createDocumentFragment();
		nodes.forEach( node => fragment.appendChild( node ) );

		switch ( options.position ) {
			case 'prepend':
				target.prepend( fragment );
				break;
			case 'before':
				target.before( fragment );
				break;
			case 'after':
				target.after( fragment );
				break;
			default:
				target.append( fragment );
		}

		runScripts( nodes );

		const elements = nodes.filter( node => node.nodeType === 1 );
		if ( elements.length ) {
			// One view for everything inserted together.
			const view = resolveView( elements[0], options.view );
			let viewId = null;
			elements.forEach( element => {
				scanRoot( element, view, viewId );
				viewId = viewId || scannedRoots.get( element )?.viewId;
			} );
		}

		return nodes;
	}

	/**
	 * Stops the placements of content that is about to be removed (timers, listeners). Call before removing it.
	 *
	 * @param {Node} root
	 */
	function release( root ) {
		const released = [];
		scannedRoots.forEach( ( entry, scannedRoot ) => {
			if ( scannedRoot === root || root.contains( scannedRoot ) ) {
				released.push( ...entry.controllers );
				scannedRoots.delete( scannedRoot );
				return;
			}
			// Controllers of an enclosing scan (a stream container) whose content lies inside root.
			entry.controllers = entry.controllers.filter( controller => {
				const inside = controllerNodes( controller ).some( node => root.contains( node ) );
				if ( inside ) {
					released.push( controller );
				}
				return !inside;
			} );
		} );
		destroyControllers( released );
		AdPresso.events.dispatch( 'adpresso:contentReleased', {root, controllers: released} );
	}

	function handleContentLoaded( detail ) {
		const root = detail instanceof Node ? detail : detail?.root;
		scan( root, {view: detail?.view} );
	}

	// Themes can announce content with an event instead of calling scan() directly ...
	document.addEventListener( 'adpresso:contentLoaded', event => handleContentLoaded( event.detail ) );

	// ... and can queue it before AdPresso has loaded: window.adpressoContentQueue = [ { root, view } ].
	const queued = Array.isArray( window.adpressoContentQueue ) ? window.adpressoContentQueue : [];
	window.adpressoContentQueue = {push: ( ...items ) => items.forEach( handleContentLoaded )};
	const flushQueue = () => queued.splice( 0 ).forEach( handleContentLoaded );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', flushQueue );
	} else {
		flushQueue();
	}

	// Jetpack Infinite Scroll (home, archives, search): new posts land in its container after `is.post-load`.
	document.addEventListener( 'is.post-load', () => {
		const containerId = window.infiniteScroll?.settings?.id;
		const container = ( containerId && document.getElementById( containerId ) ) || document.body;
		scan( container, {view: 'continue'} );
	} );

	/**
	 * Calls back once the images in nodes have loaded - Ajax Load More re-creates every <script> in loaded content
	 * (our placeholders too) right after almComplete, with Masonry only once the images are in.
	 *
	 * @param {Element[]} nodes
	 * @param {Function}  callback
	 */
	function afterImagesSettled( nodes, callback ) {
		const pending = nodes
			.flatMap( node => node.tagName === 'IMG' ? [ node ] : Array.from( node.querySelectorAll( 'img' ) ) )
			.filter( img => !img.complete );
		let left = pending.length;
		if ( !left ) {
			setTimeout( callback, 0 );
			return;
		}
		const done = () => {
			if ( --left === 0 ) {
				setTimeout( callback, 0 );
			}
		};
		pending.forEach( img => {
			img.addEventListener( 'load', done, {once: true} );
			img.addEventListener( 'error', done, {once: true} );
		} );
	}

	function handleAjaxLoadMore( alm ) {
		const nodes = Array.from( alm?.last_loaded || [] ).filter( node => node && node.nodeType === 1 );
		if ( !nodes.length ) {
			return;
		}
		afterImagesSettled( nodes, () => {
			// A top-level <script> was replaced by its clone: scan the listing instead.
			const roots = nodes.every( node => node.isConnected ) ? nodes : [ alm.listing ].filter( Boolean );
			roots.forEach( root => {
				// Single Posts add-on: the next article counts like a new page view.
				const view = root.classList && root.classList.contains( 'alm-single-post' ) ? 'new' : 'continue';
				scan( root, {view} );
			} );
		} );
	}

	// Ajax Load More calls window.almComplete( alm ) after each load; keep a callback the theme sets, before or after us.
	let themeAlmComplete = typeof window.almComplete === 'function' ? window.almComplete : null;
	let inThemeAlmComplete = false;
	const almComplete = alm => {
		if ( inThemeAlmComplete ) {
			return; // The theme callback chains to the one it replaced - us.
		}
		if ( themeAlmComplete ) {
			inThemeAlmComplete = true;
			try {
				themeAlmComplete( alm );
			} finally {
				inThemeAlmComplete = false;
			}
		}
		handleAjaxLoadMore( alm );
	};
	function hookAlmComplete() {
		const current = window.almComplete;
		if ( current === almComplete ) {
			return;
		}
		if ( typeof current === 'function' ) {
			themeAlmComplete = current;
		}
		try {
			Object.defineProperty( window, 'almComplete', {
				configurable: true,
				enumerable: true,
				get: () => almComplete,
				set: callback => {
					themeAlmComplete = typeof callback === 'function' && callback !== almComplete ? callback : null;
				}
			} );
		} catch ( e ) {
			window.almComplete = almComplete; // A theme's global function declaration is not configurable.
		}
	}
	hookAlmComplete();
	// A later `function almComplete(){}` declaration replaces the accessor: wrap whatever is there again.
	document.addEventListener( 'DOMContentLoaded', hookAlmComplete );
	window.addEventListener( 'load', hookAlmComplete );

	AdPresso.content = AdPresso.content || {};
	Object.assign( AdPresso.content, {scan, insert, release} );

})( window.AdPresso );
