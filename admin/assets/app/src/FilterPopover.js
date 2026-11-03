/**
 * AdPresso - FilterPopover Component
 * ==================================
 *
 * Renders the popover/overlay for filtering a specific column.
 *
 */
import {useState, useEffect, useMemo} from '@wordpress/element';
import {Popover, Spinner} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import {addQueryArgs} from '@wordpress/url';
import TokenSelect from '../../design/components/TokenSelect';
import CalendarPopover from '../../design/components/CalendarPopover';
import Button from '../../design/components/Button';
import TextInput from '../../design/components/TextInput';
import Checkbox from '../../design/components/Checkbox';
import {CACHE_PREFIX, readCache, writeCache} from './apiCache';

const normalize = ( s = '' ) =>
	(String( s ))
		.normalize( 'NFD' )
		.replace( /\p{Diacritic}/gu, '' )
		.toLowerCase();

/**
 * A custom hook for debouncing a value.
 * @param {*} value The value to debounce.
 * @param {number} delay The debounce delay in milliseconds.
 * @returns {*} The debounced value.
 */
const useDebounce = ( value, delay ) => {
	const [debouncedValue, setDebouncedValue] = useState( value );
	useEffect( () => {
		const handler = setTimeout( () => {
			setDebouncedValue( value );
		}, delay );
		return () => {
			clearTimeout( handler );
		};
	}, [value, delay] );
	return debouncedValue;
};

const FilterPopover = ( {
							anchorEl,
							onClose,
							filterConfig,
							filterKey,
							filterLabel,
							iconClass,
							currentFilterValues, // This is an array of selected IDs, e.g., ['1', '5']
							onApply
						} ) => {
		// Temporary state to hold selections within the popover before applying.
		const [tempSelection, setTempSelection] = useState( () => {
			// Case a: it's already an array.
			if ( Array.isArray( currentFilterValues ) ) {
				return currentFilterValues;
			}

			// Case b: it's a string (e.g. 'trash' or 'publish,draft')
			if ( typeof currentFilterValues === 'string' && currentFilterValues.trim() !== '' ) {
				return currentFilterValues.split( ',' );
			}

			// Case c: fallback (null, undefined, empty strings, etc.)
			return [];
		} );

		const [searchQuery, setSearchQuery] = useState( '' );
		const [fetchedOptions, setFetchedOptions] = useState( [] );
		const [isLoading, setIsLoading] = useState( false );
		const debouncedSearchQuery = useDebounce( searchQuery, 300 );
		const isSingle = (filterConfig?.selection === 'single');
		const isTokenSelect = filterConfig.type === 'token_select';
		const isDateRange = filterConfig.type === 'date_range';
		const isSearchableList = filterConfig.type === 'searchable_list';
		const isCheckboxList = filterConfig.type === 'checkbox_list';
		const shouldShowSearch = !isTokenSelect && !isDateRange && (
			isSearchableList || (isCheckboxList && (filterConfig.searchable || (filterConfig.options?.length || 0) > 10))
		);
		const optionsForCounts = isSearchableList ? fetchedOptions : (filterConfig.options || []);
		const hasCounts = (filterConfig.showCounts !== false) && optionsForCounts.some( opt => typeof opt?.count === 'number' );
		const allOptions = isSearchableList ? (fetchedOptions || []) : (filterConfig.options || []);

		const q = normalize( searchQuery );
		const visibleOptions = (isCheckboxList && q)
			? allOptions.filter( opt => normalize( opt.label ).includes( q ) )
			: allOptions;

		const visibleValues = visibleOptions.map( o => o.value );
		// "Select all" never combines the exclusive value (trash) with others, like the per-option handler.
		const exclusiveValue = filterConfig.exclusiveValue;
		const selectAllValues = exclusiveValue && visibleValues.some( v => v !== exclusiveValue )
			? visibleValues.filter( v => v !== exclusiveValue )
			: visibleValues;
		const allVisibleSelected = selectAllValues.length > 0 && selectAllValues.every( v => tempSelection.includes( v ) );

		useEffect( () => {
			setSearchQuery( '' );
		}, [filterKey, anchorEl] );

		// Effect to fetch options when the popover opens or the search term changes.
		useEffect( () => {
			// Only applies to searchable lists
			if ( filterConfig.type !== 'searchable_list' ) {
				return;
			}

			const abortController = new AbortController();
			const {signal} = abortController;

			const CACHE_DURATION_MS = 10 * 60 * 1000;
			const fetchOptions = async () => {
				setIsLoading( true );

				// Get the specific endpoint path from the config.
				const endpointPath = filterConfig.rest_endpoint;
				if ( !endpointPath ) {
					console.error( `FilterPopover: rest_endpoint is not defined in filter config for filter '${filterKey}'.` );
					setIsLoading( false );
					return;
				}

				// Build the query arguments
				const queryArgs = {};
				if ( debouncedSearchQuery ) {
					queryArgs.search = debouncedSearchQuery;
				}
				if ( tempSelection.length > 0 ) {
					queryArgs.include = tempSelection;
				}

				// Construct the final URL using the base REST URL and the specific endpoint path
				const finalUrl = addQueryArgs( `${endpointPath}`, queryArgs );
				// Prefixed so this entry is also purged by clearApiCache() on entity mutations.
				const cacheKey = CACHE_PREFIX + 'filter_' + finalUrl;

				const cachedOptions = readCache( cacheKey );
				if ( cachedOptions ) {
					setFetchedOptions( cachedOptions );
					setIsLoading( false );
					return;
				}

				try {
					const options = await wp.apiFetch( {
						path:  finalUrl,
						signal,
						parse: true
					} );

					writeCache( cacheKey, options, CACHE_DURATION_MS );

					const combinedOptions = [...options];

					setFetchedOptions( combinedOptions );

				} catch ( error ) {
					if ( error.name !== 'AbortError' ) {
						console.error( `FilterPopover: Failed to fetch options from '${endpointPath}'.`, error );
					}
				} finally {
					if ( !signal.aborted ) {
						setIsLoading( false );
					}
				}
			};

			fetchOptions();

			return () => abortController.abort();

		}, [debouncedSearchQuery, filterConfig.type, filterConfig.rest_endpoint] ); // Re-fetch when search term changes

		const findOptionDeep = ( options, id ) => {
			// abort, if id is undefined or null
			if ( id === undefined || id === null ) {
				return null;
			}

			for ( const opt of options ) {
				if ( opt.value == id ) {
					return opt;
				}

				if ( opt.options && Array.isArray( opt.options ) ) {
					const foundInGroup = findOptionDeep( opt.options, id );
					if ( foundInGroup ) {
						return foundInGroup;
					}
				}
			}
			return null;
		};

		const tokenSelectSelectedOptions = useMemo( () => {
			if ( !isTokenSelect ) {
				return [];
			}

			if ( !Array.isArray( tempSelection ) ) {
				return [];
			}

			const sourceOptions = isSearchableList ? fetchedOptions : (filterConfig.options || []);

			return tempSelection.map( id => {
				if ( id === undefined || id === null ) {
					return null;
				}

				const found = findOptionDeep( sourceOptions, id );
				return found || {value: id, label: `ID: ${id}`};
			} ).filter( Boolean ); // Return all null values we created before
		}, [tempSelection, fetchedOptions, filterConfig.options, isTokenSelect] );

		const handleTokenSelectChange = ( newSelection ) => {
			// TokeneSelect sends 'null' (for Single Clear) or an array of objects
			if ( !newSelection ) {
				setTempSelection( [] );
				return;
			}

			const selectionArray = Array.isArray( newSelection ) ? newSelection : [newSelection];

			const newIds = selectionArray
				.map( opt => opt ? opt.value : null )
				.filter( val => val !== undefined && val !== null );

			setTempSelection( newIds );
		};

		const handleCheckboxChange = ( isChecked, value ) => {
			if ( isSingle ) {
				setTempSelection( isChecked ? [value] : [] );
				return; // Early return for single select
			}

			// Exclusive logic for status 'trash'
			const exclusiveVal = filterConfig.exclusiveValue;

			if ( exclusiveVal ) {
				if ( value === exclusiveVal ) {
					setTempSelection( isChecked ? [value] : [] );
					return;
				}

				if ( isChecked ) {
					setTempSelection( prev => {
						const withoutExclusive = prev.filter( v => v !== exclusiveVal );
						return [...withoutExclusive, value];
					} );
					return;
				}
			}

			// Default multi-select behavior
			setTempSelection( prev =>
				isChecked
					? Array.from( new Set( [...prev, value] ) ) // prevent duplicates
					: prev.filter( v => v !== value )
			);
		};

		const handleApply = () => {
			onApply( tempSelection );
			onClose();
		};

		const handleReset = () => {
			onApply( [] );
			onClose();
		};

		const OptionRow = ( {option, checked, onToggle, isSingle, disabled} ) => {
			const onRowClick = ( e ) => {
				if ( disabled ) {
					return;
				}

				// Don't handle clicks on the input itself
				if ( e.target.tagName === 'INPUT' || e.target.closest( 'input' ) ) {
					return;
				}
				onToggle( !checked, option.value );
			};
			const onKey = ( e ) => {
				if ( disabled ) {
					return;
				}
				if ( e.key === ' ' || e.key === 'Enter' ) {
					e.preventDefault();
					onToggle( !checked, option.value );
				}
			};

			return (
				<div
					className={`adpresso-filter-option ${checked ? 'is-selected' : ''} ${disabled ? 'is-disabled' : ''}`}
					role={isSingle ? 'radio' : 'checkbox'}
					aria-checked={checked}
					tabIndex={0}
					onClick={onRowClick}
					onKeyDown={onKey}
					style={disabled ? {opacity: 0.5, cursor: 'not-allowed'} : {}}
				>
					<Checkbox
						checked={checked}
						disabled={disabled}
						onChange={( isChecked ) => onToggle( isChecked, option.value )}
						label={option.label}
					/>
					{typeof option.count === 'number' && (
						<span className="adpresso-filter-option__count">{option.count}</span>
					)}
				</div>
			);
		};

		// Sorts options by putting selected options first.
		const sortOptionsBySelection = ( options, selectedValues ) => {
			return [...options].sort( ( a, b ) => {
				const aSelected = selectedValues.includes( a.value );
				const bSelected = selectedValues.includes( b.value );
				if ( aSelected === bSelected ) {
					return 0;
				}
				return aSelected ? - 1 : 1;
			} );
		};

		const renderFilterContent = () => {
			const filterType = filterConfig.type || 'checkbox_list';

			if ( filterType === 'token_select' ) {
				// We use fetchedOptions (if remote) or filterConfig.options (if local)
				// TokenSelect takes care of searching and rendering.
				const optionsToPass = isSearchableList ? fetchedOptions : (filterConfig.options || []);

				return (
					<div className="adpresso-filter-popover-token-select">
						<TokenSelect
							options={optionsToPass}
							selectedOptions={isSingle ? tokenSelectSelectedOptions[0] : tokenSelectSelectedOptions}
							onChange={handleTokenSelectChange}
							onSearch={setSearchQuery}
							placeholder={__( 'Search for ', 'adpresso' ) + filterLabel}
							isLoading={isLoading}
							isSingle={isSingle}
						/>
					</div>
				);
			}

			if ( filterType === 'date_range' ) {
				const initialData = Array.isArray( currentFilterValues ) ? currentFilterValues[0] : currentFilterValues;

				return (
					<div className="adpresso-filter-popover-calendar">
						<CalendarPopover
							onApply={( val ) => {
								onApply( [val] );
								onClose();
							}}
							initialRange={initialData}
						/>
					</div>
				);
			}

			// Get basic data
			let rawOptions = [];
			if ( filterConfig.type === 'searchable_list' ) {
				rawOptions = fetchedOptions;
			} else {
				rawOptions = filterConfig.options || [];
			}

			// Filter and structuring
			const q = normalize( searchQuery );
			let groups = [];
			// Check: Is the first element a group? (has 'options' property)
			const isGroupedData = rawOptions.length > 0 && rawOptions[0].options;

			if ( isGroupedData ) {
				groups = rawOptions.map( group => {
					// Filter the items in the group
					const filteredItems = group.options.filter( opt => !q || normalize( opt.label ).includes( q ) );
					if ( filteredItems.length === 0 ) {
						return null;
					}

					return {
						label: group.label,
						items: sortOptionsBySelection( filteredItems, tempSelection ) // Sorting inside the group
					};
				} ).filter( Boolean );
			} else {
				// It's a flat list, pseudy-group
				const filteredItems = rawOptions.filter( opt => !q || normalize( opt.label ).includes( q ) );
				if ( filteredItems.length > 0 ) {
					groups = [
						{
							label: null, // No label for flat list
							items: sortOptionsBySelection( filteredItems, tempSelection )
						}
					];
				}
			}

			// Rendering
			return (
				<div className="adpresso-filter-popover-options" role={isSingle ? 'radiogroup' : undefined}>
					{isLoading && <Spinner/>}

					{!isLoading && groups.map( ( group, groupIndex ) => (
						<div key={groupIndex} className="adpresso-filter-group">
							{group.label && (
								<div className="adpresso-filter-group-label">{group.label}</div>
							)}

							{group.items.map( option => {
								const exclusiveVal = filterConfig.exclusiveValue;
								const isExclusiveSelected = exclusiveVal && tempSelection.includes( exclusiveVal );
								const isDisabled = isExclusiveSelected && option.value !== exclusiveVal;
								return (
									<OptionRow
										key={option.value}
										option={option}
										checked={tempSelection.includes( option.value )}
										onToggle={handleCheckboxChange}
										isSingle={isSingle}
										disabled={isDisabled}
									/>
								);
							} )}
						</div>
					) )}

					{!isLoading && groups.length === 0 && (
						<p className="no-results">{__( 'No options found.', 'adpresso' )}</p>
					)}
				</div>
			);
		};

		return (
			<Popover
				anchor={anchorEl}
				onClose={onClose}
				className="adpresso-filter-popover"
				focusOnMount="firstElement"
			>
				<div className="adpresso-filter-popover-header">
					{shouldShowSearch && (
						<TextInput
							className="adpresso-filter-popover-search adpresso-color-active"
							value={searchQuery}
							onChange={setSearchQuery}
							placeholder={__( 'Search for ', 'adpresso' ) + filterLabel}
							icon={iconClass || 'search'}
						/>
					)}
					{!isDateRange && (
						<div className="adpresso-filter-popover-actions">
							<Button variant="primary" onClick={handleApply} className="adpresso-btn adpresso-btn-action">
								{__( 'OK', 'adpresso' )}
							</Button>
							<Button variant="inactive" onClick={handleReset} className="adpresso-btn adpresso-btn-action">
								{__( 'Reset', 'adpresso' )}
							</Button>
						</div>
					)}
				</div>
				{!isTokenSelect && hasCounts && (
					<div className="adpresso-filter-popover-subheader">
						<div className="left">
							{isCheckboxList && !isSingle && (
								<Checkbox
									checked={allVisibleSelected}
									onChange={( checked ) => {
										setTempSelection( prev => {
											if ( checked ) {
												if ( exclusiveValue && selectAllValues.includes( exclusiveValue ) ) {
													return [exclusiveValue];
												}
												const base = exclusiveValue ? prev.filter( v => v !== exclusiveValue ) : prev;
												return Array.from( new Set( [...base, ...selectAllValues] ) );
											}
											return prev.filter( v => !visibleValues.includes( v ) );
										} );
									}}
								/>
							)}
							<span className="label">{filterLabel || filterKey}</span>
						</div>
						<span className="right">{__( 'Count', 'adpresso' )}</span>
					</div>
				)}
				<div className="adpresso-filter-popover-content">
					{renderFilterContent()}
				</div>
			</Popover>
		);
	}
;

export default FilterPopover;
