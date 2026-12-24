import { dateI18n, getDate, getSettings } from '@wordpress/date';
import { __, _n, sprintf } from '@wordpress/i18n';

const MINUTE = 60;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;
const WEEK = 7 * DAY;
const MONTH = 30 * DAY;
const YEAR = 365 * DAY;

/**
 * Formats a time difference in the words of `human_time_diff()`. `humanTimeDiff`
 * of the date package rounds in another way, and the writer has to see what the
 * visitors see.
 *
 * @param seconds The difference in seconds.
 */
function formatDifference( seconds: number ) {
	let count: number;
	let text: string;
	if ( seconds < MINUTE ) {
		count = Math.max( 1, seconds );
		/* translators: Time difference between two dates, in seconds. %s: Number of seconds. */
		text = _n( '%s second', '%s seconds', count );
	} else if ( seconds < HOUR ) {
		count = Math.round( seconds / MINUTE );
		/* translators: Time difference between two dates, in minutes. %s: Number of minutes. */
		text = _n( '%s minute', '%s minutes', count );
	} else if ( seconds < DAY ) {
		count = Math.round( seconds / HOUR );
		/* translators: Time difference between two dates, in hours. %s: Number of hours. */
		text = _n( '%s hour', '%s hours', count );
	} else if ( seconds < WEEK ) {
		count = Math.round( seconds / DAY );
		/* translators: Time difference between two dates, in days. %s: Number of days. */
		text = _n( '%s day', '%s days', count );
	} else if ( seconds < MONTH ) {
		count = Math.round( seconds / WEEK );
		/* translators: Time difference between two dates, in weeks. %s: Number of weeks. */
		text = _n( '%s week', '%s weeks', count );
	} else if ( seconds < YEAR ) {
		count = Math.round( seconds / MONTH );
		/* translators: Time difference between two dates, in months. %s: Number of months. */
		text = _n( '%s month', '%s months', count );
	} else {
		count = Math.round( seconds / YEAR );
		/* translators: Time difference between two dates, in years. %s: Number of years. */
		text = _n( '%s year', '%s years', count );
	}
	return text.replace( '%s', String( count ) );
}

/**
 * Formats a date for a sentence, as `_wp_get_bit_date_html()` does.
 *
 * @param value  A date, with or without time.
 * @param format A PHP date format, `human-diff` for a relative date, or empty
 *               for the format of the site.
 *
 * @return The text, or null when the value is not a date.
 */
export function formatBitDate( value: string, format?: string | null ) {
	// Moment warns about other formats, which PHP reads too.
	const date = /^\d{4}/.test( value ) ? getDate( value ) : new Date( value );
	if ( Number.isNaN( date.getTime() ) ) {
		return null;
	}
	if ( format !== 'human-diff' ) {
		return dateI18n( format || getSettings().formats.date, date );
	}

	// A date without a time is compared with the current day, not with the
	// current time.
	const isDay = /^\d{4}-\d{2}-\d{2}$/.test( value );
	const now = isDay ? getDate( dateI18n( 'Y-m-d', new Date() ) ) : new Date();
	const seconds = Math.round( ( now.getTime() - date.getTime() ) / 1000 );
	if ( isDay && seconds === 0 ) {
		return __( 'today' );
	}
	return seconds < 0
		? /* translators: %s: Human-readable time difference. */
			sprintf( __( '%s from now' ), formatDifference( -seconds ) )
		: /* translators: %s: Human-readable time difference. */
			sprintf( __( '%s ago' ), formatDifference( seconds ) );
}
