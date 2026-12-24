import { useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	callServer,
	getUndoUrl,
	inOrder,
	RequestError,
	revertChange,
	type AdminScreenState,
	type ListChange,
} from '@wordpress/routes-admin-app';
import { getActionChange, getEdit } from './post-changes';
import type { Changes, QuickEditProblem } from './quick-edit-context';
import type { ChosenPage, Item, Screen, ServerFunctions } from './types';

/**
 * Returns the functions that change posts. The list shows each change until the server has made
 * it, and is as it was before when the server says no.
 *
 * @param options
 * @param options.admin           What `useAdminScreen()` returned.
 * @param options.screen          The data of the screen.
 * @param options.items           The posts on the page.
 * @param options.showChange      Shows a change of the list.
 * @param options.shownStatus     The status of the posts in the open view, when it does not have all.
 * @param options.serverFunctions The functions from `actions.ts`.
 */
export function usePostChanges( {
	admin: { change, undo },
	screen,
	items,
	showChange,
	shownStatus,
	serverFunctions,
}: {
	admin: AdminScreenState;
	screen: Screen;
	items: Item[];
	showChange: ( change: ListChange< Item > ) => void;
	shownStatus?: string | string[];
	serverFunctions: ServerFunctions;
} ) {
	return useMemo( () => {
		const { postType, nonce } = screen;

		return {
			/**
			 * Runs an action of core.
			 *
			 * @param action  The name of the action.
			 * @param posts   The posts.
			 * @param message What to say when it is done.
			 * @param value   The new title, or the new order.
			 */
			runAction(
				action: string,
				posts: Item[],
				message: string,
				value?: string
			) {
				const ids = posts.map( ( { id } ) => id );
				change( async () => {
					const listChange = getActionChange(
						screen,
						action,
						posts,
						value
					);
					showChange( listChange );
					const { errors } = await inOrder( () =>
						callServer( () =>
							serverFunctions.runAction(
								postType,
								nonce,
								action,
								ids,
								value
							)
						)
					);
					if ( errors.length ) {
						throw new RequestError( errors.join( ' ' ) );
					}
					if ( action !== 'move-to-trash' ) {
						return message;
					}
					const url = getUndoUrl(
						`${ screen.bulkUrl }&action=untrash&doaction=undo&ids=${ ids }`
					);
					const onClick = () =>
						undo( url, () =>
							showChange(
								revertChange(
									listChange,
									items,
									// The post in the form can be on another page of the list.
									items.filter( ( { id } ) =>
										ids.includes( id )
									)
								)
							)
						);
					return {
						content: message,
						actions: [ { label: __( 'Undo' ), onClick } ],
					};
				} );
			},

			/**
			 * Saves what visitors see first.
			 *
			 * @param homepage The homepage, or null for the latest posts.
			 * @param posts    The page with the latest posts, or null for none.
			 * @return What is wrong, or undefined when it is saved.
			 */
			saveHomepage: (
				homepage: ChosenPage | null,
				posts: ChosenPage | null
			) =>
				new Promise< string | undefined >( ( resolve ) =>
					change( async () => {
						try {
							const { errors } = await inOrder( () =>
								callServer( () =>
									serverFunctions.saveHomepageSettings(
										nonce,
										homepage,
										posts
									)
								)
							);
							resolve( errors.join( ' ' ) || undefined );
							return errors.length
								? undefined
								: __( 'Homepage updated.' );
						} catch ( error ) {
							// eslint-disable-next-line no-console
							console.error( error );
							resolve(
								error instanceof RequestError
									? error.message
									: __(
											'The homepage could not be changed. Reload the page and try again.'
										)
							);
							return undefined;
						}
					} )
				),

			/**
			 * Saves what someone changed in quick edit.
			 *
			 * @param ids         The IDs of the posts.
			 * @param changes     The new values.
			 * @param statusLabel The name of the new status.
			 * @return What is wrong, or undefined when it is saved.
			 */
			saveQuickEdit: (
				ids: number[],
				changes: Changes,
				statusLabel?: string
			) =>
				new Promise< QuickEditProblem | undefined >( ( resolve ) =>
					change( async () => {
						showChange(
							getEdit(
								screen,
								items.filter( ( { id } ) =>
									ids.includes( id )
								),
								{ ...changes, statusLabel },
								shownStatus
							)
						);
						try {
							const { done, errors, fieldErrors } = await inOrder(
								() =>
									callServer( () =>
										serverFunctions.saveQuickEdit(
											postType,
											nonce,
											ids,
											changes
										)
									)
							);
							const isSaved =
								! errors.length &&
								! Object.keys( fieldErrors ).length;
							resolve(
								isSaved
									? undefined
									: {
											message: errors.join( ' ' ),
											fieldErrors,
										}
							);
							return isSaved
								? sprintf(
										/* translators: %s: Number of posts. */
										_n(
											'%s item updated.',
											'%s items updated.',
											done
										),
										String( done )
									)
								: undefined;
						} catch ( error ) {
							// eslint-disable-next-line no-console
							console.error( error );
							resolve( {
								message:
									error instanceof RequestError
										? error.message
										: __(
												'The changes could not be saved. Copy them, reload the page and try again.'
											),
							} );
							return undefined;
						}
					} )
				),
		};
	}, [
		change,
		undo,
		screen,
		items,
		showChange,
		shownStatus,
		serverFunctions,
	] );
}
