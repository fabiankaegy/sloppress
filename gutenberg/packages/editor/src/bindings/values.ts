import { RichTextData } from '@wordpress/rich-text';
import { getPlainText } from '../components/bits/html';

/**
 * Joins texts into a part of a sentence, such as "a, b, and c".
 *
 * @param items The texts.
 */
export function toList( items: string[] ) {
	return new Intl.ListFormat( document.documentElement.lang || undefined, {
		type: 'conjunction',
	} ).format( items );
}

/**
 * Returns the value of a field as a block attribute has it.
 *
 * @param value  The value of the field.
 * @param type   The type of the attribute.
 * @param isHTML Whether the value is HTML.
 */
export function toAttributeValue(
	value: unknown,
	type: string | string[] | undefined,
	isHTML: boolean
) {
	const isText = type === 'string' || type === 'rich-text';
	// A list in a text reads like a sentence. Other lists and objects are not texts.
	if ( value && isText && typeof value === 'object' ) {
		value =
			Array.isArray( value ) &&
			value.every( ( item ) => typeof item !== 'object' )
				? toList( value.map( String ) )
				: undefined;
	}
	// An attribute such as `alt` is plain text.
	return isHTML && type === 'string' && typeof value === 'string'
		? getPlainText( value )
		: value;
}

/**
 * Returns the text of a block as a field stores it.
 *
 * Rich text writes `&` as `&amp;`, which a form would show as it is. In HTML,
 * both mean the same, unless the text looks like an entity.
 *
 * @param value The value of the block attribute.
 */
export function toFieldValue( value: unknown ) {
	return typeof value === 'string' || value instanceof RichTextData
		? value.toString().replace( /&amp;(?!#?\w+;)/g, '&' )
		: value;
}
