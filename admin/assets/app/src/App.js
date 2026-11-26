/**
 * AdPresso - Main <App /> Component
 * =================================
 *
 * This is the root component of the React application. It manages the main state
 * and renders the primary layout.
 *
 */

import {useState, useEffect, useRef, useCallback, useMemo} from '@wordpress/element';
import {addQueryArgs, getQueryArgs} from '@wordpress/url';
import {__, sprintf} from '@wordpress/i18n';
import {Spinner} from '@wordpress/components';
import AppHeader from '../../header/src/AppHeader';
import TabNavigation from './TabNavigation';
import DataTable from './DataTable';
import BulkActionBar from './BulkActionBar';
import TrashBanner from './TrashBanner';
import {CACHE_PREFIX, clearApiCache, readCache, writeCache} from './apiCache';
import {mergeUniqueItems} from './mergeUniqueItems';

// Generates the cache key.
const generateCacheKey = ( state ) => {
	const stateForCache = {...state, page: 1};
	return CACHE_PREFIX + JSON.stringify( stateForCache );
};

// Get initial data localized from PHP.
const localizedData = window.adpressoAdminData || {};
const {restUrl, initialCounts, uiConfig, logoUrl} = {
	restUrl:       '/wp-json/adpresso/v1/',
	initialCounts: {
		ads:        {total: 0, trash: 0},
		groups:     {total: 0, trash: 0},
		placements: {total: 0, trash: 0}
	},
	uiConfig:      {columns: {}, filters: {}},
	logoUrl:       '',
	...localizedData
};

const allColumnsConfig = uiConfig.columns || {};
const bulkActionsConfig = uiConfig.bulk_actions || {};
const clipboardEnabled = !!uiConfig.clipboard_enabled;

/**
 * A minimal shape check for a pasted clipboard payload before it's ever sent
 * to the server - must look like something JSONExporter actually produced.
 *
 * @param {*} data
 * @return {boolean}
 */
const isAdpressoClipboardPayload = ( data ) => {
	return !!data && typeof data === 'object'
		&& !!data.meta && !!data.meta.version
		&& ( Array.isArray( data.ads ) || Array.isArray( data.groups ) || Array.isArray( data.placements ) );
};

const getInitialVisibleColumns = ( tab ) => {
	const columns = allColumnsConfig[tab] || [];
	const visibility = {};
	columns.forEach( col => {
		visibility[col.key] = col.defaultVisible;
	} );
	return visibility;
};

const CACHE_EXPIRATION_MS = 5 * 60 * 1000;

function App() {
	const queryParams = getQueryArgs( window.location.search );

	const [currentTab, setCurrentTab] = useState( queryParams.tab || 'ads' );
	const [items, setItems] = useState( [] );
	const [isLoading, setIsLoading] = useState( true ); // For the very first page load
	const [isReloading, setIsReloading] = useState( false ); // For reloads on filter/sort/tab change
	const [isFetchingMore, setIsFetchingMore] = useState( false ); // For "load more" on scroll
	const [pagination, setPagination] = useState( {currentPage: 1, totalPages: 1, totalItems: 0} );
	const [counts, setCounts] = useState( initialCounts );
	const [filters, setFilters] = useState( {} );
	const [sorting, setSorting] = useState( {orderBy: 'date', order: 'desc'} );
	const [searchTerm, setSearchTerm] = useState( '' );
	const [visibleColumns, setVisibleColumns] = useState( () => {
		try {
			const tabToLoad = queryParams.tab || 'ads';
			const savedStateRaw = sessionStorage.getItem( `adpresso_table_state_${tabToLoad}` );

			if ( savedStateRaw ) {
				const parsed = JSON.parse( savedStateRaw );
				if ( parsed && parsed.visibleColumns ) {
					return parsed.visibleColumns; // load visible columns from session storage
				}
			}
		} catch ( e ) {}

		// Fallback if the user loads the screen for the first time.
		return getInitialVisibleColumns( queryParams.tab || 'ads' );
	} );
	const [loadTime, setLoadTime] = useState( 0 );
	const [selectedItems, setSelectedItems] = useState( [] );
	const [isSelectingAll, setIsSelectingAll] = useState( false );
	const selectAllAbortRef = useRef( null );
	// new item can't just be prepended - see handleEntityCreated for why.
	const [reloadTrigger, setReloadTrigger] = useState( 0 );
	const isTrashView = filters.status === 'trash';
	const itemsCountRef = useRef( 0 );
	const manualUrls = {
		ads:        'https://wpadpresso.com/docs/ads/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=ads&utm_content=header',
		placements: 'https://wpadpresso.com/docs/placements/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=placements&utm_content=header',
		groups:     'https://wpadpresso.com/docs/ad-groups/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=groups&utm_content=header',
		default:    'https://wpadpresso.com/docs/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=docs&utm_content=header'
	};
	const currentManualUrl = manualUrls[currentTab] || manualUrls.default;
	const dashboardUrl = 'admin.php?page=adpresso';
	const settingsUrl = 'admin.php?page=adpresso-settings';

	// Looks for screen option changes
	useEffect( () => {
		try {
			const storageKey = `adpresso_table_state_${currentTab}`;
			const savedStateRaw = sessionStorage.getItem( storageKey );
			const currentState = savedStateRaw ? JSON.parse( savedStateRaw ) : {};

			currentState.visibleColumns = visibleColumns;

			sessionStorage.setItem( storageKey, JSON.stringify( currentState ) );
		} catch ( e ) {
			console.warn( 'AdPresso: Could not save visibleColumns to sessionStorage.', e );
		}
	}, [visibleColumns, currentTab] );

	// Uses a ref for the item count to prevent reloading the page on sort/filter change
	useEffect( () => {
		itemsCountRef.current = items.length;
	}, [items] );

	// Selection is scoped to the current tab/filter/search/sort view
	// changingany of them invalidates a "select all matching" fetch in flight
	useEffect( () => {
		if ( selectAllAbortRef.current ) {
			selectAllAbortRef.current.abort();
			selectAllAbortRef.current = null;
			setIsSelectingAll( false );
		}
		setSelectedItems( [] );
	}, [currentTab, filters, sorting, searchTerm] );

	// Debounced: a bulk action dispatches one entityDeleted/entityCreated event per
	// affected item, which would otherwise fire one counts request per item.
	const refreshCountsTimeoutRef = useRef( null );
	const refreshCounts = useCallback( () => {
		clearTimeout( refreshCountsTimeoutRef.current );
		refreshCountsTimeoutRef.current = setTimeout( () => {
			wp.apiFetch( {path: '/adpresso/v1/counts'} )
			  .then( ( newCounts ) => {
				  setCounts( newCounts );
			  } )
			  .catch( ( err ) => console.error( 'Failed to fetch counts:', err ) );
		}, 150 );
	}, [] );

	// Forces the main data-fetching effect to re-run against page 1, bypassing whatever was already loaded/cached.
	const triggerReload = useCallback( () => {
		setPagination( prev => ({...prev, currentPage: 1}) );
		setReloadTrigger( prev => prev + 1 );
	}, [] );

	// Interaction observer to detect when the user scrolls to the bottom of the page.
	const observer = useRef();
	const isPageRequestInFlightRef = useRef( false );
	const paginationRef = useRef( pagination );
	const isFetchingMoreRef = useRef( isFetchingMore );
	useEffect( () => { paginationRef.current = pagination; }, [pagination] );
	useEffect( () => { isFetchingMoreRef.current = isFetchingMore; }, [isFetchingMore] );
	const loadMoreRef = useCallback( node => {
		if ( isLoading || isReloading ) {
			return;
		}
		if ( observer.current ) {
			observer.current.disconnect();
		}

		observer.current = new IntersectionObserver( entries => {
			const currentPagination = paginationRef.current;
			if ( entries[0].isIntersecting && currentPagination.currentPage < currentPagination.totalPages && !isFetchingMoreRef.current && !isPageRequestInFlightRef.current ) {
				isPageRequestInFlightRef.current = true;
				setPagination( prev => ({...prev, currentPage: prev.currentPage + 1}) );
			}
		} );

		if ( node ) {
			observer.current.observe( node );
		}
	}, [isLoading, isReloading] );

	const handleSort = ( newOrderBy, newOrder ) => {
		setPagination( prev => ({...prev, currentPage: 1}) );
		setSorting( {orderBy: newOrderBy, order: newOrder} );

	};

	/**
	 * Handles filter changes from the FilterPopover.
	 *
	 * @param {string} filterKey - The key of the filter being changed (e.g., 'type').
	 * @param {Array<string>} newValues - The new array of selected values for the filter.
	 */
	const handleFilterChange = ( filterKey, newValues ) => {
		setPagination( prev => ({...prev, currentPage: 1}) );
		setFilters( prevFilters => {
			const newFilters = {...prevFilters};
			if ( newValues && newValues.length > 0 ) {
				newFilters[filterKey] = newValues;
			} else {
				delete newFilters[filterKey]; // Remove filter if no values are selected
			}
			return newFilters;
		} );
	};

	const handleTabChange = ( newTab ) => {
		if ( newTab === currentTab ) {
			if ( isTrashView ) {
				handleExitTrash();
			}
			return;
		}

		// Save the current state of the tab we leave.
		const currentStateToSave = {
			filters,
			sorting,
			pagination,
			searchTerm,
			visibleColumns
		};
		try {
			sessionStorage.setItem( `adpresso_table_state_${currentTab}`, JSON.stringify( currentStateToSave ) );
		} catch ( e ) {
			console.warn( 'AdPresso: Could not save tab state to sessionStorage.', e );
		}

		// Load the state of the new tab (or set default)
		let restoredState = null;
		try {
			const savedStateRaw = sessionStorage.getItem( `adpresso_table_state_${newTab}` );
			if ( savedStateRaw ) {
				restoredState = JSON.parse( savedStateRaw );
			}
		} catch ( e ) {
			console.warn( `AdPresso: Could not read or parse tab state for "${newTab}" from sessionStorage.`, e );
		}

		// set the states based on the restored state or the default state
		setFilters( restoredState?.filters || {} );
		setSorting( restoredState?.sorting || {orderBy: 'date', order: 'desc'} );
		setSearchTerm( restoredState?.searchTerm || '' );
		setVisibleColumns( restoredState?.visibleColumns || getInitialVisibleColumns( newTab ) );
		setPagination( {
			...restoredState?.pagination,
			currentPage: 1
		} );

		setItems( [] );
		setIsLoading( true );
		setCurrentTab( newTab );
		sessionStorage.setItem( `adpresso_last_tab`, newTab );
		const newUrl = addQueryArgs( window.location.href, {tab: newTab} );
		window.history.pushState( {path: newUrl}, '', newUrl );
	};

	const handleSwitchToTrash = ( targetTab ) => {
		setCurrentTab( targetTab );
		setFilters( prev => ({
			...prev,
			status: 'trash',
			// Reset other filters to see every item in the trash
			search: '',
			author: ''
		}) );
		// Reset pagination to page 1.
		setPagination( prev => ({...prev, currentPage: 1}) );
	};

	// Handler to exit the trash
	const handleExitTrash = () => {
		setFilters( prev => ({
			...prev,
			status: '' // reset status filter
		}) );
	};

	// Empty trash via API call. For the Ads tab, an image ad's image is only
	// ever deleted if the user explicitly says so here - it's never implicit.
	const handleEmptyTrash = () => {
		if ( !window.confirm( __( 'Are you sure you want to delete all items from the trash permanently? This cannot be undone.', 'adpresso' ) ) ) {
			return;
		}

		const proceed = ( mediaIdsToDelete = [] ) => {
			setIsReloading( true );

			wp.apiFetch( {
				path:   `/adpresso/v1/${currentTab}/empty-trash`,
				method: 'DELETE',
				data:   mediaIdsToDelete.length ? {delete_media: mediaIdsToDelete} : {}
			} )
			  .then( () => {
				  setItems( [] );
				  if ( window.AdPresso?.notifications ) {
					  window.AdPresso.notifications.addSuccess( __( 'Trash emptied successfully.', 'adpresso' ) );
				  }
				  refreshCounts();
				  handleExitTrash();
				  clearApiCache();
			  } )
			  .catch( err => {
				  if ( window.AdPresso?.notifications ) {
					  window.AdPresso.notifications.addError( err.message );
				  }
			  } )
			  .finally( () => setIsReloading( false ) );
		};

		if ( currentTab !== 'ads' ) {
			proceed();
			return;
		}

		// Ask about orphaned images as a second, separate confirmation - never block/skip emptying the trash itself if this check fails.
		wp.apiFetch( {path: `adpresso/v1/ads/orphaned-media`} )
		  .then( ( orphaned ) => {
			  if ( !Array.isArray( orphaned ) || orphaned.length === 0 ) {
				  proceed();
				  return;
			  }
			  const titles = orphaned.map( item => item.title ).join( ', ' );
			  const alsoDeleteImages = window.confirm(
				  sprintf(
					  /* translators: 1: number of images, 2: comma-separated image titles */
					  __( '%1$d image(s) will no longer be used by anything once this trash is emptied: %2$s. Delete these images too?', 'adpresso' ),
					  orphaned.length,
					  titles
				  )
			  );
			  proceed( alsoDeleteImages ? orphaned.map( item => item.id ) : [] );
		  } )
		  .catch( () => proceed() );
	};

	useEffect( () => {
		const handlePopState = () => {
			const params = getQueryArgs( window.location.search );
			if ( params.tab ) {
				setCurrentTab( prevCurrentTab => {
					if ( params.tab !== prevCurrentTab ) {
						return params.tab;
					}
					return prevCurrentTab;
				} );
			}
		};

		window.addEventListener( 'popstate', handlePopState );
		return () => window.removeEventListener( 'popstate', handlePopState );
	}, [] );


	const buildListQueryParams = useCallback( ( overrides = {} ) => {
		const params = new URLSearchParams( {
			entity_type: currentTab,
			page:        1,
			per_page:    10,
			orderby:     sorting.orderBy,
			order:       sorting.order,
			s:           searchTerm,
			...overrides
		} );

		for ( const [key, values] of Object.entries( filters ) ) {
			if ( values[0] && values[0].start && values[0].end ) {
				params.append( `filters[${key}][start]`, values[0].start );
				params.append( `filters[${key}][end]`, values[0].end );
			} else if ( Array.isArray( values ) ) {
				values.forEach( value => {
					params.append( `filters[${key}][]`, value );
				} );
			} else if ( values ) {
				params.append( `filters[${key}]`, values );
			}
		}

		return params;
	}, [currentTab, sorting, searchTerm, filters] );

	// The main data fetching effect
	useEffect( () => {
		const abortController = new AbortController();
		const {signal} = abortController;

		const fetchData = async () => {
			// Handle the correct loading state.
			if ( pagination.currentPage > 1 ) {
				setIsFetchingMore( true );
			} else if ( itemsCountRef.current > 0 ) {
				setIsReloading( true );
			} else {
				setIsLoading( true );
			}
			setLoadTime( 0 );

			const cacheKey = generateCacheKey( {currentTab, filters, sorting, searchTerm} );

			// Check cache first
			const cached = (pagination.currentPage === 1) ? readCache( cacheKey ) : null;
			if ( cached ) {
				const startTime = performance.now();
				setItems( cached.items );
				setPagination( prev => ({...prev, totalItems: cached.totalItems, totalPages: cached.totalPages}) );
				setIsLoading( false );
				setIsReloading( false );
				setIsFetchingMore( false );
				isPageRequestInFlightRef.current = false;
				setLoadTime( performance.now() - startTime );
				return;
			}

			// Cache Miss: Proceed with fetching from the API
			const startTime = performance.now();
			const params = buildListQueryParams( {page: pagination.currentPage} );

			try {
				const result = await wp.apiFetch( {
					path:  `adpresso/v1/${currentTab}?${params.toString()}`,
					signal,
					parse: false
				} );

				const totalItems = parseInt( result.headers.get( 'X-WP-Total' ) || '0', 10 );
				const totalPages = parseInt( result.headers.get( 'X-WP-TotalPages' ) || '0', 10 );

				setPagination( prev => ({...prev, totalItems, totalPages}) );

				const resultData = await result.json();

				if ( Array.isArray( resultData ) ) {
					if ( pagination.currentPage === 1 ) {
						setItems( resultData ); // First page or reload: replace
					} else {
						// Append, but dedupe by id - a fast scroll can occasionally trigger the same or an overlapping page more than once (
						setItems( prevItems => mergeUniqueItems( prevItems, resultData ) );
					}

					// Cache the new data
					if ( pagination.currentPage === 1 ) {
						writeCache( cacheKey, {items: resultData, totalItems, totalPages}, CACHE_EXPIRATION_MS );
					}
				} else {
					if ( pagination.currentPage === 1 ) {
						setItems( [] );
					}
				}
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					console.error( 'Error fetching data:', error );
					setItems( [] );
				}
			} finally {
				if ( !signal.aborted ) {
					setIsLoading( false );
					setIsReloading( false );
					setIsFetchingMore( false );
					isPageRequestInFlightRef.current = false;
					setLoadTime( performance.now() - startTime );
				}
			}
		};

		const debounceDelay = (searchTerm !== '' && pagination.currentPage === 1) ? 300 : 0;
		const fetchDebounceTimer = setTimeout( fetchData, debounceDelay );

		return () => {
			clearTimeout( fetchDebounceTimer );
			abortController.abort();
		};
	}, [currentTab, pagination.currentPage, filters, sorting, searchTerm, reloadTrigger, buildListQueryParams] );

	const isFirstRender = useRef( true );
	// This hook is used to reset the pagination state when the filters or sorting change.
	useEffect( () => {
		// For the first load, we don't want to reset the pagination.
		// We use a Ref to skip the first render.
		if ( isFirstRender.current ) {
			isFirstRender.current = false;
			return;
		}

		setPagination( prev => ({...prev, currentPage: 1}) );

	}, [currentTab, filters, sorting, searchTerm] );

	// Whether the current view has any active filter/search that a create or
	// edit could make a client-side item list inconsistent with (an item that
	// no longer matches, or a newly created one that never matched to begin
	// with). Used by handleEntityCreated/handleEntityUpdated below.
	const hasActiveFilters = Object.keys( filters ).length > 0;
	const hasActiveSearch = searchTerm.trim() !== '';

	// Create an entity
	const handleEntityCreated = useCallback( ( event ) => {
		// We expect an array 'newItems' (even if it's a single item for single-duplicate)')
		const {entityType, newItems = []} = event.detail;

		// Only perform the action if the entityType matches the current tab
		if ( entityType === currentTab ) {
			// A new item is always the newest one, so prepending it is only correct
			// when we're actually sorted newest-first, showing page 1, and there's no
			// active filter/search that could legitimately exclude it. Otherwise we
			// can't know where it belongs (or whether it should show up at all)
			// without asking the server, so trigger a real reload instead of
			// guessing its position.
			const isDefaultSort = sorting.orderBy === 'date' && sorting.order === 'desc';

			if ( isDefaultSort && !hasActiveFilters && !hasActiveSearch && pagination.currentPage === 1 ) {
				setItems( prevItems => [...newItems, ...prevItems] );
			} else {
				triggerReload();
			}
		}

		clearApiCache();
		refreshCounts();

	}, [currentTab, hasActiveFilters, hasActiveSearch, sorting, pagination.currentPage, triggerReload, refreshCounts] );

	// Update an entity
	const handleEntityUpdated = useCallback( ( event ) => {
		const {entityType, entityId, updatedData} = event.detail;

		// Only perform the action if the entityType matches the current tab
		if ( entityType === currentTab ) {
			// An edit can change exactly the values an active filter/search depends
			// on (status, author, title, ...), so with any of those active we can't
			// safely know client-side whether the item still belongs in the current
			// view - same reasoning as handleEntityCreated. Only patch in place when
			// there's nothing that could make the edited item's inclusion wrong;
			// otherwise ask the server via a reload.
			if ( !hasActiveFilters && !hasActiveSearch ) {
				setItems( prevItems =>
					prevItems.map( item =>
						item.id === entityId ? updatedData : item
					)
				);
			} else {
				triggerReload();
			}
		}
		clearApiCache();
		refreshCounts();

	}, [currentTab, hasActiveFilters, hasActiveSearch, triggerReload, refreshCounts] );

	// Delete an entity
	const handleEntityDeleted = useCallback( ( event ) => {
		const {entityType, entityId} = event.detail;
		if ( entityType === currentTab ) {
			setItems( prevItems =>
				prevItems.filter( item => item.id !== entityId )
			);
		}
		clearApiCache();
		refreshCounts();

	}, [currentTab, refreshCounts] );

	// Safety net for bulk actions / row quick-links that don't have dedicated
	// handling above (e.g. a future Pro action): we can't know what they did to the
	// data, so conservatively purge the cache and refresh the counts rather than
	// risk silently stale data.
	const handleGenericMutatingAction = useCallback( () => {
		clearApiCache();
		refreshCounts();
	}, [refreshCounts] );

	useEffect( () => {
		// Listen for the custom events
		AdPresso.events.on( 'adpresso:entityUpdated', handleEntityUpdated );
		AdPresso.events.on( 'adpresso:entityDeleted', handleEntityDeleted );
		AdPresso.events.on( 'adpresso:entityCreated', handleEntityCreated );
		AdPresso.events.on( 'adpresso:listBulkAction', handleGenericMutatingAction );
		AdPresso.events.on( 'adpresso:quickLinkAction', handleGenericMutatingAction );

		// Cleanup: remove the event listeners when the component unmounts
		return () => {
			AdPresso.events.off( 'adpresso:entityUpdated', handleEntityUpdated );
			AdPresso.events.off( 'adpresso:entityDeleted', handleEntityDeleted );
			AdPresso.events.off( 'adpresso:entityCreated', handleEntityCreated );
			AdPresso.events.off( 'adpresso:listBulkAction', handleGenericMutatingAction );
			AdPresso.events.off( 'adpresso:quickLinkAction', handleGenericMutatingAction );
		};
	}, [handleEntityUpdated, handleEntityDeleted, handleEntityCreated, handleGenericMutatingAction] );

	useEffect( () => {
		window.adpressoAdmin = window.adpressoAdmin || {};
		window.adpressoAdmin.navigableIds = items.map( item => item.id );
	}, [items] );

	// Memoized so TableRow's memo comparator can bail out via a cheap reference check instead of re-deriving
	// and re-stringifying it on every unrelated App re-render.
	const activeTableColumns = useMemo(
		() => (allColumnsConfig[currentTab] || []).filter( col => visibleColumns[col.key] ),
		[currentTab, visibleColumns]
	);

	const handleTrashItems = ( idsToTrash ) => {
		if ( !idsToTrash || idsToTrash.length === 0 ) {
			return;
		}

		const confirmMsg = idsToTrash.length === 1
			? __( 'Are you sure you want to move this item to the trash?', 'adpresso' )
			: __( 'Are you sure you want to move these items to the trash?', 'adpresso' );

		if ( !window.confirm( confirmMsg ) ) {
			return;
		}

		setIsReloading( true );

		wp.apiFetch( {
			path:   `/adpresso/v1/${currentTab}/bulk-trash`,
			method: 'POST',
			data:   {ids: idsToTrash}
		} )
		  .then( () => {
			  const trashedIdsNumeric = idsToTrash.map( id => Number( id ) );

			  setSelectedItems( prev => prev.filter( id => !trashedIdsNumeric.includes( Number( id ) ) ) );
			  refreshCounts();

			  if ( window.AdPresso?.events ) {
				  trashedIdsNumeric.forEach( id => {
					  window.AdPresso.events.dispatch( 'adpresso:entityDeleted', {
						  entityType: currentTab,
						  entityId:   id
					  } );
				  } );
			  }

			  if ( window.AdPresso?.notifications ) {
				  window.AdPresso.notifications.addSuccess( __( 'Items moved to trash.', 'adpresso' ) );
			  }
		  } )
		  .catch( error => {
			  console.error( 'Trash failed:', error );
		  } )
		  .finally( () => setIsReloading( false ) );
	};

	/**
	 * Unified handler for duplicating single or multiple items.
	 *
	 * @param {Array} idsToDuplicate Array of IDs to duplicate.
	 */
	const handleDuplicateItems = ( idsToDuplicate ) => {
		if ( !idsToDuplicate || idsToDuplicate.length === 0 ) {
			return;
		}

		// Security check for bulk duplication
		if ( idsToDuplicate.length > 5 ) {
			if ( !window.confirm( __( 'Are you sure you want to duplicate these items?', 'adpresso' ) ) ) {
				return;
			}
		}

		setIsReloading( true );

		wp.apiFetch( {
			path:   `/adpresso/v1/duplicate/${currentTab}/bulk`,
			method: 'POST',
			data:   {ids: idsToDuplicate}
		} )
		  .then( ( newItems ) => {

			  if ( Array.isArray( newItems ) ) {
				  refreshCounts();

				  if ( window.AdPresso?.events ) {
					  window.AdPresso.events.dispatch( 'adpresso:entityCreated', {
						  entityType: currentTab,
						  newItems:   newItems
					  } );
				  }

				  // Reset selected items
				  setSelectedItems( [] );

				  if ( window.AdPresso?.notifications ) {
					  const msg = idsToDuplicate.length === 1
						  ? __( 'Item duplicated successfully.', 'adpresso' )
						  : __( 'Items duplicated successfully.', 'adpresso' );
					  window.AdPresso.notifications.addSuccess( msg );
				  }
			  }
		  } )
		  .catch( error => {
			  console.error( 'Duplicate failed:', error );
			  if ( window.AdPresso?.notifications ) {
				  window.AdPresso.notifications.addError( error.message || __( 'Duplicating items failed.', 'adpresso' ) );
			  }
		  } )
		  .finally( () => setIsReloading( false ) );
	};

	const handleQuickAction = ( action, item ) => {
		switch ( action ) {
			case 'trash':
				handleTrashItems( [item.id] );
				break;

			case 'duplicate':
				handleDuplicateItems( [item.id] );
				break;

			default:
				break;
		}
	};

	const handleBulkAction = useCallback( ( action ) => {
		if ( selectedItems.length === 0 ) {
			return;
		}

		switch ( action ) {
			case 'trash':
				handleTrashItems( selectedItems );
				break;
			case 'duplicate':
				handleDuplicateItems( selectedItems );
				break;

			default:
				AdPresso.events.dispatch( 'adpresso:listBulkAction', {
					action: action,
					items:  selectedItems
				} );
				break;
		}
	}, [selectedItems, currentTab] );

	/**
	 * "Select all" needs to select every item matching the current view,
	 * not just whatever's been loaded via infinite scroll so far.
	 *
	 * @param {boolean} isChecked - The new checkbox state.
	 */
	const handleSelectAllMatching = useCallback( ( isChecked ) => {
		if ( !isChecked ) {
			if ( selectAllAbortRef.current ) {
				selectAllAbortRef.current.abort();
				selectAllAbortRef.current = null;
			}
			setIsSelectingAll( false );
			setSelectedItems( [] );
			return;
		}

		if ( pagination.totalItems === 0 ) {
			return;
		}

		// Everything matching the current view is already loaded.
		if ( items.length >= pagination.totalItems ) {
			setSelectedItems( items.map( item => item.id ) );
			return;
		}

		if ( selectAllAbortRef.current ) {
			selectAllAbortRef.current.abort();
		}
		const abortController = new AbortController();
		selectAllAbortRef.current = abortController;
		setIsSelectingAll( true );

		( async () => {
			try {
				const params = buildListQueryParams( {page: 1, per_page: pagination.totalItems} );
				const result = await wp.apiFetch( {
					path:   `adpresso/v1/${currentTab}?${params.toString()}`,
					signal: abortController.signal
				} );

				if ( Array.isArray( result ) ) {
					setItems( prevItems => mergeUniqueItems( prevItems, result ) );
					setSelectedItems( result.map( item => item.id ) );
					// Everything is now loaded - stop the infinite-scroll observer
					setPagination( prev => ({...prev, currentPage: prev.totalPages}) );
				}
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					console.error( 'AdPresso: could not select all matching items.', error );
					if ( window.AdPresso?.notifications ) {
						window.AdPresso.notifications.addError( __( 'Could not select all items. Please try again.', 'adpresso' ) );
					}
				}
			} finally {
				if ( selectAllAbortRef.current === abortController ) {
					setIsSelectingAll( false );
					selectAllAbortRef.current = null;
				}
			}
		} )();
	}, [items, pagination.totalItems, currentTab, buildListQueryParams] );

	/**
	 * Ctrl/Cmd+C on the list table: copies the selected rows (plus whatever they depend on
	 */
	const handleClipboardCopy = useCallback( () => {
		if ( selectedItems.length === 0 ) {
			return;
		}

		wp.apiFetch( {
			path:   `/adpresso/v1/${currentTab}/bulk-export-clipboard`,
			method: 'POST',
			data:   {ids: selectedItems}
		} )
		  .then( ( payload ) => {
			  return navigator.clipboard.writeText( JSON.stringify( payload ) ).then( () => payload );
		  } )
		  .then( ( payload ) => {
			  if ( !window.AdPresso?.notifications ) {
				  return;
			  }
			  const parts = [];
			  if ( payload.placements?.length ) {
				  parts.push( sprintf( __( '%d Placements', 'adpresso' ), payload.placements.length ) );
			  }
			  if ( payload.ads?.length ) {
				  parts.push( sprintf( __( '%d Ads', 'adpresso' ), payload.ads.length ) );
			  }
			  if ( payload.groups?.length ) {
				  parts.push( sprintf( __( '%d Groups', 'adpresso' ), payload.groups.length ) );
			  }
			  window.AdPresso.notifications.addSuccess(
				  parts.length
					  ? sprintf( __( 'Copied: %s', 'adpresso' ), parts.join( ' + ' ) )
					  : __( 'Copied to clipboard.', 'adpresso' )
			  );
		  } )
		  .catch( ( error ) => {
			  console.error( 'AdPresso: clipboard copy failed.', error );
			  if ( window.AdPresso?.notifications ) {
				  window.AdPresso.notifications.addError( error.message || __( 'Could not copy to clipboard.', 'adpresso' ) );
			  }
		  } );
	}, [selectedItems, currentTab] );

	/**
	 * Ctrl/Cmd+V on the list table: reads the OS clipboard.
	 * Verifies it looks like an AdPresso export before ever sending it to the server.
	 */
	const handleClipboardPaste = useCallback( () => {
		navigator.clipboard.readText()
		  .then( ( text ) => {
			  let payload;
			  try {
				  payload = JSON.parse( text );
			  } catch ( e ) {
				  throw new Error( __( 'Clipboard does not contain valid AdPresso JSON.', 'adpresso' ) );
			  }

			  if ( !isAdpressoClipboardPayload( payload ) ) {
				  throw new Error( __( 'Clipboard does not contain a valid AdPresso export.', 'adpresso' ) );
			  }

			  setIsReloading( true );

			  return wp.apiFetch( {
				  path:   `/adpresso/v1/${currentTab}/bulk-import-clipboard`,
				  method: 'POST',
				  data:   {payload}
			  } );
		  } )
		  .then( ( result ) => {
			  if ( !result ) {
				  return;
			  }
			  clearApiCache();
			  refreshCounts();
			  triggerReload();

			  if ( window.AdPresso?.notifications ) {
				  window.AdPresso.notifications.addSuccess( result.summary || __( 'Import successful.', 'adpresso' ) );
			  }
		  } )
		  .catch( ( error ) => {
			  console.error( 'AdPresso: clipboard paste failed.', error );
			  if ( window.AdPresso?.notifications ) {
				  window.AdPresso.notifications.addError( error.message || __( 'Could not paste from clipboard.', 'adpresso' ) );
			  }
		  } )
		  .finally( () => setIsReloading( false ) );
	}, [currentTab, refreshCounts, triggerReload] );

	// Dev-only clipboard copy/paste (ADPRESSO_CLIPBOARD_TOOLS) - ignores the
	// shortcut while focus is in a text field so normal copy/paste there
	// (search box, column filters, ...) keeps working.
	useEffect( () => {
		if ( !clipboardEnabled ) {
			return;
		}

		const handleKeyDown = ( event ) => {
			if ( !( event.ctrlKey || event.metaKey ) || ( event.key !== 'c' && event.key !== 'v' ) ) {
				return;
			}

			const active = document.activeElement;
			if ( active && ( active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.isContentEditable ) ) {
				return;
			}

			if ( event.key === 'c' ) {
				handleClipboardCopy();
			} else {
				handleClipboardPaste();
			}
		};

		window.addEventListener( 'keydown', handleKeyDown );
		return () => window.removeEventListener( 'keydown', handleKeyDown );
	}, [handleClipboardCopy, handleClipboardPaste] );

	// Render the app
	return (
		<div className="adpresso-app-container">
			<AppHeader
				allColumns={allColumnsConfig[currentTab]}
				visibleColumns={visibleColumns}
				setVisibleColumns={setVisibleColumns}
				logoUrl={logoUrl}
				manualUrl={currentManualUrl}
				dashboardUrl={dashboardUrl}
				settingsUrl={settingsUrl}
			/>
			<h2 className="hidden">AdPresso</h2>
			{/* Not an h1: WP moves admin notices after the first .wrap h1/h2. */}
			<div className="screen-reader-text" role="heading" aria-level="1">
				{/* translators: %s: Ads, Groups or Placements */}
				{sprintf( __( 'AdPresso: %s', 'adpresso' ), {ads: __( 'Ads', 'adpresso' ), groups: __( 'Groups', 'adpresso' ), placements: __( 'Placements', 'adpresso' )}[currentTab] || '' )}
			</div>
			<TabNavigation currentTab={currentTab} setCurrentTab={handleTabChange} handleSwitchToTrash={handleSwitchToTrash} counts={counts}/>
			{isTrashView && (
				<TrashBanner
					onEmptyTrash={handleEmptyTrash}
					onExitTrash={handleExitTrash}
					isEmptying={isReloading}
					trashCount={counts[currentTab]?.trash || 0}
				/>
			)}
			<div className="adpresso-main-content">
				<div className={`adpresso-data-table-container ${isReloading ? 'is-reloading' : ''}`}>
					{isReloading && (
						<div className="adpresso-reloading-overlay">
							<Spinner/>
						</div>
					)}
					<DataTable
						items={items}
						isLoading={isLoading && items.length === 0} // Only show main loader on very first load of the page.
						isReloading={isReloading}
						columns={activeTableColumns}
						sorting={sorting}
						onSort={handleSort}
						filters={filters}
						onFilterChange={handleFilterChange}
						onAction={handleQuickAction}
						loadMoreRef={loadMoreRef}
						isFetchingMore={isFetchingMore}
						loadTime={loadTime}
						currentTab={currentTab}
						selectedItems={selectedItems}
						setSelectedItems={setSelectedItems}
						totalItems={pagination.totalItems}
						isSelectingAll={isSelectingAll}
						onSelectAll={handleSelectAllMatching}
					/>
				</div>
			</div>
			<BulkActionBar
				selectedCount={selectedItems.length}
				onBulkAction={handleBulkAction}
				actions={bulkActionsConfig}
			/>
		</div>
	);
}

(function () {
	const {addQueryArgs, removeQueryArgs} = wp.url;

	// Update the URL once the modal really opened an entity (not on a request the user cancelled).
	AdPresso.events.on( 'adpresso:modalEntityOpened', ( event ) => {
		const {entityType, entityId} = event.detail;

		// Add params to the URL
		const newUrl = addQueryArgs( window.location.href, {
			action:      'edit',
			entity_type: entityType,
			entity_id:   entityId
		} );

		window.history.pushState( {path: newUrl}, '', newUrl );
	} );

	// Cleanup URL after modal is closed
	AdPresso.events.on( 'adpresso:modalClosed', () => {
		const newUrl = removeQueryArgs( window.location.href, 'action', 'entity_type', 'entity_id' );
		window.history.pushState( {path: newUrl}, '', newUrl );
	} );

})();

export default App;
