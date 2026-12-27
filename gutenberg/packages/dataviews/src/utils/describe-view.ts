import { __, _x, hasTranslation } from '@wordpress/i18n';
import type { Filter, NormalizedField, Option } from '../types';

/*
 * A list says in a sentence what it shows: "Pages in Courses, with visits, and without sign-ups. Most visits first."
 *
 * Nobody can translate each combination. So a translator gets three kinds of small texts:
 *
 * - A phrase for one condition, which is complete on its own: "in %s", "by %s", "whose %1$s is %2$s".
 * - The frame, which decides if the conditions are after the noun, as in English, or before it, as in Japanese.
 * - The order, which is a sentence of its own, so that it does not have to fit into the first one.
 *
 * The browser joins the conditions, and knows how to do that in each language: "a, b, and c", "a, b und c", "a、b、c".
 * A phrase never has to agree with the noun: a translator can always take one that does not, such as "with the status %s".
 */

/** A part of a text: `value` for what someone can choose. */
export interface TextPart {
	text: string;
	isValue?: boolean;
}

/** The language of the page. */
export const getLocale = () => {
	const { lang } = document.documentElement;
	try {
		return Intl.getCanonicalLocales( lang )[ 0 ] ?? 'en';
	} catch {
		return 'en';
	}
};

/**
 * Determines whether the texts below are in the language of the page.
 *
 * @param locale The language.
 */
export const isTranslated = ( locale: string ) =>
	/^en\b/.test( locale ) ||
	hasTranslation( '%1$s %2$s.', 'what a list shows' );

/**
 * Splits a text with placeholders, so that something else than text can be in their place.
 *
 * @param text The text, such as "%1$s %2$s.".
 * @return The texts, and the numbers of the placeholders.
 */
export const splitText = ( text: string ): ( string | number )[] =>
	text
		.split( /(%(?:\d\$)?s)/ )
		.filter( Boolean )
		.map( ( part ) => {
			const [ , number ] = part.match( /^%(?:(\d)\$)?s$/ ) ?? [];
			if ( number ) {
				return Number( number );
			}
			return part === '%s' ? 2 : part;
		} );

/** The signs for the languages without translations. Without one, the label and a colon are enough. */
const SIGNS: Record< string, string > = {
	isNot: '≠',
	isNone: '≠',
	greaterThan: '>',
	lessThan: '<',
	greaterThanOrEqual: '≥',
	lessThanOrEqual: '≤',
	after: '>',
	before: '<',
	notContains: '≠',
};

/**
 * Returns the phrase for a kind of condition that has none of its own. The first placeholder is the label of the
 * field, and the second one the value.
 *
 * @param operator The operator of the filter.
 */
function getGeneralPhrase( operator: string ) {
	switch ( operator ) {
		case 'isNot':
		case 'isNone':
		case 'isNotAll':
		case 'notOn':
			/* translators: A condition for the items of a list, as in "Users whose role is not Editor". 1: Field. 2: Values. */
			return _x( 'whose %1$s is not %2$s', 'what a list shows' );
		case 'contains':
			/* translators: As in "Pages whose title contains “price”". 1: Field. 2: Text. */
			return _x( 'whose %1$s contains “%2$s”', 'what a list shows' );
		case 'notContains':
			/* translators: As in "Pages whose title does not contain “price”". 1: Field. 2: Text. */
			return _x(
				'whose %1$s does not contain “%2$s”',
				'what a list shows'
			);
		case 'startsWith':
			/* translators: As in "Pages whose title starts with “A”". 1: Field. 2: Text. */
			return _x( 'whose %1$s starts with “%2$s”', 'what a list shows' );
		case 'greaterThan':
			/* translators: As in "Products whose price is above 20". 1: Field. 2: Number. */
			return _x( 'whose %1$s is above %2$s', 'what a list shows' );
		case 'lessThan':
			/* translators: As in "Products whose price is below 20". 1: Field. 2: Number. */
			return _x( 'whose %1$s is below %2$s', 'what a list shows' );
		case 'greaterThanOrEqual':
			/* translators: As in "Products whose price is at least 20". 1: Field. 2: Number. */
			return _x( 'whose %1$s is at least %2$s', 'what a list shows' );
		case 'lessThanOrEqual':
			/* translators: As in "Products whose price is at most 20". 1: Field. 2: Number. */
			return _x( 'whose %1$s is at most %2$s', 'what a list shows' );
		case 'before':
		case 'beforeInc':
			/* translators: As in "Posts whose date is before March 3". 1: Field. 2: Date. */
			return _x( 'whose %1$s is before %2$s', 'what a list shows' );
		case 'after':
		case 'afterInc':
			/* translators: As in "Posts whose date is after March 3". 1: Field. 2: Date. */
			return _x( 'whose %1$s is after %2$s', 'what a list shows' );
		case 'inThePast':
			/* translators: As in "Posts whose date is in the last 7 days". 1: Field. 2: Time, such as "7 days". */
			return _x( 'whose %1$s is in the last %2$s', 'what a list shows' );
		case 'over':
			/* translators: As in "Posts whose date is more than 2 years ago". 1: Field. 2: Time, such as "2 years". */
			return _x(
				'whose %1$s is more than %2$s ago',
				'what a list shows'
			);
	}
	/* translators: A condition for the items of a list, as in "Users whose role is Editor". 1: Field. 2: Values. */
	return _x( 'whose %1$s is %2$s', 'what a list shows' );
}

export const hasValue = ( { value }: { value?: unknown } ) =>
	Array.isArray( value )
		? value.length > 0
		: value !== undefined && value !== null && value !== '';

/**
 * Returns the value of a filter as people write it: "Anna or Ben", "1,200", "7 days".
 *
 * @param filter   The filter.
 * @param field    Its field.
 * @param elements The values to choose from, when there are some.
 * @param locale   The language.
 */
function getValueText(
	filter: Filter,
	field: NormalizedField< any >,
	elements: Option[],
	locale: string
): string {
	const { value, operator } = filter;
	if ( value?.unit ) {
		// The browser knows the plural of each language.
		return new Intl.NumberFormat( locale, {
			style: 'unit',
			unit: value.unit.replace( /s$/, '' ),
			unitDisplay: 'long',
		} ).format( Number( value.value ) );
	}
	const texts = ( Array.isArray( value ) ? value : [ value ] ).map(
		( one ) => {
			const element = elements.find( ( { value: id } ) => id === one );
			if ( element ) {
				return element.label;
			}
			if ( field.type === 'integer' || field.type === 'number' ) {
				return new Intl.NumberFormat( locale ).format( Number( one ) );
			}
			return (
				field.getValueFormatted( {
					item: { [ field.id ]: one },
					field: {
						...field,
						getValue: ( { item }: { item: any } ) =>
							item[ field.id ],
					} as any,
				} ) || String( one )
			);
		}
	);
	return new Intl.ListFormat( locale, {
		type:
			operator === 'isAll' || operator === 'between'
				? 'conjunction'
				: 'disjunction',
	} ).format( texts );
}

/**
 * Returns the phrase for a condition, such as "in Courses".
 *
 * A field can have phrases of its own, by operator, and also for one value: `{ 'is:0': 'without sign-ups' }`.
 *
 * @param filter   The filter.
 * @param field    Its field.
 * @param elements The values to choose from, when there are some.
 * @param locale   The language.
 */
export function describeFilter(
	filter: Filter,
	field: NormalizedField< any >,
	elements: Option[],
	locale: string
): TextPart[] {
	const { operator, value } = filter;
	const single =
		Array.isArray( value ) && value.length === 1 ? value[ 0 ] : value;
	// One text decides for all of them, or the sentence would have words of two languages.
	const phrases = ( isTranslated( locale ) && field.phrases ) || {};
	const text =
		phrases[ `${ operator }:${ single }` ] ??
		( operator === 'isAny' ? phrases[ `is:${ single }` ] : undefined ) ??
		phrases[ operator ];
	const label = field.label;
	const parts = ( template: string, name: string ) =>
		splitText( template ).map( ( part ) => {
			if ( part === 1 ) {
				return { text: name };
			}
			return typeof part === 'number'
				? {
						text: getValueText( filter, field, elements, locale ),
						isValue: true,
					}
				: { text: part };
		} );
	if ( text ) {
		const result = parts( text, label );
		// All of "without sign-ups" is what someone chose.
		return result.some( ( { isValue } ) => isValue )
			? result
			: [ { text, isValue: true } ];
	}
	if ( ! isTranslated( locale ) ) {
		return parts(
			SIGNS[ operator ]
				? `%1$s ${ SIGNS[ operator ] } %2$s`
				: '%1$s: %2$s',
			label
		);
	}
	return parts(
		getGeneralPhrase( operator ),
		// Only English has the labels of fields in lower case in a sentence.
		/^en\b/.test( locale ) && ! /^\p{Lu}{2}/u.test( label )
			? label.charAt( 0 ).toLocaleLowerCase( locale ) + label.slice( 1 )
			: label
	);
}

/**
 * Returns the sentence about the order, such as "Newest first".
 *
 * @param field     The field that the list is sorted by.
 * @param direction The direction.
 * @param locale    The language.
 */
export function describeOrder(
	field: NormalizedField< any >,
	direction: 'asc' | 'desc',
	locale: string
): string {
	const own = field.phrases?.[ direction ];
	if ( own && isTranslated( locale ) ) {
		return own;
	}
	const isDescending = direction === 'desc';
	const fill = ( text: string ) => text.replace( '%s', field.label );
	if ( ! isTranslated( locale ) ) {
		return fill( isDescending ? '%s ↓' : '%s ↑' );
	}
	if ( field.type === 'date' || field.type === 'datetime' ) {
		return isDescending ? __( 'Newest first' ) : __( 'Oldest first' );
	}
	// An ID with a name, such as an author, is not a number for people.
	if (
		! field.hasElements &&
		( field.type === 'integer' || field.type === 'number' )
	) {
		return fill(
			isDescending
				? /* translators: %s: Name of a field with numbers, such as "Price". */
					__( '%s, highest first' )
				: /* translators: %s: Name of a field with numbers, such as "Price". */
					__( '%s, lowest first' )
		);
	}
	return fill(
		isDescending
			? /* translators: %s: Name of a field, such as "Author". */
				__( '%s, Z to A' )
			: /* translators: %s: Name of a field, such as "Author". */
				__( '%s, A to Z' )
	);
}
