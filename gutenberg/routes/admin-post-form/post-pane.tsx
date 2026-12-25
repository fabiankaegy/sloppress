import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { useLayoutEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { external, moreVertical } from '@wordpress/icons';
import {
	AdminPanel,
	isInMenu,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import type { ComponentProps } from 'react';
import type { savePostForm } from './functions';
import { ListDrawer } from './list-drawer';
import type { PostFormData, SavedPost, Values } from './types';
import { usePostForm } from './use-post-form';

/** What the form of a post gets from the list that it is in. */
export interface PostPaneOptions
	extends
		Pick< AdminScreenState, 'change' | 'showMessage' >,
		Pick<
			ComponentProps< typeof AdminPanel >,
			'isOpen' | 'canClose' | 'onClose' | 'panelProps'
		> {
	onEdit: () => void;
	onSaving: (
		data: PostFormData,
		changes: Values,
		request: ReturnType< typeof savePostForm >
	) => void;
	onSaved: ( saved: SavedPost, isFirstSave: boolean ) => void;
	/** Tells whether there are changes that nobody has saved. */
	onUnsaved: ( hasChanges: boolean ) => void;
	onTrash: ( post: { id: number; title: string; status: string } ) => void;
}

export interface PostPaneProps {
	data: PostFormData;
	options: PostPaneOptions;
}

/**
 * The form of a post, next to a list or in a drawer over it. It is locked from when someone
 * starts to work in it, because the list shows many of them only to look at.
 *
 * @param props
 * @param props.data    What `wp_admin_app_get_post_form()` returned.
 * @param props.options What the list knows.
 */
export function PostPane( { data: latest, options }: PostPaneProps ) {
	// The fields have to stay the same, or the controls would lose what someone is doing.
	const [ data ] = useState( latest );
	const [ isActive, setIsActive ] = useState( false );
	const { onUnsaved, onEdit, onSaving } = options;
	const { isOpen, canClose, onClose, panelProps } = options;
	const { heading, badge, footer, form, saved, hasChanges, preview } =
		usePostForm( data, {
			change: options.change,
			showMessage: options.showMessage,
			latest: latest.saved,
			isActive,
			onSaving: ( ...args ) => onSaving( data, ...args ),
			onSaved: options.onSaved,
			onTrash: options.onTrash,
		} );

	useLayoutEffect( () => {
		onUnsaved( hasChanges );
		return () => onUnsaved( false );
	}, [ hasChanges, onUnsaved ] );

	const panel = (
		<AdminPanel
			title={ heading }
			badges={ badge }
			hasPadding
			isOpen={ isOpen }
			canClose={ canClose }
			onClose={ onClose }
			panelProps={ panelProps }
			actions={
				( ! saved.isNew || preview ) && (
					<DropdownMenu
						// A new post only has what the footer has no room for.
						className={
							saved.isNew ? 'admin-app__only-phone' : undefined
						}
						icon={ moreVertical }
						label={ __( 'Actions' ) }
						toggleProps={ { size: 'compact' } }
					>
						{ () => (
							<MenuGroup>
								{ preview &&
									isInMenu( '.admin-app__panel' ) && (
										<MenuItem onClick={ preview }>
											{ __( 'Preview' ) }
										</MenuItem>
									) }
								{ saved.link && (
									<MenuItem
										icon={ external }
										onClick={ () =>
											void window.open(
												saved.link!,
												'_blank'
											)
										}
									>
										{ data.labels.view }
									</MenuItem>
								) }
								{ ! saved.isNew && (
									<MenuItem href={ data.editUrl }>
										{ __( 'Open as a page' ) }
									</MenuItem>
								) }
							</MenuGroup>
						) }
					</DropdownMenu>
				)
			}
			footer={ footer }
		>
			<div
				onFocus={ () => {
					setIsActive( true );
					onEdit();
				} }
			>
				{ form }
			</div>
		</AdminPanel>
	);
	return canClose ? (
		<ListDrawer label={ data.labels.edit } onClose={ onClose }>
			{ panel }
		</ListDrawer>
	) : (
		panel
	);
}
