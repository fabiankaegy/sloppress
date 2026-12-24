import { useCommandLoader } from '@wordpress/commands';
import type { CommandConfig } from '@wordpress/commands';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { drafts, pencil, published } from '@wordpress/icons';
import { store as editorStore } from '../../store';
import { useIsPublishButtonReplaced } from '../plugin-publish-action';
import { ActionModal, useEligibleActions, type ModalActionItem } from '.';
import type { OnActionPerformed } from './types';

// The palette has a command for these already.
const KNOWN_ACTIONS = [ 'view-post' ];

interface OpenAction {
	action: ModalActionItem;
	items: unknown[];
}

/**
 * Returns the commands that save and publish the post, for what the header has buttons for.
 *
 * @param isPublishButtonReplaced Whether a plugin has its own button for that.
 */
function useSaveCommands( isPublishButtonReplaced: boolean ): CommandConfig[] {
	const { canSave, canPublish, isPublished } = useSelect( ( select ) => {
		const store = select( editorStore );
		const isLocked =
			store.isPostContentLocked() ||
			store.isPostSavingLocked() ||
			store.isSavingPost() ||
			store.isSavingNonPostEntityChanges();
		const _isPublished = store.isCurrentPostPublished();
		return {
			isPublished: _isPublished,
			canSave:
				! isLocked &&
				store.isEditedPostDirty() &&
				store.isEditedPostSaveable(),
			canPublish:
				! isLocked &&
				! _isPublished &&
				! store.hasNonPostEntityChanges() &&
				store.isEditedPostSaveable() &&
				store.isEditedPostPublishable() &&
				!! store.getCurrentPost()?._links?.[ 'wp:action-publish' ],
		};
	}, [] );
	const { savePost, openPublishSidebar } = useDispatch( editorStore );

	return useMemo( () => {
		const commands: CommandConfig[] = [];
		if ( canPublish && ! isPublishButtonReplaced ) {
			commands.push( {
				name: 'core/editor/publish',
				label: __( 'Publish…' ),
				icon: published,
				category: 'command',
				callback: ( { close } ) => {
					close();
					openPublishSidebar();
				},
			} );
		}
		if ( canSave ) {
			commands.push( {
				name: 'core/editor/save',
				label: isPublished ? __( 'Save' ) : __( 'Save draft' ),
				icon: drafts,
				category: 'command',
				callback: ( { close } ) => {
					close();
					savePost();
				},
			} );
		}
		return commands;
	}, [
		canPublish,
		canSave,
		isPublished,
		isPublishButtonReplaced,
		openPublishSidebar,
		savePost,
	] );
}

/**
 * Adds the actions of the post that is open to the command palette.
 *
 * @param props
 * @param props.onActionPerformed Runs after an action.
 * @return The dialog of an action that asks something first.
 */
export default function PostActionCommands( {
	onActionPerformed,
}: {
	onActionPerformed?: OnActionPerformed;
} ) {
	const [ open, setOpen ] = useState< OpenAction | null >( null );
	const isPublishButtonReplaced = useIsPublishButtonReplaced();

	// The hook runs in the palette, so the actions only load when it opens.
	const hook = useMemo(
		() =>
			function usePostActionCommands() {
				const registry = useRegistry();
				const { postType, postId, title } = useSelect( ( select ) => {
					const {
						getCurrentPostType,
						getCurrentPostId,
						getEditedPostAttribute,
					} = select( editorStore );
					return {
						postType: getCurrentPostType() ?? undefined,
						postId: getCurrentPostId() ?? undefined,
						title: getEditedPostAttribute( 'title' ),
					};
				}, [] );
				const isReady = useSelect(
					( select ) =>
						!! postType &&
						!! select( coreStore ).getPostType( postType ),
					[ postType ]
				);
				const { actions, item } = useEligibleActions( {
					postType,
					postId,
					onActionPerformed,
				} );
				const saveCommands = useSaveCommands( isPublishButtonReplaced );

				const commands = useMemo< CommandConfig[] >( () => {
					const path =
						typeof title === 'string'
							? decodeEntities( title )
							: undefined;
					return [
						...saveCommands,
						...actions
							.filter(
								( { id } ) => ! KNOWN_ACTIONS.includes( id )
							)
							.map( ( action ): CommandConfig => ( {
								name: `core/editor/action/${ action.id }`,
								label:
									typeof action.label === 'string'
										? action.label
										: action.label( [ item ] ),
								icon: ( action.icon ??
									pencil ) as CommandConfig[ 'icon' ],
								category: 'command',
								callback: ( { close } ) => {
									close();
									if ( 'RenderModal' in action ) {
										setOpen( { action, items: [ item ] } );
									} else {
										action.callback( [ item ], {
											registry,
										} );
									}
								},
							} ) ),
					].map( ( command ) => ( { ...command, path } ) );
				}, [ actions, item, registry, saveCommands, title ] );

				return { commands, isLoading: ! isReady };
			},
		[ onActionPerformed, isPublishButtonReplaced ]
	);
	useCommandLoader( {
		name: 'core/editor/post-actions',
		context: 'entity-edit',
		hook,
	} );

	return (
		open && <ActionModal { ...open } closeModal={ () => setOpen( null ) } />
	);
}
