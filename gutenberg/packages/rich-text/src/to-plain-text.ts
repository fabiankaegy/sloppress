import { createElement } from './create-element';
import { OBJECT_REPLACEMENT_CHARACTER } from './special-characters';
import type { RichTextValue } from './types';

/**
 * Returns the text of a value. In contrast to `getTextContent`, whose offsets
 * match those of the value, it includes the text of objects that only hold
 * text.
 *
 * @param value              The value.
 * @param value.text         The text.
 * @param value.replacements The objects in the text.
 */
export function toPlainText( {
	text,
	replacements,
}: Pick< RichTextValue, 'text' | 'replacements' > ) {
	return text.replaceAll(
		OBJECT_REPLACEMENT_CHARACTER,
		( character, index: number ) => {
			const html = replacements[ index ]?.innerHTML;
			return html && ! html.includes( '<' )
				? ( createElement( document, html ).textContent ?? '' )
				: '';
		}
	);
}
