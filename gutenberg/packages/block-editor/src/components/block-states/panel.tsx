import { Button as WCButton } from '@wordpress/components';
import {
	cloneBlock,
	createBlock,
	getBlockSupport,
	getGroupingBlockName,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { reset } from '@wordpress/icons';
import { Notice, Stack, SwitchControl, Text } from '@wordpress/ui';
import BlockIcon from '../block-icon';
import useBlockDisplayInformation from '../use-block-display-information';
import useBlockDisplayTitle from '../block-title/use-block-display-title';
import { cleanEmptyObject } from '../../hooks/utils';
import { store as blockEditorStore } from '../../store';
import { supportsSpace } from '../../store/designed-state';
import type { BlockAttributes, TreeBlock } from '../../store/types';
import { unlock } from '../../lock-unlock';
import type { Layout } from '../../layouts/types';
import useDesignedState, { getStateValue } from './use-designed-state';

const NOTHING: string[] = [];

type StatesVisibility = Record< string, Record< string, boolean > | undefined >;

const getStatesVisibility = ( attributes?: BlockAttributes ) => {
	const visibility = attributes?.metadata?.blockVisibility;
	return (
		typeof visibility === 'object'
			? ( visibility as { states?: StatesVisibility } ).states
			: undefined
	) as StatesVisibility | undefined;
};

const isHiddenIn = (
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string
) => getStatesVisibility( attributes )?.[ ownerName ]?.[ name ] === false;

// A picture in a card has styles for the space of the card. Those of a block with a layout are for
// its own space.
const hasStylesIn = (
	blockName: string,
	attributes: BlockAttributes | undefined,
	name: string
) =>
	name.startsWith( '@' ) &&
	! supportsSpace( blockName ) &&
	!! ( attributes?.style as Record< string, unknown > | undefined )?.[ name ];

/**
 * Returns the attributes of a block that hide it in a state of a block around it, or show it.
 *
 * @param attributes Attributes of the block.
 * @param ownerName  Name of the block type that has the state.
 * @param name       Name of the state.
 * @param isHidden   Whether the block does not show in the state.
 */
export function setHiddenInState(
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string,
	isHidden: boolean
) {
	const metadata = attributes?.metadata;
	const visibility = metadata?.blockVisibility;
	const states = getStatesVisibility( attributes );
	return {
		metadata: cleanEmptyObject( {
			...metadata,
			blockVisibility: {
				...( typeof visibility === 'object' && visibility ),
				states: {
					...states,
					[ ownerName ]: {
						...states?.[ ownerName ],
						[ name ]: isHidden ? false : undefined,
					},
				},
			},
		} ),
	};
}

function ChangedBlock( {
	clientId,
	isSelected,
	isHidden,
	onReset,
}: {
	clientId: string;
	isSelected: boolean;
	isHidden: boolean;
	onReset: () => void;
} ) {
	const { selectBlock, toggleBlockHighlight } =
		useDispatch( blockEditorStore );
	const title = useBlockDisplayTitle( {
		clientId,
		context: 'list-view',
	} ) as string;
	const icon = useBlockDisplayInformation( clientId )?.icon;

	return (
		<li className="block-editor-block-states__block">
			<WCButton
				size="compact"
				className="block-editor-block-states__block-title"
				aria-current={ isSelected || undefined }
				onClick={ () => selectBlock( clientId ) }
				onMouseEnter={ () => toggleBlockHighlight( clientId, true ) }
				onMouseLeave={ () => toggleBlockHighlight( clientId, false ) }
			>
				<BlockIcon icon={ icon } />
				<span>{ title }</span>
				{ isHidden && (
					<Text className="block-editor-block-states__help">
						{ __( 'Hidden' ) }
					</Text>
				) }
			</WCButton>
			<WCButton
				size="small"
				icon={ reset }
				label={ sprintf(
					/* translators: %s: Name of a block, for example "Image". */
					__( 'Reset “%s” to the default look' ),
					title
				) }
				onClick={ () => {
					toggleBlockHighlight( clientId, false );
					onReset();
				} }
			/>
		</li>
	);
}

function getHelp(
	isSpace: boolean,
	isOwner: boolean,
	ownerLabel: string,
	hasControls: boolean
) {
	if ( isOwner ) {
		return isSpace
			? __(
					'Styles only change where the block around this one has this width.'
				)
			: __(
					'Styles only change for this state. The default look stays the same.'
				);
	}
	if ( isSpace && hasControls ) {
		return sprintf(
			/* translators: %s: Name of a block type, for example "Group". */
			__(
				'Styles only change where %s has this space. You can also hide this block there.'
			),
			ownerLabel
		);
	}
	return isSpace
		? sprintf(
				/* translators: %s: Name of a block type, for example "Group". */
				__( 'You can hide this block where %s has this space.' ),
				ownerLabel
			)
		: sprintf(
				/* translators: %s: Name of a block type, for example "Query Loop". */
				__(
					'The state is the one of %s. You can hide this block in it.'
				),
				ownerLabel
			);
}

/**
 * Says that blocks next to each other have the width of all of them as their space, and offers
 * a group around one of them.
 *
 * @param props          Component props.
 * @param props.clientId The block that has the space.
 * @param props.name     Name of the size.
 */
function SpaceHint( { clientId, name }: { clientId: string; name: string } ) {
	const isNextToOthers = useSelect(
		( select ) => {
			const { getBlockAttributes, getBlockName, getBlockRootClientId } =
				select( blockEditorStore );
			const parent = getBlockRootClientId( clientId );
			if ( ! name.startsWith( '@' ) || ! parent ) {
				return false;
			}
			const layout = ( getBlockAttributes( parent )?.layout ??
				(
					getBlockSupport( getBlockName( parent )!, 'layout' ) as
						{ default?: Layout } | undefined
				 )?.default ) as Layout | undefined;
			return (
				layout?.type === 'grid' ||
				( layout?.type === 'flex' && layout.orientation !== 'vertical' )
			);
		},
		[ clientId, name ]
	);
	const registry = useRegistry();
	if ( ! isNextToOthers ) {
		return null;
	}
	const group = () => {
		const { getBlock } = registry.select( blockEditorStore );
		const { replaceBlocks, selectBlock, setSelectedBlockStyleState } =
			unlock( registry.dispatch( blockEditorStore ) );
		// A block cannot be in the one that replaces it.
		const block = cloneBlock( getBlock( clientId ) as Block );
		registry.batch( () => {
			replaceBlocks(
				clientId,
				createBlock( getGroupingBlockName()!, {}, [ block ] )
			);
			selectBlock( block.clientId );
			setSelectedBlockStyleState( block.clientId, getStateValue( name ) );
		} );
	};
	return (
		<Notice.Root intent="info">
			<Notice.Description>
				{ __(
					'This block is next to others, so its space is the width of all of them. Put it in a group to use its own width.'
				) }
			</Notice.Description>
			<Notice.Actions>
				<Notice.ActionButton onClick={ group }>
					{ __( 'Group' ) }
				</Notice.ActionButton>
			</Notice.Actions>
		</Notice.Root>
	);
}

/**
 * The state that someone designs, and what is different in it. It is above the controls,
 * because these belong to the state then.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 */
export default function BlockStatesPanel( { clientId }: { clientId: string } ) {
	const { designed, show } = useDesignedState( clientId );
	const { getBlockAttributes, getBlockName } = useSelect( blockEditorStore );
	const {
		updateBlockAttributes,
		__unstableMarkLastChangeAsPersistent: markAsPersistent,
	} = useDispatch( blockEditorStore );
	const { ownerId, ownerName, name } = designed || {};
	const hidden = useSelect(
		( select ) => {
			if ( ! ownerId ) {
				return '';
			}
			const { getBlock, getBlocks } = unlock(
				select( blockEditorStore )
			);
			const collect = ( blocks: TreeBlock[] ): string[] =>
				blocks.flatMap( ( block ) => [
					...( isHiddenIn( block.attributes, ownerName!, name! ) ||
					hasStylesIn( block.name, block.attributes, name! )
						? [ block.clientId ]
						: [] ),
					...collect( block.innerBlocks ),
				] );
			// Text, so that the result is the same as long as nothing changes.
			return getBlock( ownerId )
				? collect( getBlocks( ownerId ) ).join()
				: '';
		},
		[ ownerId, ownerName, name ]
	);
	const { isStyled, isHidden } = useSelect(
		( select ) => {
			const { getBlockAttributes: getAttributes } =
				select( blockEditorStore );
			return {
				isStyled:
					!! ownerId &&
					!! (
						getAttributes( ownerId )?.style as
							Record< string, unknown > | undefined
					 )?.[ name! ],
				isHidden:
					!! ownerId &&
					isHiddenIn( getAttributes( clientId )!, ownerName!, name! ),
			};
		},
		[ clientId, ownerId, ownerName, name ]
	);
	const ownerLabel =
		useBlockDisplayInformation( ownerId! )?.title ?? ownerName ?? '';

	if ( ! designed ) {
		return null;
	}

	const { label, isOwner } = designed;
	// A block without a layout follows the space of the block around it.
	const hasControls = ! supportsSpace( getBlockName( clientId )! );
	const hiddenIds = hidden ? hidden.split( ',' ) : NOTHING;
	const hide = ( id: string, isHiddenNow: boolean ) => {
		updateBlockAttributes(
			id,
			setHiddenInState(
				getBlockAttributes( id )!,
				ownerName!,
				name!,
				isHiddenNow
			)
		);
		markAsPersistent();
	};

	const resetStyles = ( id: string ) => {
		const { [ designed.name ]: removed, ...style } = ( getBlockAttributes(
			id
		)!.style ?? {} ) as Record< string, unknown >;
		if ( removed ) {
			updateBlockAttributes( id, { style: cleanEmptyObject( style ) } );
			markAsPersistent();
		}
	};

	return (
		<Stack
			className="block-editor-block-states__panel"
			direction="column"
			gap="lg"
			role="group"
			aria-label={ sprintf(
				/* translators: %s: Name of a state, for example "Open". */
				__( 'State: %s' ),
				label
			) }
		>
			<Stack direction="column" gap="xs">
				<Stack align="center" justify="space-between" gap="sm">
					<Text variant="heading-md" render={ <h3 /> }>
						{ sprintf(
							/* translators: %s: Name of a state, for example "Open". */
							__( 'Editing “%s”' ),
							label
						) }
					</Text>
					<WCButton
						size="compact"
						variant="secondary"
						onClick={ () => show() }
					>
						{ __( 'Done' ) }
					</WCButton>
				</Stack>
				<Text
					variant="body-sm"
					className="block-editor-block-states__help"
				>
					{ getHelp(
						name!.startsWith( '@' ),
						isOwner,
						ownerLabel,
						hasControls
					) }
				</Text>
			</Stack>
			<SpaceHint clientId={ designed.ownerId } name={ designed.name } />
			{ ! isOwner && ! designed.isInner && (
				<SwitchControl
					label={ __( 'Show this block' ) }
					checked={ ! isHidden }
					onCheckedChange={ ( isShown ) =>
						hide( clientId, ! isShown )
					}
				/>
			) }
			{ ( isStyled || hiddenIds.length > 0 ) && (
				<Stack direction="column" gap="xs">
					<Text variant="heading-sm" render={ <h4 /> }>
						{ __( 'Different here' ) }
					</Text>
					<ul className="block-editor-block-states__blocks">
						{ isStyled && (
							<ChangedBlock
								clientId={ designed.ownerId }
								isSelected={ isOwner }
								isHidden={ false }
								onReset={ () =>
									resetStyles( designed.ownerId )
								}
							/>
						) }
						{ hiddenIds.map( ( id ) => (
							<ChangedBlock
								key={ id }
								clientId={ id }
								isSelected={ id === clientId }
								isHidden={ isHiddenIn(
									getBlockAttributes( id )!,
									ownerName!,
									name!
								) }
								onReset={ () => {
									hide( id, false );
									if (
										hasStylesIn(
											getBlockName( id )!,
											getBlockAttributes( id )!,
											name!
										)
									) {
										resetStyles( id );
									}
								} }
							/>
						) ) }
					</ul>
				</Stack>
			) }
		</Stack>
	);
}
