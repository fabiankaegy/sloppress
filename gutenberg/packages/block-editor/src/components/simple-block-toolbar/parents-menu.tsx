import { store as blocksStore } from '@wordpress/blocks';
import { ToolbarButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { chevronDownSmall } from '@wordpress/icons';
import { DOWN } from '@wordpress/keycodes';
import BlockIcon from '../block-icon';
import { getBlockDisplayTitle } from '../block-title/use-block-display-title';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import { SearchableMenu } from './menu';
import { getOwnName } from './utils';

function Menu( {
	clientId,
	anchor,
	onClose,
}: {
	clientId: string;
	anchor: HTMLElement | null;
	onClose: () => void;
} ) {
	const { selectBlock, toggleBlockHighlight } =
		useDispatch( blockEditorStore );
	const parentIds: string[] = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getEnabledBlockParents(
				clientId,
				true
			),
		[ clientId ]
	);
	const parents = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockName } =
				select( blockEditorStore );
			const { getActiveBlockVariation, getBlockType } =
				select( blocksStore );
			// From the outside to the inside.
			return [ ...parentIds ].reverse().map( ( id ) => {
				const name = getBlockName( id )!;
				const attributes = getBlockAttributes( id )!;
				return {
					id,
					label:
						getOwnName( attributes ) ??
						getBlockDisplayTitle( select, id ) ??
						name,
					icon:
						getActiveBlockVariation( name, attributes )?.icon ??
						getBlockType( name )?.icon,
				};
			} );
		},
		[ parentIds ]
	);

	// The button of the parent turns the outline off a moment after the pointer
	// has left it, so the outline has to follow the item, and not only once.
	const [ pointedId, setPointedId ] = useState< string >();
	const isOutlined = useSelect(
		( select ) =>
			!! pointedId &&
			select( blockEditorStore ).isBlockHighlighted( pointedId ),
		[ pointedId ]
	);
	useEffect( () => {
		if ( pointedId && ! isOutlined ) {
			toggleBlockHighlight( pointedId, true );
		}
	}, [ pointedId, isOutlined, toggleBlockHighlight ] );
	useEffect( () => {
		if ( ! pointedId ) {
			return;
		}
		return () => {
			toggleBlockHighlight( pointedId, false );
		};
	}, [ pointedId, toggleBlockHighlight ] );

	const groups = useMemo(
		() => [
			{
				id: 'parents',
				items: parents.map( ( { id, label, icon }, depth ) => ( {
					id,
					label,
					depth,
					icon: <BlockIcon icon={ icon } />,
					onHighlight: ( isPointedAt: boolean ) =>
						setPointedId( ( current ) => {
							if ( isPointedAt ) {
								return id;
							}
							return current === id ? undefined : current;
						} ),
					onSelect: () => selectBlock( id ),
				} ) ),
			},
		],
		[ parents, selectBlock ]
	);

	return (
		<SearchableMenu
			label={ __( 'Parent blocks' ) }
			anchor={ anchor }
			onClose={ onClose }
			groups={ groups }
			hasIcons
		/>
	);
}

/**
 * A button next to the one of the parent, with a menu of everything that the
 * block is inside of. It shows on the page what an item stands for.
 *
 * @param props
 * @param props.clientId The selected block.
 */
export default function ParentsMenu( { clientId }: { clientId: string } ) {
	const [ button, setButton ] = useState< HTMLButtonElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const close = useCallback( () => setIsOpen( false ), [] );
	return (
		<>
			<ToolbarButton
				ref={ setButton }
				className="block-editor-simple-block-toolbar__parents"
				icon={ chevronDownSmall }
				label={ __( 'All parent blocks' ) }
				aria-haspopup="menu"
				aria-expanded={ isOpen }
				onClick={ () => setIsOpen( ! isOpen ) }
				onKeyDown={ ( event: React.KeyboardEvent ) => {
					if ( ! isOpen && event.keyCode === DOWN ) {
						event.preventDefault();
						setIsOpen( true );
					}
				} }
			/>
			{ isOpen && (
				// The button of the parent outlines the parent for the pointer,
				// which would replace the outline of the item.
				<div onMouseMove={ ( event ) => event.stopPropagation() }>
					<Menu
						clientId={ clientId }
						anchor={ button }
						onClose={ close }
					/>
				</div>
			) }
		</>
	);
}
