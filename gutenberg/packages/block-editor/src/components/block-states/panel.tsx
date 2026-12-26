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
import { getStatesVisibility, setShowsInState } from './shows-in-state';
import { store as blockEditorStore } from '../../store';
import { supportsSpace } from '../../store/designed-state';
import type { BlockAttributes, TreeBlock } from '../../store/types';
import { unlock } from '../../lock-unlock';
import type { Layout } from '../../layouts/types';
import useDesignedState, { getStateValue } from './use-designed-state';

const NOTHING: string[] = [];

// `false` hides a block in a state, and `true` hides it in all others.
const getShown = (
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string
) => getStatesVisibility( attributes )?.[ ownerName ]?.[ name ];

const isOnlyInOthers = (
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string
) =>
	Object.entries(
		getStatesVisibility( attributes )?.[ ownerName ] ?? {}
	).some( ( [ key, shown ] ) => shown && key !== name );

const isHiddenIn = (
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string
) => {
	const shown = getShown( attributes, ownerName, name );
	return (
		shown === false ||
		( ! shown && isOnlyInOthers( attributes, ownerName, name ) )
	);
};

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
					...( getShown( block.attributes, ownerName!, name! ) !==
						undefined ||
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
	const { isStyled, isHidden, isOnlyHere } = useSelect(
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
				isOnlyHere:
					!! ownerId &&
					!! getShown(
						getAttributes( clientId )!,
						ownerName!,
						name!
					),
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
	const setShown = ( id: string, shown?: boolean ) => {
		updateBlockAttributes(
			id,
			setShowsInState(
				getBlockAttributes( id )!,
				ownerName!,
				name!,
				shown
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
					onCheckedChange={ ( isShown ) => {
						const others = isOnlyInOthers(
							getBlockAttributes( clientId )!,
							ownerName!,
							name!
						);
						// A block that only shows in other states is hidden here without more.
						if ( isShown ) {
							setShown( clientId, others || undefined );
						} else {
							setShown( clientId, others ? undefined : false );
						}
					} }
				/>
			) }
			{ ! isOwner &&
				! isHidden &&
				! designed.isInner &&
				! name!.startsWith( '@' ) && (
					<SwitchControl
						label={ __( 'Only in this state' ) }
						checked={ isOnlyHere }
						onCheckedChange={ ( isOnly ) =>
							setShown( clientId, isOnly || undefined )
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
									setShown( id );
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
