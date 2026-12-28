import { useEffect, useRef, useState } from '@wordpress/element';
import { callFunction } from '@wordpress/routes-admin-app';
import type { Change, ChangesData, ChangeSummary } from './types';

/**
 * Returns the sentences of the changes that show. Those of the first page come with the screen.
 *
 * @param screen The data of the screen.
 * @param shown  The changes that show.
 */
export function useSummaries( screen: ChangesData, shown: Change[] ) {
	const [ more, setMore ] = useState< Record< number, ChangeSummary > >( {} );
	const askedRef = useRef( new Set< number >() );
	const [ last, setLast ] = useState( screen );
	if ( last !== screen ) {
		// A decision can change what the others do.
		setLast( screen );
		setMore( {} );
	}
	useEffect( () => {
		askedRef.current.clear();
	}, [ screen ] );
	const missing = shown
		.filter(
			( { isWaiting, proposal } ) =>
				isWaiting && ! screen.summaries[ proposal ]
		)
		.map( ( { proposal } ) => proposal );
	const key = missing.join();
	useEffect( () => {
		const ids = missing
			.filter( ( id ) => ! askedRef.current.has( id ) )
			.slice( 0, screen.perPage );
		if ( ! ids.length ) {
			return;
		}
		ids.forEach( ( id ) => askedRef.current.add( id ) );
		callFunction< Record< number, ChangeSummary > >(
			'changes/summarize',
			ids
		)
			.then( ( answer ) =>
				setMore( ( current ) => ( { ...current, ...answer } ) )
			)
			.catch( () => {
				// The row has the title, and opening it shows everything.
			} );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- The key stands for the list.
	}, [ key, screen ] );
	return { ...more, ...screen.summaries };
}
