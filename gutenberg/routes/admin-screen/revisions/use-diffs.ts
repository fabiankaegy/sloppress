import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { postAjaxJson } from '@wordpress/routes-admin-app';
import { getPair, getPairsAhead, type Selection } from './selection';
import type { Diff, Revisions } from './types';

/** The slider goes past many revisions on its way to another one. */
const DELAY = 120;

/**
 * Returns what is different between two revisions. The server sends the first one with the screen,
 * and those around the one that shows load ahead.
 *
 * @param tool      The revisions.
 * @param selection The revisions that show.
 * @return The difference, or undefined while it loads. Also why that did not work, and how to try again.
 */
export function useDiffs( tool: Revisions, selection: Selection ) {
	const { postId, revisions } = tool;
	const [ diffs, setDiffs ] = useState< Record< string, Diff > >( () =>
		Object.fromEntries( tool.diffs.map( ( diff ) => [ diff.id, diff ] ) )
	);
	// Why some of them are missing. One that failed to load ahead can show later.
	const [ errors, setErrors ] = useState< Record< string, string > >( {} );
	const requestedRef = useRef( new Set( Object.keys( diffs ) ) );
	const pair = getPair( revisions, selection );

	const load = useCallback(
		async ( pairs: string[] ) => {
			const requested = requestedRef.current;
			const missing = pairs.filter( ( id ) => ! requested.has( id ) );
			if ( ! missing.length ) {
				return;
			}
			missing.forEach( ( id ) => requested.add( id ) );
			const setMessage = ( message: string ) =>
				setErrors( ( old ) => ( {
					...old,
					...Object.fromEntries(
						missing.map( ( id ) => [ id, message ] )
					),
				} ) );
			setMessage( '' );
			const data = new URLSearchParams( {
				action: 'get-revision-diffs',
				post_id: String( postId ),
			} );
			missing.forEach( ( id ) => data.append( 'compare[]', id ) );
			try {
				const loaded = await postAjaxJson< Diff[] >( data );
				setDiffs( ( old ) => ( {
					...old,
					...Object.fromEntries(
						loaded.map( ( diff ) => [ diff.id, diff ] )
					),
				} ) );
			} catch ( problem ) {
				missing.forEach( ( id ) => requested.delete( id ) );
				setMessage( ( problem as Error ).message );
			}
		},
		[ postId ]
	);

	const isLoaded = !! diffs[ pair ];
	useEffect( () => {
		const timeout = setTimeout(
			() => {
				// On its own, so that it does not wait for the others.
				void load( [ pair ] );
				void load( getPairsAhead( revisions, selection ) );
			},
			isLoaded ? 0 : DELAY
		);
		return () => clearTimeout( timeout );
	}, [ load, pair, revisions, selection, isLoaded ] );

	return {
		diff: diffs[ pair ] as Diff | undefined,
		error: isLoaded ? undefined : errors[ pair ],
		retry: () => void load( [ pair ] ),
	};
}
