import type { Message } from '@wordpress/routes-admin-app';

/**
 * Changes a message to what a plugin says. Its links become buttons, like those of the form.
 *
 * @param message The message of the form.
 * @param html    The markup of the plugin, if there is one.
 */
export function withPluginMessage(
	message: Message,
	html?: string | null
): Message {
	if ( ! html ) {
		return message;
	}
	const { body } = new DOMParser().parseFromString( html, 'text/html' );
	const getText = ( element: Element ) =>
		element.textContent.replace( /\s+/g, ' ' ).trim();
	const all = getText( body );
	const actions = Array.from(
		body.querySelectorAll( 'a[href]' ),
		( link ) => {
			link.remove();
			return {
				label: getText( link ),
				url: link.getAttribute( 'href' )!,
			};
		}
	);
	// A link can be a sentence of its own, whose period is not part of it.
	const text = getText( body ).replace( /([.!?])[ .]+$/, '$1' );
	return {
		...message,
		content: text || all,
		actions: actions.filter( ( { url } ) => /^(https?:|\/)/.test( url ) ),
	};
}
