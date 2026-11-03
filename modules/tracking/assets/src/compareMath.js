/**
 * Helpers for showing a comparison range next to the main range.
 * The comparison data itself is supplied through the adpresso.analytics.fetch* filters.
 */

/**
 * Absolute and relative change. `percent` is null when there is nothing to compare against.
 *
 * @param {number} current
 * @param {number} previous
 * @returns {{delta: number, percent: (number|null)}}
 */
export const computeDelta = ( current, previous ) => {
	const cur = Number( current ) || 0;
	const prev = Number( previous ) || 0;
	const delta = cur - prev;

	return {
		delta,
		percent: prev === 0 ? null : ( delta / prev ) * 100
	};
};

/**
 * The row key per table view: the bucket date, or the entity ID (ads -> ad_id).
 *
 * @param {string} viewMode
 * @returns {string}
 */
export const getRowKey = ( viewMode ) => ( viewMode === 'date' ? 'date' : `${viewMode.slice( 0, -1 )}_id` );

const sortedByDate = ( rows ) => [...rows].sort( ( a, b ) => String( a.date ).localeCompare( String( b.date ) ) );

/**
 * Pairs every main row with its compare row. Date rows pair by their offset from the range start
 * (day 1 with day 1), entity rows by entity ID.
 *
 * @param {Array}  mainRows
 * @param {Array}  compareRows
 * @param {string} viewMode
 * @returns {Map} main row key -> compare row
 */
export const buildCompareLookup = ( mainRows, compareRows, viewMode ) => {
	const lookup = new Map();
	if ( !Array.isArray( mainRows ) || !Array.isArray( compareRows ) ) {
		return lookup;
	}

	if ( viewMode === 'date' ) {
		const compareSorted = sortedByDate( compareRows );
		sortedByDate( mainRows ).forEach( ( row, offset ) => {
			if ( compareSorted[offset] ) {
				lookup.set( row.date, compareSorted[offset] );
			}
		} );
		return lookup;
	}

	const key = getRowKey( viewMode );
	compareRows.forEach( row => lookup.set( String( row[key] ), row ) );
	return lookup;
};

/**
 * The compare rows aligned to the chart's main timeline: index i holds the compare bucket at the
 * same offset as main bucket i, or null when the compare range is shorter.
 *
 * @param {Array} chartData
 * @param {Array} compareData
 * @returns {Array}
 */
export const alignCompareSeries = ( chartData, compareData ) => {
	const lookup = buildCompareLookup( chartData, compareData, 'date' );
	return chartData.map( row => lookup.get( row.date ) || null );
};
