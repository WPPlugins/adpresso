import {useEffect, useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {fetchOverview, formatNumber, ymd} from '../utils';

/**
 * Ads / groups / placements: count, link to the list and the "+" of the list head.
 */
export const EntityKpis = ( {counts, urls, canCreate = {}} ) => {
	const rows = [
		{key: 'ads', label: __( 'Ads', 'adpresso' ), add: __( 'New ad', 'adpresso' )},
		{key: 'groups', label: __( 'Groups', 'adpresso' ), add: __( 'New group', 'adpresso' )},
		{key: 'placements', label: __( 'Placements', 'adpresso' ), add: __( 'New placement', 'adpresso' )}
	];

	return (
		<>
			{rows.map( ( row ) => (
				<div key={row.key} className="adpresso-dash-cell">
					<a className="adpresso-dash-cell__label adpresso-dash-cell__link" href={urls.lists[row.key]}>{row.label}</a>
					<span className="adpresso-dash-cell__row">
						<span className="adpresso-dash-cell__num">{counts[row.key]?.total || 0}</span>
						{canCreate[row.key] && (
							<a className="adpresso-square-btn" href={urls.new[row.key]} aria-label={row.add} title={row.add}>
								<span className="dashicons dashicons-plus-alt2" aria-hidden="true"/>
							</a>
						)}
					</span>
					{counts[row.key]?.unpublished > 0 && (
						/* translators: %d: drafts, pending, private and scheduled items */
						<span className="adpresso-dash-cell__sub">{sprintf( __( '%d not published', 'adpresso' ), counts[row.key].unpublished )}</span>
					)}
				</div>
			) )}
		</>
	);
};

/**
 * Today's impressions and clicks next to yesterday's (one small request to the analytics endpoint).
 */
export const TodayKpis = ( {today} ) => {
	const [rows, setRows] = useState( null );

	useEffect( () => {
		let cancelled = false;
		const yesterday = new Date( today + 'T00:00:00Z' );
		yesterday.setUTCDate( yesterday.getUTCDate() - 1 );
		fetchOverview( {view_mode: 'date', orderby: 'date', order: 'asc', start_date: ymd( yesterday ), end_date: today} )
			.then( ( result ) => !cancelled && setRows( Array.isArray( result ) ? result : [] ) )
			.catch( () => !cancelled && setRows( [] ) );

		return () => {
			cancelled = true;
		};
	}, [today] );

	const byDay = ( date ) => ( rows || [] ).find( ( row ) => String( row.date ).slice( 0, 10 ) === date ) || {};
	const todayRow = byDay( today );
	const yesterdayRow = byDay( ymd( new Date( new Date( today + 'T00:00:00Z' ).getTime() - 86400000 ) ) );
	const value = ( row, key ) => ( rows === null ? '–' : formatNumber( Number( row[key] ) || 0 ) );

	return (
		<>
			{[['impressions', __( 'Impressions', 'adpresso' )], ['clicks', __( 'Clicks', 'adpresso' )]].map( ( [key, label] ) => (
				<div key={key} className="adpresso-dash-cell">
					<span className="adpresso-dash-cell__label">{label}</span>
					<span className="adpresso-dash-cell__num">{value( todayRow, key )}</span>
					<span className="adpresso-dash-cell__sub">
						{/* translators: %s: yesterday's number */}
						{sprintf( __( 'today · yesterday %s', 'adpresso' ), value( yesterdayRow, key ) )}
					</span>
				</div>
			) )}
		</>
	);
};
