import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { loadData } from '@wordpress/routes-admin-app';
import type { List, Row, Screen } from './types';

/** What the list next to a form needs of the screen with all terms. */
export interface TermList {
	/** The URL of the screen, with its page, its order and its search. */
	url: string;
	file: string;
	/** The text of the button that adds a term, when the user can. */
	addLabel: string;
	list: List;
}

const STORAGE_KEY = 'wp-admin-app-terms';

/** The list of terms that someone has seen last. The one next to a form starts with it. */
let lastTerms: TermList | undefined;

const getArg = ( url: string, name: string ) =>
	new URL( url, window.location.href ).searchParams.get( name );

/**
 * Returns the ID of the term that a link opens.
 *
 * @param url The URL of the form.
 */
export const getTermId = ( url: string | null ) =>
	url ? getArg( url, 'tag_ID' ) : null;

/**
 * Remembers the list of terms. The next form can need a page load, because of the script of a plugin,
 * so the tab has it too.
 *
 * @param screen           The data of `edit-tags.php`.
 * @param screen.file
 * @param screen.htmlTitle
 * @param screen.list
 * @param screen.args
 */
export function rememberTerms( { file, htmlTitle, list, args }: Screen ) {
	if ( ! list ) {
		return undefined;
	}
	lastTerms = {
		url: `edit-tags.php?${ new URLSearchParams( args ) }`,
		file,
		addLabel: htmlTitle,
		list: {
			...list,
			// Without the actions, which have nonces.
			actions: [],
			form: null,
			rows: list.rows.map( ( row ): Row => ( {
				...row,
				cells: { posts: row.cells.posts },
				actions: {},
			} ) ),
		},
	};
	try {
		window.sessionStorage.setItem(
			STORAGE_KEY,
			JSON.stringify( lastTerms )
		);
	} catch {
		// The list loads again then.
	}
	return lastTerms;
}

/**
 * Returns the last list, when it is of the same taxonomy.
 *
 * @param url The URL of the list.
 */
function getLastTerms( url: string ) {
	let terms = lastTerms;
	if ( ! terms ) {
		try {
			terms = JSON.parse(
				window.sessionStorage.getItem( STORAGE_KEY ) ?? 'null'
			);
		} catch {
			return undefined;
		}
	}
	return terms &&
		[ 'taxonomy', 'post_type' ].every(
			( name ) => getArg( terms.url, name ) === getArg( url, name )
		)
		? terms
		: undefined;
}

/**
 * The list of the terms next to the form of one. The data is that of the screen with the list, so it has
 * the order and the names that plugins give it.
 *
 * @param screen The screen with the form.
 * @return The list, how to load another page of it, and whether that is loading.
 */
export function useTermList( screen: Screen ) {
	const { url } = screen.parent!;
	const [ terms, setTerms ] = useState( () => getLastTerms( url ) );
	const [ isLoading, setIsLoading ] = useState( ! terms );
	const urlRef = useRef( terms?.url ?? url );
	const requestRef = useRef( 0 );

	const load = useCallback( async ( listUrl: string ) => {
		urlRef.current = listUrl;
		const request = ++requestRef.current;
		// The form works without the list.
		const data = await loadData( listUrl ).catch( () => undefined );
		if ( request === requestRef.current ) {
			setIsLoading( false );
			const newTerms = data && rememberTerms( data.screen as Screen );
			if ( newTerms ) {
				setTerms( newTerms );
			}
		}
	}, [] );

	// The list can be from before a change, and saving a term can change its name and its place.
	const lastRef = useRef< Screen >( undefined );
	useEffect( () => {
		const last = lastRef.current;
		lastRef.current = screen;
		if ( ! last || last.args.tag_ID === screen.args.tag_ID ) {
			void load( urlRef.current );
		}
	}, [ screen, load ] );

	return {
		terms,
		isLoading,
		load: ( listUrl: string ) => {
			setIsLoading( true );
			void load( listUrl );
		},
	};
}
