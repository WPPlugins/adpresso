/**
 * AdPresso - DataTable Component
 * ==============================
 *
 * Renders the main table structure including a dynamic header and body.
 * It maps over the `items` array to render a `TableRow` for each item,
 * displaying only the columns specified in the `columns` prop.
 */
import {useState, useEffect, memo, useRef, useMemo, useCallback} from '@wordpress/element';
import {Spinner} from '@wordpress/components';
import {dateI18n} from '@wordpress/date';
import {__, sprintf} from '@wordpress/i18n';
import FilterPopover from './FilterPopover';
import Button from '../../design/components/Button';
import Checkbox from '../../design/components/Checkbox';
import TextInput from '../../design/components/TextInput';
import '../../design/scss/_sortable_table_header.scss';
import PremiumBadge from '../../design/partials/premium-badge';
import CopyIcon from '../../design/icons/CopyIcon';

const {dateFormat, timeFormat} = window.adpressoAdminData || {dateFormat: 'F j, Y', timeFormat: 'g:i a'};
const {isPro} = window.adpressoAdminData || {};

// Renders the conditions cell
const ConditionsCell = ( {conditionsJson} ) => {
	if ( !conditionsJson ) {
		return '';
	}

	try {
		const raw = typeof conditionsJson === 'string'
			? JSON.parse( conditionsJson )
			: conditionsJson;
		const root = raw?.conditions ?? raw;
		const entries = Array.isArray( root )
			? root.flatMap( obj => Object.entries( obj?.conditions ?? obj ?? {} ) )
			: Object.entries( root ?? {} );

		// Transform into [label, tooltip] pairs
		const pairs = entries
			.filter( ( [k] ) => k ) // Only with key
			.map( ( [k, v] ) => {
				const val = Array.isArray( v ) ? v.join( ', ' ) : String( v ?? '' );
				// Removes HTML from the tooltip
				const tooltip = val.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
				return {label: k, tooltip};
			} );

		if ( pairs.length === 0 ) {
			return '';
		}

		const display = pairs.slice( 0, 3 );
		const remainingCount = pairs.length - display.length;

		return (
			<div className="adpresso-cell-conditions">
				{display.map( ( {label, tooltip}, index ) => (
					<span key={index} className="adpresso-badge adpresso-tooltip">
						{label}
						<span className="adpresso-tooltip-text">{tooltip || label}</span>
					</span>
				) )}
				{remainingCount > 0 && (
					<span className="adpresso-badge is-more">
                        +{remainingCount}
                    </span>
				)}
			</div>
		);
	} catch ( e ) {
		console.error( 'Failed to parse conditions JSON:', conditionsJson, e );
		return <span className="adpresso-text adpresso-color-destructive">Error</span>;
	}
};

const UsedInCell = ( {usedInData} ) => {
	if ( !usedInData || (!usedInData.placements?.length && !usedInData.groups?.length) ) {
		return '';
	}

	const {placements = [], groups = []} = usedInData;

	const handleEntityClick = ( e, type, id ) => {
		e.preventDefault();
		const openModalEvent = new CustomEvent( 'adpresso:openEditModal', {
			bubbles: true,
			detail:  {
				entityType: type,
				entityId:   id
			}
		} );

		document.body.dispatchEvent( openModalEvent );
	};

	return (
		<div className="adpresso-cell-used-in">
			{placements.length > 0 && (
				<div className="used-in-section used-in-section-placements">
					<strong className="adpresso-badge">{__( 'Placements', 'adpresso' )}</strong>
					<ul>
						{placements.map( placement => (
							<li key={`placement-${placement.id}`}>
								<a href={placement.edit_link} onClick={( e ) => handleEntityClick( e, 'placements', placement.id )}>
									{placement.title} (#{placement.id})
								</a>
							</li>
						) )}
					</ul>
				</div>
			)}
			{groups.length > 0 && (
				<div className="used-in-section used-in-section-groups">
					<strong className="adpresso-badge">{__( 'Groups', 'adpresso' )}</strong>
					<ul>
						{groups.map( group => (
							<li key={`group-${group.id}`}>
								<a href={group.edit_link} onClick={( e ) => handleEntityClick( e, 'groups', group.id )}>
									{group.title} (#{group.id})
								</a>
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
 * @param currentTab
 */
const TableRow = memo( ( {item, columns, activeColumns = [], currentTab, isAllSelected, isSelected, handleSelectRow, onAction} ) => {
		const activeSet = new Set( activeColumns );
		// Rows the user may not edit show plain text instead of edit links (the quick links are already filtered server-side).
		const canEdit = item.can_edit !== false;

		const handleEditClick = ( e ) => {
			e.preventDefault();
			const openModalEvent = new CustomEvent( 'adpresso:openEditModal', {
				bubbles: true,
				detail:  {
					entityType: currentTab,
					entityId:   item.id
				}
			} );

			document.body.dispatchEvent( openModalEvent );
		};

		const handleCopyText = ( textToCopy, e, openShortcodeModal = false ) => {

			if ( openShortcodeModal ) {
				AdPresso.events.dispatch('adpresso:openModal', {
						mode: 'shortcode',
						context: {
							entityType: currentTab,
							entityId: item.id,
							navigableIds: window.adpressoAdmin?.navigableIds || []
						}
				});
			}
			if ( e ) {
				e.preventDefault();
			}

			navigator.clipboard.writeText( textToCopy )
			         .then( () => {
						 if ( window.AdPresso?.notifications ) {
							 window.AdPresso.notifications.addSuccess( __( 'Copied to clipboard!', 'adpresso' ) );
						 }
					 } )
			         .catch( ( err ) => {
						 console.error( 'AdPresso: Failed to copy.', err );
						 if ( window.AdPresso?.notifications ) {
							 window.AdPresso.notifications.addError( __( 'Failed to copy.', 'adpresso' ) );
						 }
					 } );
		};

		/**
		 * Renders the content for a single cell based on the column key.
		 * This allows for custom rendering, e.g., making titles into links.
		 * @param {object} col - The column configuration object.
		 * @returns {React.ReactNode} The rendered cell content.
		 */
		const renderCellContent = ( col ) => {
			let value = item[col.key]; // e.g., item['title'] or item['status']

			switch ( col.key ) {
				case 'id':
					return canEdit ? (
						<a href={item.edit_link} onClick={handleEditClick}>
							{value}
						</a>
					) : value;
				case 'type':
					return (
						<>
						<span className="adpresso-tooltip-wrapper">
							{canEdit ? (
								<a
									href={item.edit_link}
									onClick={handleEditClick}
									className="adpresso-tooltip"
									/* translators: 1: entity title, 2: entity type */
									aria-label={sprintf( __( 'Edit %1$s (%2$s)', 'adpresso' ), item.title || __( '(No Title)', 'adpresso' ), value )}
								>
									<span
										className="adpresso-type-image"
										dangerouslySetInnerHTML={{__html: item.image}}
									/>
								</a>
							) : (
								<span className="adpresso-tooltip" aria-label={value}>
									<span
										className="adpresso-type-image"
										dangerouslySetInnerHTML={{__html: item.image}}
									/>
								</span>
							)}
							<span className="adpresso-tooltip-text">{value}</span>
						</span>
						</>
					);
				case 'title':
					return (
						<div>
							<strong>
								{canEdit ? (
									<a href={item.edit_link} onClick={handleEditClick}>
										{value || __( '(No Title)', 'adpresso' )}
									</a>
								) : ( value || __( '(No Title)', 'adpresso' ) )}
							</strong>
							<div className="row-actions">
								{item.quick_links && Object.values( item.quick_links ).map( link => {
									const handleFreeAction = ( e ) => {
										e.preventDefault();
										switch ( link.action ) {
											case 'open_modal':
												handleEditClick( e );
												break;
											case 'trash':
												onAction( 'trash', item );
												break;

											case 'duplicate':
												onAction( 'duplicate', item );
												break;
											case 'copy_shortcode':
												AdPresso.events.dispatch('adpresso:openModal', {
														mode: 'shortcode',
														context: {
															entityType: currentTab,
															entityId: item.id,
															navigableIds: window.adpressoAdmin?.navigableIds || []
														}
												});
												break;
										}
									};

									const handleExtensionAction = ( e ) => {
										e.preventDefault();
										switch ( link.action ) {
											case 'duplicate':
												onAction( 'duplicate', item );
												break;
											default:
												console.log( `Dispatching unknown action: ${link.action}` );
												break;
										}
										AdPresso.events.dispatch( 'adpresso:quickLinkAction', {
											action: link.action,
											item:   item
										} );
									};

									const variant = link.premium ? 'premium-invert' : link.variant;
									const isDisabled = link.disabled || false;
									const button =
										<Button
											className={`adpresso-btn adpresso-btn-link ${link.variant === 'destructive' ? 'is-destructive' : ''}`}
											variant={variant}
											disabled={isDisabled}
											onClick={
												['open_modal', 'trash', 'copy_shortcode'].includes( link.action )
													? handleFreeAction
													: handleExtensionAction
											}
										>
											{link.label}
										</Button>;
									return (
										<span key={link.key}>
										{link.premium ? (
											<>
												{button}
												<PremiumBadge/>
											</>
										) : (
											button
										)}
									</span>
									);
								} )}
							</div>
						</div>
					);
				case 'status':
					const readableStatus = item.readable_status || value;

					return (
						<span className={`adpresso-status-badge status-${value}`}>
                      {readableStatus}
                   </span>
					);
					return <span className={`adpresso-status-badge status-${value}`}>{value}</span>;
				case 'preview':
					return value ? <img src={value} alt={__( 'Ad preview', 'adpresso' )} className="ad-preview-thumbnail"/> : '';
				case 'conditions':
					return <ConditionsCell conditionsJson={item.conditions}/>;
				case 'used_in':
					return <UsedInCell usedInData={item.used_in}/>;
				case 'target_url':
					const target_url = item['meta_data'][col.key];
					if ( !target_url ) {
						return '';
					}

					return (
						<>
						<span
							className="adpresso-code-wrapper adpresso-tooltip-wrapper"
							onClick={( e ) => handleCopyText( target_url, e )}
						>
							<code className="adpresso-code">
							 	{target_url}
							</code>
							<span className="adpresso-copy-icon-wrapper" style={{display: 'flex'}} title={__( 'Copy to clipboard', 'adpresso' )}>
							 	<CopyIcon width="14" height="14" color="#004F66"/>
							</span>
						</span>
							{isPro && item.masked_link && (
								<button
									type="button"
									className="adpresso-copy-masked-link"
									title={__( 'Copy to clipboard', 'adpresso' )}
									onClick={( e ) => handleCopyText( item.masked_link, e )}
								>
								<span className="adpresso-copy-icon-wrapper" style={{display: 'flex'}}>
							 	<CopyIcon width="14" height="14"/>
							</span>
									{__( 'Copy masked URL', 'adpresso' )}
								</button>
							)}
						</>
					);
				case 'item':
					if ( item.item && item.item.title ) {
						return (
							<a href={item.item.edit_link} title={`Edit this ${item.item.type}`}>
								{item.item.title}
							</a>
						);
					} else {
						return '';
					}
				case 'shortcode':
					if ( ! item.shortcode ) {
						return '';
					}

					const handleShortcodeClick = ( e ) => {
						e.preventDefault();
						AdPresso.events.dispatch( 'adpresso:openModal', {
							mode:    'shortcode',
							context: {
								entityType:   currentTab,
								entityId:     item.id,
								navigableIds: window.adpressoAdmin?.navigableIds || []
							}
						} );
					};

					return (
						<span
							className="adpresso-shortcode-cell adpresso-tooltip-wrapper"
							style={{display: 'inline-flex', alignItems: 'center', gap: '6px'}}
						>
							<code className="adpresso-code" onClick={handleShortcodeClick} style={{cursor: 'pointer'}}>
							 	{item.shortcode}
							</code>
							<span
								className="adpresso-copy-icon-wrapper"
								style={{display: 'flex', opacity: 0.7, cursor: 'pointer'}}
								title={__( 'Copy to clipboard', 'adpresso' )}
								onClick={( e ) => handleCopyText( item.shortcode, e, true )}
							>
							 	<CopyIcon width="14" height="14" color="#004F66"/>
							</span>
						</span>
					);
				case 'date_modified':
					if ( !value ) {
						return '—';
					}

					try {
						const formattedDate = dateI18n( dateFormat, value );
						const formattedTime = dateI18n( timeFormat, value );

						return (
							<span className="adpresso-tooltip-wrapper adpresso-help">
							   <span className="adpresso-tooltip">
								  {formattedDate}
							   </span>
							   <span className="adpresso-tooltip-text">
								  {formattedTime}
							   </span>
							</span>
						);
					} catch ( e ) {
						return value;
					}
				default:
					if ( !value ) {
						value = item['meta_data'][col.key];
					}

					if ( typeof value === 'object' && value !== null ) {
						return 'Complex Object';
					} else {
						return value || '';
					}
			}
		};

		return (
			<tr id={`post-${item.id}`}>
				<td scope="row" className="check-column">
					<Checkbox
						checked={isSelected}
						onChange={( isChecked ) => handleSelectRow( item.id, isChecked )}
						/* translators: %s: entity title */
						aria-label={sprintf( __( 'Select %s', 'adpresso' ), item.title || __( '(No Title)', 'adpresso' ) )}
					/>
				</td>
				{columns.map( col => (
					<td key={col.key} className={`column-${col.key} ${activeSet.has( col.key ) ? 'is-filter-active' : ''}`}>
						{renderCellContent( col )}
					</td>
				) )}
			</tr>
		);
	},

	( prevProps, nextProps ) => {
		const columnsEqual = prevProps.columns === nextProps.columns
			|| prevProps.columns.map( c => c.key ).join( ',' ) === nextProps.columns.map( c => c.key ).join( ',' );
		const activeColumnsEqual = prevProps.activeColumns === nextProps.activeColumns
			|| JSON.stringify( prevProps.activeColumns ) === JSON.stringify( nextProps.activeColumns );

		// Checks if the object reference has changed (e.g., after an edit)
		return prevProps.item === nextProps.item &&
			prevProps.isSelected === nextProps.isSelected &&
			prevProps.currentTab === nextProps.currentTab &&
			prevProps.isAllSelected === nextProps.isAllSelected &&
			columnsEqual &&
			activeColumnsEqual;
	}
);

/**
 * Renders the table header dynamically based on the columns prop.
 * @param {object} props - Component props.
 * @param {Array<object>} props.columns - The column configuration for visible columns.
 */
const TableHeader = ( {columns, sorting = {}, onSort, filters, onFilterChange, isAllSelected, isIndeterminate, isSelectingAll, handleSelectAll} ) => {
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

	const filtersRef = useRef( filters );
	// Keeps the Ref in sync with the actual state
	useEffect( () => {
		filtersRef.current = filters;
	}, [filters] );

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

	useEffect( () => {
		const timers = [];
		Object.entries( textDrafts ).forEach( ( [key, val] ) => {
			const trimmed = String( val || '' ).trim();

			timers.push( setTimeout( () => {
				// Get the current filters from the Ref
				const currentFilters = filtersRef.current;

				if ( trimmed.length === 0 ) {
					if ( currentFilters[key] ) {
						onFilterChange( key, '' );
					}
				} else if ( trimmed.length >= MIN_CHARS ) {
					if ( currentFilters[key] !== trimmed ) {
						onFilterChange( key, trimmed );
					}
				} else {
					if ( currentFilters[key] ) {
						onFilterChange( key, '' );
					}
				}
			}, DEBOUNCE_MS ) );
		} );
		return () => timers.forEach( clearTimeout );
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
				{isSelectingAll ? (
					<Spinner/>
				) : (
					<Checkbox checked={isAllSelected} indeterminate={isIndeterminate} onChange={handleSelectAll} aria-label={__( 'Select all', 'adpresso' )}/>
				)}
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

				return (
					<th
						key={col.key}
						scope="col"
						id={col.key}
						aria-sort={isSorted ? (sortOrder === 'asc' ? 'ascending' : 'descending') : undefined}
						className={`manage-column column-${col.key} adpresso-th ${isActiveFilter ? 'is-filter-active' : ''}`}
					>
						<div className="adpresso-th__inner">
							{/* Text filter: inline search with search icon */}
							{isTextFilter && (
								<TextInput
									id={`hdr-text-${col.key}`}
									className={isActiveFilter ? 'is-active' : ''}
									value={textDrafts[col.key] ?? (filters[col.key] || '')}
									onChange={( val ) => setTextDrafts( prev => ({...prev, [col.key]: val}) )}
									placeholder={col.label}
									// The label is only the placeholder: keep room for it in a squeezed column.
									style={{minWidth: `${col.label.length + 1}ch`}}
									icon={isActiveFilter ? 'dashicons-no' : iconClass}
									onIconClick={( e ) => {
										if ( isActiveFilter ) {
											e.preventDefault();
											clearFilter( col.key );
										}
									}}
								/>
							)}

							{/* B) FILTER-CHIP: checkbox_list / searchable_list / date → Popover-Trigger */}
							{!isTextFilter && col.filter && (
								<Button
									className={`adpresso-chip ${filterType === 'date' ? 'is-date' : 'is-filter'} ${isActiveFilter ? 'is-active' : ''}`}
									onClick={( e ) => openFilterPopover( e, col.key )}
									aria-haspopup="dialog"
								>
									{/* Icon changes to "no" and clears filter on click */}
									<span
										className={`adpresso-th__icon dashicons ${isActiveFilter ? 'dashicons-no' : iconClass}`}
										onClick={( e ) => {
											if ( isActiveFilter ) {
												e.stopPropagation();
												clearFilter( col.key );
											}
										}}
										aria-hidden="true"
										title={isActiveFilter ? __( 'Clear filter', 'adpresso' ) : ''}
									/>
									<span className="adpresso-th__label">{col.label}</span>
								</Button>
							)}

							{/* No filter, only label */}
							{!col.filter && !isTextFilter && (
								<span className="adpresso-th__label">{col.label}</span>
							)}

							{/* Adds a sort button on the right side */}
							{isSortable && (
								<button
									type="button"
									className={`adpresso-th__sort ${isSorted ? `is-sorted ${sortOrder}` : ''}`}
									/* translators: %s: column name */
									aria-label={sprintf( __( 'Sort by %s', 'adpresso' ), col.label )}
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
								iconClass={iconClass}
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
const DataTable = ( {items, isLoading, isReloading, columns, sorting, onSort, filters, onFilterChange, loadTime, loadMoreRef, isFetchingMore, currentTab, selectedItems, setSelectedItems, totalItems, isSelectingAll, onSelectAll, onAction} ) => {

	if ( isLoading && items.length === 0 ) {
		return (
			<div className="adpresso-data-table-loading">
				<Spinner/>
				<p>{__( 'Loading items...', 'adpresso' )}</p>
			</div>
		);
	}

	const colSpan = (columns?.length || 0) + 1;
	const activeFilterKeys = useMemo(
		() => (columns || [])
			.filter( c => !!filters[c.key] && (Array.isArray( filters[c.key] ) ? filters[c.key].length > 0 : String( filters[c.key] ).length > 0) )
			.map( c => c.key ),
		[columns, filters]
	);

	const handleSelectRow = useCallback( ( itemId, isChecked ) => {
		setSelectedItems( prev => {
			const newSelection = new Set( prev );
			if ( isChecked ) {
				newSelection.add( itemId );
			} else {
				newSelection.delete( itemId );
			}
			return Array.from( newSelection );
		} );
	}, [] );

	// Three-valued: 'none' / 'some' (indeterminate) / 'all' - based on the real
	// total matching the current view, not just how many rows are loaded, so
	// the header checkbox reflects a "select all matching" selection correctly
	// even before every row has scrolled into view.
	const selectionState = selectedItems.length === 0
		? 'none'
		: (totalItems > 0 && selectedItems.length >= totalItems ? 'all' : 'some');
	const isAllSelected = selectionState === 'all';

	return (
		<>
			<table className="adpresso-data-table wp-list-table">
				<TableHeader
					columns={columns}
					sorting={sorting}
					onSort={onSort}
					filters={filters}
					onFilterChange={onFilterChange}
					isAllSelected={isAllSelected}
					isIndeterminate={selectionState === 'some'}
					isSelectingAll={isSelectingAll}
					handleSelectAll={onSelectAll}
				/>
				<tbody id="the-list">
				{items.map( item => (
					<TableRow
						key={item.id}
						item={item}
						columns={columns}
						activeColumns={activeFilterKeys}
						currentTab={currentTab}
						isAllSelected={isAllSelected}
						isSelected={selectedItems.includes( item.id )}
						handleSelectRow={handleSelectRow}
						onAction={onAction}
					/>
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
