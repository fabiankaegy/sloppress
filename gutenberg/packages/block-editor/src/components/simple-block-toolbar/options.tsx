import type { DropdownMenu } from '@wordpress/components';
import { ToolbarButton } from '@wordpress/components';
import {
	useCallback,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { DOWN } from '@wordpress/keycodes';
import type { ComponentProps } from 'react';
import BlockSettingsDropdown from '../block-settings-menu/block-settings-dropdown';
import useBlockDisplayTitle from '../block-title/use-block-display-title';
import { getOptionsGroups } from './groups';
import { readMenuItems, SearchableMenu } from './menu';
import type { Group, Item, Store } from './menu';
import type { ClientIdsProps } from './types';

const noop = () => {};

interface ParentControls {
	title: string;
	store: Store;
	entries: Item[];
}

/**
 * Renders the items of a dropdown menu, without the menu.
 *
 * @param props
 * @param props.children
 */
function MenuItems( { children }: ComponentProps< typeof DropdownMenu > ) {
	return children?.( { isOpen: true, onToggle: noop, onClose: noop } );
}

/**
 * The menu with everything that can be done with a block, except for what the
 * toolbar shows already.
 *
 * @param props
 * @param props.clientIds The selected blocks.
 * @param props.store     The controls of the toolbar.
 * @param props.entries   Those that belong to this menu.
 * @param props.parent    The controls that the block has from its parent.
 */
export default function Options( {
	clientIds,
	store,
	entries,
	parent,
}: ClientIdsProps & {
	store: Store;
	entries: Item[];
	parent: ParentControls;
} ) {
	const [ button, setButton ] = useState< HTMLButtonElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	// The items stay when the menu closes, because they can have a dialog open.
	const [ hasItems, setHasItems ] = useState( false );
	const [ settingsGroups, setSettingsGroups ] = useState< Group[] >( [] );
	const settingsRef = useRef< HTMLDivElement >( null );
	const blockTitle = useBlockDisplayTitle( { clientId: clientIds[ 0 ] } );
	const title =
		clientIds.length > 1 ? __( 'Blocks' ) : ( blockTitle ?? __( 'Block' ) );

	const open = () => {
		setHasItems( true );
		setIsOpen( true );
	};
	const close = useCallback( () => setIsOpen( false ), [] );

	useLayoutEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		store.setIsOpen( true );
		parent.store.setIsOpen( true );
		const settings = settingsRef.current!;
		const update = () => setSettingsGroups( readMenuItems( settings ) );
		update();
		// Items change, for example "Lock" to "Unlock", and some appear later.
		const observer = new window.MutationObserver( update );
		observer.observe( settings, {
			childList: true,
			subtree: true,
			characterData: true,
			attributes: true,
		} );
		return () => {
			observer.disconnect();
			store.setIsOpen( false );
			parent.store.setIsOpen( false );
		};
	}, [ isOpen, store, parent.store ] );

	const items = useMemo(
		() =>
			hasItems && (
				<BlockSettingsDropdown
					clientIds={ clientIds }
					as={ MenuItems }
				/>
			),
		[ clientIds, hasItems ]
	);

	return (
		<>
			<ToolbarButton
				ref={ setButton }
				icon={ moreVertical }
				label={ __( 'Options' ) }
				aria-haspopup="dialog"
				aria-expanded={ isOpen }
				onClick={ isOpen ? close : open }
				onKeyDown={ ( event: React.KeyboardEvent ) => {
					if ( ! isOpen && event.keyCode === DOWN ) {
						event.preventDefault();
						open();
					}
				} }
			/>
			<div ref={ settingsRef } hidden>
				{ items }
			</div>
			{ isOpen && (
				<SearchableMenu
					label={ __( 'Options' ) }
					searchLabel={ __( 'Search options' ) }
					anchor={ button }
					onClose={ close }
					groups={ getOptionsGroups( entries, settingsGroups, title, {
						id: 'parent',
						label: parent.title,
						items: parent.entries,
					} ) }
				/>
			) }
		</>
	);
}
