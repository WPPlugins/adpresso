/**
 * AdPresso - DataTable Component
 * ==============================
 *
 * Renders the main table structure including a dynamic header and body.
 * It maps over the `items` array to render a `TableRow` for each item,
 * displaying only the columns specified in the `columns` prop.
 */
import {useState, useEffect} from '@wordpress/element';
import {Spinner, CheckboxControl, Button, TextControl} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import FilterPopover from './FilterPopover';

// NEU: Sub-Komponente für die "Conditions"-Zelle
const ConditionsCell = ( {conditionsJson} ) => {
	if ( !conditionsJson ) {
		return '—';
	}

	try {
		const raw = typeof conditionsJson === 'string'
			? JSON.parse( conditionsJson )
			: conditionsJson;
		const root = raw?.conditions ?? raw;
		const entries = Array.isArray( root )
			? root.flatMap( obj => Object.entries( obj?.conditions ?? obj ?? {} ) )
			: Object.entries( root ?? {} );

		// In [label, tooltip]-Paare transformieren
		const pairs = entries
			.filter( ( [k] ) => k ) // nur mit Key
			.map( ( [k, v] ) => {
				const val = Array.isArray( v ) ? v.join( ', ' ) : String( v ?? '' );
				// HTML im Tooltip entfernen (z. B. <br />)
				const tooltip = val.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
				return {label: k, tooltip};
			} );

		if ( pairs.length === 0 ) {
			return '—';
		}

		const display = pairs.slice( 0, 3 );
		const remainingCount = pairs.length - display.length;

		return (
			<div className="adpresso-cell-conditions">
				{display.map( ( {label, tooltip}, index ) => (
					<span key={index} className="adpresso-table-badge adpresso-tooltip">
						{label}
						<span className="adpresso-tooltip-text">{tooltip || label}</span>
					</span>
				) )}
				{remainingCount > 0 && (
					<span className="adpresso-table-badge is-more">
                        +{remainingCount}
                    </span>
				)}
			</div>
		);
	} catch ( e ) {
		console.error( 'Failed to parse conditions JSON:', conditionsJson, e );
		return <span style={{color: 'red'}}>Error</span>;
	}
};

const UsedInCell = ( {usedInData} ) => {
	if ( !usedInData || (!usedInData.placements?.length && !usedInData.groups?.length) ) {
		return '—';
	}

	const {placements = [], groups = []} = usedInData;

	return (
		<div className="adpresso-cell-used-in">
			{placements.length > 0 && (
				<div className="used-in-section used-in-section-placements">
					<strong className="adpresso-table-badge">{__( 'Placements', 'adpresso' )}</strong>
					<ul>
						{placements.map( placement => (
							<li key={`placement-${placement.id}`}>
								<a href={placement.edit_link}>{placement.title} (#{placement.id})</a>
							</li>
						) )}
					</ul>
				</div>
			)}
			{groups.length > 0 && (
				<div className="used-in-section used-in-section-groups">
					<strong className="adpresso-table-badge">{__( 'Groups', 'adpresso' )}</strong>
					<ul>
						{groups.map( group => (
							<li key={`group-${group.id}`}>
								<a href={group.edit_link}>{group.title} (#{group.id})</a>
							</li>
						) )}
					</ul>
				</div>
			)}
		</div>
	);
};

/**
 * Renders a single table row with dynamic cells based on the columns prop.
 * @param {object} props - Component props.
 * @param {object} props.item - The data item for the row (e.g., an ad, group).
 * @param {Array<object>} props.columns - The column configuration for visible columns.
 */
const TableRow = ( {item, columns, activeColumns = []} ) => {
	const activeSet = new Set( activeColumns );

	/**
	 * Renders the content for a single cell based on the column key.
	 * This allows for custom rendering, e.g., making titles into links.
	 * @param {object} col - The column configuration object.
	 * @returns {React.ReactNode} The rendered cell content.
	 */
	const renderCellContent = ( col ) => {
		const value = item[col.key]; // e.g., item['title'] or item['status']

		switch ( col.key ) {
			case 'type':
				return (
					<>
					<span className="adpresso-tooltip-wrapper">
						<img src={item.image} alt={value} className="adpresso-tooltip"/>
						<span className="adpresso-tooltip-text">{value}</span>
					</span>
					</>
				);
			case 'title':
				return (
					<a href={item.edit_link} className="row-title">
						{value || __( '(No Title)', 'adpresso' )}
					</a>
				);
			case 'status':
				// You can add more logic here to display status badges differently
				return <span className={`adpresso-status-badge status-${value}`}>{value}</span>;
			case 'preview':
				// Assumes 'value' is an image URL
				return value ? <img src={value} alt={__( 'Ad preview', 'adpresso' )} className="ad-preview-thumbnail"/> : '—';
			case 'conditions':
				return <ConditionsCell conditionsJson={item.conditions}/>;
			case 'used_in':
				return <UsedInCell usedInData={item.used_in}/>;
			default:
				// Default rendering for simple text values
				return value || '—';
		}
	};

	return (
		<tr id={`post-${item.id}`}>
			<td scope="row" className="check-column">
				<CheckboxControl __nextHasNoMarginBottom/>
			</td>
			{columns.map( col => (
				<td key={col.key} className={`column-${col.key} ${activeSet.has( col.key ) ? 'is-filter-active' : ''}`}>
					{renderCellContent( col )}
				</td>
			) )}
		</tr>
	);
};

/**
 * Renders the table header dynamically based on the columns prop.
 * @param {object} props - Component props.
 * @param {Array<object>} props.columns - The column configuration for visible columns.
 */
const TableHeader = ( {columns, sorting = {}, onSort, filters, onFilterChange} ) => {
	// State to manage which filter popover is currently open
	const [activeFilterKey, setActiveFilterKey] = useState( null );
	// State to store the DOM element to which the popover should be anchored
	const [anchorEl, setAnchorEl] = useState( null );

	const [textDrafts, setTextDrafts] = useState( {} );
	const DEBOUNCE_MS = 400;
	const MIN_CHARS = 3;
	const clearFilter = ( key ) => {
		onFilterChange( key, Array.isArray( filters[key] ) ? [] : '' );
		setTextDrafts?.( ( prev ) => ({...prev, [key]: ''}) );
	};

	useEffect( () => {
		const next = {...textDrafts};
		(columns || []).forEach( ( c ) => {
			if ( c?.filter?.type === 'text' && next[c.key] === undefined ) {
				next[c.key] = (filters?.[c.key] || '');
			}
		} );
		if ( JSON.stringify( next ) !== JSON.stringify( textDrafts ) ) {
			setTextDrafts( next );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [columns, filters] );

	// ADD: Debounce-Dispatch – erst ab 3 Zeichen suchen, bei <3 Zeichen ggf. Filter löschen
	useEffect( () => {
		const timers = [];
		Object.entries( textDrafts ).forEach( ( [key, val] ) => {
			const trimmed = String( val || '' ).trim();
			timers.push( setTimeout( () => {
				if ( trimmed.length === 0 ) {
					// Eingabe geleert → Filter löschen
					if ( filters[key] ) {
						onFilterChange( key, '' );
					}
				} else if ( trimmed.length >= MIN_CHARS ) {
					// ab MIN_CHARS → Filter anwenden
					if ( filters[key] !== trimmed ) {
						onFilterChange( key, trimmed );
					}
				} else {
					// 1–2 Zeichen → bestehenden Filter entfernen, falls vorhanden
					if ( filters[key] ) {
						onFilterChange( key, '' );
					}
				}
			}, DEBOUNCE_MS ) );
		} );
		return () => timers.forEach( clearTimeout );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [textDrafts] );

	const openFilterPopover = ( event, columnKey ) => {
		event.preventDefault();
		setAnchorEl( event.currentTarget );
		setActiveFilterKey( columnKey );
	};

	const closeFilterPopover = () => {
		setActiveFilterKey( null );
		setAnchorEl( null );
	};
	return (
		<thead>
		<tr>
			<th id="cb" className="manage-column column-cb check-column">
				<CheckboxControl __nextHasNoMarginBottom/>
			</th>
			{columns.map( col => {
				const isSortable = col.sortable;
				const filterType = col?.filter?.type || null;
				const isFilterable = !!col.filter;
				const isTextFilter = filterType === 'text';
				const isSorted = sorting.orderBy === col.key;
				const sortOrder = isSorted ? sorting.order : 'asc';
				const newOrder = isSorted && sortOrder === 'asc' ? 'desc' : 'asc';
				const isActiveFilter = !!filters[col.key] && (
					Array.isArray( filters[col.key] ) ? filters[col.key].length > 0 : String( filters[col.key] ).length > 0
				);

				const iconClass =
					filterType === 'date' ? 'dashicons-calendar-alt' :
						isTextFilter ? 'dashicons-search' :
							'dashicons-filter';
				const textValue = isTextFilter ? (filters[col.key] || '') : '';

				// console.log(`Column: ${col.key}, Sortable: ${isSortable}, Filterable: ${isFilterable}, Sorted: ${isSorted}, Active Filter: ${isActiveFilter}`);

				return (
					<th
						key={col.key}
						scope="col"
						id={col.key}
						className={`manage-column column-${col.key} adpresso-th ${isActiveFilter ? 'is-filter-active' : ''}`}
					>
						<div className="adpresso-th__inner">
							{/* A) TEXT-FILTER: Inline-Suche mit Lupe */}
							{isTextFilter && (
								<label className={`adpresso-th__search ${isActiveFilter ? 'is-active' : ''}`} htmlFor={`hdr-text-${col.key}`}>
									<span
										className={`adpresso-th__icon dashicons ${isActiveFilter ? 'dashicons-no' : iconClass}`}
										onClick={( e ) => {
											e.preventDefault();
											if ( isActiveFilter ) {
												clearFilter( col.key );
											}
										}}
										role="button"
										aria-label={isActiveFilter ? __( 'Clear filter', 'adpresso' ) : col.label}
										title={isActiveFilter ? __( 'Clear filter', 'adpresso' ) : ''}
									/>
									<TextControl
										id={`hdr-text-${col.key}`}
										className="adpresso-th__input"
										value={textDrafts[col.key] ?? (filters[col.key] || '')}
										onChange={( val ) => setTextDrafts( prev => ({...prev, [col.key]: val}) )}
										placeholder={col.label}
										__nextHasNoMarginBottom
									/>
								</label>
							)}

							{/* B) FILTER-CHIP: checkbox_list / searchable_list / date → Popover-Trigger */}
							{!isTextFilter && col.filter && (
								<Button
									className={`adpresso-th__chip ${filterType === 'date' ? 'is-date' : 'is-filter'} ${isActiveFilter ? 'is-active' : ''}`}
									onClick={( e ) => openFilterPopover( e, col.key )}
									aria-haspopup="dialog"
								>
									{/* CHANGED: Icon wechselt auf "no" und löscht bei Klick */}
									<span
										className={`adpresso-th__icon dashicons ${isActiveFilter ? 'dashicons-no' : iconClass}`}
										onClick={( e ) => {
											e.stopPropagation();
											if ( isActiveFilter ) {
												clearFilter( col.key );
											}
										}}
										role="button"
										aria-label={isActiveFilter ? __( 'Clear filter', 'adpresso' ) : col.label}
										title={isActiveFilter ? __( 'Clear filter', 'adpresso' ) : ''}
									/>
									<span className="adpresso-th__label">{col.label}</span>
								</Button>
							)}

							{/* C) KEIN FILTER: nur Label */}
							{!col.filter && !isTextFilter && (
								<span className="adpresso-th__label">{col.label}</span>
							)}

							{/* D) Sortier-Button rechts */}
							{isSortable && (
								<button
									type="button"
									className={`adpresso-th__sort ${isSorted ? `is-sorted ${sortOrder}` : ''}`}
									aria-label={isSorted ? (sortOrder === 'asc' ? 'Sort ascending' : 'Sort descending') : 'Sort'}
									onClick={( e ) => {
										e.preventDefault();
										onSort( col.key, newOrder );
									}}
								>
						<span className="adpresso-th__chevrons">
							<span className="chev up"></span>
							<span className="chev down"></span>
						</span>
								</button>
							)}
						</div>
						{activeFilterKey === col.key && isFilterable && (
							<FilterPopover
								anchorEl={anchorEl}
								onClose={closeFilterPopover}
								filterConfig={col.filter}
								filterKey={col.key}
								filterLabel={col.label}
								currentFilterValues={filters[col.key] || (Array.isArray( col.filter?.options ) ? [] : '')}
								onApply={( newValues ) => onFilterChange( col.key, newValues )}
							/>
						)}
					</th>
				);
			} )}
		</tr>
		</thead>
	);
};

/**
 * Main DataTable Component
 * It now receives a 'columns' prop to determine which columns to render.
 */
const DataTable = ( {items, isLoading, isReloading, columns, sorting, onSort, filters, onFilterChange, loadTime, loadMoreRef, isFetchingMore} ) => {
	// The `currentTab` prop is no longer needed here, as the parent
	// component (`App.js`) will pass the correct, pre-filtered `columns` array.

	if ( isLoading && items.length === 0 ) {
		return (
			<div className="adpresso-data-table-loading">
				<Spinner/>
				<p>{__( 'Loading items...', 'adpresso' )}</p>
			</div>
		);
	}

	const colSpan = (columns?.length || 0) + 1;
	const activeFilterKeys = (columns || [])
		.filter( c => !!filters[c.key] && (Array.isArray( filters[c.key] ) ? filters[c.key].length > 0 : String( filters[c.key] ).length > 0) )
		.map( c => c.key );

	return (
		<>
			<table className="adpresso-data-table wp-list-table fixed">
				<TableHeader
					columns={columns}
					sorting={sorting}
					onSort={onSort}
					filters={filters}
					onFilterChange={onFilterChange}
				/>
				<tbody id="the-list">
				{items.map( item => (
					<TableRow key={item.id} item={item} columns={columns} activeColumns={activeFilterKeys}/>
				) )}

				{(!isLoading && !isReloading && items.length === 0) && (
					<tr className="adpresso-empty-row">
						<td colSpan={colSpan}>
							<div className="adpresso-empty-message">
								{__( 'No items found for the current selection.', 'adpresso' )}
							</div>
						</td>
					</tr>
				)}
				</tbody>
			</table>
			<div className="adpresso-table-footer">
				{/* This is the sentinel element that the IntersectionObserver will watch */}
				<div ref={loadMoreRef} className="adpresso-load-more-sentinel"></div>
				{isFetchingMore && (
					<div className="adpresso-load-more-spinner">
						<Spinner/>
					</div>
				)}
				{loadTime > 0 && (
					<span className="adpresso-load-time">
                        {/* Translators: %s is the number of items, %s is the load time in milliseconds. */}
						{`${items.length} items loaded in ${loadTime.toFixed( 0 )} ms`}
                    </span>
				)}
			</div>
		</>
	);
};

export default DataTable;
