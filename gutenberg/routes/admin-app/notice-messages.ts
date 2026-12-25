import { getPath, isActionLink } from './navigation';
import type { Message } from './messages';
import { fetchAdmin, RequestError } from './requests';
import type { ScreenDocument } from './screen-document';

/**
 * Returns the URL that takes back a change. WordPress answers with the page that the request
 * is from, and someone can be on another one by then.
 *
 * @param url  The URL.
 * @param path The path of the screen with the change.
 */
export function getUndoUrl(
	url: string,
	path = getPath( window.location.href )
) {
	const undoUrl = new URL( url, window.location.href );
	undoUrl.searchParams.set( '_wp_http_referer', path );
	return undoUrl.href;
}

/** The nonce of a list for its bulk actions, which its link to undo has too. */
const BULK_NONCE = /(?:\["_wpnonce","|"bulkUrl":"[^"]*_wpnonce=)([\da-f]{10})/;

/**
 * Follows a link that takes back a change. After a new login, the nonce in it is out of date. Then nothing has
 * run, and it takes the current one from the list.
 *
 * @param href What `getUndoUrl()` returned.
 * @param send Sends the request.
 */
export async function sendUndo(
	href: string,
	send: ( href: string ) => Promise< void >
) {
	try {
		await send( href );
	} catch ( error ) {
		const url = new URL( href );
		const list = url.searchParams.get( '_wp_http_referer' );
		if ( ! (
			error instanceof RequestError &&
			error.status === 403 &&
			list
		) ) {
			throw error;
		}
		const html = await ( await fetchAdmin( list ) ).text();
		const nonce = html.match( BULK_NONCE )?.[ 1 ];
		if ( ! nonce || nonce === url.searchParams.get( '_wpnonce' ) ) {
			throw error;
		}
		url.searchParams.set( '_wpnonce', nonce );
		await send( url.href );
	}
}

/**
 * Takes the notices that only confirm a change out of a screen, to show them as messages.
 *
 * One is only read out when the screen shows the same thing in its place, such as a button that says "Saved".
 *
 * @param screen   The screen.
 * @param path     Its path.
 * @param undo     Follows a link that takes the change back.
 * @param selector Finds the notices.
 * @param spoken   Gets the texts to read out, when the page is about to show this screen.
 * @return The messages.
 */
export function takeMessages(
	screen: ScreenDocument,
	path: string,
	undo: ( url: string ) => Promise< boolean >,
	selector = '.notice-success, .updated',
	spoken?: string[]
): Message[] {
	// Forms with several buttons or an error do not say it. See `watch-changes.ts`.
	const hasSaved =
		document.querySelector( '[data-admin-app-save]' ) &&
		! screen.notices.some(
			( node ) =>
				node instanceof Element &&
				node.querySelector(
					':is(.notice-error, .error):not(.hide-if-js, .wp-admin-notifications-problem)'
				)
		);
	return screen.notices
		.flatMap( ( node ) =>
			node instanceof Element
				? [
						...( node.matches( selector ) ? [ node ] : [] ),
						...node.querySelectorAll( selector ),
					]
				: []
		)
		.flatMap( ( notice ) => {
			const [ link, ...others ] = notice.querySelectorAll( 'a' );
			const canUndo = link && isActionLink( link );
			if (
				others.length ||
				notice.querySelector( 'input' ) ||
				// Such as a link to the post. Those of plugins can ask for anything.
				( link && ! canUndo && notice.id !== 'message' )
			) {
				return [];
			}
			const label = link?.textContent?.trim() ?? '';
			const text = notice.textContent?.trim() ?? '';
			const [ before, ...rest ] = label ? text.split( label ) : [ text ];
			let after = rest.join( label );
			if ( ! canUndo && before.trim() ) {
				// "Visit your site to see how it looks." is only about the link.
				after = after.replace( /^\s[^.!?。]*[.!?。]?/, '' );
			}
			const content = ( before + after ).trim();
			if ( label && ! /[.!?。]$/.test( content ) ) {
				// The link is a part of the sentence.
				return [];
			}
			notice.remove();
			const place = notice.getAttribute( 'data-result-in' );
			if ( spoken && ( place === 'row' || ( place && hasSaved ) ) ) {
				spoken.push( content );
				return [];
			}
			return content
				? {
						content,
						actions: link && [
							canUndo
								? {
										label,
										onClick: () =>
											undo(
												getUndoUrl( link.href, path )
											),
									}
								: { label, url: link.href },
						],
					}
				: [];
		} );
}
