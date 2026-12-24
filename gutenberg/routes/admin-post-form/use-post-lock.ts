import { useEffect, useState } from '@wordpress/element';
import { addAction, removeAction } from '@wordpress/hooks';
import { lockPost } from './actions';
import type { PostEditor, PostFormData, SavedPost } from './types';

/** What the heartbeat of WordPress answers. */
interface LockHeartbeat {
	'wp-refresh-post-lock'?: {
		new_lock?: string;
		lock_error?: { name: string };
	};
}

/**
 * Lets others edit the post again.
 *
 * @param data The form.
 * @param lock The lock.
 */
function unlock( data: PostFormData, lock: string ) {
	const body = new window.FormData();
	body.append( 'action', 'wp-remove-post-lock' );
	body.append( '_wpnonce', data.unlockNonce );
	body.append( 'post_ID', String( data.id ) );
	body.append( 'active_post_lock', lock );
	window.navigator.sendBeacon(
		( window as unknown as { ajaxurl: string } ).ajaxurl,
		body
	);
}

/**
 * Locks the post while its form is open, and notices when someone takes over.
 *
 * @param data   The form.
 * @param onLoad Gets what is saved after taking over.
 * @return Who else is editing the post, a function to say so, and one to take over.
 */
export function usePostLock(
	data: PostFormData,
	onLoad: ( saved: SavedPost ) => void
) {
	const { postType, nonce, id } = data;
	const [ lockedBy, setLockedBy ] = useState< PostEditor | null >(
		data.lockedBy
	);
	const isLocked = !! lockedBy;

	useEffect( () => {
		if ( isLocked ) {
			return;
		}
		let isOpen = true;
		let lock = '';
		const release = () => {
			if ( lock ) {
				unlock( data, lock );
				lock = '';
			}
		};
		lockPost( postType, nonce, id )
			.then( ( result ) => {
				lock = result.lock ?? '';
				if ( ! isOpen ) {
					release();
				} else if ( result.lockedBy ) {
					setLockedBy( result.lockedBy );
				}
			} )
			// Saving checks the lock as well.
			.catch( () => {} );

		const name = `core/admin-post-form/${ id }`;
		addAction(
			'heartbeat.send',
			name,
			( request: Record< string, unknown > ) => {
				request[ 'wp-refresh-post-lock' ] = { lock, post_id: id };
			}
		);
		addAction( 'heartbeat.tick', name, ( response: LockHeartbeat ) => {
			const answer = response[ 'wp-refresh-post-lock' ];
			if ( answer?.new_lock ) {
				lock = answer.new_lock;
			} else if ( answer?.lock_error ) {
				lock = '';
				setLockedBy( {
					name: answer.lock_error.name,
					canTakeOver: true,
				} );
			}
		} );
		window.addEventListener( 'pagehide', release );
		return () => {
			isOpen = false;
			release();
			removeAction( 'heartbeat.send', name );
			removeAction( 'heartbeat.tick', name );
			window.removeEventListener( 'pagehide', release );
		};
	}, [ isLocked, data, postType, nonce, id ] );

	const takeOver = async () => {
		const result = await lockPost( postType, nonce, id, true );
		if ( result.saved ) {
			onLoad( result.saved );
		}
		setLockedBy( result.lockedBy ?? null );
	};

	return { lockedBy, setLockedBy, takeOver };
}
