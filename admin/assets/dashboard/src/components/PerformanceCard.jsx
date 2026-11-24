import {useEffect, useMemo, useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {addQueryArgs} from '@wordpress/url';
import ButtonGroup from '../../../design/components/ButtonGroup';
import CheckboxButtonGroup from '../../../design/components/CheckboxButtonGroup';
import PremiumBadge from '../../../design/partials/premium-badge';
import ChartRenderer from '../../../../../modules/tracking/assets/src/ChartRenderer';
import {ButtonLink, LoadError, TileActions} from './Card';
import {delta, fetchOverview, formatCompact, formatNumber, periods, sumRows} from '../utils';

// Same metrics, labels and colours as the statistics page (MetricToggles / ChartRenderer).
const METRICS = [
	{key: 'impressions', label: __( 'Impressions', 'adpresso' ), className: 'adpresso-color-graph-one', format: ( v ) => formatCompact( v )},
	{key: 'clicks', label: __( 'Clicks', 'adpresso' ), className: 'adpresso-color-graph-two', format: ( v ) => formatCompact( v )},
	{key: 'ctr', label: __( 'CTR (%)', 'adpresso' ), className: 'adpresso-color-graph-three', format: ( v ) => `${formatNumber( v, 2 )} %`},
	{key: 'viewability', label: __( 'Active View Rate (%)', 'adpresso' ), className: 'adpresso-color-graph-four', format: ( v ) => `${formatNumber( v, 1 )} %`, pro: true},
	{key: 'impressions_av', label: __( 'Active View Impressions', 'adpresso' ), className: 'adpresso-color-graph-five', format: ( v ) => formatCompact( v ), pro: true}
];

const Delta = ( {value} ) => {
	if ( value === null || !isFinite( value ) ) {
		return <span className="adpresso-dash-delta">–</span>;
	}
	const rounded = Math.round( value );
	const direction = rounded > 0 ? 'up' : rounded < 0 ? 'down' : 'flat';

	return (
		<span className={`adpresso-dash-delta adpresso-dash-delta--${direction}`}>
			<span aria-hidden="true">{direction === 'up' ? '▲' : direction === 'down' ? '▼' : '■'} </span>
			{rounded > 0 ? '+' : ''}{formatNumber( rounded )} %
			<span className="screen-reader-text"> {__( 'compared with the period before', 'adpresso' )}</span>
		</span>
	);
};

/**
 * W3: the last 7 or 30 days, in the look of the statistics page.
 */
export const PerformanceCard = ( {data} ) => {
	const {tracking, isPro, urls} = data;
	const [days, setDays] = useState( 7 );
	const [visible, setVisible] = useState( {impressions: '1', clicks: '1'} );
	const [state, setState] = useState( {loading: true, error: false} );
	const [attempt, setAttempt] = useState( 0 );
	const range = useMemo( () => periods( tracking.today, days ), [tracking.today, days] );
	// Active View metrics only while Pro counts them; otherwise they would read "0.0 %".
	const metrics = METRICS.filter( ( metric ) => !metric.pro || ( isPro && tracking.activeView ) );

	useEffect( () => {
		if ( !tracking.active || !tracking.hasData ) {
			return;
		}
		let cancelled = false;
		setState( ( prev ) => ( {...prev, loading: true, error: false} ) );
		Promise.all( [
			fetchOverview( {view_mode: 'date', orderby: 'date', order: 'asc', ...range.current} ),
			fetchOverview( {view_mode: 'date', ...range.previous} ),
			fetchOverview( {view_mode: 'ads', orderby: 'clicks', order: 'desc', ...range.current} )
		] )
			.then( ( [current, previous, ads] ) => {
				if ( !cancelled ) {
					setState( {loading: false, error: false, current, previous, ads: ( ads || [] ).filter( ( row ) => Number( row.impressions ) > 0 || Number( row.clicks ) > 0 ).slice( 0, 5 )} );
				}
			} )
			.catch( () => !cancelled && setState( {loading: false, error: true} ) );

		return () => {
			cancelled = true;
		};
	}, [range, attempt, tracking.active, tracking.hasData] );

	if ( !tracking.active ) {
		return (
			<div className="adpresso-dash-inline">
				<p>{__( 'Turn on tracking to see impressions and clicks here.', 'adpresso' )}</p>
				{data.caps.settings && <ButtonLink href={urls.settings + '&tab=tracking'}>{__( 'Turn on tracking', 'adpresso' )}</ButtonLink>}
			</div>
		);
	}

	if ( !tracking.hasData ) {
		return <p className="adpresso-dash-text">{__( 'The first numbers appear once your ads are delivered.', 'adpresso' )}</p>;
	}

	const statsUrl = addQueryArgs( urls.statistics, {range: 'custom', ...range.current} );
	const toolbar = (
		<TileActions>
			<ButtonGroup
				ariaLabel={__( 'Period', 'adpresso' )}
				options={[7, 30].map( ( value ) => ( {
					key:   value,
					/* translators: %d: number of days */
					label: sprintf( __( 'Last %d days', 'adpresso' ), value )
				} ) )}
				value={days}
				onChange={setDays}
			/>
			<ButtonLink href={statsUrl}>{__( 'Open statistics', 'adpresso' )}</ButtonLink>
		</TileActions>
	);

	if ( state.error ) {
		return (
			<>
				{toolbar}
				<LoadError message={__( 'Statistics can\'t be loaded right now.', 'adpresso' )} onRetry={() => setAttempt( attempt + 1 )}/>
			</>
		);
	}

	if ( state.loading || !state.current ) {
		return (
			<div aria-busy="true">
				{toolbar}
				<div className="adpresso-dash-skeleton"/>
				<span className="screen-reader-text">{__( 'Loading statistics…', 'adpresso' )}</span>
			</div>
		);
	}

	const now = sumRows( state.current );
	const before = sumRows( state.previous );
	const shown = metrics.filter( ( metric ) => visible[metric.key] ).map( ( metric ) => metric.key );

	return (
		<div className="adpresso-dash-performance">
			{toolbar}

			<dl className="adpresso-dash-kpis">
				{metrics.map( ( metric ) => (
					<div key={metric.key} className={`adpresso-dash-kpi adpresso-dash-kpi--${metric.key}`}>
						<dt>{metric.label}</dt>
						<dd>
							<span className="adpresso-dash-kpi__value">{metric.format( now[metric.key] )}</span>
							<Delta value={delta( now[metric.key], before[metric.key] )}/>
						</dd>
					</div>
				) )}
				{!isPro && (
					<div className="adpresso-dash-kpi adpresso-dash-kpi--locked">
						<dt>{__( 'Active View', 'adpresso' )}</dt>
						<dd>
							<span className="adpresso-dash-muted">{__( 'Seen, not just loaded.', 'adpresso' )}</span>
							<PremiumBadge href={urls.upgrade} label={__( 'Learn about Active View', 'adpresso' )}/>
						</dd>
					</div>
				)}
			</dl>
			{/* translators: %d: number of days */}
			<p className="adpresso-dash-muted adpresso-dash-text">{sprintf( __( 'Last %d days, compared with the days before.', 'adpresso' ), days )}</p>

			<div className="adpresso-analytics-chart-container adpresso-dash-chart">
				<div className="adpresso-analytics-metrictoggles">
					<CheckboxButtonGroup
						name="adpresso_dashboard_metrics"
						options={metrics.map( ( metric ) => ( {value: metric.key, label: metric.label, className: metric.className} ) )}
						values={visible}
						onChange={setVisible}
					/>
				</div>
				<ChartRenderer chartData={state.current} visibleMetrics={shown} grouping="day" label={__( 'Chart of the shown metrics per day. The totals are listed above.', 'adpresso' )}/>
			</div>

			{state.ads.length === 0 ? (
				<p className="adpresso-dash-muted adpresso-dash-text">{__( 'No ad was shown in this period.', 'adpresso' )}</p>
			) : (
				<table className="adpresso-data-table adpresso-dash-table adpresso-dash-top">
					<caption className="adpresso-dash-caption">{__( 'Top 5 ads by clicks', 'adpresso' )}</caption>
					<thead>
						<tr>
							<th scope="col">{__( 'Ad', 'adpresso' )}</th>
							<th scope="col">{__( 'Impressions', 'adpresso' )}</th>
							<th scope="col">{__( 'Clicks', 'adpresso' )}</th>
							<th scope="col">{__( 'CTR', 'adpresso' )}</th>
						</tr>
					</thead>
					<tbody>
						{state.ads.map( ( row ) => (
							<tr key={row.ad_id}>
								<td>
									<a href={addQueryArgs( urls.statistics, {range: 'custom', ...range.current, view_mode: 'ads', filter_ads: row.ad_id} )}>
										{/* translators: %d: ad ID */}
										{row.name || sprintf( __( 'Ad #%d', 'adpresso' ), row.ad_id )}
									</a>
									<span className="adpresso-dash-muted adpresso-dash-inline-id"> (ID: {row.ad_id})</span>
								</td>
								{/* data-label: the column name in front of the number once the rows stack on phones. */}
								<td data-label={__( 'Impressions', 'adpresso' )}>{formatNumber( row.impressions )}</td>
								<td data-label={__( 'Clicks', 'adpresso' )}>{formatNumber( row.clicks )}</td>
								<td data-label={__( 'CTR', 'adpresso' )}>{formatNumber( Number( row.ctr ) || 0, 2 )} %</td>
							</tr>
						) )}
					</tbody>
				</table>
			)}
		</div>
	);
};
