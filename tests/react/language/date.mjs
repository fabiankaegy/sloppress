// PHP has its own version of `@wordpress/date`.
import { date, dateI18n, format, getDate, getSettings, gmdate, gmdateI18n, humanTimeDiff, isInTheFuture, setSettings } from '@wordpress/date';

// Moment.js warns about text that is no date.
console.warn = () => {};
const settings = {
	l10n: {
		locale: 'de_DE',
		months: [ 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ],
		monthsShort: [ 'Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.' ],
		weekdays: [ 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' ],
		weekdaysShort: [ 'So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.' ],
		meridiem: { am: 'vorm.', pm: 'nachm.', AM: 'Vorm.', PM: 'Nachm.' },
		relative: { future: 'in %s', past: 'vor %s', s: 'einer Sekunde', ss: '%d Sekunden', m: 'einer Minute', mm: '%d Minuten', h: 'einer Stunde', hh: '%d Stunden', d: 'einem Tag', dd: '%d Tagen', M: 'einem Monat', MM: '%d Monaten', y: 'einem Jahr', yy: '%d Jahren' },
		startOfWeek: 1,
	},
	formats: { time: 'G:i', date: 'j. F Y', datetime: 'j. F Y G:i', datetimeAbbreviated: 'j. M Y G:i' },
	timezone: { offset: 0, offsetFormatted: '0', string: '', abbr: '' },
};
const useZone = ( string, offset = 0 ) => setSettings( { ...settings, timezone: { ...settings.timezone, string, offset } } );
const LETTERS = 'dDjlNSwzWFmMntLoYyaAgGhHisuvOPTZceIUrB';
const times = [ 0, Date.UTC( 2024, 1, 29, 23, 59, 58, 7 ), Date.UTC( 2023, 6, 1, 9, 5, 0, 120 ), Date.UTC( 2020, 11, 31, 12 ), Date.UTC( 2022, 0, 2, 0, 30 ), Date.UTC( 1969, 11, 31, 23 ) ];

for ( const [ zone, offset ] of [ [ 'Europe/Berlin' ], [ 'America/New_York' ], [ 'Asia/Kolkata' ], [ 'UTC' ], [ '', 5.5 ], [ '', -3 ], [ '', 0 ] ] ) {
	useZone( zone, offset );
	for ( const time of times ) {
		for ( const write of [ date, dateI18n, gmdate, gmdateI18n, format ] ) {
			console.log( zone, offset, write.name, [ ...LETTERS ].map( ( letter ) => write( letter, time ) ).join( ' | ' ) );
		}
	}
}

// Other time zones than that of the site.
for ( const zone of [ 'Asia/Tokyo', '+02:00', '-0930', '+05', 2, -3.5, 90, true, false, '', undefined ] ) {
	console.log( String( zone ), dateI18n( 'j. F Y, H:i T P', times[ 1 ], zone ), typeof zone === 'boolean' ? '' : date( 'l H:i e O', times[ 2 ], zone ) );
}

// Values.
useZone( 'UTC' );
for ( const value of [ new Date( times[ 2 ] ), '2024-03-05', '2024-03-05T10:20:30', '2024-03-05 10:20:30', '2024-03-05T10:20:30Z', '2024-03-05T10:20:30.123+02:00', '2024-03', 'nothing', null, NaN, new Date( NaN ) ] ) {
	console.log( String( value ), dateI18n( 'c', value ), gmdate( 'Y-m-d H:i:s.v', value ), format( 'D', value ) );
}
console.log( getDate( '2024-03-05T10:20:30' ).toISOString(), getDate( '2024-03-05' ).getTime(), Math.abs( getDate() - Date.now() ) < 1000, Math.abs( getDate( null ) - Date.now() ) < 1000 );
console.log( isInTheFuture( '2020-01-01' ), isInTheFuture( '2220-01-01' ), isInTheFuture( new Date( Date.now() + 5000 ) ), isInTheFuture( Date.now() - 5000 ) );
console.log( dateI18n( '\\T\\o\\d\\a\\y: jS \\o\\f F ü 日 [x] \\' , times[ 1 ] ), date( '\\\\ Y', times[ 1 ] ), dateI18n( '', times[ 1 ] ) === '' );
console.log( dateI18n( 'Y' ) === String( new Date().getUTCFullYear() ), getSettings().formats.date, getSettings().l10n.months[ 2 ] );

// Differences.
const SECOND = 1000;
const DAY = 864e5;
for ( const zone of [ 'UTC', 'Europe/Berlin' ] ) {
	useZone( zone );
	for ( const difference of [ 0, 10 * SECOND, 44 * SECOND, 45 * SECOND, 89 * SECOND, 90 * SECOND, 44 * 60 * SECOND, 45 * 60 * SECOND, 89 * 60 * SECOND, 90 * 60 * SECOND, 21.4 * 36e5, 21.6 * 36e5, 35 * 36e5, 36 * 36e5, 25 * DAY, 25.6 * DAY, 45 * DAY, 46 * DAY, 200 * DAY, 319 * DAY, 320 * DAY, 345 * DAY, 547 * DAY, 548 * DAY, 4000 * DAY ] ) {
		console.log( zone, difference / SECOND, humanTimeDiff( times[ 1 ] - difference, times[ 1 ] ), '|', humanTimeDiff( times[ 1 ] + difference, times[ 1 ] ) );
	}
}
console.log( humanTimeDiff( new Date( Date.now() - 3 * 36e5 ) ), humanTimeDiff( '2024-01-31', '2024-02-29' ), humanTimeDiff( 'nothing' ) );
