const UNITS: [ 'day' | 'hour' | 'minute', number ][] = [
	[ 'day', 86400 ],
	[ 'hour', 3600 ],
	[ 'minute', 60 ],
];

/** WordPress has `de-DE`, and some languages that the browser does not know, such as `de-DE-formal`. */
function getLanguage() {
	try {
		return Intl.getCanonicalLocales( document.documentElement.lang )[ 0 ];
	} catch {
		return undefined;
	}
}

/**
 * Returns when something was, in a few words.
 *
 * @param date The time in seconds.
 * @param now  The current time in seconds.
 */
export function getShortTime( date: number, now = Date.now() / 1000 ) {
	const seconds = Math.max( 0, now - date );
	const language = getLanguage();
	if ( seconds >= 7 * 86400 ) {
		const isThisYear =
			new Date( date * 1000 ).getFullYear() ===
			new Date( now * 1000 ).getFullYear();
		return new Intl.DateTimeFormat( language, {
			day: 'numeric',
			month: 'short',
			...( ! isThisYear && { year: 'numeric' } ),
		} ).format( date * 1000 );
	}
	const [ unit, length ] =
		UNITS.find( ( [ , size ] ) => seconds >= size ) ?? UNITS[ 2 ];
	const number = Math.floor( seconds / length );
	return number
		? new Intl.NumberFormat( language, { style: 'unit', unit } ).format(
				number
			)
		: new Intl.RelativeTimeFormat( language, { numeric: 'auto' } ).format(
				0,
				'second'
			);
}

export const getLongTime = ( date: number ) =>
	new Intl.DateTimeFormat( getLanguage(), {
		dateStyle: 'full',
		timeStyle: 'short',
	} ).format( date * 1000 );
