import { getPath, isActionLink } from './navigation';
import type { Message } from './messages';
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

/**
 * Takes the notices that only confirm a change out of a screen, to show them as messages.
 *
 * @param screen   The screen.
 * @param path     Its path.
 * @param undo     Follows a link that takes the change back.
 * @param selector Finds the notices.
 * @return The messages.
 */
export function takeMessages(
	screen: ScreenDocument,
	path: string,
	undo: ( url: string ) => void,
	selector = '.notice-success, .updated'
): Message[] {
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
