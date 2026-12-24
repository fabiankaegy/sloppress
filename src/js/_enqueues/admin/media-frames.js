/**
 * Loads the dialogs of the media library later, for a page that did not need them at first.
 *
 * WordPress prints this script instead of their files. See _wp_prepare_media_dialogs().
 *
 * @output wp-admin/js/media-frames.js
 */

( function( wp, { post, error: message } ) {
	const promises = {};

	/**
	 * Adds everything that the server sends, in its order. The page can have some of it.
	 *
	 * @param {string} dialog The dialog: `library` for the new one, or `frames`.
	 */
	async function load( dialog ) {
		const url = new URL( window.ajaxurl, window.location.href );
		url.searchParams.set( 'action', 'media-frames' );
		url.searchParams.set( 'dialog', dialog );
		url.searchParams.set( 'post', post );
		const response = await window.fetch( url );
		if ( ! response.ok ) {
			throw new Error( response.statusText );
		}
		const page = new window.DOMParser().parseFromString( await response.text(), 'text/html' );
		let files = [];
		for ( const { localName, id, attributes, textContent } of page.querySelectorAll( 'link, style, script' ) ) {
			if ( id && document.getElementById( id ) ) {
				continue;
			}
			const element = document.createElement( localName );
			for ( const { name, value } of attributes ) {
				element.setAttribute( name, value );
			}
			element.textContent = textContent;
			element.async = false;
			if ( element.src ) {
				files.push( new Promise( ( resolve, reject ) => {
					element.onload = resolve;
					element.onerror = reject;
				} ) );
			} else if ( 'script' === localName ) {
				// It can need the files before it.
				await Promise.all( files );
				files = [];
			}
			document.body.append( element );
		}
		await Promise.all( files );
	}

	/**
	 * Loads a dialog once.
	 *
	 * @param {string} dialog The dialog.
	 * @return {Promise<void>} Resolves when it can be used.
	 */
	function loadOnce( dialog ) {
		if ( ! promises[ dialog ] ) {
			// The command palette loads some of the same files. A file must not run twice.
			const palette = window.wpCommandPalette;
			promises[ dialog ] = Promise.resolve( palette?.loading ).then( () => load( dialog ) );
			promises[ dialog ].catch( () => {
				// The next try can work.
				delete promises[ dialog ];
			} );
			if ( palette ) {
				palette.loading = promises[ dialog ].catch( () => {} );
			}
		}
		return promises[ dialog ];
	}

	/**
	 * Loads `wp.media()`, unless it is there.
	 *
	 * @return {Promise<void>} Resolves when it can be used.
	 */
	wp.loadMediaFrames = function() {
		return wp.media ? Promise.resolve() : loadOnce( 'frames' );
	};

	/**
	 * Opens the media library to choose an image, and loads it before when it is not there.
	 *
	 * @param {Object}      options             What the image is for.
	 * @param {HTMLElement} options.button      The button that opens it. A problem shows after it.
	 * @param {string}      options.title       The title of the dialog.
	 * @param {string}      options.buttonLabel What the button in the dialog says that it does.
	 * @param {number}      options.value       The ID of the current image.
	 * @param {Object}      options.crop        The `width`, `height` and `context` for a cropped image.
	 * @return {Promise<Object|undefined>} Resolves with the image, or with nothing.
	 */
	wp.chooseImage = async function( { button, ...options } ) {
		if ( button.getAttribute( 'aria-busy' ) ) {
			return;
		}
		button.parentElement.querySelector( '.media-library-problem' )?.remove();
		button.setAttribute( 'aria-busy', 'true' );
		try {
			if ( ! wp.mediaUtils?.chooseImage ) {
				await loadOnce( 'library' );
			}
			const image = await wp.mediaUtils.chooseImage( options );
			if ( document.activeElement === document.body ) {
				// The second dialog, for cropping, does not know the button.
				button.focus();
			}
			return image;
		} catch {
			const problem = document.createElement( 'p' );
			problem.className = 'media-library-problem';
			problem.setAttribute( 'role', 'alert' );
			problem.textContent = message;
			button.parentElement.append( problem );
		} finally {
			button.removeAttribute( 'aria-busy' );
		}
	};

	/**
	 * Loads the media library before the click, when someone gets close to the button.
	 */
	wp.chooseImage.preload = function() {
		if ( ! wp.mediaUtils?.chooseImage ) {
			// The click says when it does not work.
			loadOnce( 'library' ).catch( () => {} );
		}
	};
}( window.wp = window.wp || {}, window._wpMediaFrames ) );
