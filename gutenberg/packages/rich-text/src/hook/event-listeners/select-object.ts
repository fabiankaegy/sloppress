import { getActiveObject } from '../../get-active-object';
import type { RichTextField } from '../types';

export function onClick( field: RichTextField, event: Event ) {
	const target = event.target as HTMLElement;

	// If the child element has no text content, it must be an object.
	if (
		target === field.element ||
		( target.textContent && target.isContentEditable )
	) {
		return;
	}

	const { ownerDocument } = target;
	const { defaultView } = ownerDocument;
	const selection = defaultView!.getSelection()!;

	// If it's already selected, do nothing and let default behavior happen.
	// This means it's "click-through".
	if ( selection.containsNode( target ) ) {
		return;
	}

	const range = ownerDocument.createRange();
	// If the target is within a non editable element, select the non
	// editable element.
	const nodeToSelect = target.isContentEditable
		? target
		: target.closest( '[contenteditable]' );

	range.selectNode( nodeToSelect! );
	selection.removeAllRanges();
	selection.addRange( range );

	event.preventDefault();
}

/**
 * Keeps an object that is not editable selected when it is pressed again.
 * Chromium and Safari would clear the selection, and the focus may be in a
 * popover of the object.
 *
 * @param field The field.
 * @param event The mouse event.
 */
export function onMouseDown( field: RichTextField, event: Event ) {
	const target = event.target as HTMLElement;
	const selection = target.ownerDocument.defaultView!.getSelection()!;
	if (
		! target.isContentEditable &&
		field.element.isContentEditable &&
		selection.containsNode( target ) &&
		getActiveObject( field.props.current.createRecord() )
	) {
		event.preventDefault();
		field.element.focus();
	}
}

export function onFocusIn( field: RichTextField, event: FocusEvent ) {
	// When focus moves into the element and lands on a nested
	// non-editable child (e.g. fragment navigation to a footnote
	// marker), select the object. The focus source may be a link, or
	// an editing host in between (links are not mouse focusable within
	// an editable context, so the source link never receives focus
	// when the editor canvas is an editing host).
	if (
		event.relatedTarget &&
		! field.element.contains( event.relatedTarget as Node )
	) {
		onClick( field, event );
	}
}
