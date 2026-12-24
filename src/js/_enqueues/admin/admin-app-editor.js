/**
 * Connects the block editor in a frame of the admin app to the page around it.
 *
 * The app shows the page of the editor over a list, so that it opens and closes without
 * a page load. It can be there before the user opens it. The two pages only send
 * messages, because the editor can be isolated from other pages. The other side is
 * `gutenberg/routes/admin-app/editor.ts`.
 *
 * WordPress prints this script before all others. See wp_admin_app_editor_init().
 *
 * @output wp-admin/js/admin-app-editor.js
 */

( function() {
	const root = document.documentElement;
	const { history, navigation, parent } = window;
	let isOpen = false;
	let isLeaving = false;
	let isStarting = false;
	let takesKeys = false;
	let takesFocus = false;
	const heldInput = [];

	/**
	 * Sends a message to the app.
	 *
	 * @param {string} type   What happened.
	 * @param {Object} [data] The details.
	 */
	function send( type, data ) {
		parent.postMessage( { ...data, wpAdminAppEditor: type }, window.location.origin );
	}

	/**
	 * Lets nothing in a page take the focus before the user can see it, such as the title of a
	 * new post. The user can be writing in the app, which even ends the input of a character
	 * in Japanese.
	 *
	 * @param {Window} view The window.
	 */
	function guardFocus( { HTMLElement } ) {
		const { focus } = HTMLElement.prototype;
		HTMLElement.prototype.focus = function() {
			if ( takesFocus ) {
				focus.apply( this, arguments );
			}
		};
	}
	guardFocus( window );
	// Before React adds the content to it.
	document.addEventListener( 'load', function( { target } ) {
		if ( 'editor-canvas' === target.name ) {
			guardFocus( target.contentWindow );
		}
	}, true );

	[ 'pushState', 'replaceState' ].forEach( function( name ) {
		const change = history[ name ];
		history[ name ] = function() {
			const { href } = window.location;
			change.apply( history, arguments );
			if ( window.location.href !== href ) {
				send( 'address', { url: window.location.href } );
			}
		};
	} );

	// The app has asked already, or will, so the browser does not when the page goes away.
	window.addEventListener( 'beforeunload', function( event ) {
		if ( isLeaving && event.isTrusted ) {
			event.stopImmediatePropagation();
		}
	} );

	/**
	 * Tells the editor that it closes, like the browser does before it leaves a page. It
	 * also unlocks the post then.
	 *
	 * @return {boolean} Whether there are unsaved changes. The app asks what to do with them.
	 */
	function leave() {
		const event = document.createEvent( 'BeforeUnloadEvent' );
		event.initEvent( 'beforeunload', false, true );
		window.dispatchEvent( event );
		isLeaving = true;
		return !! ( event.defaultPrevented || event.returnValue );
	}

	/**
	 * Opens another page in the app.
	 *
	 * @param {string} url Its address.
	 */
	function open( url ) {
		// When it opens another post, the app shows that one in the same place.
		sendPlace();
		send( 'navigate', { url, hasChanges: leave() } );
	}

	// Links and scripts that open another page. That is for the window, and not for the frame.
	if ( navigation ) {
		navigation.addEventListener( 'navigate', function( event ) {
			const { cancelable, destination, downloadRequest, formData, hashChange } = event;
			if ( ! cancelable || destination.sameDocument || hashChange || formData || null !== downloadRequest || ! /^https?:/.test( destination.url ) ) {
				return;
			}
			event.preventDefault();
			const { searchParams } = new URL( destination.url );
			if ( searchParams.has( 'get-post-lock' ) ) {
				// The server takes the lock from the other user, and leads back to the editor.
				window.fetch( destination.url ).then( function( response ) {
					open( response.url );
				} );
				return;
			}
			open( destination.url );
		} );
	}

	/**
	 * Tells the app when the user can see the post, and when it was saved.
	 */
	function watchEditor() {
		const { data, hooks } = window.wp;
		const { getCurrentPostId, isAutosavingPost, isSavingPost } = data.select( 'core/editor' );
		let isSaving = false;
		data.subscribe( function() {
			const wasSaving = isSaving;
			isSaving = isSavingPost() && ! isAutosavingPost();
			if ( wasSaving && ! isSaving ) {
				send( 'saved' );
			}
		}, 'core/editor' );

		// An editor that nobody has opened does not lock its post.
		hooks.addAction( 'heartbeat.send', 'core/admin-app-editor', function( request ) {
			if ( ! isOpen ) {
				delete request[ 'wp-refresh-post-lock' ];
			}
		}, Number.MAX_SAFE_INTEGER );

		// Someone else has the post since before it opened, so nobody has taken it away.
		hooks.addAction( 'heartbeat.tick', 'core/admin-app-editor', function( response ) {
			const lock = response[ 'wp-refresh-post-lock' ];
			if ( ! isStarting || ! lock ) {
				return;
			}
			isStarting = false;
			if ( lock.lock_error ) {
				delete response[ 'wp-refresh-post-lock' ];
				data.dispatch( 'core/editor' ).updatePostLock( {
					isLocked: true,
					isTakeover: false,
					user: {
						name: lock.lock_error.name,
						avatar: lock.lock_error.avatar_src_2x
					}
				} );
			}
		}, 1 );

		const interval = setInterval( function() {
			const source = getCanvas()?.contentDocument ?? document;
			const content = source.querySelector( '.is-root-container' );
			// The title of a new post takes the focus before the editor is ready.
			source.defaultView?.addEventListener( 'keydown', holdKey, true );
			source.defaultView?.addEventListener( 'paste', holdPaste, true );
			if ( ! getCurrentPostId() || ! content?.childElementCount || ! hasStyles( source ) || ! hasPosts( content ) || ! hasImages( source ) ) {
				return;
			}
			clearInterval( interval );
			sendPlace();
			send( 'ready' );
		}, 16 );
	}

	/**
	 * Returns the frame with the content.
	 *
	 * @return {?HTMLIFrameElement} The frame, if there is one.
	 */
	function getCanvas() {
		return document.querySelector( 'iframe[name="editor-canvas"]' );
	}

	/**
	 * Checks whether the text will not change its size anymore.
	 *
	 * @param {Document} source The document with the content.
	 * @return {boolean} Whether it has its styles and fonts.
	 */
	function hasStyles( source ) {
		return source.fonts.status === 'loaded' &&
			Array.from( source.querySelectorAll( 'link[rel="stylesheet"]' ) ).every( ( link ) => link.sheet );
	}

	/**
	 * Checks whether the images that the user sees first are there.
	 *
	 * @param {Document} source The document with the content.
	 * @return {boolean} Whether they have loaded, or failed to.
	 */
	function hasImages( source ) {
		return Array.from( source.images ).every(
			( image ) => image.complete || image.getBoundingClientRect().top > source.defaultView.innerHeight
		);
	}

	/**
	 * Checks whether the queries have their posts, because these move everything below them.
	 *
	 * @param {Element} content The content.
	 * @return {boolean} Whether they do. Other blocks can load for as long as they need.
	 */
	function hasPosts( content ) {
		return ! content.querySelector( '.wp-block-query' ) || (
			! content.querySelector( '.wp-block-post-template > .components-spinner' ) &&
			! window.wp.data.select( 'core' ).hasResolvingSelectors()
		);
	}

	/** Tells the app where the canvas is, for the content that shows before the next editor. */
	function sendPlace() {
		const canvas = getCanvas();
		const { getDeviceType, getEditorMode } = window.wp.data.select( 'core/editor' );
		// Other views have it somewhere else, and the next editor does not open like that.
		if ( canvas && 'visual' === getEditorMode() && 'Desktop' === getDeviceType() ) {
			const { top, right, bottom, left } = canvas.getBoundingClientRect();
			send( 'place', { place: [ top, window.innerWidth - right, window.innerHeight - bottom, left ].map( Math.round ) } );
		}
	}

	/**
	 * Replaces the content that the app shows until the editor is there. The editor goes on
	 * where the user was: at the same place, with the caret where they clicked, and with
	 * the text that they wrote.
	 *
	 * @param {Object} state         What the user did.
	 * @param {number} state.scroll  How far they scrolled.
	 * @param {Object} [state.point] Where they clicked, in the document.
	 * @param {string} state.text    What they wrote after that.
	 * @param {Object} [state.draft] What they wrote in a new post.
	 */
	function replaceCanvas( { scroll, point, text, draft } ) {
		const canvas = getCanvas();
		const source = canvas?.contentDocument;
		takesFocus = true;
		if ( source && ( draft || point ) ) {
			canvas.focus();
		}
		if ( source ) {
			canvas.contentWindow.scrollTo( { top: scroll, behavior: 'instant' } );
		}
		if ( source && draft ) {
			writeDraft( source, draft );
		}
		const target = point && source?.elementFromPoint( point.x, point.y - scroll );
		const block = target?.closest( '[data-block]' );
		const field = target?.closest( '[contenteditable="true"]' );
		if ( field ) {
			const position = source.caretPositionFromPoint?.( point.x, point.y - scroll ) ??
				source.caretRangeFromPoint?.( point.x, point.y - scroll );
			field.focus( { preventScroll: true } );
			if ( position ) {
				source.getSelection().collapse( position.offsetNode ?? position.startContainer, position.offset ?? position.startOffset );
			}
			if ( text ) {
				source.execCommand( 'insertText', false, text );
			}
		} else if ( block ) {
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.dataset.block );
		}
		// It has to be there before the app shows it.
		window.requestAnimationFrame( function() {
			window.requestAnimationFrame( function() {
				send( 'shown' );
				start();
			} );
		} );
	}

	/**
	 * Keeps a key for later. The editor can have the focus before it knows everything that the
	 * user wrote until then.
	 *
	 * @param {KeyboardEvent} event The event.
	 */
	function holdKey( event ) {
		const { ctrlKey, key, metaKey } = event;
		if ( takesKeys || ctrlKey || metaKey ) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		heldInput.push( { key } );
	}

	/**
	 * Keeps something that was pasted for later.
	 *
	 * @param {ClipboardEvent} event The event.
	 */
	function holdPaste( event ) {
		if ( ! takesKeys ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			heldInput.push( {
				text: event.clipboardData.getData( 'text/plain' ),
				html: event.clipboardData.getData( 'text/html' )
			} );
		}
	}

	/** Writes what it kept, and lets the browser do that from here on. */
	function releaseInput() {
		const source = getCanvas()?.contentDocument ?? document;
		takesKeys = true;
		heldInput.splice( 0 ).forEach( function( { key, text, html } ) {
			if ( 'Backspace' === key ) {
				source.execCommand( 'delete' );
			} else if ( undefined === html ) {
				// Other keys have a name, such as "Shift".
				source.execCommand( 'insertText', false, text ?? ( 1 === key.length ? key : '' ) );
			} else {
				// The editor makes blocks out of it.
				const clipboardData = new window.DataTransfer();
				clipboardData.setData( 'text/plain', text );
				clipboardData.setData( 'text/html', html );
				const event = new window.ClipboardEvent( 'paste', { bubbles: true, cancelable: true } );
				// Firefox leaves it empty in an event from a script.
				Object.defineProperty( event, 'clipboardData', { value: clipboardData } );
				if ( source.activeElement.dispatchEvent( event ) ) {
					source.execCommand( 'insertText', false, text );
				}
			}
		} );
	}

	/** Gives the focus to a dialog that opened before it could have it, such as the welcome guide. */
	function focusDialog() {
		document.querySelector( '.components-modal__frame' )?.focus();
	}

	/**
	 * Puts the caret into the title or into the first block.
	 *
	 * @param {boolean} isTitle Whether it goes into the title.
	 */
	function focusField( isTitle ) {
		const { data } = window.wp;
		const [ first ] = data.select( 'core/block-editor' ).getBlockOrder();
		if ( isTitle ) {
			getCanvas()?.contentDocument.querySelector( '.editor-post-title' )?.focus();
		} else if ( first ) {
			data.dispatch( 'core/block-editor' ).selectBlock( first, -1 );
		} else {
			data.dispatch( 'core/block-editor' ).insertDefaultBlock();
		}
	}

	/**
	 * Writes what the user wrote in a new post before the editor was there.
	 *
	 * @param {Document} source          The document with the content.
	 * @param {Object}   draft           What the user wrote.
	 * @param {string}   draft.title     The title.
	 * @param {string}   draft.text      The text below it.
	 * @param {boolean}  draft.isInTitle Whether the caret is in the title.
	 * @param {number}   draft.caret     How many characters of the title are before it.
	 */
	function writeDraft( source, { title, text, isInTitle, caret } ) {
		const { blocks, data, richText } = window.wp;
		if ( text || ! isInTitle ) {
			// A new post has no blocks, only a button that looks like one.
			const paragraphs = text.split( '\n' ).map( ( line ) =>
				blocks.createBlock( 'core/paragraph', { content: richText.RichTextData.fromPlainText( line ) } )
			);
			const { insertBlocks, selectBlock } = data.dispatch( 'core/block-editor' );
			if ( ! isInTitle ) {
				// First, so that Undo takes back the text first.
				data.dispatch( 'core/editor' ).editPost( { title } );
			}
			insertBlocks( paragraphs, 0, '', false );
			if ( ! isInTitle ) {
				selectBlock( paragraphs.at( -1 ).clientId, -1 );
				return;
			}
		}
		source.querySelector( '.editor-post-title' ).focus( { preventScroll: true } );
		source.execCommand( 'insertText', false, title );
		const { anchorNode } = source.getSelection();
		if ( caret < anchorNode?.data?.length ) {
			source.getSelection().collapse( anchorNode, caret );
		}
	}

	/** Uses the post from here on. This locks it, or shows who else has it. */
	function start() {
		isOpen = true;
		isStarting = true;
		isLeaving = false;
		root.classList.remove( 'is-admin-app-editor-closed' );
		window.wp.heartbeat.connectNow();
	}

	window.addEventListener( 'message', function( { data, origin, source } ) {
		if ( source !== parent || origin !== window.location.origin || ! data?.wpAdminAppEditor ) {
			return;
		}
		switch ( data.wpAdminAppEditor ) {
			case 'open':
				root.classList.toggle( 'is-admin-app-editor-instant', !! data.isInstant );
				if ( data.canvas ) {
					replaceCanvas( data.canvas );
				} else {
					takesFocus = true;
					start();
					releaseInput();
					if ( window.wp.data.select( 'core/editor' ).isCleanNewPost() ) {
						focusField( true );
					}
					focusDialog();
				}
				break;
			case 'rest':
				heldInput.unshift( ...data.input );
				releaseInput();
				if ( undefined !== data.isInTitle ) {
					focusField( data.isInTitle );
				}
				focusDialog();
				break;
			case 'leave':
				sendPlace();
				send( 'left', { hasChanges: leave() } );
				break;
			case 'replace':
				isOpen = false;
				takesKeys = takesFocus = false;
				root.classList.add( 'is-admin-app-editor-replaced' );
				break;
			case 'close':
				isOpen = false;
				takesKeys = takesFocus = false;
				root.classList.remove( 'is-admin-app-editor-instant' );
				root.classList.add( 'is-admin-app-editor-closed' );
		}
	} );

	root.classList.add( 'is-admin-app-editor', 'is-admin-app-editor-closed' );
	window.addEventListener( 'keydown', holdKey, true );
	document.addEventListener( 'DOMContentLoaded', function() {
		// Its scripts are broken. Without an answer, the app loads the page after a second.
		if ( ! window.wp?.editPost ) {
			return;
		}
		send( 'start', { title: document.title } );
		window._wpLoadBlockEditor?.then( watchEditor );
	} );
}() );
