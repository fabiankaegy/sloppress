import { Button as WCButton, PanelBody } from '@wordpress/components';
import {
	privateApis as blocksPrivateApis,
	store as blocksStore,
} from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import type { DataRegistry } from '@wordpress/data';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { Fragment, useEffect, useRef } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { Icon, chevronLeft, chevronRight, plus } from '@wordpress/icons';
import { Stack } from '@wordpress/ui';
import BlockIcon from '../block-icon';
import BlockQuickNavigation from '../block-quick-navigation';
import { getBlockDisplayTitle } from '../block-title/use-block-display-title';
import useBlockDisplayInformation from '../use-block-display-information';
import { PatternSlotInserter } from '../inner-blocks/pattern-slot-appender';
import useAddItem from '../../hooks/use-add-item';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { BlockAttributes } from '../../store/types';
import type { ContentTabProps } from './types';

const { isContentBlock } = unlock( blocksPrivateApis );

// The block that somebody opened from the list, and the item that they came back from. It
// is not a ref, because a new pattern has no list, and no tab, until its content is there.
let opened: { clientId: string; from?: string; hadFocus?: boolean } | null =
	null;

/**
 * Names a repeated item, such as a card, by its heading or first text. The name
 * of its block often is the same for all of them.
 *
 * @param select   Registry selector accessor.
 * @param clientId Client ID of the item.
 * @return The label.
 */
function getItemLabel( select: DataRegistry[ 'select' ], clientId: string ) {
	const { getBlockAttributes, getBlockName, getClientIdsOfDescendants } =
		select( blockEditorStore );
	const { getBlockType } = select( blocksStore );
	// What a synced pattern has here is in the instance, by the name of the block.
	const overrides =
		getBlockName( clientId ) === 'core/block'
			? ( getBlockAttributes( clientId )?.content as
					Record< string, BlockAttributes > | undefined )
			: undefined;
	let firstText = '';
	for ( const id of getClientIdsOfDescendants( clientId ) ) {
		const name = getBlockName( id )!;
		const content = getBlockType( name )?.attributes?.content;
		if ( content?.type !== 'rich-text' ) {
			continue;
		}
		const attributes = getBlockAttributes( id );
		const text = stripHTML(
			String(
				overrides?.[ attributes?.metadata?.name ?? '' ]?.content ??
					attributes?.content ??
					''
			)
		).trim();
		if ( text && name === 'core/heading' ) {
			return text;
		}
		firstText ||= text;
	}
	return firstText || getBlockDisplayTitle( select, clientId );
}

function ItemButton( {
	clientId,
	onClick,
}: {
	clientId: string;
	onClick: () => void;
} ) {
	const label = useSelect(
		( select ) => getItemLabel( select, clientId ),
		[ clientId ]
	);
	const blockInformation = useBlockDisplayInformation( clientId );

	return (
		<WCButton
			__next40pxDefaultSize
			className="block-editor-block-inspector__item"
			data-item={ clientId }
			onClick={ onClick }
		>
			<BlockIcon icon={ blockInformation?.icon } />
			<span className="block-editor-block-inspector__item-label">
				{ label }
			</span>
			<Icon icon={ isRTL() ? chevronLeft : chevronRight } size={ 24 } />
		</WCButton>
	);
}

/**
 * Goes back from an item to the pattern, or to the item around it.
 *
 * @param props
 * @param props.label   Name of the item.
 * @param props.onClick Called when the button is used.
 */
function BackButton( {
	label,
	onClick,
}: {
	label: string;
	onClick: () => void;
} ) {
	return (
		<WCButton
			__next40pxDefaultSize
			className="block-editor-block-inspector__item"
			onClick={ onClick }
			aria-label={ sprintf(
				/* translators: %s: Name of an item of a pattern, such as the title of a card. */
				__( 'Back from %s' ),
				label
			) }
		>
			<Icon icon={ isRTL() ? chevronRight : chevronLeft } size={ 24 } />
			<span className="block-editor-block-inspector__item-label">
				{ label }
			</span>
		</WCButton>
	);
}

/**
 * Adds another item after the given one.
 *
 * @param props
 * @param props.clientId Client ID of the item.
 * @param props.isIcon   Whether there only is space for an icon.
 * @param props.onAdd    Called with the client ID of the new item.
 */
function AddItemButton( {
	clientId,
	isIcon,
	onAdd,
}: {
	clientId: string;
	isIcon?: boolean;
	onAdd: ( clientId: string ) => void;
} ) {
	const add = useAddItem( clientId );
	if ( ! add ) {
		return null;
	}
	const { addItem, label } = add;
	return (
		<WCButton
			__next40pxDefaultSize
			className={
				isIcon ? undefined : 'block-editor-block-inspector__item'
			}
			icon={ isIcon ? plus : undefined }
			label={ isIcon ? label : undefined }
			onClick={ async () => onAdd( await addItem() ) }
		>
			{ ! isIcon && (
				<>
					<Icon icon={ plus } size={ 24 } />
					{ label }
				</>
			) }
		</WCButton>
	);
}

/**
 * Lists what is in a slot of a synced pattern, such as the cards of a grid.
 *
 * @param props
 * @param props.clientId Client ID of the slot.
 * @param props.onOpen   Called with the client ID of the item to open.
 */
function SlotItems( {
	clientId,
	onOpen,
}: {
	clientId: string;
	onOpen: ( clientId: string ) => void;
} ) {
	const items = useSelect(
		( select ) => select( blockEditorStore ).getBlockOrder( clientId ),
		[ clientId ]
	);
	return (
		<>
			{ items.map( ( id ) => (
				<ItemButton
					key={ id }
					clientId={ id }
					onClick={ () => onOpen( id ) }
				/>
			) ) }
			<PatternSlotInserter
				clientId={ clientId }
				className="block-editor-block-inspector__item"
				onAdd={ onOpen }
			/>
		</>
	);
}

const ContentTab = ( {
	contentClientIds,
	onSwitchToListView,
	hasListViewTab,
}: ContentTabProps ) => {
	const {
		itemIds,
		lastItemIds,
		openItem,
		openItemLabel,
		selectedId,
		itemOf,
		parentOfOpenItem,
		slotIds,
		slotItem,
		slotItemLabel,
		patternOfSlotItem,
		isListOfSelected,
	} = useSelect(
		( select ) => {
			const {
				getBlockName,
				getBlockParents,
				getBlockRootClientId,
				getParentSectionBlock,
				getSelectedBlockClientId,
				getPatternSlot,
				isContentItem,
			} = unlock( select( blockEditorStore ) );
			const items: string[] = ( contentClientIds ?? [] ).filter(
				( id: string ) => isContentItem( id )
			);
			// The item that a block is in, or undefined at the top.
			const getItemOf = ( id: string ): string | undefined =>
				getBlockParents( id, true ).find( ( parent: string ) =>
					items.includes( parent )
				);
			const selected = getSelectedBlockClientId();
			const _openItem =
				selected && items.includes( selected )
					? selected
					: selected && getItemOf( selected );

			// A pattern in a slot has a list of its own, with a way back to the
			// pattern around it.
			const section =
				selected && ( getParentSectionBlock( selected ) ?? selected );
			const slot = section && getBlockRootClientId( section );
			const _slotItem =
				slot && getPatternSlot( slot ) ? section : undefined;

			return {
				selectedId: selected,
				isListOfSelected:
					!! selected &&
					!! contentClientIds?.some(
						( id: string ) =>
							id === selected ||
							getBlockParents( id ).includes( selected )
					),
				slotIds: ( contentClientIds ?? [] )
					.filter(
						( id: string ) =>
							getPatternSlot( id ) &&
							! isContentBlock( getBlockName( id ) )
					)
					.join(),
				slotItem: _slotItem,
				slotItemLabel: _slotItem && getItemLabel( select, _slotItem ),
				patternOfSlotItem: _slotItem && getParentSectionBlock( slot ),
				itemIds: items.join(),
				// One for each container that has items.
				lastItemIds: items
					.filter(
						( id, index ) =>
							! items
								.slice( index + 1 )
								.some(
									( other ) =>
										getBlockRootClientId( other ) ===
										getBlockRootClientId( id )
								)
					)
					.join(),
				openItem: _openItem || undefined,
				openItemLabel: _openItem && getItemLabel( select, _openItem ),
				parentOfOpenItem:
					_openItem &&
					( getItemOf( _openItem ) ??
						getParentSectionBlock( _openItem ) ),
				itemOf: ( contentClientIds ?? [] )
					.map( ( id: string ) => getItemOf( id ) ?? '' )
					.join(),
			};
		},
		[ contentClientIds ]
	);
	const { selectBlock } = useDispatch( blockEditorStore );

	// Moving in and out replaces the button that was pressed, so the focus
	// goes to the start of the list, or to the item that somebody came back
	// from. Not when the canvas has it by now.
	const listRef = useRef< HTMLDivElement >( null );
	useEffect( () => {
		const list = listRef.current;
		if (
			! list ||
			! isListOfSelected ||
			! opened ||
			opened.clientId !== selectedId
		) {
			return;
		}
		const { activeElement, body } = list.ownerDocument;
		// While a new pattern loads, its list can be replaced again, with the
		// button that had the focus.
		if (
			opened.hadFocus
				? activeElement === body
				: activeElement?.tagName !== 'IFRAME'
		) {
			const button =
				list.querySelector< HTMLElement >(
					`[data-item="${ opened.from }"]`
				) ?? list.querySelector( 'button' );
			button?.focus();
		}
		opened.hadFocus = true;
	}, [ selectedId, isListOfSelected, contentClientIds ] );

	if ( ! contentClientIds || contentClientIds.length === 0 ) {
		return null;
	}

	const navigate = ( clientId: string, from?: string ) => {
		opened = { clientId, from };
		// Keep the focus in the sidebar.
		selectBlock( clientId, null );
	};
	const slots = slotIds.split( ',' );
	const items = itemIds.split( ',' );
	const lastItems = lastItemIds.split( ',' );
	const parents = itemOf.split( ',' );
	const visibleClientIds = contentClientIds.filter(
		( _: string, index: number ) => parents[ index ] === ( openItem ?? '' )
	);

	return (
		<PanelBody title={ __( 'Content' ) }>
			<Stack direction="column" gap="xs" ref={ listRef }>
				{ ! openItem && slotItem && (
					<BackButton
						label={ slotItemLabel }
						onClick={ () =>
							navigate( patternOfSlotItem, slotItem )
						}
					/>
				) }
				{ openItem && (
					<Stack direction="row">
						<BackButton
							label={ openItemLabel! }
							onClick={ () =>
								navigate( parentOfOpenItem!, openItem )
							}
						/>
						<AddItemButton
							clientId={ openItem }
							isIcon
							onAdd={ navigate }
						/>
					</Stack>
				) }
				{ visibleClientIds.map( ( clientId: string ) => {
					if ( slots.includes( clientId ) ) {
						return (
							<SlotItems
								key={ clientId }
								clientId={ clientId }
								onOpen={ navigate }
							/>
						);
					}
					return items.includes( clientId ) ? (
						<Fragment key={ clientId }>
							<ItemButton
								clientId={ clientId }
								onClick={ () => navigate( clientId ) }
							/>
							{ lastItems.includes( clientId ) && (
								<AddItemButton
									clientId={ clientId }
									onAdd={ navigate }
								/>
							) }
						</Fragment>
					) : (
						<BlockQuickNavigation
							key={ clientId }
							clientIds={ [ clientId ] }
							onSwitchToListView={ onSwitchToListView }
							hasListViewTab={ hasListViewTab }
						/>
					);
				} ) }
			</Stack>
		</PanelBody>
	);
};

export default ContentTab;
