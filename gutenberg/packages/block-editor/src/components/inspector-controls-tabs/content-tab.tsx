import { Button as WCButton, PanelBody } from '@wordpress/components';
import { store as blocksStore } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import type { DataRegistry } from '@wordpress/data';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { useEffect, useRef } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { Icon, chevronLeft, chevronRight } from '@wordpress/icons';
import { Stack } from '@wordpress/ui';
import BlockIcon from '../block-icon';
import BlockQuickNavigation from '../block-quick-navigation';
import { getBlockDisplayTitle } from '../block-title/use-block-display-title';
import useBlockDisplayInformation from '../use-block-display-information';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import type { ContentTabProps } from './types';

/**
 * Names a repeated item, such as a card, by its heading or first text.
 *
 * @param select   Registry selector accessor.
 * @param clientId Client ID of the item.
 * @return The label.
 */
function getItemLabel( select: DataRegistry[ 'select' ], clientId: string ) {
	const { getBlockAttributes, getBlockName, getClientIdsOfDescendants } =
		select( blockEditorStore );
	const customName: string | undefined =
		getBlockAttributes( clientId )?.metadata?.name;
	if ( customName ) {
		return customName;
	}

	const { getBlockType } = select( blocksStore );
	let firstText = '';
	for ( const id of getClientIdsOfDescendants( clientId ) ) {
		const name = getBlockName( id )!;
		const content = getBlockType( name )?.attributes?.content;
		if ( content?.type !== 'rich-text' ) {
			continue;
		}
		const text = stripHTML(
			String( getBlockAttributes( id )?.content ?? '' )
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

const ContentTab = ( {
	contentClientIds,
	onSwitchToListView,
	hasListViewTab,
}: ContentTabProps ) => {
	const { itemIds, openItem, openItemLabel, itemOf, parentOfOpenItem } =
		useSelect(
			( select ) => {
				const {
					getBlockParents,
					getParentSectionBlock,
					getSelectedBlockClientId,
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

				return {
					itemIds: items.join(),
					openItem: _openItem || undefined,
					openItemLabel:
						_openItem && getItemLabel( select, _openItem ),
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
	// goes to the start of the list. Not when the canvas changed the selection.
	const listRef = useRef< HTMLDivElement >( null );
	const shouldMoveFocusRef = useRef( false );
	useEffect( () => {
		if ( shouldMoveFocusRef.current ) {
			shouldMoveFocusRef.current = false;
			listRef.current?.querySelector( 'button' )?.focus();
		}
	}, [ openItem ] );

	if ( ! contentClientIds || contentClientIds.length === 0 ) {
		return null;
	}

	const navigate = ( clientId: string ) => {
		shouldMoveFocusRef.current = true;
		// Keep the focus in the sidebar.
		selectBlock( clientId, null );
	};
	const items = itemIds.split( ',' );
	const parents = itemOf.split( ',' );
	const visibleClientIds = contentClientIds.filter(
		( _: string, index: number ) => parents[ index ] === ( openItem ?? '' )
	);

	return (
		<PanelBody title={ __( 'Content' ) }>
			<Stack direction="column" gap="xs" ref={ listRef }>
				{ openItem && (
					<WCButton
						__next40pxDefaultSize
						className="block-editor-block-inspector__item"
						icon={ isRTL() ? chevronRight : chevronLeft }
						onClick={ () => navigate( parentOfOpenItem! ) }
						aria-label={ sprintf(
							/* translators: %s: Name of an item of a pattern, such as the title of a card. */
							__( 'Back from %s' ),
							openItemLabel
						) }
					>
						<span className="block-editor-block-inspector__item-label">
							{ openItemLabel }
						</span>
					</WCButton>
				) }
				{ visibleClientIds.map( ( clientId: string ) =>
					items.includes( clientId ) ? (
						<ItemButton
							key={ clientId }
							clientId={ clientId }
							onClick={ () => navigate( clientId ) }
						/>
					) : (
						<BlockQuickNavigation
							key={ clientId }
							clientIds={ [ clientId ] }
							onSwitchToListView={ onSwitchToListView }
							hasListViewTab={ hasListViewTab }
						/>
					)
				) }
			</Stack>
		</PanelBody>
	);
};

export default ContentTab;
