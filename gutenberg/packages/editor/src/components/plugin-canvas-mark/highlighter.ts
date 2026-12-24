import { findInnerBlockOffset } from '../collaborators-overlay/cursor-dom-utils';
import { getDiff } from '../post-text-editor/utils';

export interface TextRange {
	start: number;
	end: number;
}

interface HighlightedText extends TextRange {
	getElement: () => HTMLElement | null;
	name: string;
}

export interface Highlighter {
	ownerDocument: Document;
	set: ( id: string, text: HighlightedText ) => void;
	delete: ( id: string ) => void;
}

/**
 * Keeps a range on its text after an edit. Text added at either end is not part
 * of it.
 *
 * @param range    The range in the old text.
 * @param oldValue The old text.
 * @param newValue The new text.
 * @return The range in the new text. It is empty when its text is gone.
 */
export function moveRange(
	range: TextRange,
	oldValue: string,
	newValue: string
): TextRange {
	const { start, end } = range;
	if ( oldValue === newValue ) {
		return range;
	}
	let moved: TextRange | undefined;
	let oldIndex = 0;
	let newIndex = 0;
	for ( const { added, removed, value } of getDiff( oldValue, newValue ) ) {
		const from = Math.max( start, oldIndex );
		const to = Math.min( end, oldIndex + value.length );
		if ( ! added && ! removed && from < to ) {
			const offset = newIndex - oldIndex;
			moved = { start: moved?.start ?? from + offset, end: to + offset };
		}
		oldIndex += added ? 0 : value.length;
		newIndex += removed ? 0 : value.length;
	}
	return moved ?? { start: 0, end: 0 };
}

/**
 * Paints text in the canvas without changing the content.
 *
 * Elements are replaced when a block moves or the canvas switches modes, so
 * everything is painted again when that happens. Nothing is observed while no
 * text is highlighted.
 *
 * @param container The element that contains the blocks.
 * @return Functions that add and remove highlighted text.
 */
export function createHighlighter( container: HTMLElement ): Highlighter {
	const { ownerDocument } = container;
	const view = ownerDocument.defaultView as
		( Window & typeof globalThis ) | null;
	const registry = view?.CSS.highlights;
	if ( ! view || ! registry ) {
		return { ownerDocument, set() {}, delete() {} };
	}

	const texts = new Map< string, HighlightedText >();
	let names = new Set< string >();
	let frame: number | undefined;

	function paint() {
		frame = undefined;
		const highlights = new Map< string, Highlight >();
		for ( const { getElement, name, start, end } of texts.values() ) {
			const element = start < end && getElement();
			if ( ! element ) {
				continue;
			}
			const from = findInnerBlockOffset( element, start, ownerDocument );
			const to = findInnerBlockOffset( element, end, ownerDocument );
			const range = ownerDocument.createRange();
			range.setStart( from.node, from.offset );
			range.setEnd( to.node, to.offset );
			if ( ! highlights.has( name ) ) {
				highlights.set( name, new view!.Highlight() );
			}
			highlights.get( name )!.add( range );
		}
		names.forEach( ( name ) => registry!.delete( name ) );
		highlights.forEach( ( highlight, name ) =>
			registry!.set( name, highlight )
		);
		names = new Set( highlights.keys() );
	}

	function schedulePaint() {
		frame ??= view!.requestAnimationFrame( paint );
	}

	const observer = new view.MutationObserver( schedulePaint );

	return {
		ownerDocument,
		set( id, text ) {
			if ( ! texts.size ) {
				observer.observe( container, {
					childList: true,
					subtree: true,
				} );
			}
			texts.set( id, text );
			schedulePaint();
		},
		delete( id ) {
			texts.delete( id );
			if ( ! texts.size ) {
				observer.disconnect();
			}
			schedulePaint();
		},
	};
}
