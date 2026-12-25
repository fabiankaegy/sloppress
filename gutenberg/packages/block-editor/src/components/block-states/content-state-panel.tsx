import { createBlock } from '@wordpress/blocks';
import { Button as WCButton } from '@wordpress/components';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Stack, SwitchControl, Text } from '@wordpress/ui';
import { cleanEmptyObject } from '../../hooks/utils';
import { store as blockEditorStore } from '../../store';
import { contentStatesKey } from '../../store/private-keys';
import {
	getContentState,
	getShowsInContentState,
	hasStylesForContentState,
	isInContentState,
	removeStylesOfContentState,
} from '../../utils/content-states';
import { unlock } from '../../lock-unlock';
import ChangedBlock from './changed-block';
import getBlocksOfPost from './get-blocks-of-post';
import { setShowsInState } from './shows-in-state';
import StateSpans from './state-spans';

/**
 * A state of the post that someone designs, such as "Sold out", and what is different in it.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 * @param props.name     Name of the state.
 * @param props.label    Its name for people.
 * @param props.onDone   Ends the state.
 */
export default function ContentStatePanel( {
	clientId,
	name,
	label,
	onDone,
}: {
	clientId: string;
	name: string;
	label: string;
	onDone: () => void;
} ) {
	const { needsText } = getContentState( name )!;
	const { changed, shows, isExample, hasText, hasStyles } = useSelect(
		( select ) => {
			const { getBlockAttributes, getSelectedPost, getSettings } = unlock(
				select( blockEditorStore )
			);
			const { postId, postType } = getSelectedPost();
			const blocks = getBlocksOfPost( select, clientId );
			const styled = blocks.filter( ( { attributes } ) =>
				hasStylesForContentState( attributes, name )
			);
			return {
				// Text, so that the result is the same as long as nothing changes.
				changed: blocks
					.filter(
						( block ) =>
							styled.includes( block ) ||
							getShowsInContentState( block.attributes, name ) !==
								undefined
					)
					.map( ( block ) => block.clientId )
					.join(),
				hasStyles: styled.length > 0,
				hasText: blocks.some(
					( { attributes } ) =>
						getShowsInContentState( attributes, name ) === true
				),
				shows: getShowsInContentState(
					getBlockAttributes( clientId ),
					name
				),
				isExample:
					!! postId &&
					!! postType &&
					name !== '-first' &&
					! isInContentState(
						name,
						getSettings()[ contentStatesKey ]?.selectStates(
							select,
							postType,
							postId
						) ?? [ name ]
					),
			};
		},
		[ clientId, name ]
	);
	const { getBlockAttributes, getBlockIndex, getBlockRootClientId } =
		useSelect( blockEditorStore );
	const { select } = useRegistry();
	const {
		insertBlock,
		updateBlockAttributes,
		__unstableMarkLastChangeAsPersistent: markAsPersistent,
	} = useDispatch( blockEditorStore );
	const setShows = ( value?: boolean ) => {
		updateBlockAttributes(
			clientId,
			setShowsInState(
				getBlockAttributes( clientId ) ?? undefined,
				'post',
				name,
				value
			)
		);
		markAsPersistent();
	};
	const reset = ( id: string ) => {
		const attributes = getBlockAttributes( id ) ?? undefined;
		updateBlockAttributes( id, {
			...setShowsInState( attributes, 'post', name, undefined ),
			style: cleanEmptyObject(
				removeStylesOfContentState(
					attributes?.style as Record< string, unknown >,
					name
				)
			),
		} );
		markAsPersistent();
	};
	const addText = () => {
		const next =
			getBlocksOfPost( select, clientId ).find( ( block ) =>
				[ 'core/post-title', 'core/heading' ].includes( block.name )
			)?.clientId ?? clientId;
		insertBlock(
			createBlock( 'core/paragraph', {
				content: label,
				...setShowsInState( undefined, 'post', name, true ),
			} ),
			getBlockIndex( next ),
			getBlockRootClientId( next ) ?? undefined
		);
	};

	// In place of a picture that is not there, a block of any kind, such as one picture for all.
	const { canReplace, aspectRatio } = useSelect(
		( select ) => {
			const attributes = getBlockAttributes( clientId );
			return {
				canReplace:
					name === '-no-image' &&
					select( blockEditorStore ).getBlockName( clientId ) ===
						'core/post-featured-image',
				aspectRatio: attributes?.aspectRatio,
			};
		},
		[ clientId, name, getBlockAttributes ]
	);
	const addPicture = () => {
		setShows( false );
		insertBlock(
			createBlock( 'core/image', {
				aspectRatio,
				scale: aspectRatio ? 'cover' : undefined,
				...setShowsInState( undefined, 'post', name, true ),
			} ),
			getBlockIndex( clientId ) + 1,
			getBlockRootClientId( clientId ) ?? undefined
		);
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
						onClick={ onDone }
					>
						{ __( 'Done' ) }
					</WCButton>
				</Stack>
				<Text
					variant="body-sm"
					className="block-editor-block-states__help"
				>
					{ isExample
						? __(
								'No post is in this state, so this one is only an example.'
							)
						: __(
								'Styles only change for this state. The default look stays the same.'
							) }
				</Text>
			</Stack>
			<Stack direction="column" gap="sm">
				<SwitchControl
					label={ __( 'Show this block' ) }
					checked={ shows !== false }
					onCheckedChange={ ( isShown ) =>
						setShows( isShown ? undefined : false )
					}
				/>
				{ shows !== false && (
					<SwitchControl
						label={ __( 'Only in this state' ) }
						checked={ shows === true }
						onCheckedChange={ ( isOnly ) =>
							setShows( isOnly || undefined )
						}
					/>
				) }
			</Stack>
			{ canReplace && (
				<div>
					<WCButton
						__next40pxDefaultSize
						variant="secondary"
						onClick={ addPicture }
					>
						{ __( 'Show another picture instead' ) }
					</WCButton>
				</div>
			) }
			{ shows !== false && (
				<StateSpans clientId={ clientId } name={ name } />
			) }
			{ needsText && hasStyles && ! hasText && (
				<Notice.Root intent="info">
					<Notice.Description>
						{ sprintf(
							/* translators: %s: Name of a state, for example "Sold out". */
							__(
								'Only the look says “%s”. Not everyone can see that, so add a text too.'
							),
							label
						) }
					</Notice.Description>
					<Notice.Actions>
						<Notice.ActionButton onClick={ addText }>
							{ __( 'Add text' ) }
						</Notice.ActionButton>
					</Notice.Actions>
				</Notice.Root>
			) }
			{ changed && (
				<Stack direction="column" gap="xs">
					<Text variant="heading-sm" render={ <h4 /> }>
						{ __( 'Different here' ) }
					</Text>
					<ul className="block-editor-block-states__blocks">
						{ changed.split( ',' ).map( ( id ) => (
							<ContentStateBlock
								key={ id }
								clientId={ id }
								name={ name }
								isSelected={ id === clientId }
								onReset={ () => reset( id ) }
							/>
						) ) }
					</ul>
				</Stack>
			) }
		</Stack>
	);
}

function ContentStateBlock( {
	name,
	...props
}: {
	clientId: string;
	name: string;
	isSelected: boolean;
	onReset: () => void;
} ) {
	const shows = useSelect(
		( select ) =>
			getShowsInContentState(
				select( blockEditorStore ).getBlockAttributes(
					props.clientId
				) ?? undefined,
				name
			),
		[ props.clientId, name ]
	);
	return (
		<ChangedBlock
			{ ...props }
			note={
				shows === undefined
					? undefined
					: shows
						? __( 'Only here' )
						: __( 'Hidden' )
			}
		/>
	);
}
