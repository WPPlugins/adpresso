/**
 * AdPresso - FilterBar Component
 * ==============================
 *
 * Renders the filter controls above the data table.
 * In the new design, this only includes dropdown filters.
 */
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const FilterBar = ({
					   currentTab,
					   filters,
					   setFilters,
					   filterOptions // NEW: Pass filter options from App.js
				   }) => {
	// Get the filter definitions for the currently active tab
	const activeFilters = filterOptions[currentTab] || [];

	const handleFilterChange = (filterKey, value) => {
		setFilters(prevFilters => ({
			...prevFilters,
			[filterKey]: value,
		}));
	};

	// If there are no filters for the current tab, render nothing.
	if (activeFilters.length === 0) {
		return null;
	}

	return (
		<div className="adpresso-filter-bar">
			{activeFilters.map(filter => (
				<SelectControl
					key={filter.key}
					label={filter.label}
					value={filters[filter.key] || ''}
					options={filter.options}
					onChange={(value) => handleFilterChange(filter.key, value)}
					__nextHasNoMarginBottom
				/>
			))}
		</div>
	);
};

export default FilterBar;
