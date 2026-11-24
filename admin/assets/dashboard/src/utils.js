import apiFetch from '@wordpress/api-fetch';
import {addQueryArgs} from '@wordpress/url';

export const getData = () => window.adpressoDashboard || {};

/**
 * Keeps keyboard focus on the page when the focused element is removed.
 */
export const focusContent = () => {
	const target = document.querySelector( '.adpresso-dash-content' );
	if ( target ) {
		target.setAttribute( 'tabindex', '-1' );
		target.focus( {preventScroll: true} );
	}
};

/**
 * Hides a dashboard element (onboarding, migration, pitch:<id>, tip:<id>) for the current user.
 */
export const dismiss = ( key, undo = false ) => apiFetch( {
	path:   '/adpresso/v1/dashboard/dismiss',
	method: 'POST',
	data:   {key, undo}
} );

export const fetchHealth = ( refresh = false ) => apiFetch( {
	path: addQueryArgs( '/adpresso/v1/dashboard/health', refresh ? {refresh: 1} : {} )
} );

export const fetchBlog = () => apiFetch( {path: '/adpresso/v1/dashboard/blog'} );

export const markSiteChecked = () => apiFetch( {path: '/adpresso/v1/dashboard/site-checked', method: 'POST'} );

/**
 * Dismisses a notification-center notice for the current user.
 */
export const dismissNotice = ( slug ) => apiFetch( {path: '/adpresso/v1/notifications/dismiss', method: 'POST', data: {slug}} );

/**
 * Y-m-d of a UTC date object (stats days are site days, passed in as plain dates).
 */
export const ymd = ( date ) => date.toISOString().slice( 0, 10 );

/**
 * Current and previous period of `days` days, ending on the site's today.
 */
export const periods = ( today, days ) => {
	const end = new Date( today + 'T00:00:00Z' );
	const start = new Date( end );
	start.setUTCDate( start.getUTCDate() - ( days - 1 ) );
	const prevEnd = new Date( start );
	prevEnd.setUTCDate( prevEnd.getUTCDate() - 1 );
	const prevStart = new Date( prevEnd );
	prevStart.setUTCDate( prevStart.getUTCDate() - ( days - 1 ) );

	return {
		current:  {start_date: ymd( start ), end_date: ymd( end )},
		previous: {start_date: ymd( prevStart ), end_date: ymd( prevEnd )}
	};
};

export const fetchOverview = ( args ) => apiFetch( {
	path: addQueryArgs( '/adpresso/v1/analytics/overview', {range: 'custom', group_by: 'day', ...args} )
} );

export const sumRows = ( rows ) => {
	const total = ( rows || [] ).reduce( ( acc, row ) => ( {
		impressions:    acc.impressions + ( Number( row.impressions ) || 0 ),
		clicks:         acc.clicks + ( Number( row.clicks ) || 0 ),
		impressions_av: acc.impressions_av + ( Number( row.impressions_av ) || 0 )
	} ), {impressions: 0, clicks: 0, impressions_av: 0} );

	return {
		...total,
		ctr:         total.impressions > 0 ? total.clicks / total.impressions * 100 : 0,
		viewability: total.impressions > 0 ? total.impressions_av / total.impressions * 100 : 0
	};
};

/**
 * Relative change in percent, null without a base value.
 */
export const delta = ( current, previous ) => ( previous > 0 ? ( current - previous ) / previous * 100 : null );

const locale = () => ( document.documentElement.lang || 'en' ).replace( '_', '-' );

export const formatNumber = ( value, digits = 0 ) => {
	try {
		return new Intl.NumberFormat( locale(), {maximumFractionDigits: digits, minimumFractionDigits: digits} ).format( value );
	} catch ( e ) {
		return String( value );
	}
};

export const formatCompact = ( value ) => {
	try {
		return new Intl.NumberFormat( locale(), {notation: 'compact', maximumFractionDigits: 1} ).format( value );
	} catch ( e ) {
		return String( value );
	}
};

/**
 * Short day label (e.g. "Mon 3") of a Y-m-d stats day.
 */
export const dayLabel = ( date ) => {
	try {
		return new Intl.DateTimeFormat( locale(), {weekday: 'short', day: 'numeric', timeZone: 'UTC'} ).format( new Date( date + 'T00:00:00Z' ) );
	} catch ( e ) {
		return date;
	}
};
