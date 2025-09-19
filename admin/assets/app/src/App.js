/**
 * AdPresso - Main <App /> Component
 * =================================
 *
 * This is the root component of the React application. It manages the main state
 * and renders the primary layout.
 *
 * UPDATED: Implements a "stale-while-revalidate" UI for reloads.
 * Fixes the "load on scroll" logic to append items correctly.
 */

// Import React hooks for state and side effects.
import {useState, useEffect, useRef, useCallback} from '@wordpress/element';
import {__} from '@wordpress/i18n';
import {Spinner} from '@wordpress/components';
// Import our child components.
import AppHeader from './AppHeader';
import TabNavigation from './TabNavigation';
import FilterBar from './FilterBar';
import DataTable from './DataTable';

// Get initial data localized from PHP
const localizedData = window.adpressoAdminData || {};
const {restUrl, apiNonce, initialCounts, uiConfig, logoUrl} = {
	restUrl:       '/wp-json/adpresso/v1/entities',
	apiNonce:      '',
	initialCounts: {ads: 0, groups: 0, placements: 0},
	uiConfig:      {columns: {}, filters: {}},
	logoUrl:       '',
	...localizedData
};

const allColumnsConfig = uiConfig.columns || {};

console.log( allColumnsConfig );

const getInitialVisibleColumns = ( tab ) => {
	const columns = allColumnsConfig[tab] || [];
	const visibility = {};
	columns.forEach( col => {
		visibility[col.key] = col.defaultVisible;
	} );
	return visibility;
};

const CACHE_PREFIX = 'adpresso_api_cache_';
const CACHE_EXPIRATION_MS = 5 * 60 * 1000;

// The main App component.
function App() {
	// --- STATE MANAGEMENT ---
	const [currentTab, setCurrentTab] = useState( 'ads' );
	const [items, setItems] = useState( [] );
	const [isLoading, setIsLoading] = useState( true ); // For the very first page load
	const [isReloading, setIsReloading] = useState( false ); // For reloads on filter/sort/tab change
	const [isFetchingMore, setIsFetchingMore] = useState( false ); // For "load more" on scroll
	const [pagination, setPagination] = useState( {currentPage: 1, totalPages: 1, totalItems: 0} );
	const [counts, setCounts] = useState( initialCounts );
	const [filters, setFilters] = useState( {} );
	const [sorting, setSorting] = useState( {orderBy: 'date', order: 'desc'} );
	const [searchTerm, setSearchTerm] = useState( '' );
	const [visibleColumns, setVisibleColumns] = useState( getInitialVisibleColumns( currentTab ) );
	const [loadTime, setLoadTime] = useState( 0 );

	// --- REFS FOR INTERSECTION OBSERVER ---
	const observer = useRef();
	const loadMoreRef = useCallback( node => {
		if ( isLoading || isReloading ) {
			return;
		}
		if ( observer.current ) {
			observer.current.disconnect();
		}

		observer.current = new IntersectionObserver( entries => {
			if ( entries[0].isIntersecting && pagination.currentPage < pagination.totalPages && !isFetchingMore ) {
				setPagination( prev => ({...prev, currentPage: prev.currentPage + 1}) );
			}
		} );

		if ( node ) {
			observer.current.observe( node );
		}
	}, [isLoading, isReloading, isFetchingMore, pagination] );

	// --- HANDLERS ---
	const handleSort = ( newOrderBy, newOrder ) => {
		setPagination( prev => ({...prev, currentPage: 1}) );
		setSorting( {orderBy: newOrderBy, order: newOrder} );

	};

	/**
	 * NEW: Handles filter changes from the FilterPopover.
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
			return;
		}

		// 1. Speichere den aktuellen Zustand des TABS, DEN WIR VERLASSEN
		const currentStateToSave = {
			filters,
			sorting,
			pagination,
			searchTerm,
			visibleColumns // Speichere auch die Spaltensichtbarkeit
		};
		try {
			sessionStorage.setItem( `adpresso_table_state_${currentTab}`, JSON.stringify( currentStateToSave ) );
		} catch ( e ) {
			console.warn( 'AdPresso: Could not save tab state to sessionStorage.', e );
		}

		// 2. Lade den Zustand für den NEUEN TAB (oder setze auf Default)
		let restoredState = null;
		try {
			const savedStateRaw = sessionStorage.getItem( `adpresso_table_state_${newTab}` );
			if ( savedStateRaw ) {
				restoredState = JSON.parse( savedStateRaw );
			}
		} catch ( e ) {
			console.warn( `AdPresso: Could not read or parse tab state for "${newTab}" from sessionStorage.`, e );
		}

		// Setze die States basierend auf dem wiederhergestellten oder dem Default-Zustand
		setFilters( restoredState?.filters || {} );
		setSorting( restoredState?.sorting || {orderBy: 'date', order: 'desc'} );
		// Wichtig: Setze die Paginierung auf Seite 1 zurück, wenn wir zu einem Tab zurückkehren,
		// um sicherzustellen, dass wir nicht auf einer leeren Seite landen.
		// Die volle Paginierung wiederherzustellen kann zu UX-Problemen führen.
		setPagination( prev => ({...prev, currentPage: 1}) );
		setSearchTerm( restoredState?.searchTerm || '' );
		setVisibleColumns( restoredState?.visibleColumns || getInitialVisibleColumns( newTab ) );

		// Leere immer die Items, um einen neuen Datenabruf für den neuen Tab zu erzwingen
		setItems( [] );

		// 3. Wechsle den Tab, was den useEffect für den Datenabruf auslöst
		setCurrentTab( newTab );
	};

	// --- DATA FETCHING EFFECT ---
	useEffect( () => {
		const abortController = new AbortController();
		const {signal} = abortController;

		const fetchData = async () => {
			// Set the correct loading state
			if ( pagination.currentPage > 1 ) {
				setIsFetchingMore( true );
			} else if ( items.length > 0 ) {
				setIsReloading( true );
			} else {
				setIsLoading( true );
			}
			setLoadTime( 0 );

			const requestState = {currentTab, page: pagination.currentPage, filters, sorting, searchTerm};
			const cacheKey = CACHE_PREFIX + JSON.stringify( requestState );

			// Check cache first
			try {
				const cachedItemRaw = sessionStorage.getItem( cacheKey );
				if ( cachedItemRaw ) {
					const cachedItem = JSON.parse( cachedItemRaw );
					if ( cachedItem.expires > Date.now() ) {
						const startTime = performance.now();
						if ( pagination.currentPage === 1 ) {
							setItems( cachedItem.data.items );
						} else {
							setItems( prevItems => [...prevItems, ...cachedItem.data.items] );
						}
						setPagination( prev => ({...prev, totalItems: cachedItem.data.totalItems, totalPages: cachedItem.data.totalPages}) );
						setIsLoading( false );
						setIsReloading( false );
						setIsFetchingMore( false );
						setLoadTime( performance.now() - startTime );
						return;
					}
				}
			} catch ( e ) {
				console.warn( 'AdPresso: Could not read from sessionStorage cache.', e );
			}

			// 3. Cache Miss: Proceed with fetching from the API
			const startTime = performance.now();

			console.log( filters );

			const params = new URLSearchParams( {
				entity_type: currentTab,
				page:        pagination.currentPage,
				per_page:    10,
				orderby:     sorting.orderBy,
				order:       sorting.order,
				s:           searchTerm
			} );

			// Add filters to the params.
			for ( const [key, values] of Object.entries( filters ) ) {
				if ( Array.isArray( values ) ) {
					values.forEach( value => {
						params.append( `filters[${key}][]`, value );
					} );
				} else if ( values ) {
					params.append( `filters[${key}]`, values );
				}
			}

			try {
				const response = await fetch( `${restUrl}?${params.toString()}`, {
					signal,
					headers: {'X-WP-Nonce': apiNonce}
				} );
				if ( !response.ok ) {
					throw new Error( 'Network response was not ok' );
				}

				const totalItems = parseInt( response.headers.get( 'X-WP-Total' ) || '0', 10 );
				const totalPages = parseInt( response.headers.get( 'X-WP-TotalPages' ) || '0', 10 );
				setPagination( prev => ({...prev, totalItems, totalPages}) );

				const resultData = await response.json();

				if ( Array.isArray( resultData ) ) {
					// **FIX:** Correctly append or replace items
					if ( pagination.currentPage === 1 ) {
						setItems( resultData ); // First page or reload: replace
					} else {
						setItems( prevItems => [...prevItems, ...resultData] ); // Subsequent pages: append
					}
					// Cache the new data
					const dataToCache = {expires: Date.now() + CACHE_EXPIRATION_MS, data: {items: resultData, totalItems, totalPages}};
					sessionStorage.setItem( cacheKey, JSON.stringify( dataToCache ) );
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
	}, [currentTab, pagination.currentPage, filters, sorting, searchTerm] );

	const activeTableColumns = (allColumnsConfig[currentTab] || []).filter(
		col => visibleColumns[col.key]
	);

	// --- RENDER ---
	return (
		<div className="adpresso-react-app">
			<AppHeader
				allColumns={allColumnsConfig[currentTab]}
				visibleColumns={visibleColumns}
				setVisibleColumns={setVisibleColumns}
				logoUrl={logoUrl}
			/>
			<TabNavigation currentTab={currentTab} setCurrentTab={handleTabChange} counts={counts}/>
			<div className="adpresso-main-content">
				<div className={`adpresso-data-table-container ${isReloading ? 'is-reloading' : ''}`}>
					{isReloading && (
						<div className="adpresso-reloading-overlay">
							<Spinner/>
						</div>
					)}
					<DataTable
						items={items}
						isLoading={isLoading && items.length === 0} // Only show main loader on very first load
						isReloading={isReloading}
						columns={activeTableColumns}
						sorting={sorting}
						onSort={handleSort}
						filters={filters}
						onFilterChange={handleFilterChange}
						loadMoreRef={loadMoreRef}
						isFetchingMore={isFetchingMore}
						loadTime={loadTime}
					/>
				</div>
			</div>
		</div>
	);
}

export default App;
