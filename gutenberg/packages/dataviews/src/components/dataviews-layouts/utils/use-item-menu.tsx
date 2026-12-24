import { useEvent } from '@wordpress/compose';
import { useRegistry } from '@wordpress/data';
import { useContext, useEffect, useRef, useState } from '@wordpress/element';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- Intentional early adoption of the new Menu, pending WordPress/gutenberg#76135.
	Menu,
} from '@wordpress/ui';
import DataViewsContext from '../../dataviews-context';
import { ActionModal, MenuItemTrigger } from '../../dataviews-item-actions';
import type { Action, ActionModal as ActionModalType } from '../../../types';
import getFooterMessage from '../../../utils/get-footer-message';
import type { ItemSelectionHandler } from './use-selection-props';

interface ActionWithItems< Item > {
	action: Action< Item >;
	items: Item[];
}

interface OpenMenu< Item > {
	count: number;
	entries: ActionWithItems< Item >[];
	anchor: { getBoundingClientRect: () => DOMRect };
	returnFocusTo: HTMLElement | null;
}

// Whether there is selected text at the place of an event.
function isOnSelectedText( { target }: Event ) {
	const selection = document.getSelection();
	return (
		selection?.type === 'Range' &&
		target instanceof Node &&
		selection.containsNode( target, true )
	);
}

/**
 * Opens the actions of an item with a right-click on it. On an item that is one of several
 * selected ones, they are for all of them.
 *
 * The menu of the browser stays on links, in fields, on selected text, and with Shift,
 * because people need it there, for example to open an item in a new tab.
 *
 * @param props
 * @param props.data      The items.
 * @param props.getItemId Returns the ID of an item.
 * @param props.actions   All actions.
 * @param props.selection The selected items, in a layout that has actions for several.
 * @return The handler for the `contextmenu` event of an item, which keeps its identity
 *         across renders, and the menu. Without an open menu, there is nothing to render.
 */
export default function useItemMenu< Item >( {
	data,
	getItemId,
	actions,
	selection = [],
}: {
	data: Item[];
	getItemId: ( item: Item ) => string;
	actions: Action< Item >[];
	selection?: string[];
} ) {
	const registry = useRegistry();
	const { allItems } = useContext( DataViewsContext );
	const [ menu, setMenu ] = useState< OpenMenu< Item > | null >( null );
	const [ modal, setModal ] = useState< {
		action: ActionModalType< Item >;
		items: Item[];
	} | null >( null );

	// Browsers on a Mac select the word below the pointer before they send the
	// `contextmenu` event, so only an earlier event knows what the user selected.
	const wasOnSelectedTextRef = useRef( false );
	useEffect( () => {
		const onMouseDown = ( event: MouseEvent ) => {
			wasOnSelectedTextRef.current = isOnSelectedText( event );
		};
		document.addEventListener( 'mousedown', onMouseDown, true );
		return () =>
			document.removeEventListener( 'mousedown', onMouseDown, true );
	}, [] );

	const onItemContextMenu: ItemSelectionHandler = useEvent( ( id, event ) => {
		const { currentTarget, target, clientX, clientY } = event;
		const item = data.find( ( current ) => getItemId( current ) === id );
		if (
			! item ||
			event.shiftKey ||
			wasOnSelectedTextRef.current ||
			! ( target instanceof Element ) ||
			// Popovers and dialogs of the item are elsewhere.
			! currentTarget.contains( target ) ||
			target.closest(
				'a[href], input, textarea, select, video, audio'
			) ||
			( target instanceof HTMLElement && target.isContentEditable )
		) {
			return;
		}

		const isForSelection = selection.length > 1 && selection.includes( id );
		const items = isForSelection
			? ( ( allItems ?? data ) as Item[] ).filter( ( current ) =>
					selection.includes( getItemId( current ) )
				)
			: [ item ];
		const entries = actions
			.filter( ( { supportsBulk } ) => ! isForSelection || supportsBulk )
			.map( ( action ) => ( {
				action,
				items: items.filter(
					( current ) =>
						! action.isEligible || action.isEligible( current )
				),
			} ) )
			.filter( ( entry ) => entry.items.length );
		if ( ! entries.length ) {
			return;
		}

		event.preventDefault();
		document.getSelection()?.removeAllRanges();
		const { activeElement } = currentTarget.ownerDocument;
		setMenu( {
			count: items.length,
			entries: [
				...entries.filter( ( { action } ) => action.isPrimary ),
				...entries.filter( ( { action } ) => ! action.isPrimary ),
			],
			anchor: {
				getBoundingClientRect: () => new DOMRect( clientX, clientY ),
			},
			returnFocusTo:
				activeElement instanceof HTMLElement &&
				currentTarget.contains( activeElement )
					? activeElement
					: currentTarget.querySelector< HTMLElement >(
							'button, input, a[href], [tabindex]'
						),
		} );
	} );

	const element = (
		<>
			{ menu && (
				<Menu.Root
					open
					onOpenChange={ ( isOpen, { reason } ) => {
						if ( isOpen ) {
							return;
						}
						if ( reason === 'item-press' ) {
							// A dialog returns the focus to what has it before.
							menu.returnFocusTo?.focus();
						}
						setMenu( null );
					} }
				>
					<Menu.Popup
						finalFocus={ () => menu.returnFocusTo }
						positioner={
							<Menu.Positioner
								anchor={ menu.anchor }
								align="start"
								sideOffset={ 0 }
							/>
						}
					>
						<Menu.Group>
							{ menu.count > 1 && (
								<Menu.GroupLabel>
									{ getFooterMessage(
										menu.count,
										data.length,
										data.length
									) }
								</Menu.GroupLabel>
							) }
							{ menu.entries.map( ( { action, items } ) => (
								<MenuItemTrigger
									key={ action.id }
									action={ action }
									items={ items }
									onClick={ () => {
										if ( 'RenderModal' in action ) {
											setModal( { action, items } );
										} else {
											void action.callback( items, {
												registry,
											} );
										}
									} }
								/>
							) ) }
						</Menu.Group>
					</Menu.Popup>
				</Menu.Root>
			) }
			{ modal && (
				<ActionModal
					{ ...modal }
					closeModal={ () => setModal( null ) }
				/>
			) }
		</>
	);
	return [ onItemContextMenu, element ] as const;
}
