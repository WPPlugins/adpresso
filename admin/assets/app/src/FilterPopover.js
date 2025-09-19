/**
 * AdPresso - FilterPopover Component
 * ==================================
 *
 * Renders the popover/overlay for filtering a specific column.
 * UPDATED: Now supports a 'searchable_list' type, which fetches options
 * dynamically from a REST API endpoint as the user types.
 */
import {useState, useEffect, useRef} from '@wordpress/element';
import {
	Popover,
	Button,
	CheckboxControl,
	TextControl,
	Spinner
} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import {addQueryArgs} from '@wordpress/url';

// Get AJAX data localized from PHP
const localizedData = window.adpressoAdminData || {};
const {restApiBaseUrl, apiNonce} = {
	restApiBaseUrl: '/wp-json/',
	...localizedData
};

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
							currentFilterValues, // This is an array of selected IDs, e.g., ['1', '5']
							onApply
						} ) => {
		// Temporary state to hold selections within the popover before applying.
		const [tempSelection, setTempSelection] = useState( currentFilterValues || [] );
		const [searchQuery, setSearchQuery] = useState( '' );
		const [fetchedOptions, setFetchedOptions] = useState( [] );
		const [isLoading, setIsLoading] = useState( false );
		const debouncedSearchQuery = useDebounce( searchQuery, 300 );
		const isSingle = (filterConfig?.selection === 'single');
		const isSearchableList = filterConfig.type === 'searchable_list';
		const isCheckboxList = filterConfig.type === 'checkbox_list';
		const shouldShowSearch =
			isSearchableList || (isCheckboxList && (filterConfig.searchable || (filterConfig.options?.length || 0) > 10));
		const optionsForCounts = isSearchableList ? fetchedOptions : (filterConfig.options || []);
		const hasCounts = (filterConfig.showCounts !== false) && optionsForCounts.some( opt => typeof opt?.count === 'number' );
		// ADD: aktuell verfügbare Optionen (searchable_list: vom Server gefiltert)
		const allOptions = isSearchableList ? (fetchedOptions || []) : (filterConfig.options || []);

		// ADD: sichtbare Optionen gemäß lokalem Suchstring (Variante A: nur Treffer)
		const q = normalize( searchQuery );
		const visibleOptions = (isCheckboxList && q)
			? allOptions.filter( opt => normalize( opt.label ).includes( q ) )
			: allOptions;

		// ADD: Werte der sichtbaren Optionen + SelectAll-Status
		const visibleValues = visibleOptions.map( o => o.value );
		const allVisibleSelected = visibleValues.length > 0 && visibleValues.every( v => tempSelection.includes( v ) );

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

			const fetchOptions = async () => {
				setIsLoading( true );

				// Get the specific endpoint path from the config.
				const endpointPath = filterConfig.rest_endpoint; // e.g., 'adpresso/v1/filter-options/users'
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
				const finalUrl = addQueryArgs( `${restApiBaseUrl}${endpointPath}`, queryArgs );

				try {
					const response = await fetch( finalUrl, {
						signal,
						headers: {'X-WP-Nonce': apiNonce}
					} );

					if ( !response.ok ) {
						throw new Error( 'Network response was not ok' );
					}

					const options = await response.json();

					// Merge fetched options with currently selected ones to ensure labels are always present
					const combinedOptions = [...options];
					const fetchedValues = options.map( opt => opt.value );

					// If a selected item is not in the fetched list, we might need to fetch its label separately.
					// For now, this logic ensures search results are displayed correctly.
					// TODO: Add logic to fetch labels for `include` IDs that are not in the search result.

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

		const handleCheckboxChange = ( isChecked, value ) => {
			if ( isSingle ) {
				setTempSelection( isChecked ? [value] : [] );
			} else {
				setTempSelection( prev =>
					isChecked
						? Array.from( new Set( [...prev, value] ) ) // duplicates vermeiden
						: prev.filter( v => v !== value )
				);
			}
		};

		const handleApply = () => {
			onApply( tempSelection );
			onClose();
		};

		const handleReset = () => {
			onApply( [] );
			onClose();
		};

		const OptionRow = ( {option, checked, onToggle, isSingle} ) => {

			console.log( option );
			const onRowClick = ( e ) => {
				// Klicks auf das Input nicht doppelt verarbeiten
				if ( e.target.tagName === 'INPUT' || e.target.closest( 'input' ) ) {
					return;
				}
				onToggle( !checked, option.value );
			};
			const onKey = ( e ) => {
				if ( e.key === ' ' || e.key === 'Enter' ) {
					e.preventDefault();
					onToggle( !checked, option.value );
				}
			};

			return (
				<div
					className={`adpresso-filter-option ${checked ? 'is-selected' : ''}`}
					role={isSingle ? 'radio' : 'checkbox'}
					aria-checked={checked}
					tabIndex={0}
					onClick={onRowClick}
					onKeyDown={onKey}
				>
					<CheckboxControl
						__nextHasNoMarginBottom
						checked={checked}
						onChange={( isChecked ) => onToggle( isChecked, option.value )}
						label={option.label}
					/>
					{typeof option.count === 'number' && (
						<span className="adpresso-filter-option__count">{option.count}</span>
					)}
				</div>
			);
		};

		const renderFilterContent = () => {
			const filterType = filterConfig.type || 'checkbox_list';

			let optionsToShow = [];
			if ( filterType === 'searchable_list' ) {
				optionsToShow = fetchedOptions;
			} else {
				optionsToShow = filterConfig.options || [];
			}

			switch ( filterType ) {
				case 'searchable_list':
				case 'checkbox_list':
					const q = normalize( searchQuery );
					const filteredOptions = optionsToShow.filter( option => {
						if ( filterType === 'checkbox_list' ) {
							if ( !q ) {
								return true;
							}
							return normalize( option.label ).includes( q );
						}
						// searchable_list: remote fetch already filtered; show all returned
						return true;
					} );

					return (
						<div className="adpresso-filter-popover-options" role={isSingle ? 'radiogroup' : undefined}>
							{isLoading && <Spinner/>}
							{!isLoading && visibleOptions.map( ( option ) => (
								<OptionRow
									key={option.value}
									option={option}
									checked={tempSelection.includes( option.value )}
									onToggle={handleCheckboxChange}
									isSingle={isSingle}
								/>
							) )}
							{!isLoading && visibleOptions.length === 0 && (
								<p className="no-results">{__( 'No options found.', 'adpresso' )}</p>
							)}
						</div>
					);
				default:
					return <p>{__( 'This filter type is not yet supported.', 'adpresso' )}</p>;
			}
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
						<TextControl
							className="adpresso-filter-popover-search"
							value={searchQuery}
							onChange={setSearchQuery}
							placeholder={__( 'Search options...', 'adpresso' )}
							__nextHasNoMarginBottom
						/>
					)}
					<div className="adpresso-filter-popover-actions">
						<Button isPrimary onClick={handleApply}>
							{__( 'OK', 'adpresso' )}
						</Button>
						<Button isSecondary onClick={handleReset}>
							{__( 'Reset', 'adpresso' )}
						</Button>
					</div>
				</div>
				{hasCounts && (
					<div className="adpresso-filter-popover-subheader">
						<div className="left">
							{/* Select-All nur bei checkbox_list && multi-select */}
							{isCheckboxList && !isSingle && (
								<CheckboxControl
									__nextHasNoMarginBottom
									checked={allVisibleSelected}
									onChange={( checked ) => {
										setTempSelection( prev => {
											if ( checked ) {
												return Array.from( new Set( [...prev, ...visibleValues] ) );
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
