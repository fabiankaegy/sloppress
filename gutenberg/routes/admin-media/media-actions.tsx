import type { Action } from '@wordpress/dataviews';
import { useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { copy, download, link, linkOff } from '@wordpress/icons';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';
import {
	getBulkRequest,
	runListAction,
	useListActions,
} from '../admin-screen/list-actions';
import type { List, Row } from '../admin-screen/types';
import { AttachDialog } from './attach-dialog';
import { copyText } from './copy-text';

/**
 * What the user reads before files are deleted.
 *
 * @param count The number of files.
 */
export const getDeleteText = ( count: number ) =>
	sprintf(
		/* translators: %d: Number of files. */
		_n(
			'You are about to permanently delete %d file. Posts that use it will no longer show it. This cannot be undone.',
			'You are about to permanently delete %d files. Posts that use them will no longer show them. This cannot be undone.',
			count
		),
		count
	);

/**
 * Returns the actions of the media library: those of every list, with what is special
 * about files.
 *
 * @param list      The list.
 * @param admin     What `useAdminScreen()` returned.
 * @param findNonce The nonce for the search for a post.
 * @param hide      Hides files while the server removes them. It returns a function that shows them again.
 * @return The actions for `DataViews`.
 */
export function useMediaActions(
	list: List,
	admin: AdminScreenState,
	findNonce: string,
	hide: ( items: Row[] ) => () => void
): Action< Row >[] {
	const { submit, showMessage } = admin;
	const listActions = useListActions( list, submit );
	return useMemo( () => {
		/**
		 * Runs an action that takes the files out of the list.
		 *
		 * @param id    The name of the action.
		 * @param items The files.
		 */
		const remove = ( id: string, items: Row[] ) =>
			void runListAction(
				( run ) => {
					const show = hide( items );
					return submit( async ( send ) => {
						try {
							await run( send );
						} catch ( error ) {
							show();
							throw error;
						}
					} );
				},
				list,
				list.actions.find( ( action ) => action.id === id )!,
				items
			);

		const special: Record< string, Partial< Action< Row > > > = {
			copy: {
				icon: copy,
				callback: async ( [ { file } ] ) => {
					await copyText( file!.url );
					showMessage( __( 'File URL copied.' ) );
				},
			},
			download: { icon: download },
			detach: { icon: linkOff },
			trash: { callback: ( items ) => remove( 'trash', items ) },
			untrash: {
				isPrimary: true,
				callback: ( items ) => remove( 'untrash', items ),
			},
			delete: {
				RenderModal: ( { items, closeModal } ) => (
					<ActionDialog
						label={ __( 'Delete' ) }
						isDestructive
						closeModal={ closeModal }
						onConfirm={ async () => remove( 'delete', items ) }
					>
						<Text>{ getDeleteText( items.length ) }</Text>
					</ActionDialog>
				),
			},
		};

		const actions = listActions
			.filter( ( { id } ) => id !== 'attach' )
			.map(
				( action ) =>
					( { ...action, ...special[ action.id ] } ) as Action< Row >
			);
		if ( list.form && list.rows.some( ( row ) => row.actions.attach ) ) {
			const attach: Action< Row > = {
				id: 'attach',
				label: __( 'Attach to a post' ),
				icon: link,
				supportsBulk: true,
				modalSize: 'medium',
				isEligible: ( row ) => !! row.actions.attach,
				RenderModal: ( { items, closeModal } ) => (
					<AttachDialog
						nonce={ findNonce }
						closeModal={ closeModal }
						onConfirm={ ( postId ) =>
							submit( ( send ) =>
								send(
									...getBulkRequest( list, items, {
										action: 'attach',
										found_post_id: postId,
									} )
								)
							)
						}
					/>
				),
			};
			// Next to the action that does the opposite.
			const index = actions.findIndex( ( { id } ) => id === 'detach' );
			actions.splice( index < 0 ? actions.length : index, 0, attach );
		}
		return actions;
	}, [ list, listActions, submit, showMessage, findNonce, hide ] );
}
