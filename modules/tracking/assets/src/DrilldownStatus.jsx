import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import './DrilldownStatus.scss';

const getLabel = (options, value) => {
	return options.find(opt => opt.value == value)?.label || `ID: ${value}`;
};

const DrilldownStatus = ({ filters, filterOptions, onFiltersChange, previousState, onGoBack }) => {

	let backButtonLabel = '';
	if (previousState) {
		const viewModeMap = {
			date: __('Date Overview', 'adpresso'),
			ads: __('Ads', 'adpresso'),
			groups: __('Groups', 'adpresso'),
			placements: __('Placements', 'adpresso'),
		};
		backButtonLabel = sprintf(__('Back to %s', 'adpresso'), viewModeMap[previousState.viewMode] || 'Overview');
	}

	const activeFilterChips = useMemo(() => {
		const chips = [];
		for (const key of ['ads', 'groups', 'placements']) {
			if (filters[key] && filters[key].length > 0) {
				filters[key].forEach(value => {
					chips.push({
						key: `${key}-${value}`,
						typeLabel: key.charAt(0).toUpperCase() + key.slice(1, -1), // e.g. "Ad"
						label: getLabel(filterOptions[key], value), // e.g. "My ad"
						onClick: () => {
							onFiltersChange(prevFilters => ({
								...prevFilters,
								[key]: prevFilters[key].filter(id => id !== value),
							}));
						},
					});
				});
			}
		}
		return chips;
	}, [filters, filterOptions, onFiltersChange]);

	if (!previousState && activeFilterChips.length === 0) {
		return null;
	}

	return (
		<div className="adpresso-analytics-statusbar">
			{previousState && (
				<Button
					variant="link"
					icon="arrow-left-alt2"
					onClick={onGoBack}
					className="adpresso-analytics-back-button"
				>
					{backButtonLabel}
				</Button>
			)}

			<div className="adpresso-active-filters">
				{activeFilterChips.map(chip => (
					<span key={chip.key} className="adpresso-filter-chip">
                        <strong>{chip.typeLabel}:</strong> {chip.label}
						<button
							type="button"
							className="adpresso-filter-chip__remove"
							onClick={chip.onClick}
							aria-label={`Remove filter: ${chip.label}`}
						>
                            &times;
                        </button>
                    </span>
				))}
			</div>
		</div>
	);
};

export default DrilldownStatus;
