import { speak } from '@wordpress/a11y';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	checkAnswer,
	fetchAdmin,
	refreshScreen,
	RequestError,
	trackChange,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { installUpdate, UpdateCanceled } from '../updates';
import type { FormField, Update, UpdateList, UpdateType } from './types';

/** How far an update is. The one that did not work has the reason. */
export type UpdateState = 'waiting' | 'running' | 'done' | { error: string };

export type UpdateStates = Record< string, UpdateState >;

/** The updates that run, and which of them does right now. */
export interface Run {
	type: UpdateType;
	current: number;
	total: number;
}

const ACTIONS: Record< string, string > = {
	plugins: 'update-plugin',
	themes: 'update-theme',
};

/**
 * Returns the message for the updates that worked.
 *
 * @param type  What was updated.
 * @param names Their names.
 */
function getMessage( type: UpdateType, names: string[] ) {
	const count = names.length;
	if ( count === 1 && type !== 'translations' ) {
		/* translators: %s: The name of a plugin. */
		return sprintf( __( 'Updated %s.' ), names[ 0 ] );
	}
	switch ( type ) {
		case 'plugins':
			return sprintf(
				/* translators: %d: Number of plugins. */
				_n( 'Updated %d plugin.', 'Updated %d plugins.', count ),
				count
			);
		case 'themes':
			return sprintf(
				/* translators: %d: Number of themes. */
				_n( 'Updated %d theme.', 'Updated %d themes.', count ),
				count
			);
		case 'translations':
			return sprintf(
				/* translators: %d: Number of translations. */
				_n(
					'Updated %d translation.',
					'Updated %d translations.',
					count
				),
				count
			);
	}
}

/**
 * Reads the page that WordPress answers with when it updated translations.
 *
 * @param  text The HTML.
 * @throws {RequestError} When the update did not work.
 */
export function checkTranslationAnswer( text: string ) {
	const page = new DOMParser().parseFromString( text, 'text/html' );
	if ( page.querySelector( '#request-filesystem-credentials-form' ) ) {
		throw new RequestError(
			__(
				'The server could not change the files with these credentials.'
			)
		);
	}
	const problems = Array.from(
		page.querySelectorAll( '.lp-error, .wp-die-message' ),
		( { textContent } ) => textContent?.trim()
	).filter( Boolean );
	if ( problems.length ) {
		throw new RequestError( problems.join( ' ' ) );
	}
	if ( page.querySelector( '#loginform' ) ) {
		throw new RequestError(
			__( 'You are logged out. Log in and try again.' )
		);
	}
}

/**
 * Sends the form for translations.
 *
 * @param list     The updates.
 * @param ids      The translations that the request is about. The others stay as they are.
 * @param selected Whether to update them. Otherwise, they stay available until someone selects them.
 */
async function postTranslations(
	list: UpdateList,
	ids: string[],
	selected: boolean
) {
	const response = await fetchAdmin( list.url, {
		method: 'POST',
		body: new URLSearchParams( [
			...list.fields,
			...ids.map( ( id ): FormField => [ 'translations[]', id ] ),
			...( selected
				? ids.map( ( id ): FormField => [ 'checked[]', id ] )
				: [] ),
		] ),
	} );
	const text = await response.text();
	checkTranslationAnswer( text );
	checkAnswer( response.status, text );
}

/**
 * Runs updates one after another. When one does not work, the others go on.
 *
 * @param admin             What `useAdminScreen()` returned.
 * @param admin.submit
 * @param admin.showMessage
 */
export function useUpdates( { submit, showMessage }: AdminScreenState ) {
	const [ states, setStates ] = useState< UpdateStates >( {} );
	const [ run, setRun ] = useState< Run | null >( null );
	const isRunning = !! run;
	useEffect( () => {
		if ( ! isRunning ) {
			return undefined;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ isRunning ] );

	const update = async (
		type: UpdateType,
		list: UpdateList,
		items: Update[]
	) => {
		const set = ( id: string, state: UpdateState ) =>
			setStates( ( all ) => ( { ...all, [ id ]: state } ) );
		// What did not work before in the other lists stays.
		setStates( ( all ) => ( {
			...all,
			...Object.fromEntries(
				items.map( ( { id } ) => [ id, 'waiting' ] )
			),
		} ) );
		const done: string[] = [];
		let isCanceled = false;
		const failed: UpdateStates = {};
		for ( const [ index, item ] of items.entries() ) {
			setRun( { type, current: index + 1, total: items.length } );
			set( item.id, 'running' );
			speak(
				sprintf(
					/* translators: 1: Name of a plugin or a theme. 2: Its number. 3: Number of all updates. */
					__( 'Updating %1$s, %2$d of %3$d.' ),
					item.name,
					index + 1,
					items.length
				)
			);
			try {
				const request =
					type === 'translations'
						? postTranslations( list, [ item.id ], true )
						: installUpdate( ACTIONS[ type ], item );
				trackChange( request );
				await request;
				set( item.id, 'done' );
				done.push( item.name );
			} catch ( error ) {
				if ( error instanceof UpdateCanceled ) {
					isCanceled = true;
					speak( error.message );
					break;
				}
				if ( ! ( error instanceof RequestError ) ) {
					// eslint-disable-next-line no-console
					console.error( error );
				}
				const { message } = error as Error;
				failed[ item.id ] = { error: message };
				set( item.id, failed[ item.id ] );
				speak( `${ item.name }: ${ message }`, 'assertive' );
			}
		}
		if ( type === 'translations' && ! isCanceled ) {
			const others = list.items
				.map( ( { id } ) => id )
				.filter( ( id ) => ! items.some( ( item ) => item.id === id ) );
			if ( others.length ) {
				// The screen shows what the server knows about them.
				await postTranslations( list, others, false ).catch( () => {} );
			}
		}
		if ( done.length ) {
			await submit( ( send ) => send( window.location.href ) );
			showMessage( getMessage( type, done ) );
		} else if ( ! isCanceled ) {
			// Some fail after the files have changed.
			refreshScreen();
		}
		setStates( ( all ) => {
			const others = { ...all };
			items.forEach( ( { id } ) => delete others[ id ] );
			return { ...others, ...failed };
		} );
		setRun( null );
	};

	return { states, run, update };
}

/**
 * Leaves translations for later, when none is selected.
 *
 * @param list         The updates.
 * @param admin        What `useAdminScreen()` returned.
 * @param admin.submit
 */
export const deferTranslations = (
	list: UpdateList,
	{ submit }: AdminScreenState
) =>
	submit( ( send ) =>
		send( list.url, {
			method: 'POST',
			body: new URLSearchParams( [
				...list.fields,
				...list.items.map( ( { id } ): FormField => [
					'translations[]',
					id,
				] ),
			] ),
		} )
	);
