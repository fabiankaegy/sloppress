import { Button as WCButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { Stack, SwitchControl, Text } from '@wordpress/ui';
import useBlockDisplayInformation from '../use-block-display-information';
import ChangedBlock from './changed-block';
import ContentStatePanel from './content-state-panel';
import { cleanEmptyObject } from '../../hooks/utils';
import { store as blockEditorStore } from '../../store';
import type { BlockAttributes, TreeBlock } from '../../store/types';
import { unlock } from '../../lock-unlock';
import { getStatesVisibility, setShowsInState } from './shows-in-state';
import useDesignedState from './use-designed-state';

const NOTHING: string[] = [];

const isHiddenIn = (
	attributes: BlockAttributes | undefined,
	ownerName: string,
	name: string
) => getStatesVisibility( attributes )?.[ ownerName ]?.[ name ] === false;

/**
 * The state that someone designs, and what is different in it. It is above the controls,
 * because these belong to the state then.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 */
export default function BlockStatesPanel( { clientId }: { clientId: string } ) {
	const { designed, show } = useDesignedState( clientId );
	const { getBlockAttributes } = useSelect( blockEditorStore );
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
					...( isHiddenIn( block.attributes, ownerName!, name! )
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
	if ( designed.isOfPost ) {
		return (
			<ContentStatePanel
				clientId={ clientId }
				name={ designed.name }
				label={ designed.label }
				onDone={ () => show() }
			/>
		);
	}

	const { label, isOwner } = designed;
	const hiddenIds = hidden ? hidden.split( ',' ) : NOTHING;
	const hide = ( id: string, isHiddenNow: boolean ) => {
		updateBlockAttributes(
			id,
			setShowsInState(
				getBlockAttributes( id )!,
				ownerName!,
				name!,
				isHiddenNow ? false : undefined
			)
		);
		markAsPersistent();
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
					{ isOwner
						? __(
								'Styles only change for this state. The default look stays the same.'
							)
						: sprintf(
								/* translators: %s: Name of a block type, for example "Query Loop". */
								__(
									'The state is the one of %s. You can hide this block in it.'
								),
								ownerLabel
							) }
				</Text>
			</Stack>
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
								onReset={ () => {
									const {
										[ designed.name ]: removed,
										...style
									} = getBlockAttributes( designed.ownerId )!
										.style as Record< string, unknown >;
									updateBlockAttributes( designed.ownerId, {
										style: cleanEmptyObject( style ),
									} );
									markAsPersistent();
								} }
							/>
						) }
						{ hiddenIds.map( ( id ) => (
							<ChangedBlock
								key={ id }
								clientId={ id }
								isSelected={ id === clientId }
								note={ __( 'Hidden' ) }
								onReset={ () => hide( id, false ) }
							/>
						) ) }
					</ul>
				</Stack>
			) }
		</Stack>
	);
}
