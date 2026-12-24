import { startTransition, useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	callServer,
	getUndoUrl,
	inOrder,
	RequestError,
	revertChange,
	runInSteps,
	STEP,
	type AdminScreenState,
	type ListChange,
} from '@wordpress/routes-admin-app';
import { getActionChange, getEdit } from './post-changes';
import type { Changes, QuickEditProblem } from './quick-edit-context';
import type { ChosenPage, Item, Screen, ServerFunctions } from './types';

/**
 * Fails when the server could not change all posts.
 *
 * @param errors The reasons.
 * @param done   How many it changed.
 * @param total  How many it should have changed.
 */
function throwErrors( errors: string[], done: number, total: number ) {
	if ( errors.length ) {
		throw new RequestError(
			[
				done > 0 &&
					sprintf(
						/* translators: 1: Number of items that changed. 2: Number of all items. */
						__( 'Only %1$s of %2$s items changed.' ),
						done.toLocaleString(),
						total.toLocaleString()
					),
				...errors,
			]
				.filter( Boolean )
				.join( ' ' )
		);
	}
}

/**
 * Returns the functions that change posts. The list shows each change until the server has made
 * it, and is as it was before when the server says no.
 *
 * @param options
 * @param options.admin           What `useAdminScreen()` returned.
 * @param options.screen          The data of the screen.
 * @param options.items           The posts on the page.
 * @param options.showChange      Shows a change of the list.
 * @param options.setLongChange   Shows one that takes long, until it gets null.
 * @param options.shownStatus     The status of the posts in the open view, when it does not have all.
 * @param options.serverFunctions The functions from `actions.ts`.
 */
export function usePostChanges( {
	admin: { change, changeInBackground, undo },
	screen,
	items,
	showChange,
	setLongChange,
	shownStatus,
	serverFunctions,
}: {
	admin: AdminScreenState;
	screen: Screen;
	items: Item[];
	showChange: ( change: ListChange< Item > ) => void;
	setLongChange: ( change: ListChange< Item > | null ) => void;
	shownStatus?: string | string[];
	serverFunctions: ServerFunctions;
} ) {
	return useMemo( () => {
		const { postType, nonce } = screen;

		/**
		 * Changes posts, and shows it until the server has done it.
		 *
		 * @param count      How many posts.
		 * @param listChange What changes in the list.
		 * @param run        Sends the change. It can return a message.
		 */
		const show = (
			count: number,
			listChange: ListChange< Item >,
			run: Parameters< typeof change >[ 0 ]
		) => {
			if ( count <= STEP ) {
				change( () => {
					showChange( listChange );
					return run();
				} );
				return;
			}
			setLongChange( listChange );
			changeInBackground( run, () =>
				// Together with the new list, which comes in a transition too.
				startTransition( () => setLongChange( null ) )
			);
		};

		/**
		 * Takes posts out of the trash, with the status that they had.
		 *
		 * @param ids Their IDs.
		 */
		const undoInSteps = ( ids: number[] ) =>
			changeInBackground( async () => {
				const { done, errors } = await runInSteps( ids, ( someIds ) =>
					serverFunctions.runAction(
						postType,
						nonce,
						'restore',
						someIds,
						'undo',
						true
					)
				);
				throwErrors( errors, done, ids.length );
				return sprintf(
					/* translators: %s: Number of posts. */
					_n(
						'%s item restored from the trash.',
						'%s items restored from the trash.',
						done
					),
					done.toLocaleString()
				);
			} );

		return {
			/**
			 * Runs an action of core.
			 *
			 * @param action     The name of the action.
			 * @param posts      The posts.
			 * @param getMessage Returns what to say when it is done, for the posts that changed.
			 * @param value      The new title, or the new order.
			 */
			runAction(
				action: string,
				posts: Item[],
				getMessage: ( posts: Item[] ) => string,
				value?: string
			) {
				const ids = posts.map( ( { id } ) => id );
				const listChange = getActionChange(
					screen,
					action,
					posts,
					value,
					items
				);
				show( ids.length, listChange, async () => {
					const {
						done,
						errors,
						ids: sentIds,
					} = await runInSteps( ids, ( someIds, hasSteps ) =>
						serverFunctions.runAction(
							postType,
							nonce,
							action,
							someIds,
							value,
							hasSteps
						)
					);
					throwErrors( errors, done, ids.length );
					const message = getMessage(
						posts.slice( 0, sentIds.length )
					);
					if ( action !== 'move-to-trash' ) {
						return message;
					}
					// WordPress has the IDs in the URL, and a server may refuse a long one.
					if ( sentIds.length > STEP ) {
						return {
							content: message,
							actions: [
								{
									label: __( 'Undo' ),
									onClick: () => undoInSteps( sentIds ),
								},
							],
						};
					}
					const url = getUndoUrl(
						`${ screen.bulkUrl }&action=untrash&doaction=undo&ids=${ sentIds }`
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
				new Promise< QuickEditProblem | undefined >( ( resolve ) => {
					const listChange = getEdit(
						screen,
						items.filter( ( { id } ) => ids.includes( id ) ),
						{ ...changes, statusLabel },
						shownStatus
					);
					show( ids.length, listChange, async () => {
						try {
							const { done, errors, fieldErrors } =
								await runInSteps( ids, ( someIds, hasSteps ) =>
									serverFunctions.saveQuickEdit(
										postType,
										nonce,
										someIds,
										changes,
										hasSteps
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
										done.toLocaleString()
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
					} );
				} ),
		};
	}, [
		change,
		changeInBackground,
		undo,
		screen,
		items,
		showChange,
		setLongChange,
		shownStatus,
		serverFunctions,
	] );
}
