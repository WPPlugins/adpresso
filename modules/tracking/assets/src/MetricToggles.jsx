import { __ } from '@wordpress/i18n';
// Toggle wird nicht mehr gebraucht, kann raus
import CheckboxButtonGroup from '../../../../admin/assets/design/components/CheckboxButtonGroup';
import { useMemo } from '@wordpress/element';

const METRIC_DEFINITIONS = [
	{ key: 'impressions', label: __('Impressions', 'adpresso'), className: 'adpresso-color-graph-one' },
	{ key: 'clicks', label: __('Clicks', 'adpresso'), className: 'adpresso-color-graph-two' },
	{ key: 'ctr', label: __('CTR (%)', 'adpresso'), className: 'adpresso-color-graph-three' },
	{ key: 'viewability', label: __('Active View Rate (%)', 'adpresso'), className: 'adpresso-color-graph-four', isPro: true },
	{ key: 'impressions_av', label: __('Active View Impressions', 'adpresso'), className: 'adpresso-color-graph-five', isPro: true },
];

// TODO: Handle Premium toggles.
const MetricToggles = ({ visibleMetrics, onMetricsChange }) => {
	const isPro = window.adpressoAnalyticsData?.isPro || false;

	// 1. Options vorbereiten:
	// Wir filtern PRO raus und mappen 'key' zu 'value', da die Komponente 'value' erwartet
	const groupOptions = useMemo(() => {
		return METRIC_DEFINITIONS
			.filter(metric => !metric.isPro || isPro)
			.map(metric => ({
				label: metric.label,
				value: metric.key,
				className: metric.className,
				isPro: metric.isPro
			}));
	}, [isPro]);

	// 2. Values vorbereiten (Array -> Objekt):
	// ['impressions', 'clicks']  ===>  { impressions: true, clicks: true }
	const groupValues = useMemo(() => {
		return visibleMetrics.reduce((acc, key) => ({
			...acc,
			[key]: true // oder '1', je nachdem wie strikt deine Komponente ist
		}), {});
	}, [visibleMetrics]);

	// 3. Handler (Objekt -> Array):
	// { impressions: true, clicks: false } ===> ['impressions']
	const handleGroupChange = (newValuesObj) => {
		// Wir nehmen nur die Keys, die 'truthy' sind
		const newMetricsArray = Object.keys(newValuesObj).filter(key => newValuesObj[key]);

		onMetricsChange(newMetricsArray);
	};

	return (
		<div className="adpresso-analytics-metrictoggles">
			<CheckboxButtonGroup
				name="metric_selection"
				options={groupOptions}
				values={groupValues}
				// Die Komponente gibt normalerweise (newValues, name) oder nur newValues zurück
				// Wir gehen davon aus, sie gibt das aktualisierte Werte-Objekt zurück
				onChange={handleGroupChange}
			/>
		</div>
	);
};

export default MetricToggles;
