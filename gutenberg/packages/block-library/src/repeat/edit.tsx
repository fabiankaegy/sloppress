import type { BlockEditProps } from '@wordpress/blocks';
import {
	BlockControls,
	InspectorControls,
	privateApis as blockEditorPrivateApis,
	store as blockEditorStore,
	useBlockEditingMode,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
	Button as WCButton,
	Placeholder,
	RangeControl,
	ToolbarGroup,
} from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/ui';
import { grid, list, postList as icon } from '@wordpress/icons';
import { unlock } from '../lock-unlock';
import { useToolsPanelDropdownMenuProps } from '../utils/hooks';
import { getStartingBlocks } from './get-starting-blocks';
import { Item } from './item';
import { useLists } from './use-lists';
import type { ListOption, RepeatAttributes } from './types';

const { useBoundList } = unlock( blockEditorPrivateApis );

// Wide enough for a portrait and a name. The number of columns follows from it.
const GRID = { type: 'grid', minimumColumnWidth: '14rem' };

type RepeatEditProps = BlockEditProps< RepeatAttributes > & {
	context: Record< string, unknown >;
	__unstableLayoutClassNames?: string;
};

const getKey = ( { source, args }: Partial< ListOption[ 'binding' ] > = {} ) =>
	source
		? JSON.stringify( [ source, Object.entries( args ?? {} ).sort() ] )
		: '';

function ListPlaceholder( {
	lists,
	onSelect,
}: {
	lists: ListOption[];
	onSelect: ( option: ListOption ) => void;
} ) {
	return (
		<div { ...useBlockProps() }>
			<Placeholder
				icon={ icon }
				label={ __( 'List of Items' ) }
				instructions={
					lists.length
						? __( 'Choose the list to show.' )
						: __( 'There is no field with a list here.' )
				}
			>
				{ lists.map( ( option ) => (
					<WCButton
						__next40pxDefaultSize
						key={ getKey( option.binding ) }
						variant="secondary"
						onClick={ () => onSelect( option ) }
					>
						{ option.label }
					</WCButton>
				) ) }
			</Placeholder>
		</div>
	);
}

function RepeatControls( {
	attributes: { layout, maxItems, metadata },
	lists,
	onSelect,
	setAttributes,
}: Pick< RepeatEditProps, 'attributes' | 'setAttributes' > & {
	lists: ListOption[];
	onSelect: ( option?: ListOption ) => void;
} ) {
	const dropdownMenuProps = useToolsPanelDropdownMenuProps();
	const isGrid = layout?.type === 'grid';
	const currentKey = getKey( metadata?.bindings?.items );
	const items = lists.map( ( { label, binding } ) => ( {
		label,
		value: getKey( binding ),
	} ) );

	return (
		<>
			<BlockControls>
				<ToolbarGroup
					controls={ [
						{
							icon: list,
							title: _x( 'List view', 'layout of items' ),
							onClick: () =>
								setAttributes( {
									layout: { type: 'default' },
								} ),
							isActive: ! isGrid,
						},
						{
							icon: grid,
							title: _x( 'Grid view', 'layout of items' ),
							onClick: () =>
								! isGrid && setAttributes( { layout: GRID } ),
							isActive: isGrid,
						},
					] }
				/>
			</BlockControls>
			<InspectorControls>
				<ToolsPanel
					label={ __( 'Settings' ) }
					resetAll={ () => setAttributes( { maxItems: undefined } ) }
					dropdownMenuProps={ dropdownMenuProps }
				>
					<ToolsPanelItem
						label={ __( 'Field' ) }
						hasValue={ () => false }
						isShownByDefault
					>
						<SelectControl
							label={ __( 'Field' ) }
							items={ items }
							value={
								items.find(
									( { value } ) => value === currentKey
								) ?? null
							}
							onValueChange={ ( item ) =>
								item?.value !== currentKey &&
								onSelect(
									lists.find(
										( { binding } ) =>
											getKey( binding ) === item?.value
									)
								)
							}
						/>
					</ToolsPanelItem>
					<ToolsPanelItem
						label={ __( 'Max items' ) }
						hasValue={ () => !! maxItems }
						onDeselect={ () =>
							setAttributes( { maxItems: undefined } )
						}
						isShownByDefault
					>
						<RangeControl
							label={ __( 'Max items' ) }
							help={ __( '0 shows all items.' ) }
							value={ maxItems ?? 0 }
							min={ 0 }
							max={ Math.max( 20, maxItems ?? 0 ) }
							onChange={ ( value ) =>
								setAttributes( {
									maxItems: value || undefined,
								} )
							}
						/>
					</ToolsPanelItem>
				</ToolsPanel>
			</InspectorControls>
		</>
	);
}

/**
 * The inner blocks are one design for all items. They can be edited in one of
 * them, and the others show a preview.
 */
export default function RepeatEdit( {
	attributes,
	clientId,
	context,
	setAttributes,
	__unstableLayoutClassNames,
}: RepeatEditProps ) {
	const { items, maxItems, metadata } = attributes;
	const { label, fields, isEditable } = useBoundList( clientId );
	const lists = useLists( context );
	const [ activeIndex, setActiveIndex ] = useState( 0 );
	const blocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks( clientId ),
		[ clientId ]
	);
	const { getBlockEditingMode, getClientIdsOfDescendants } =
		useSelect( blockEditorStore );
	const { replaceInnerBlocks, selectBlock } = useDispatch( blockEditorStore );
	const canEditDesign = useBlockEditingMode() === 'default';
	const blockProps = useBlockProps( {
		className: __unstableLayoutClassNames,
	} );
	const setItem = useEvent( ( index: number, value: unknown ) =>
		setAttributes( {
			items: ( items as unknown[] ).map( ( item, position ) =>
				position === index ? value : item
			),
		} )
	);

	const activateItem = useEvent( ( index: number, hasKeyboard: boolean ) => {
		setActiveIndex( index );
		// The preview goes away, so the focus goes to what can be edited.
		const block =
			hasKeyboard &&
			getClientIdsOfDescendants( clientId ).find(
				( id ) => getBlockEditingMode( id ) !== 'disabled'
			);
		if ( block ) {
			selectBlock( block );
		}
	} );

	const selectList = ( option?: ListOption ) => {
		if ( ! option ) {
			return;
		}
		const isNew = ! blocks.length;
		const startingBlocks = isNew ? getStartingBlocks( option.fields ) : [];
		setAttributes( {
			metadata: {
				...metadata,
				bindings: { ...metadata?.bindings, items: option.binding },
			},
			...( startingBlocks.some(
				( { name } ) => name === 'core/image'
			) && { layout: GRID } ),
		} );
		if ( isNew ) {
			replaceInnerBlocks( clientId, startingBlocks );
		}
	};

	if ( ! fields ) {
		return <ListPlaceholder lists={ lists } onSelect={ selectList } />;
	}

	// The name of the field stands for a list that is not known here.
	const isKnown = typeof items !== 'string';
	const isEmpty = isKnown && ! ( items as unknown[] | undefined )?.length;
	let shownItems: unknown[] = [];
	if ( isKnown && ! isEmpty ) {
		shownItems = ( items as unknown[] ).slice( 0, maxItems || undefined );
	} else if ( canEditDesign ) {
		// The design can be edited without an item.
		shownItems = [ undefined ];
	}

	return (
		<>
			{ canEditDesign && (
				<RepeatControls
					attributes={ attributes }
					lists={ lists }
					onSelect={ selectList }
					setAttributes={ setAttributes }
				/>
			) }
			<ul { ...blockProps }>
				{ isEmpty && (
					<li className="wp-block-repeat__hint">
						{ sprintf(
							/* translators: %s: The name of a field, such as "Speakers". */
							__(
								'“%s” is empty. This list does not show on the site.'
							),
							label
						) }
					</li>
				) }
				{ shownItems.map( ( value, index ) => (
					<Item
						key={ index }
						blocks={ blocks }
						canActivate={ canEditDesign || isEditable }
						fields={ fields }
						index={ index }
						isActive={
							index ===
							Math.min( activeIndex, shownItems.length - 1 )
						}
						isEditable={ isEditable }
						activateItem={ activateItem }
						setItem={ setItem }
						value={ value }
					/>
				) ) }
			</ul>
		</>
	);
}
