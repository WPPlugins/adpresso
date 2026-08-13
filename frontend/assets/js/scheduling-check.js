/**
 * AdPresso Scheduling Live-Check
 * ==============================
 *
 * JS-equivalent of ScheduleValidator::is_ad_active() / is_in_schedule_time().
 *
 * PHP deliberately does NOT hard-gate an ad's visibility based on its schedule
 * anymore (see Ad::processBackendData()) - a one-shot server decision baked into
 * a (possibly page-cached) response would show an expired ad indefinitely, or
 * hide one that has since become active, until something else busts the cache.
 * Instead, the raw schedule data travels to the browser and gets re-evaluated
 * here, against the visitor's own live clock, every time it's checked.
 */
window.AdPresso = window.AdPresso || {};

( function ( AdPresso ) {
	'use strict';

	const WEEKDAY_MAP = { Sun: 'sun', Mon: 'mon', Tue: 'tue', Wed: 'wed', Thu: 'thu', Fri: 'fri', Sat: 'sat' };

	/**
	 * Returns the current weekday ('mon'...'sun') and time-of-day (in minutes since
	 * midnight) as they are RIGHT NOW in the given timezone - not the visitor's own
	 * browser timezone. 'days'/'time_start'/'time_end' are recurring wall-clock
	 * concepts tied to the site's configured timezone (matching PHP's
	 * new DateTime( $naive_string, wp_timezone() ) interpretation), unlike
	 * start_ts/end_ts, which are already absolute instants.
	 *
	 * @param {string} timezone An IANA name (e.g. "Europe/Berlin") or a fixed
	 *                          UTC offset string (e.g. "+02:00"), as returned by
	 *                          wp_timezone_string().
	 * @returns {{weekday: string, minutesSinceMidnight: number}|null} null if the
	 *          timezone couldn't be resolved - callers should fail open in that case.
	 */
	function getSiteLocalParts( timezone ) {
		if ( typeof timezone !== 'string' || !timezone ) {
			timezone = 'UTC';
		}

		// Manual UTC-offset sites (e.g. "+02:00") aren't valid Intl.DateTimeFormat
		// timeZone identifiers - do the shift by hand instead. Not DST-aware, but
		// neither is a fixed offset in WordPress's own settings.
		const offsetMatch = timezone.match( /^([+-])(\d{2}):(\d{2})$/ );
		if ( offsetMatch ) {
			const sign = offsetMatch[1] === '-' ? -1 : 1;
			const offsetMinutes = sign * ( parseInt( offsetMatch[2], 10 ) * 60 + parseInt( offsetMatch[3], 10 ) );
			const shifted = new Date( Date.now() + offsetMinutes * 60000 );
			const weekdayIndex = shifted.getUTCDay(); // 0 = Sunday
			const weekdayNames = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];

			return {
				weekday: weekdayNames[ weekdayIndex ],
				minutesSinceMidnight: shifted.getUTCHours() * 60 + shifted.getUTCMinutes(),
			};
		}

		try {
			const parts = new Intl.DateTimeFormat( 'en-US', {
				timeZone: timezone,
				weekday: 'short',
				hour: '2-digit',
				minute: '2-digit',
				hourCycle: 'h23',
			} ).formatToParts( new Date() );

			const map = {};
			parts.forEach( ( part ) => {
				map[ part.type ] = part.value;
			} );

			const weekday = WEEKDAY_MAP[ map.weekday ];
			if ( !weekday || map.hour === undefined || map.minute === undefined ) {
				return null;
			}

			return {
				weekday,
				minutesSinceMidnight: parseInt( map.hour, 10 ) * 60 + parseInt( map.minute, 10 ),
			};
		} catch ( e ) {
			// Unknown/unsupported timezone identifier.
			return null;
		}
	}

	/**
	 * Parses an "H:i" string (e.g. "09:30") into minutes since midnight, or null
	 * if it isn't in that format.
	 *
	 * @param {string} value
	 * @returns {number|null}
	 */
	function parseTimeToMinutes( value ) {
		if ( typeof value !== 'string' ) {
			return null;
		}
		const match = value.match( /^([0-1][0-9]|2[0-3]):([0-5][0-9])$/ );
		if ( !match ) {
			return null;
		}
		return parseInt( match[1], 10 ) * 60 + parseInt( match[2], 10 );
	}

	/**
	 * Checks whether an ad may be displayed right now, based on its schedule -
	 * mirrors ScheduleValidator::is_ad_active()/is_in_schedule_time() exactly
	 * (same "no data = pass", same overnight-window wraparound, same
	 * start === end = never rule).
	 *
	 * @param {object|null|undefined} schedule Ad::frontend_config_data['schedule'],
	 *                                          only present when scheduling is enabled.
	 * @returns {boolean}
	 */
	AdPresso.isWithinSchedule = function ( schedule ) {
		if ( !schedule ) {
			return true; // Scheduling not enabled for this ad - nothing to check.
		}

		const now = Date.now();

		if ( typeof schedule.start_ts === 'number' && now < schedule.start_ts * 1000 ) {
			return false; // Not started yet.
		}
		if ( typeof schedule.end_ts === 'number' && now > schedule.end_ts * 1000 ) {
			return false; // Already ended.
		}

		const hasDayRestriction = Array.isArray( schedule.days ) && schedule.days.length > 0;
		const hasTimeRestriction = schedule.time_mode === 'scheduled';

		if ( hasDayRestriction || hasTimeRestriction ) {
			const localParts = getSiteLocalParts( schedule.timezone );
			if ( !localParts ) {
				return true; // Can't resolve the site's timezone - fail open, same as PHP's try/catch fallbacks.
			}

			if ( hasDayRestriction && !schedule.days.includes( localParts.weekday ) ) {
				return false;
			}

			if ( hasTimeRestriction ) {
				const startMinutes = parseTimeToMinutes( schedule.time_start );
				const endMinutes = parseTimeToMinutes( schedule.time_end );

				if ( startMinutes === null || endMinutes === null ) {
					return true; // Misconfigured - same fallback as PHP.
				}

				const nowMinutes = localParts.minutesSinceMidnight;

				if ( startMinutes < endMinutes ) {
					if ( !( nowMinutes >= startMinutes && nowMinutes < endMinutes ) ) {
						return false;
					}
				} else if ( startMinutes > endMinutes ) {
					// Overnight window, e.g. 22:00 to 06:00.
					if ( !( nowMinutes >= startMinutes || nowMinutes < endMinutes ) ) {
						return false;
					}
				} else {
					return false; // start === end - no duration, never active.
				}
			}
		}

		return true;
	};
} )( window.AdPresso );
