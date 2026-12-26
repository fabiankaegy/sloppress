import { useEffect, useState } from '@wordpress/element';
import { callFunction } from '@wordpress/routes-admin-app';
import type { NewConnection } from './types';

const SECONDS_BETWEEN = 4;
const MINUTES = 10;

/**
 * Waits until the user has connected an app. It asks the server every few seconds, only while someone can see the page,
 * and not forever.
 *
 * @param lastId    The newest connection that is known already.
 * @param isWaiting Whether to wait.
 * @param onEnd     Called when it took too long.
 * @return The new connection, or null.
 */
export function useNewConnection(
	lastId: number,
	isWaiting: boolean,
	onEnd: () => void
) {
	const [ connection, setConnection ] = useState< NewConnection | null >(
		null
	);
	useEffect( () => {
		if ( ! isWaiting ) {
			return;
		}
		const end = Date.now() + MINUTES * 60_000;
		let timeout: ReturnType< typeof setTimeout >;
		let isOver = false;
		let isAsking = false;

		const ask = async () => {
			clearTimeout( timeout );
			if ( isAsking || document.hidden ) {
				return;
			}
			if ( Date.now() > end ) {
				onEnd();
				return;
			}
			isAsking = true;
			// One that does not work is not a problem: the next one can.
			const found = await callFunction< NewConnection | null >(
				'connect-app/find',
				lastId
			).catch( () => null );
			isAsking = false;
			if ( isOver ) {
				return;
			}
			if ( found ) {
				setConnection( found );
			} else {
				timeout = setTimeout( ask, SECONDS_BETWEEN * 1000 );
			}
		};
		timeout = setTimeout( ask, SECONDS_BETWEEN * 1000 );
		// Someone comes back from the login in another tab.
		document.addEventListener( 'visibilitychange', ask );
		return () => {
			isOver = true;
			clearTimeout( timeout );
			document.removeEventListener( 'visibilitychange', ask );
		};
	}, [ lastId, isWaiting, onEnd ] );
	return connection;
}
