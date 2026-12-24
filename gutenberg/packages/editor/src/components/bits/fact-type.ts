import { getSettings } from '@wordpress/date';

type DetectedFact = { type: 'string' | 'date' | 'url'; value: string };

const pad = ( number: number ) => String( number ).padStart( 2, '0' );

function toDate( year: number, month: number, day: number ) {
	const date = new Date( Date.UTC( year, month - 1, day ) );
	return date.getUTCMonth() === month - 1 && date.getUTCDate() === day
		? `${ year }-${ pad( month ) }-${ pad( day ) }`
		: undefined;
}

/**
 * Finds the month whose name is one of the words.
 *
 * @param words The words, in lower case.
 */
function findMonth( words: string[] ) {
	const { months, monthsShort } = getSettings().l10n;
	return (
		[ months, monthsShort ]
			.map( ( names ) =>
				( names as string[] ).findIndex( ( name ) =>
					words.includes( name.toLowerCase().replace( /\.$/, '' ) )
				)
			)
			.find( ( index ) => index !== -1 ) ?? -1
	);
}

/**
 * Reads a text that is a date and nothing else, such as `2027-03-20`,
 * `March 20, 2027` or `20.3.2027`.
 *
 * @param text The text.
 *
 * @return The date as `YYYY-MM-DD`, or nothing when it is not a date or not clear.
 */
function parseDate( text: string ): string | undefined {
	const iso = text.match( /^(\d{4})-(\d{2})-(\d{2})$/ );
	if ( iso ) {
		return toDate( +iso[ 1 ], +iso[ 2 ], +iso[ 3 ] );
	}

	const numeric = text.match( /^(\d{1,2})([./])\s?(\d{1,2})\2\s?(\d{4})$/ );
	if ( numeric ) {
		const [ first, second ] = [ +numeric[ 1 ], +numeric[ 3 ] ];
		// 3/4/2027 is in March or in April. The format of the site decides.
		const isDayFirst =
			numeric[ 2 ] === '.' ||
			/^[^mnFM]*[dj]/.test( getSettings().formats.date );
		return isDayFirst
			? toDate( +numeric[ 4 ], second, first )
			: toDate( +numeric[ 4 ], first, second );
	}

	const words = text
		.toLowerCase()
		.split( /[\s,.]+/ )
		.filter( Boolean );
	const year = words.find( ( word ) => /^\d{4}$/.test( word ) );
	const day = words
		.find( ( word ) => /^\d{1,2}(st|nd|rd|th)?$/.test( word ) )
		?.match( /^\d+/ );
	const month = findMonth( words );
	// With more words, it is a sentence.
	return year && day && month !== -1 && words.length === 3
		? toDate( +year, month + 1, +day[ 0 ] )
		: undefined;
}

/**
 * Finds out what a text is, so that a new fact has the right type.
 *
 * @param text The text.
 *
 * @return The type, and the value as that type saves it.
 */
export function detectFact( text: string ): DetectedFact {
	const value = text.trim();
	if ( /^((https?:\/\/|mailto:|tel:)\S+|www\.\S+\.\S+)$/i.test( value ) ) {
		return {
			type: 'url',
			value: /^www\./i.test( value ) ? `https://${ value }` : value,
		};
	}
	const date = parseDate( value );
	return date ? { type: 'date', value: date } : { type: 'string', value };
}
