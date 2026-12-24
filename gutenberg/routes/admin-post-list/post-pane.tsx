'use client';

import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { useContext, useLayoutEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { external, moreVertical } from '@wordpress/icons';
import { AdminPanel } from '@wordpress/routes-admin-app';
import type { PostFormData } from '../admin-post-form/types';
import { usePostForm } from '../admin-post-form/use-post-form';
import { PostPaneContext, type PostPaneOptions } from './post-pane-context';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../admin-post-form/style.css';

function Form( {
	data: latest,
	options,
}: {
	data: PostFormData;
	options: PostPaneOptions;
} ) {
	// The fields have to stay the same, or the controls would lose what someone is doing.
	const [ data ] = useState( latest );
	const [ isActive, setIsActive ] = useState( false );
	const { onUnsaved, onEdit, onSaving, onDelete } = options;
	const { isOpen, canClose, onClose, panelProps } = options;
	const { heading, badge, footer, form, saved, hasChanges } = usePostForm(
		data,
		{
			change: options.change,
			showMessage: options.showMessage,
			savePost: options.savePost,
			latest: latest.saved,
			isActive,
			onSaving: ( ...args ) => onSaving( data, ...args ),
			onSaved: options.onSaved,
			onTrash: ( title ) => onDelete( data.id, title ),
		}
	);

	useLayoutEffect( () => {
		onUnsaved( hasChanges );
		return () => onUnsaved( false );
	}, [ hasChanges, onUnsaved ] );

	return (
		<AdminPanel
			title={ heading }
			badges={ badge }
			hasPadding
			isOpen={ isOpen }
			canClose={ canClose }
			onClose={ onClose }
			panelProps={ panelProps }
			actions={
				! saved.isNew && (
					<DropdownMenu
						icon={ moreVertical }
						label={ __( 'Actions' ) }
						toggleProps={ { size: 'compact' } }
					>
						{ () => (
							<MenuGroup>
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
								<MenuItem href={ data.editUrl }>
									{ __( 'Open as a page' ) }
								</MenuItem>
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
}

/**
 * The form of a post, next to a list or in a drawer over it. It is locked from when someone
 * starts to work in it, because the list shows many of them only to look at.
 *
 * @param props
 * @param props.data What `wp_admin_app_get_post_form()` returned.
 */
export function PostPane( { data }: { data: PostFormData } ) {
	const options = useContext( PostPaneContext );
	return options && <Form data={ data } options={ options } />;
}
