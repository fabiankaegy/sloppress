// Only what stays the same between versions of ICU, because PHP and Node.js have different ones.
// Node.js has thin spaces in ranges of dates. Browsers and PHP have normal ones.
const log = ( ...values ) => console.log( ...values.map( ( value ) => ( typeof value === 'object' && value ? JSON.stringify( value ) : String( value ) ).replace( /[\u2009\u202f]/g, ' ' ) ) );
const attempt = ( callback ) => {
	try {
		return callback();
	} catch ( error ) {
		return error.name;
	}
};
const date = new Date( Date.UTC( 2024, 2, 5, 9, 7, 9, 45 ) );
const timeZone = 'UTC';
const day = 864e5;

// Dates.
for ( const locale of [ 'en-US', 'en-GB', 'de', 'fr', 'es', 'ja', 'pt-BR', 'nl' ] ) {
	const format = ( options, value = date ) => new Intl.DateTimeFormat( locale, { timeZone, ...options } ).format( value );
	log( locale, format( { dateStyle: 'long' } ), format( { month: 'long', year: 'numeric' } ), format( { weekday: 'long' } ), format( { year: 'numeric', month: '2-digit', day: '2-digit' } ) );
	log( format( { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } ), format( { minute: '2-digit', second: '2-digit' } ), format( { dateStyle: 'long' }, new Date( Date.UTC( 1500, 0, 31 ) ) ) );
}
const english = ( options ) => new Intl.DateTimeFormat( 'en-US', { timeZone, ...options } );
log( english( { dateStyle: 'full', timeStyle: 'long' } ).format( date ), english( { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/New_York' } ).format( date ) );
log( english( { hour: 'numeric', minute: 'numeric', second: 'numeric', fractionalSecondDigits: 3, timeZoneName: 'short' } ).formatToParts( date ) );
log( english( { hour: 'numeric', hourCycle: 'h11' } ).format( date - 9 * 36e5 ), english( { timeZoneName: 'longOffset', timeZone: '+05:30' } ).format( date ), english( { dayPeriod: 'long' } ).format( date ) );
log( english( { era: 'long', year: 'numeric' } ).format( new Date( Date.UTC( -43, 2, 15 ) ) ), english( { calendar: 'buddhist', year: 'numeric' } ).format( date ) );
log( english( {} ).resolvedOptions(), english( { dateStyle: 'short', timeStyle: 'short' } ).resolvedOptions() );
for ( const [ options, end ] of [
	[ { dateStyle: 'medium' }, 3 ],
	[ { dateStyle: 'long' }, 40 ],
	[ { month: 'short', day: 'numeric' }, 400 ],
	[ { hour: 'numeric', minute: '2-digit' }, 0.1 ],
	[ { hour: 'numeric', minute: '2-digit' }, 0.4 ],
	[ { hour: 'numeric' }, 2 ],
	[ { month: 'short', day: 'numeric', hour: 'numeric', minute: 'numeric' }, 0.1 ],
	[ { dateStyle: 'medium' }, 0 ],
] ) {
	const parts = english( options ).formatRangeToParts( date, +date + end * day );
	log( parts.map( ( part ) => part.value ).join( '' ) === english( options ).formatRange( date, +date + end * day ), parts );
}
log( date.toLocaleDateString( 'de', { timeZone } ), date.toLocaleTimeString( 'en-US', { timeZone } ), date.toLocaleString( 'en-US', { timeZone } ) );
log( attempt( () => date.toLocaleDateString( 'en', { timeStyle: 'short' } ) ), attempt( () => english( { timeZone: 'Moon' } ) ), attempt( () => english( {} ).format( NaN ) ), new Date( NaN ).toLocaleString() );

// Numbers.
const numbers = [ 0, -1234.567, 1234567.891, 0.0456, NaN, -Infinity, 12345678901234567890n, '1234567890123456789.25' ];
for ( const [ locale, options ] of [
	[ 'en-US' ],
	[ 'de' ],
	[ 'en-IN' ],
	[ 'ja', { style: 'currency', currency: 'JPY' } ],
	[ 'de', { style: 'currency', currency: 'EUR' } ],
	[ 'en-US', { style: 'currency', currency: 'USD', currencySign: 'accounting' } ],
	[ 'en-US', { style: 'currency', currency: 'USD', currencyDisplay: 'name' } ],
	[ 'en-US', { style: 'percent', maximumFractionDigits: 1 } ],
	[ 'en-US', { style: 'unit', unit: 'kilometer-per-hour' } ],
	[ 'de', { style: 'unit', unit: 'liter', unitDisplay: 'long' } ],
	[ 'en-US', { notation: 'compact' } ],
	[ 'en-US', { notation: 'compact', compactDisplay: 'long' } ],
	[ 'en-US', { notation: 'scientific' } ],
	[ 'en-US', { minimumIntegerDigits: 3, minimumFractionDigits: 2, useGrouping: false } ],
	[ 'en-US', { maximumSignificantDigits: 3, signDisplay: 'always' } ],
	[ 'en-US', { roundingMode: 'floor', maximumFractionDigits: 0 } ],
	[ 'hi-u-nu-deva' ],
] ) {
	const format = new Intl.NumberFormat( locale, options );
	log( locale, options, ...numbers.map( ( number ) => format.format( number ) ) );
	log( format.formatToParts( -9876543.21 ), format.resolvedOptions() );
}
for ( const options of [ { style: 'currency', currency: 'USD' }, { style: 'unit', unit: 'liter' }, { notation: 'compact' }, {} ] ) {
	const format = new Intl.NumberFormat( 'en-US', options );
	log( format.formatRange( 3, 5 ), format.formatRange( 900, 2e6 ), format.formatRange( -5, -3 ), format.formatRange( 3, 3 ), format.formatRangeToParts( 1000, 2500 ) );
}
log( ( 1234.5 ).toLocaleString( 'de' ), 12345678901234567890n.toLocaleString( 'de' ), attempt( () => new Intl.NumberFormat( 'en', { style: 'currency' } ) ), attempt( () => new Intl.NumberFormat( 'en', { maximumFractionDigits: 101 } ) ) );

// Text.
for ( const locale of [ 'en', 'fr', 'ja' ] ) {
	for ( const type of [ 'conjunction', 'disjunction' ] ) {
		const format = new Intl.ListFormat( locale, { type } );
		log( locale, type, format.format( [] ), format.format( [ 'a' ] ), format.format( [ 'a', 'b' ] ), format.format( new Set( [ 'a', 'b', 'c', 'd' ] ) ), format.formatToParts( [ 'a', 'b', 'c' ] ) );
	}
	for ( const numeric of [ 'always', 'auto' ] ) {
		const format = new Intl.RelativeTimeFormat( locale, { numeric } );
		log( locale, numeric, ...[ [ -1, 'day' ], [ 1, 'days' ], [ 0, 'day' ], [ -0, 'year' ], [ 2, 'weeks' ], [ -1234.5, 'month' ] ].map( ( value ) => format.format( ...value ) ), format.formatToParts( -3, 'hour' ) );
	}
}
for ( const [ locale, options ] of [ [ 'en' ], [ 'en', { type: 'ordinal' } ], [ 'pl' ], [ 'ar' ], [ 'ja' ] ] ) {
	const rules = new Intl.PluralRules( locale, options );
	log( locale, options, [ 0, 1, 2, 3, 5, 11, 12, 21, 22, 100, 1.5 ].map( ( number ) => rules.select( number ) ), rules.resolvedOptions().pluralCategories );
}
log( [ 'z', 'ä', 'a', 'Z', 'A' ].sort( new Intl.Collator( 'de' ).compare ), [ 'z', 'ä', 'a' ].sort( new Intl.Collator( 'sv' ).compare ), [ 'a10', 'a2' ].sort( new Intl.Collator( 'en', { numeric: true } ).compare ) );
log( 'a'.localeCompare( 'Á', 'en', { sensitivity: 'base' } ), 'a'.localeCompare( 'b' ), 'ä'.localeCompare( 'z', 'sv' ), 'IİI'.toLocaleLowerCase( 'tr' ), 'iı'.toLocaleUpperCase( [ 'tr', 'en' ] ), attempt( () => 'a'.toLocaleLowerCase( 'x_y' ) ) );
const names = ( locale, type, ...codes ) => codes.map( ( code ) => new Intl.DisplayNames( locale, { type } ).of( code ) );
log( names( 'en', 'region', 'US', 'DE', '419' ), names( 'de', 'language', 'en', 'fr', 'de-AT' ), names( 'en', 'currency', 'USD', 'EUR' ), names( 'fr', 'script', 'Latn', 'Arab' ), names( 'en', 'dateTimeField', 'month', 'era' ) );
log( new Intl.DisplayNames( 'en', { type: 'region', fallback: 'none' } ).of( 'XX' ), attempt( () => names( 'en', 'region', 'USA' ) ) );
for ( const [ text, granularity ] of [ [ 'e\u0301👩‍👩‍👧🇩🇪\r\n', 'grapheme' ], [ 'Hello, world! 3.5', 'word' ], [ '吾輩は猫である。', 'word' ], [ 'One. Two? Three', 'sentence' ] ] ) {
	const segments = new Intl.Segmenter( 'ja', { granularity } ).segment( text );
	log( [ ...segments ], segments.containing( 2 ) );
}
for ( const style of [ 'long', 'short', 'narrow', 'digital' ] ) {
	const format = new Intl.DurationFormat( 'en', { style } );
	log( format.format( { hours: 1, minutes: 2, seconds: 3 } ), format.format( { days: 2, hours: 5 } ), format.format( { hours: -1, minutes: -30 } ), format.formatToParts( { minutes: 5, seconds: 3, milliseconds: 20 } ) );
}

// Languages.
for ( const tag of [ 'EN-latn-us', 'iw', 'zh-cmn', 'de-DE-u-co-phonebk-ca-gregorian', 'sr-Cyrl-RS', 'x-private', 'en-u-kn-true', 'de-', 'sl-rozaj-1994' ] ) {
	log( tag, attempt( () => Intl.getCanonicalLocales( tag ) ), attempt( () => new Intl.Locale( tag ).language ) );
}
const locale = new Intl.Locale( 'ar', { region: 'EG', calendar: 'buddhist', numberingSystem: 'latn', hourCycle: 'h23', numeric: true } );
log( locale, locale.baseName, locale.calendar, locale.numberingSystem, locale.hourCycle, locale.numeric, locale.getTextInfo(), locale.getWeekInfo() );
log( new Intl.DateTimeFormat( [ 'xx', 'de-u-nu-arab', 'en' ] ).resolvedOptions().locale, Intl.DateTimeFormat.supportedLocalesOf( [ 'xx', 'de', 'en-US' ] ), Object.prototype.toString.call( Intl ), Intl.supportedValuesOf( 'unit' ).length );
log( String( 5n ), `${ 5n }`, String( 5n ).padStart( 3, '0' ) );

// The date is there once, without the word that a language has before a time.
for ( const locale of [ 'en-US', 'de', 'pt-BR' ] ) {
	const format = new Intl.DateTimeFormat( locale, { timeZone, month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' } );
	log( format.formatRange( date, +date + 36e5 ), format.formatRange( date, +date + 2 * day ), format.formatRangeToParts( date, +date + 36e5 ) );
}
log( new Intl.DateTimeFormat( 'de', { timeZone, year: 'numeric', hour: 'numeric' } ).formatRangeToParts( date, +date + 400 * day ) );

// Ranges have more fields than one date if it would not be clear what is different.
for ( const fields of [ [ 'day' ], [ 'month', 'day' ], [ 'hour' ], [ 'year', 'hour' ], [ 'month', 'hour' ], [ 'month', 'day', 'hour' ], [ 'day', 'minute' ] ] ) {
	const format = english( Object.fromEntries( fields.map( ( field ) => [ field, 'numeric' ] ) ) );
	log( ...[ 3, 40, 400 ].map( ( days ) => format.formatRange( date, +date + days * day ) ) );
}
log( english( { dateStyle: 'medium' } ).formatRange( Date.UTC( -43, 2, 15 ), date ) );

// Old names, and languages that only have data with another script or region.
for ( const tag of [ 'iw', 'en-UK', 'sh', 'mo', 'hy-arevela', 'sr-YU', 'ru-SU', 'ja-Latn-hepburn-heploc', 'zh-TW', 'zh-MO', 'sr-ME', 'pa-PK', 'en-XY', 'de-Latn-CH', 'qaa' ] ) {
	log( tag, Intl.getCanonicalLocales( tag ), Intl.Collator.supportedLocalesOf( tag ) );
}
log( [ 'z', 'ä', 'a' ].sort( ( a, b ) => a.localeCompare( b, 'sv' ) ), [ 'z', 'ä', 'a' ].sort( ( a, b ) => a.localeCompare( b, 'de' ) ), [ 'ä', 'ad', 'af' ].sort( ( a, b ) => a.localeCompare( b, 'de-u-co-phonebk' ) ), new Intl.Collator( 'de-u-co-phonebk' ).resolvedOptions().collation );
