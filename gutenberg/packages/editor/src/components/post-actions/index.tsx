import type { ReactElement } from 'react';
import { useRegistry, useSelect } from '@wordpress/data';
import { useState, useMemo } from '@wordpress/element';
import { __, sprintf, _x } from '@wordpress/i18n';
import { Button as WCButton, Modal } from '@wordpress/components';
import { moreVertical } from '@wordpress/icons';
import { store as coreStore } from '@wordpress/core-data';
import { kebabCase } from '@wordpress/kebab-case';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- Intentional early adoption of the new Menu, pending WordPress/gutenberg#76135.
	Menu,
} from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import usePostViewTarget from '../../utils/use-post-view-target';
import { usePostActions } from './actions';
import type { OnActionPerformed } from './types';

type ActionItem = ReturnType< typeof usePostActions >[ number ];
export type ModalActionItem = Extract< ActionItem, { RenderModal: unknown } >;

// The actions of core that change the post, which a locked post does not have.
const EDIT_ACTIONS = [
	'rename-post',
	'order-pages',
	'reset-post',
	'move-to-trash',
	'permanently-delete',
	'delete-post',
];

/**
 * Returns a post, and its actions that someone can use now.
 *
 * @param options
 * @param options.postType          Its type.
 * @param options.postId            Its ID.
 * @param options.onActionPerformed Runs after an action.
 */
export function useEligibleActions< Item = any >( {
	postType,
	postId,
	onActionPerformed,
}: {
	postType?: string;
	postId?: string | number;
	onActionPerformed?: OnActionPerformed< Item >;
} ) {
	const { item, permissions, isLocked } = useSelect(
		( select ) => {
			const { getEditedEntityRecord, getEntityRecordPermissions } =
				unlock( select( coreStore ) );
			return {
				item: getEditedEntityRecord( 'postType', postType!, postId! ),
				permissions: getEntityRecordPermissions(
					'postType',
					postType!,
					postId!
				),
				isLocked: select( editorStore ).isPostContentLocked(),
			};
		},
		[ postId, postType ]
	);
	const itemWithPermissions = useMemo( () => {
		return {
			...item,
			permissions,
		};
	}, [ item, permissions ] );
	const allActions = usePostActions( {
		postType: postType!,
		onActionPerformed,
	} );

	const viewTarget = usePostViewTarget( postId, item?.link );
	const actions = useMemo( () => {
		return allActions
			.filter( ( action ) => {
				return (
					! ( isLocked && EDIT_ACTIONS.includes( action.id ) ) &&
					( ! action.isEligible ||
						action.isEligible( itemWithPermissions ) )
				);
			} )
			.map( ( action ) =>
				action.id === 'view-post'
					? {
							...action,
							// In the same tab as every other link to the post.
							callback: () => {
								window.open(
									itemWithPermissions.link,
									viewTarget
								);
							},
						}
					: action
			);
	}, [ allActions, itemWithPermissions, isLocked, viewTarget ] );

	return { actions, item: itemWithPermissions };
}

export default function PostActions< Item = any >( {
	postType,
	postId,
	onActionPerformed,
	trigger = (
		<WCButton
			size="small"
			icon={ moreVertical }
			label={ __( 'Actions' ) }
			accessibleWhenDisabled
			className="editor-all-actions-button"
		/>
	),
}: {
	postType?: string;
	postId?: string | number;
	onActionPerformed?: OnActionPerformed< Item >;
	trigger?: ReactElement< Record< string, unknown > >;
} ) {
	const [ activeModalAction, setActiveModalAction ] =
		useState< ModalActionItem | null >( null );
	const { actions, item: itemWithPermissions } = useEligibleActions( {
		postType,
		postId,
		onActionPerformed,
	} );

	return { actions, item: itemWithPermissions };
}

export default function PostActions< Item = any >( {
	postType,
	postId,
	onActionPerformed,
}: {
	postType?: string;
	postId?: string | number;
	onActionPerformed?: OnActionPerformed< Item >;
} ) {
	const [ activeModalAction, setActiveModalAction ] =
		useState< ModalActionItem | null >( null );
	const { actions, item: itemWithPermissions } = useEligibleActions( {
		postType,
		postId,
		onActionPerformed,
	} );

	return (
		<>
			<Menu.Root>
				<Menu.Trigger
					disabled={ ! actions.length }
					render={ trigger }
				/>
				<Menu.Popup
					positioner={ <Menu.Positioner side="bottom" align="end" /> }
				>
					<ActionsDropdownMenuGroup
						actions={ actions }
						items={ [ itemWithPermissions ] }
						setActiveModalAction={ setActiveModalAction }
					/>
				</Menu.Popup>
			</Menu.Root>
			{ !! activeModalAction && (
				<ActionModal
					action={ activeModalAction }
					items={ [ itemWithPermissions ] }
					closeModal={ () => setActiveModalAction( null ) }
				/>
			) }
		</>
	);
}

// From now on all the functions on this file are copied as from the dataviews packages,
// The editor packages should not be using the dataviews packages directly,
// and the dataviews package should not be using the editor packages directly,
// so duplicating the code here seems like the least bad option.
// Keep menu label formatting in sync with DataViews' getActionLabel.

function DropdownMenuItemTrigger( {
	action,
	onClick,
	items,
}: {
	action: ActionItem;
	onClick: () => void;
	items: unknown[];
} ) {
	const label =
		typeof action.label === 'string' ? action.label : action.label( items );
	const menuLabel =
		'RenderModal' in action &&
		! /(?:\s*(?:[…⋯]|[.。．]{3,}(?![.。．])))+\s*$/u.test( label )
			? sprintf(
					/* translators: %s: Action label. Use the ellipsis and spacing appropriate for your language. */
					_x( '%s…', 'menu item requiring further input' ),
					label
				)
			: label;
	return (
		<Menu.Item
			onClick={ onClick }
			aria-haspopup={ 'RenderModal' in action ? 'dialog' : undefined }
		>
			<Menu.ItemLabel>{ menuLabel }</Menu.ItemLabel>
		</Menu.Item>
	);
}

export function ActionModal( {
	action,
	items,
	closeModal,
}: {
	action: ModalActionItem;
	items: unknown[];
	closeModal?: () => void;
} ) {
	const label =
		typeof action.label === 'string' ? action.label : action.label( items );
	const modalHeader =
		typeof action.modalHeader === 'function'
			? action.modalHeader( items )
			: action.modalHeader;
	return (
		<Modal
			title={ modalHeader || label }
			__experimentalHideHeader={ !! action.hideModalHeader }
			onRequestClose={ closeModal ?? ( () => {} ) }
			focusOnMount="firstContentElement"
			size="medium"
			overlayClassName={ `editor-action-modal editor-action-modal__${ kebabCase(
				action.id
			) }` }
		>
			<action.RenderModal items={ items } closeModal={ closeModal } />
		</Modal>
	);
}

function ActionsDropdownMenuGroup( {
	actions,
	items,
	setActiveModalAction,
}: {
	actions: ActionItem[];
	items: unknown[];
	setActiveModalAction: ( action: ModalActionItem ) => void;
} ) {
	const registry = useRegistry();
	return (
		<Menu.Group>
			{ actions.map( ( action ) => {
				return (
					<DropdownMenuItemTrigger
						key={ action.id }
						action={ action }
						onClick={ () => {
							if ( 'RenderModal' in action ) {
								setActiveModalAction( action );
								return;
							}
							action.callback( items, { registry } );
						} }
						items={ items }
					/>
				);
			} ) }
		</Menu.Group>
	);
}
