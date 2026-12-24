const MINUTE = 60;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

/**
 * The size of each unit in seconds, and where the next one starts. These are the
 * steps of `human_time_diff()`.
 */
const UNITS: [ Intl.RelativeTimeFormatUnit, number, number ][] = [
	[ 'second', 1, MINUTE ],
	[ 'minute', MINUTE, HOUR ],
	[ 'hour', HOUR, DAY ],
	[ 'day', DAY, 7 * DAY ],
	[ 'week', 7 * DAY, 30 * DAY ],
	[ 'month', 30 * DAY, 365 * DAY ],
	[ 'year', 365 * DAY, Infinity ],
];

export type RelativeDate = {
	/**
	 * The date, with the time and offset, or only the day.
	 */
	date: string;
	/**
	 * When the server rendered the page, in seconds.
	 */
	now: number;
	/**
	 * The offset of the timezone of the site, in seconds. A date without a time
	 * is compared with the current day of the site.
	 */
	offset: number;
};

function getDifference(
	{ date, offset }: RelativeDate,
	now: number
): [ number, Intl.RelativeTimeFormatUnit ] {
	const isDay = date.length === 10;
	// The browser reads a date without a time as UTC.
	const start = Date.parse( date ) / 1000;
	const end = isDay ? Math.floor( ( now + offset ) / DAY ) * DAY : now;
	const seconds = start - end;
	if ( isDay && seconds === 0 ) {
		return [ 0, 'day' ];
	}
	const distance = Math.abs( seconds );
	const [ unit, size ] = UNITS.find( ( [ , , next ] ) => distance < next )!;
	const count = Math.max( 1, Math.round( distance / size ) );
	return [ seconds > 0 ? count : -count, unit ];
}

/**
 * Returns the text of a relative date, when it is not what the server said.
 *
 * The words come from the browser. Therefore the text of the server, with its
 * translations, stays until the date moved on.
 *
 * @param relativeDate The date.
 * @param now          The current time in seconds.
 * @param locale       The language of the page.
 *
 * @return The text, or undefined to keep the one that is there.
 */
export function getRelativeDateText(
	relativeDate: RelativeDate,
	now: number,
	locale: string
): string | undefined {
	const [ count, unit ] = getDifference( relativeDate, now );
	const [ shownCount, shownUnit ] = getDifference(
		relativeDate,
		relativeDate.now
	);
	if ( count === shownCount && unit === shownUnit ) {
		return undefined;
	}
	try {
		// In another language, it would not fit into the sentence.
		return Intl.RelativeTimeFormat.supportedLocalesOf( locale ).length
			? new Intl.RelativeTimeFormat( locale, {
					// "today", but "1 day ago" as the server says it.
					numeric: count ? 'always' : 'auto',
				} ).format( count, unit )
			: undefined;
	} catch {
		// Not a language tag.
		return undefined;
	}
}
