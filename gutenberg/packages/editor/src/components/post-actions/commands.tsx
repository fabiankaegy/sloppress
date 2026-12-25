import { useCommandLoader } from '@wordpress/commands';
import type { CommandConfig } from '@wordpress/commands';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	backup,
	copy as copyIcon,
	download,
	drafts,
	formatListNumbered,
	home,
	link as linkIcon,
	pencil,
	postList,
	published,
} from '@wordpress/icons';
import { store as editorStore } from '../../store';
import copyLink from '../../utils/copy-link';
import usePostViewTarget from '../../utils/use-post-view-target';
import useDocument from '../document-field/use-document';
import { useIsPublishButtonReplaced } from '../plugin-publish-action';
import { ActionModal, useEligibleActions, type ModalActionItem } from '.';
import type { OnActionPerformed } from './types';

// These come first. What the header has a button for follows them.
const MAIN_ACTIONS = [ 'view-post', 'rename-post' ];

/** The icons of actions of WordPress that have none in the menus. */
const ICONS: Record< string, CommandConfig[ 'icon' ] > = {
	'duplicate-pattern': copyIcon,
	'duplicate-post': copyIcon,
	'duplicate-template-part': copyIcon,
	'export-pattern': download,
	'order-pages': formatListNumbered,
	'rename-post': pencil,
	'set-as-homepage': home,
	'set-as-posts-page': postList,
	'view-post-revisions': backup,
};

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
				const { postType, postId, viewLabel, copiedLink } = useSelect(
					( select ) => {
						const {
							getCurrentPostType,
							getCurrentPostId,
							getEditedPostAttribute,
							isCurrentPostPublished,
						} = select( editorStore );
						const type = select( coreStore ).getPostType(
							getCurrentPostType()!
						);
						return {
							postType: getCurrentPostType() ?? undefined,
							postId: getCurrentPostId() ?? undefined,
							viewLabel: type?.labels?.view_item,
							copiedLink:
								type?.viewable &&
								isCurrentPostPublished() &&
								window.navigator.clipboard
									? ( getEditedPostAttribute(
											'link'
										) as string )
									: undefined,
						};
					},
					[]
				);
				const { title } = useDocument( postType, postId );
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
				const viewTarget = usePostViewTarget( postId, item?.link );
				const saveCommands = useSaveCommands( isPublishButtonReplaced );

				const commands = useMemo< CommandConfig[] >( () => {
					const getCommand = (
						action: ( typeof actions )[ number ]
					): CommandConfig => {
						const isView = action.id === 'view-post';
						return {
							// It replaces the one of the editor, which has the same name.
							name: isView
								? 'core/view-link'
								: `core/editor/action/${ action.id }`,
							label:
								typeof action.label === 'string'
									? action.label
									: action.label( [ item ] ),
							searchLabel: isView ? viewLabel : undefined,
							icon: ( action.icon ??
								ICONS[ action.id ] ) as CommandConfig[ 'icon' ],
							category: isView ? 'view' : 'command',
							callback: ( { close } ) => {
								close();
								if ( isView ) {
									// In the same tab as every other link to the post.
									window.open( item.link, viewTarget );
								} else if ( 'RenderModal' in action ) {
									setOpen( { action, items: [ item ] } );
								} else {
									action.callback( [ item ], { registry } );
								}
							},
						};
					};
					const [ view, rename ] = MAIN_ACTIONS.map( ( id ) =>
						actions
							.filter( ( action ) => action.id === id )
							.map( getCommand )
					);
					const copy: CommandConfig[] = copiedLink
						? [
								{
									name: 'core/editor/copy-link',
									label: __( 'Copy link' ),
									icon: linkIcon,
									category: 'command',
									callback: ( { close } ) => {
										close();
										void copyLink( copiedLink, registry );
									},
								},
							]
						: [];
					return [
						...view,
						...copy,
						...rename,
						...saveCommands,
						...actions
							.filter(
								( { id } ) => ! MAIN_ACTIONS.includes( id )
							)
							.map( getCommand ),
					].map( ( command ) => ( { ...command, path: title } ) );
				}, [
					actions,
					copiedLink,
					item,
					registry,
					saveCommands,
					title,
					viewLabel,
					viewTarget,
				] );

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
