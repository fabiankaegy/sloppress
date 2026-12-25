/**
 * Loads `wp.media()` later, for a page that did not need it at first.
 *
 * WordPress prints this script instead of the files of `wp.media()`. See
 * _wp_prepare_media_dialogs().
 *
 * @output wp-admin/js/media-frames.js
 */

( function( wp, { post } ) {
	let promise;

	/**
	 * Adds everything that the server sends, in its order. The page can have some of it.
	 */
	async function load() {
		const url = new URL( window.ajaxurl, window.location.href );
		url.searchParams.set( 'action', 'media-frames' );
		url.searchParams.set( 'post', post );
		const response = await window.fetch( url );
		if ( ! response.ok ) {
			throw new Error( response.statusText );
		}
		const page = new window.DOMParser().parseFromString( await response.text(), 'text/html' );
		for ( const { localName, id, attributes, textContent } of page.querySelectorAll( 'link, style, script' ) ) {
			if ( id && document.getElementById( id ) ) {
				continue;
			}
			const element = document.createElement( localName );
			for ( const { name, value } of attributes ) {
				element.setAttribute( name, value );
			}
			element.textContent = textContent;
			const isLoaded = element.src && new Promise( ( resolve, reject ) => {
				element.onload = resolve;
				element.onerror = reject;
			} );
			document.body.append( element );
			await isLoaded;
		}
	}

	/**
	 * Loads `wp.media()`, unless it is there.
	 *
	 * @return {Promise<void>} Resolves when it can be used.
	 */
	wp.loadMediaFrames = function() {
		if ( wp.media ) {
			return Promise.resolve();
		}
		promise = promise ?? load().catch( function( error ) {
			// The next try can work.
			promise = undefined;
			throw error;
		} );
		return promise;
	};
}( window.wp = window.wp || {}, window._wpMediaFrames ) );
