/**
 * Shows a post right after the click that opens it, until the block editor is there.
 *
 * The server knows how the content looks in the editor (`post.php?action=canvas`). The screen
 * with the link shows it at once, in an empty frame of the editor, and hands it over to the page
 * of the editor, which shows the same until the editor is ready. Nothing moves in between.
 *
 * It is a picture. What someone does with it is not lost: the editor goes on at the same place,
 * with the caret where they clicked, and with the text that they typed.
 *
 * Without the picture, everything is as if this script were not there. That is so when the server
 * can not know how the post looks, or when this browser had no editor yet: the size of
 * its parts depends on the settings of the user and on plugins, so each editor remembers them for
 * the next one.
 *
 * See wp_print_editor_first_frame() for the editor. The admin app loads the file on its screens.
 *
 * @output wp-admin/js/editor-first-frame.js
 */

window.wpEditorFirstFrame = ( function() {
	const PLACES = 'wp-editor-places';
	const STATE = 'wp-editor-opening';
	/** Below the toolbar, and below the dialogs of the editor, such as the one of a locked post. */
	const LAYER = 99990;
	const INTENT_DELAY = 80;
	/** For how long an answer of the server is new enough, in milliseconds. */
	const MAX_AGE = 15000;
	/** For how long the editor can wait for its images and queries, and for all of its scripts. */
	const MAX_DETAILS = 2000;
	const MAX_WAIT = 15000;
	/** For how long the last page can stay until the picture is there. */
	const MAX_BLANK = 500;
	/** When the editor has painted, its places are read. */
	const REMEMBER_DELAY = 500;
	/** The element that keeps the browser from painting the page of the editor. */
	const BLOCKER = 'wp-editor-first-frame-blocker';
	const SKELETON = '.interface-interface-skeleton';
	/** The empty parts. The first one is behind all others. */
	const PARTS = [ '', '__header', '__secondary-sidebar', '__sidebar', '__footer' ].map( ( name ) => SKELETON + name )
		.concat( '.edit-post-meta-boxes-main' );

	/** The picture that shows now. */
	let shown = null;

	/* ── What stays in the browser ── */

	function read( storage, key ) {
		try {
			return JSON.parse( window[ storage ].getItem( key ) );
		} catch {
			return null;
		}
	}

	function write( storage, key, value ) {
		try {
			window[ storage ].setItem( key, JSON.stringify( value ) );
		} catch {
			// Then the editor shows when it is ready.
		}
	}

	/** The editor has other parts on a small screen. */
	const getPlaceName = ( postType ) =>
		postType + ( window.matchMedia( '(min-width: 782px)' ).matches ? '' : ':small' );

	const getPlace = ( postType ) => read( 'localStorage', PLACES )?.[ getPlaceName( postType ) ];

	/* ── The picture ── */

	const getUrl = ( id ) => new URL( `post.php?post=${ id }&action=canvas`, window.location.href ).href;

	/**
	 * Gets the content of a post.
	 *
	 * @param {number} id The ID of the post.
	 * @return {Promise<string>} The document. Empty when it could look different in the editor.
	 */
	const load = ( id ) => window.fetch( getUrl( id ) )
		.then( ( response ) => response.text() )
		.then( ( html ) => /^\s*<!DOCTYPE html><html[^>]* data-wp-canvas/.test( html ) ? html : '' )
		.catch( () => '' );

	/** Whether the text of a document will not change its size anymore. */
	const hasStyles = ( source ) => 'loading' !== source.readyState && 'loaded' === source.fonts.status &&
		Array.from( source.querySelectorAll( 'link[rel="stylesheet"]' ) ).every( ( link ) => link.sheet );

	const startPainting = () => document.getElementById( BLOCKER )?.remove();

	function hide() {
		shown?.element.remove();
		clearInterval( shown?.interval );
		shown = null;
	}

	/**
	 * Shows the content of a post in the empty frame of the editor.
	 *
	 * @param {Object} state          The post, and what the user did with its picture before.
	 * @param {number} state.id       The ID of the post.
	 * @param {string} state.html     The content.
	 * @param {number} [state.scroll] How far they scrolled.
	 * @param {Object} [state.point]  Where they clicked, in the document.
	 * @param {string} [state.text]   What they typed after that.
	 */
	function show( state ) {
		const place = getPlace( /\bpost-type-([\w-]+)/.exec( state.html )?.[ 1 ] );
		if ( ! place ) {
			return;
		}
		hide();
		const element = document.createElement( 'div' );
		element.id = 'wp-editor-first-frame';
		// It has no buttons, and screen readers wait for the editor, which has the same text.
		element.setAttribute( 'aria-hidden', 'true' );
		element.style.cssText = `position:relative;z-index:${ LAYER };visibility:hidden`;
		place.parts.forEach( ( css ) => {
			const part = document.createElement( 'div' );
			part.style.cssText = `position:fixed;box-sizing:border-box;border:0 solid var(--wpds-color-stroke-surface-neutral,#dbdbdb);background:var(--wpds-color-background-surface-neutral-strong,#fff);${ css }`;
			element.append( part );
		} );
		const box = document.createElement( 'div' );
		box.style.cssText = `position:fixed;background:#fff;${ place.canvas }`;
		const frame = document.createElement( 'iframe' );
		frame.style.cssText = 'display:block;width:100%;height:100%;border:0';
		frame.tabIndex = -1;
		// Without scripts. The page can still read it.
		frame.setAttribute( 'sandbox', 'allow-same-origin' );
		frame.srcdoc = state.html;
		box.append( frame );
		element.append( box );
		document.body.append( element );

		shown = { element, frame, state };
		const isShown = () => {
			const source = frame.contentDocument;
			// Reading the size makes the browser ask for the fonts, also before it paints the page.
			if ( ! source?.documentElement?.hasAttribute( 'data-wp-canvas' ) || ! source.body?.offsetHeight || ! hasStyles( source ) ) {
				return false;
			}
			frame.contentWindow.scrollTo( 0, state.scroll ?? 0 );
			element.style.visibility = 'visible';
			startPainting();
			// The text can not be edited yet.
			source.documentElement.style.cursor = 'progress';
			source.addEventListener( 'click', ( { pageX, pageY } ) => {
				state.point = { x: pageX, y: pageY };
				state.text = '';
			} );
			source.addEventListener( 'scroll', () => {
				state.scroll = frame.contentWindow.scrollY;
			}, { passive: true } );
			source.addEventListener( 'keydown', keepText );
			return true;
		};
		if ( ! isShown() ) {
			shown.interval = setInterval( () => isShown() && clearInterval( shown?.interval ), 8 );
		}
	}

	/**
	 * Keeps what someone types after a click into the text.
	 *
	 * @param {KeyboardEvent} event The event.
	 */
	function keepText( event ) {
		const { key, metaKey, ctrlKey } = event;
		const state = shown?.state;
		if ( ! state?.point || metaKey || ctrlKey ) {
			return;
		}
		if ( 1 === key.length ) {
			state.text += key;
			event.preventDefault();
		} else if ( 'Backspace' === key ) {
			state.text = state.text.slice( 0, -1 );
			event.preventDefault();
		}
	}

	/* ── The screen with the link ── */

	/**
	 * Returns the ID of the post that a link opens in the editor.
	 *
	 * @param {string} url The address.
	 * @return {string|undefined} The ID.
	 */
	function getPostId( url ) {
		const { origin, pathname, search } = new URL( url, window.location.href );
		const isAdmin = origin === window.location.origin &&
			pathname === new URL( 'post.php', window.location.href ).pathname;
		// With any other argument, it can be another editor.
		return isAdmin ? /^\?post=(\d+)&action=edit$/.exec( search )?.[ 1 ] : undefined;
	}

	/** Watches for links to the editor. */
	function watch() {
		// It knows about every way to open a page, also with the command palette. Older browsers open the editor as before.
		const { navigation } = window;
		if ( ! navigation ) {
			return;
		}

		/** The last post that was asked for. */
		let last = {};
		/** The post that opens. */
		let opening = null;
		/** The lists of posts without a picture, for example because their editor is a form. */
		const lists = new Set();
		const getList = () => window.location.pathname + new URLSearchParams( window.location.search ).get( 'post_type' );

		const get = ( id ) => {
			if ( last.id !== id || Date.now() - last.time > MAX_AGE ) {
				const list = getList();
				last = { id, time: Date.now() };
				last.html = load( id ).then( ( html ) => {
					if ( ! html ) {
						lists.add( list );
					}
					return html;
				} );
			}
			return last.html;
		};

		const cancel = () => {
			opening = null;
			hide();
		};

		let timeout;
		const onIntent = ( { target, type } ) => {
			clearTimeout( timeout );
			const link = target.closest?.( 'a[href*="post.php?post="]' );
			const id = link && getPostId( link.href );
			if ( id && ! lists.has( getList() ) ) {
				timeout = setTimeout( () => get( id ), 'pointerover' === type ? INTENT_DELAY : 0 );
			}
		};
		[ 'pointerover', 'pointerdown', 'focusin' ].forEach( ( type ) =>
			document.addEventListener( type, onIntent, { passive: true } )
		);

		navigation.addEventListener( 'navigate', ( { destination } ) => {
			cancel();
			const id = destination.sameDocument ? undefined : getPostId( destination.url );
			if ( id ) {
				opening = id;
				get( id ).then( ( html ) => {
					if ( html && opening === id ) {
						show( { id, html } );
					}
				} );
			}
		} );

		// The user stops the page, or stays because they do not want to lose their changes.
		navigation.addEventListener( 'navigateerror', cancel );
		window.addEventListener( 'keydown', keepText );

		window.addEventListener( 'pagehide', () => {
			if ( shown ) {
				write( 'sessionStorage', STATE, { ...shown.state, time: Date.now() } );
			}
		} );
		// The browser can keep this page as it was.
		window.addEventListener( 'pageshow', ( { persisted } ) => persisted && cancel() );
	}

	/* ── The page of the editor ── */

	const getCanvas = () => document.querySelector( 'iframe[name="editor-canvas"]' );

	/**
	 * Returns the CSS for the place of an element, which is also right in a window of another size.
	 *
	 * @param {Element} element The element.
	 * @return {string} The CSS.
	 */
	function getPlaceCss( element ) {
		const { left, top, right, bottom, width, height } = element.getBoundingClientRect();
		const { innerWidth, innerHeight } = window;
		const getSide = ( start, end, size, all, names ) => {
			const fromStart = `${ names[ 0 ] }:${ start }px;`;
			const fromEnd = `${ names[ 1 ] }:${ all - end }px;`;
			return size > all / 2 ? fromStart + fromEnd : ( start < all - end ? fromStart : fromEnd ) + `${ names[ 2 ] }:${ size }px;`;
		};
		return getSide( left, right, width, innerWidth, [ 'left', 'right', 'width' ] ) +
			getSide( top, bottom, height, innerHeight, [ 'top', 'bottom', 'height' ] );
	}

	/**
	 * Remembers where the parts of the editor are, for the next one.
	 *
	 * @param {string} postType The post type of the page.
	 */
	function rememberPlace( postType ) {
		const { getCurrentPostType, getDeviceType, getEditorMode } = window.wp.data.select( 'core/editor' );
		const canvas = getCanvas();
		// Other views and documents have the content somewhere else, and the next editor does not open like that.
		if (
			! canvas || postType !== getCurrentPostType() || 'visual' !== getEditorMode() ||
			'Desktop' !== getDeviceType() || document.querySelector( '.is-zoom-out' )
		) {
			return;
		}
		const parts = Array.from( document.querySelectorAll( PARTS ) )
			.filter( ( part ) => part.offsetWidth && part.offsetHeight && '0' !== getComputedStyle( part ).opacity )
			.map( ( part ) => `${ getPlaceCss( part ) }border-width:${ getComputedStyle( part ).borderWidth }` );
		write( 'localStorage', PLACES, {
			...read( 'localStorage', PLACES ),
			[ getPlaceName( postType ) ]: { parts, canvas: getPlaceCss( canvas ) }
		} );
	}

	/**
	 * Checks whether the editor shows the content of the post, with its styles.
	 *
	 * @return {boolean} Whether it does.
	 */
	function hasContent() {
		const source = getCanvas()?.contentDocument;
		return !! source?.querySelector( '.is-root-container' )?.childElementCount && hasStyles( source ) &&
			!! window.wp.data.select( 'core/editor' ).getCurrentPostId();
	}

	/**
	 * Checks whether the content has what would move it later: the images that the user sees
	 * first, and the posts of queries.
	 *
	 * @return {boolean} Whether it does.
	 */
	function hasDetails() {
		const source = getCanvas().contentDocument;
		return Array.from( source.images ).every(
			( image ) => image.complete || image.getBoundingClientRect().top > source.defaultView.innerHeight
		) && ( ! source.querySelector( '.wp-block-query' ) || (
			! source.querySelector( '.wp-block-post-template > .components-spinner' ) &&
			! window.wp.data.select( 'core' ).hasResolvingSelectors()
		) );
	}

	/** Shows the editor, which goes on where the user was. */
	function replace() {
		const { scroll = 0, point, text } = shown.state;
		const canvas = getCanvas();
		const source = canvas.contentDocument;
		canvas.contentWindow.scrollTo( { top: scroll, behavior: 'instant' } );
		const target = point && source.elementFromPoint( point.x - canvas.contentWindow.scrollX, point.y - canvas.contentWindow.scrollY );
		const field = target?.closest( '[contenteditable="true"]' );
		if ( field ) {
			const x = point.x - canvas.contentWindow.scrollX;
			const y = point.y - canvas.contentWindow.scrollY;
			const position = source.caretPositionFromPoint?.( x, y ) ?? source.caretRangeFromPoint?.( x, y );
			canvas.focus();
			field.focus( { preventScroll: true } );
			if ( position ) {
				source.getSelection().collapse( position.offsetNode ?? position.startContainer, position.offset ?? position.startOffset );
			}
			if ( text ) {
				source.execCommand( 'insertText', false, text );
			}
		} else if ( target?.closest( '[data-block]' ) ) {
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( target.closest( '[data-block]' ).dataset.block );
		}
		// Not faded: the text is the same, so a fade would only make it blink.
		hide();
	}

	/**
	 * Shows the post until the editor is ready.
	 *
	 * @param {number} id       The ID of the post. 0 when it is a new one.
	 * @param {string} postType The post type.
	 */
	function open( id, postType ) {
		const state = read( 'sessionStorage', STATE );
		window.sessionStorage?.removeItem( STATE );
		if ( id && String( id ) === state?.id && Date.now() - state.time < MAX_AGE ) {
			show( state );
		} else if ( id && getPlace( postType ) ) {
			load( id ).then( ( html ) => {
				// Nothing goes back to an empty frame.
				if ( html && ! document.querySelector( SKELETON ) ) {
					show( { id, html } );
				}
			} );
		}
		if ( shown ) {
			// Until then, the browser keeps the last page, which has the same picture.
			setTimeout( startPainting, MAX_BLANK );
		} else {
			startPainting();
		}
		window.addEventListener( 'keydown', keepText, true );

		const start = Date.now();
		let contentTime = 0;
		const interval = setInterval( () => {
			const isLate = Date.now() - start > MAX_WAIT;
			if ( ! contentTime && window.wp?.data?.select( 'core/editor' ) && hasContent() ) {
				contentTime = Date.now();
			}
			if ( contentTime && ( hasDetails() || Date.now() - contentTime > MAX_DETAILS ) ) {
				clearInterval( interval );
				if ( shown ) {
					replace();
				}
				// Later, because this reads the layout.
				setTimeout( rememberPlace, REMEMBER_DELAY, postType );
				window.addEventListener( 'pagehide', () => {
					// A list that someone opened is closed in the next editor.
					if ( ! document.querySelector( `${ SKELETON }__secondary-sidebar, ${ SKELETON }__actions > *` ) ) {
						rememberPlace( postType );
					}
				} );
			} else if ( isLate || document.querySelector( '.editor-error-boundary' ) ) {
				// Something is broken, and the editor or WordPress says what.
				clearInterval( interval );
				hide();
			}
		}, 16 );
	}

	return { open, watch };
}() );
