import {__, sprintf} from '@wordpress/i18n';
import {dateI18n} from '@wordpress/date';

/**
 * Label for a date bucket as the analytics API returns it: day "Y-m-d", week "o-W" (ISO), month "Y-m", year "Y".
 *
 * @param {string} date       Bucket key.
 * @param {string} grouping   day|week|month|year
 * @param {string} dateFormat WordPress date format for days.
 * @returns {string}
 */
export const formatBucketLabel = ( date, grouping, dateFormat ) => {
	if ( !date ) {
		return '-';
	}

	const value = String( date );
	try {
		switch ( grouping ) {
			case 'week': {
				const match = value.match( /^(\d{4})-(\d{1,2})$/ );
				/* translators: 1: ISO week number, 2: ISO year. */
				return match ? sprintf( __( 'Week %1$d, %2$d', 'adpresso' ), Number( match[2] ), Number( match[1] ) ) : value;
			}
			case 'month':
				return /^\d{4}-\d{2}$/.test( value ) ? dateI18n( 'F Y', `${value}-01T12:00:00` ) : value;
			case 'year':
				return value;
			default:
				return /^\d{4}-\d{2}-\d{2}$/.test( value ) ? dateI18n( dateFormat, `${value}T12:00:00` ) : value;
		}
	} catch ( e ) {
		return value;
	}
};
