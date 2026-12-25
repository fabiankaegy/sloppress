import { Popover as WCPopover, ToolbarGroup } from '@wordpress/components';
import { getRectangleFromRange } from '@wordpress/dom';
import { useLayoutEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode, RefObject } from 'react';
import NavigableToolbar from '../navigable-toolbar';

/**
 * Returns whether the pointer is not down, so that nothing appears while
 * somebody still selects text.
 *
 * @param element An element of the document with the text.
 */
export function useIsPointerUp( element: Element | null | undefined ) {
	const [ isUp, setIsUp ] = useState( true );
	useLayoutEffect( () => {
		const ownerDocument = element?.ownerDocument;
		if ( ! ownerDocument ) {
			return;
		}
		const onDown = () => setIsUp( false );
		const onUp = () => setIsUp( true );
		ownerDocument.addEventListener( 'pointerdown', onDown );
		ownerDocument.addEventListener( 'pointerup', onUp );
		ownerDocument.addEventListener( 'pointercancel', onUp );
		return () => {
			ownerDocument.removeEventListener( 'pointerdown', onDown );
			ownerDocument.removeEventListener( 'pointerup', onUp );
			ownerDocument.removeEventListener( 'pointercancel', onUp );
		};
	}, [ element ] );
	return isUp;
}

/**
 * Returns where the selected text is. It asks the page each time, because the
 * text moves when somebody scrolls.
 *
 * @param element      The block with the text.
 * @param selectionKey Changes with the selection.
 */
function useSelectionAnchor( element: Element, selectionKey: string ) {
	return useMemo( () => {
		let last: DOMRect | undefined;
		return {
			key: selectionKey,
			contextElement: element,
			getBoundingClientRect() {
				const selection =
					element.ownerDocument.defaultView?.getSelection();
				const range = selection?.rangeCount
					? selection.getRangeAt( 0 )
					: undefined;
				if ( range && element.contains( range.startContainer ) ) {
					last =
						getRectangleFromRange( range ) ??
						range.getBoundingClientRect();
				}
				return last ?? element.getBoundingClientRect();
			},
		};
	}, [ element, selectionKey ] );
}

// The height of the toolbar with the space around it.
const ROOM = 64;

/**
 * A small toolbar at the selected text. It is above the text, or below when the
 * toolbar of the block is there.
 *
 * @param props
 * @param props.element      The block with the text.
 * @param props.selectionKey Changes with the selection.
 * @param props.toolbarRef   The toolbar of the block.
 * @param props.children
 */
export default function SelectionToolbar( {
	element,
	selectionKey,
	toolbarRef,
	children,
}: {
	element: Element;
	selectionKey: string;
	toolbarRef: RefObject< HTMLElement | null >;
	children: ReactNode;
} ) {
	const anchor = useSelectionAnchor( element, selectionKey );
	const [ placement, setPlacement ] = useState< 'top' | 'bottom' >( 'top' );

	useLayoutEffect( () => {
		const toolbar = toolbarRef.current?.getBoundingClientRect();
		if ( ! toolbar ) {
			return;
		}
		const frame =
			element.ownerDocument.defaultView?.frameElement?.getBoundingClientRect();
		const top = anchor.getBoundingClientRect().top + ( frame?.top ?? 0 );
		const isCovered = toolbar.bottom > top - ROOM && toolbar.top < top;
		setPlacement( isCovered ? 'bottom' : 'top' );
	}, [ anchor, element, toolbarRef ] );

	return (
		<WCPopover
			anchor={ anchor }
			placement={ placement }
			offset={ 8 }
			focusOnMount={ false }
			animate={ false }
			resize={ false }
			variant="unstyled"
			className="block-editor-simple-block-toolbar__selection"
			__unstableSlotName="block-toolbar"
		>
			{ /* Its keys are not for the toolbar around it. */ }
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions */ }
			<div onKeyDown={ ( event ) => event.stopPropagation() }>
				<NavigableToolbar
					focusEditorOnEscape
					aria-label={ __( 'Format tools' ) }
				>
					<ToolbarGroup>{ children }</ToolbarGroup>
				</NavigableToolbar>
			</div>
		</WCPopover>
	);
}
