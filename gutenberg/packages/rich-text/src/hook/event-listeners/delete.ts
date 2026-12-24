import { getFormatType } from '../../get-format-type';
import { remove } from '../../remove';
import type { RichTextField } from '../types';

export function onBeforeInput( field: RichTextField, event: InputEvent ) {
	if (
		event.defaultPrevented ||
		! event.inputType.startsWith( 'deleteContent' )
	) {
		return;
	}

	const { createRecord, handleChange } = field.props.current;
	const currentValue = createRecord();
	const { start, end, text, replacements } = currentValue;

	// Delete all content ourselves. In WebKit, deleting all content of a
	// `position: relative` element inside a larger editing host removes
	// the element itself (https://bugs.webkit.org/show_bug.cgi?id=186377).
	if ( start === 0 && end !== 0 && end === text.length ) {
		handleChange( remove( currentValue ) );
		event.preventDefault();
		return;
	}

	// Delete an object that is not editable ourselves. At the end of the field,
	// the browser would only delete the padding that `toTree` adds after it.
	const objectBefore =
		start && start === end ? replacements[ start - 1 ] : undefined;
	if (
		event.inputType === 'deleteContentBackward' &&
		objectBefore &&
		getFormatType( objectBefore.type )?.contentEditable === false
	) {
		handleChange( remove( currentValue, start! - 1, start ) );
		event.preventDefault();
	}
}
