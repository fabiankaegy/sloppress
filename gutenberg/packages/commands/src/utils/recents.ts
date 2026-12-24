import type { CommandConfig } from '../store/types';

/** How many are kept. */
const MAX = 50;

/** Something that was open. */
export interface Recent extends Pick<
	CommandConfig,
	'name' | 'kind' | 'path' | 'image' | 'url'
> {
	/** Only for content, because the palette knows everything else. */
	label?: string;
	time: number;
}

/**
 * Returns what was open last in this browser, the last one first.
 *
 * It is in the browser and not in the preferences of the user, because opening a page must not
 * need a request.
 *
 * @param key The key in the storage of the browser. It belongs to a user.
 */
export function getRecents( key?: string ): Recent[] {
	try {
		const list = JSON.parse( window.localStorage.getItem( key! ) ?? '[]' );
		return Array.isArray( list ) ? list : [];
	} catch {
		return [];
	}
}

/**
 * Remembers what is open now.
 *
 * @param key  The key in the storage of the browser.
 * @param item What is open.
 */
export function rememberRecent( key: string, item: Omit< Recent, 'time' > ) {
	const list = [
		{ ...item, time: Date.now() },
		...getRecents( key ).filter( ( { name } ) => name !== item.name ),
	].slice( 0, MAX );
	try {
		window.localStorage.setItem( key, JSON.stringify( list ) );
	} catch {
		// Without storage, there are no recent items.
	}
}
