// Calendar days as UTC dates, so the day math itself has no DST.
export const utcDay = ( year, month, day ) => new Date( Date.UTC( year, month, day ) );

export const defaultTimezone = () => ( typeof window !== 'undefined' && window.adpressoAnalyticsData?.timezone ) || 'UTC';

/**
 * The site's (never the browser's) calendar day at `now`; stats are stored per site day.
 *
 * @param {Date}   now
 * @param {string} timezone - wp_timezone_string(): an IANA name or a manual offset like '+05:45'.
 * @returns {Date} That day as a UTC date.
 */
export const getSiteToday = ( now, timezone ) => {
	const offset = /^([+-])(\d{2}):(\d{2})$/.exec( timezone || '' );
	if ( offset ) {
		const minutes = ( Number( offset[2] ) * 60 + Number( offset[3] ) ) * ( offset[1] === '-' ? -1 : 1 );
		const shifted = new Date( now.getTime() + minutes * 60000 );
		return utcDay( shifted.getUTCFullYear(), shifted.getUTCMonth(), shifted.getUTCDate() );
	}
	try {
		const parts = {};
		new Intl.DateTimeFormat( 'en-US', { timeZone: timezone || 'UTC', year: 'numeric', month: 'numeric', day: 'numeric' } )
			.formatToParts( now )
			.forEach( ( { type, value } ) => {
				parts[type] = Number( value );
			} );
		return utcDay( parts.year, parts.month - 1, parts.day );
	} catch ( e ) {
		// Unknown zone name: fall back to UTC.
		return utcDay( now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate() );
	}
};

export const addDays = ( date, days ) => utcDay( date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate() + days );

// Same day of month `months` later (negative: earlier), clamped to the target month's last day.
export const addMonthsClamped = ( date, months ) => {
	const firstOfTarget = utcDay( date.getUTCFullYear(), date.getUTCMonth() + months, 1 );
	const lastDay = utcDay( firstOfTarget.getUTCFullYear(), firstOfTarget.getUTCMonth() + 1, 0 ).getUTCDate();
	return utcDay( firstOfTarget.getUTCFullYear(), firstOfTarget.getUTCMonth(), Math.min( date.getUTCDate(), lastDay ) );
};

const parseDate = ( value ) => {
	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec( typeof value === 'string' ? value : '' );
	if ( !match ) {
		return null;
	}
	const date = utcDay( Number( match[1] ), Number( match[2] ) - 1, Number( match[3] ) );
	return date.getUTCMonth() === Number( match[2] ) - 1 && date.getUTCDate() === Number( match[3] ) ? date : null;
};

export const formatDate = ( date ) => {
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return `${ date.getUTCFullYear() }-${ pad( date.getUTCMonth() + 1 ) }-${ pad( date.getUTCDate() ) }`;
};

/**
 * The days a range preset covers, as the analytics REST controller computes them (calculate_dates_from_range()).
 * `months` is set for calendar presets (month/quarter/year), whose previous period is the previous calendar one.
 *
 * @param {string}      rangeKey
 * @param {string|null} customStart - Y-m-d start for the 'custom' preset.
 * @param {string|null} customEnd   - Y-m-d end for the 'custom' preset.
 * @param {string}      timezone
 * @returns {{start: Date, end: Date, months?: number}}
 */
export function getDatesFromRange( rangeKey, customStart = null, customEnd = null, timezone = defaultTimezone() ) {
	const today = getSiteToday( new Date(), timezone );
	const year = today.getUTCFullYear();
	const month = today.getUTCMonth();

	if ( rangeKey === 'custom' ) {
		const start = parseDate( customStart );
		const end = parseDate( customEnd );
		if ( start && end ) {
			return start <= end ? { start, end } : { start: end, end: start };
		}
	}

	switch ( rangeKey ) {
		case 'today':
			return { start: today, end: today };
		case 'yesterday':
			return { start: addDays( today, -1 ), end: addDays( today, -1 ) };
		case 'last_7_days':
			return { start: addDays( today, -6 ), end: today };
		case 'this_month':
			return { start: utcDay( year, month, 1 ), end: today, months: 1 };
		case 'last_month':
			return { start: utcDay( year, month - 1, 1 ), end: utcDay( year, month, 0 ), months: 1 };
		case 'this_quarter':
			return { start: utcDay( year, month - ( month % 3 ), 1 ), end: today, months: 3 };
		case 'this_year':
		case 'ytd':
			return { start: utcDay( year, 0, 1 ), end: today, months: 12 };
		case 'last_12_months':
			// Same overflow as PHP strtotime( '-12 months' ) (Feb 29 -> Mar 1).
			return { start: utcDay( year - 1, month, today.getUTCDate() ), end: today };
		case 'last_30_days':
		default:
			return { start: addDays( today, -29 ), end: today };
	}
}

/**
 * A preset as the {start, end} value the date fields show.
 *
 * @param {string} rangeKey
 * @param {string} timezone
 * @returns {{key: string, start: string, end: string}}
 */
export const getPresetRangeValue = ( rangeKey, timezone = defaultTimezone() ) => {
	const { start, end } = getDatesFromRange( rangeKey, null, null, timezone );
	return { key: rangeKey, start: formatDate( start ), end: formatDate( end ) };
};
