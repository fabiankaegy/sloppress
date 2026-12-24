import { store as blockEditorStore } from '@wordpress/block-editor';
import { useInstanceId } from '@wordpress/compose';
import { useSelect, type select as globalSelect } from '@wordpress/data';
import { useLayoutEffect, useRef } from '@wordpress/element';
import { RichTextData } from '@wordpress/rich-text';
import { store as editorStore } from '../../store';
import { resolveTargetElement } from '../collaborators-overlay/compute-selection';
import { toRecord } from '../collab-sidebar/utils/rich-text';
import { moveRange, type Highlighter, type TextRange } from './highlighter';

export type MarkRange = TextRange & { attributeKey?: string };

/**
 * Finds the first place in a block, or in the title, that has some text.
 *
 * @param select   The `select` function of the registry.
 * @param text     The text to find.
 * @param clientId The client ID of the block, or undefined for the title.
 * @return The range of the text, or undefined without that text.
 */
export function findText(
	select: typeof globalSelect,
	text: string,
	clientId?: string
): MarkRange | undefined {
	const attributes = clientId
		? select( blockEditorStore ).getBlockAttributes( clientId )
		: { content: select( editorStore ).getEditedPostAttribute( 'title' ) };
	for ( const [ attributeKey, value ] of Object.entries(
		attributes ?? {}
	) ) {
		if ( ! clientId || value instanceof RichTextData ) {
			const start = toRecord( value ).text.indexOf( text );
			if ( start !== -1 ) {
				return { attributeKey, start, end: start + text.length };
			}
		}
	}
	return undefined;
}

/**
 * Highlights the text of a mark, and keeps the highlight on it while it is
 * edited, until the plugin passes a new range.
 *
 * @param props
 * @param props.clientId      The client ID of the block, or undefined for the title.
 * @param props.highlighter   The highlighter of the canvas.
 * @param props.name          The name of the highlight, which decides its style.
 * @param props.range         The text to highlight.
 * @param props.titleSelector The selector of the title.
 */
export function useTextHighlight( {
	clientId,
	highlighter,
	name,
	range,
	titleSelector,
}: {
	clientId?: string;
	highlighter?: Highlighter;
	name: string;
	range?: MarkRange;
	titleSelector: string;
} ) {
	const id = useInstanceId( useTextHighlight, 'mark' );
	const { attributeKey = 'content', start, end } = range ?? {};
	const text = useSelect(
		( select ) => {
			if ( start === undefined ) {
				return '';
			}
			return toRecord(
				clientId
					? select( blockEditorStore ).getBlockAttributes(
							clientId
						)?.[ attributeKey ]
					: select( editorStore ).getEditedPostAttribute( 'title' )
			).text;
		},
		[ attributeKey, clientId, start ]
	);
	const currentRef = useRef< { key: string; text: string } & TextRange >(
		undefined
	);

	useLayoutEffect( () => {
		if ( ! highlighter || start === undefined || end === undefined ) {
			return;
		}
		const key = [ clientId, attributeKey, start, end ].join();
		const current = currentRef.current;
		const moved =
			current?.key === key
				? moveRange( current, current.text, text )
				: { start, end };
		currentRef.current = { key, text, ...moved };
		highlighter.set( id, {
			...moved,
			name,
			getElement: () =>
				clientId
					? resolveTargetElement( highlighter.ownerDocument, {
							localClientId: clientId,
							attributeKey,
						} as Parameters< typeof resolveTargetElement >[ 1 ] )
					: highlighter.ownerDocument.querySelector< HTMLElement >(
							titleSelector
						),
		} );
		return () => highlighter.delete( id );
	}, [
		attributeKey,
		clientId,
		end,
		highlighter,
		id,
		name,
		start,
		text,
		titleSelector,
	] );
}
