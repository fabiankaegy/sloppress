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
	let passesFocus = false;
	let replayedPaste;
	let titleCaret;
	let releasing;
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
			source.defaultView?.addEventListener( 'mousedown', holdClick, true );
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
			passesFocus = true;
			canvas.focus();
		}
		if ( source ) {
			canvas.contentWindow.scrollTo( { top: scroll, behavior: 'instant' } );
		}
		if ( source && draft ) {
			writeDraft( source, draft );
		}
		if ( source && point ) {
			placeCaret( source, point.x, point.y - scroll );
			if ( text ) {
				source.execCommand( 'insertText', false, text );
			}
		}
		// It has to be there before the app shows it.
		waitForCaret().then( function() {
			window.requestAnimationFrame( function() {
				send( 'shown' );
				start();
			} );
		} );
	}

	/**
	 * Puts the caret where someone clicked, or selects the block there.
	 *
	 * @param {Document} source The document with the content.
	 * @param {number}   x      The place in its window.
	 * @param {number}   y      The place in its window.
	 */
	function placeCaret( source, x, y ) {
		const target = source.elementFromPoint( x, y );
		const block = target?.closest( '[data-block]' );
		const field = target?.closest( '[contenteditable="true"]:not( body )' );
		if ( field ) {
			const position = source.caretPositionFromPoint?.( x, y ) ?? source.caretRangeFromPoint?.( x, y );
			field.focus( { preventScroll: true } );
			if ( position ) {
				source.getSelection().collapse( position.offsetNode ?? position.startContainer, position.offset ?? position.startOffset );
			}
		} else if ( block ) {
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.dataset.block );
		} else if ( target?.closest( '.is-root-container' ) ) {
			focusField( false );
		}
	}

	/**
	 * Keeps a click into the content for later, because it comes after the keys that wait.
	 *
	 * @param {MouseEvent} event The event.
	 */
	function holdClick( event ) {
		if ( ! takesKeys && 0 === event.button ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			heldInput.push( { x: event.clientX, y: event.clientY } );
		}
	}

	/**
	 * Keeps a key for later. The editor can have the focus before it knows everything that the
	 * user wrote until then.
	 *
	 * @param {KeyboardEvent} event The event.
	 */
	function holdKey( event ) {
		const { ctrlKey, key, metaKey } = event;
		const isLost = passesFocus && event.target === document.body;
		if ( ( takesKeys && ! isLost ) || ctrlKey || metaKey ) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		heldInput.push( { key } );
		if ( takesKeys ) {
			releaseInput();
		}
	}

	/**
	 * Keeps something that was pasted for later.
	 *
	 * @param {ClipboardEvent} event The event.
	 */
	function holdPaste( event ) {
		if ( ! takesKeys && event !== replayedPaste ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			heldInput.push( {
				text: event.clipboardData.getData( 'text/plain' ),
				html: event.clipboardData.getData( 'text/html' )
			} );
		}
	}

	/**
	 * Puts the caret into the title, once the editor shows the title that it got.
	 *
	 * @return {boolean} Whether it is there.
	 */
	function placeTitleCaret() {
		const { title, caret } = titleCaret;
		const source = getCanvas()?.contentDocument;
		const field = source?.querySelector( '.editor-post-title' );
		if ( title && field?.textContent !== title ) {
			return false;
		}
		field?.focus( { preventScroll: true } );
		if ( title ) {
			source.getSelection().collapse( field.firstChild, Math.min( caret, title.length ) );
		}
		titleCaret = undefined;
		return true;
	}

	/**
	 * Gives the focus to the canvas when this page has it instead. The app can only give it to
	 * this page, which takes it away from the canvas, and nothing would get the keys then.
	 *
	 * @return {boolean} Whether that was necessary.
	 */
	function passFocus() {
		const canvas = getCanvas();
		if (
			! passesFocus ||
			! canvas ||
			! [ canvas, document.body ].includes( document.activeElement ) ||
			! document.hasFocus() ||
			canvas.contentDocument.hasFocus()
		) {
			return false;
		}
		const source = canvas.contentDocument;
		const { anchorNode, anchorOffset } = source.getSelection();
		canvas.focus();
		canvas.contentWindow.focus();
		if ( source.activeElement === source.body && anchorNode ) {
			// Safari also takes it from the text.
			( anchorNode.closest ? anchorNode : anchorNode.parentElement )
				.closest( '[contenteditable="true"]' )?.focus( { preventScroll: true } );
			source.getSelection().collapse( anchorNode, anchorOffset );
		}
		return true;
	}
	// After the browser moved the focus.
	[ 'focus', 'focusout' ].forEach( ( type ) =>
		window.addEventListener( type, () => setTimeout( passFocus ) )
	);

	/**
	 * Writes a text where the caret is. A field can have the focus a moment before it has a
	 * caret, and the browser writes nothing then.
	 *
	 * @param {Document} source The document with the content.
	 * @param {string}   text   The text.
	 */
	async function write( source, text ) {
		for ( let tries = 0; tries < 20; tries++ ) {
			const before = source.activeElement.textContent;
			source.execCommand( 'insertText', false, text );
			if ( source.activeElement.textContent !== before ) {
				return;
			}
			source.activeElement.focus();
			await new Promise( ( resolve ) => window.requestAnimationFrame( resolve ) );
		}
	}

	/**
	 * Waits until the editor has shown a change, and knows where the caret is in it.
	 */
	async function waitForCaret() {
		const isReady = () => {
			const { clientId, attributeKey } = window.wp.data.select( 'core/block-editor' ).getSelectionStart();
			return ! passFocus() && ( titleCaret ? placeTitleCaret() : ! clientId || attributeKey );
		};
		// The keys wait too, also on a slow computer.
		const end = Date.now() + 3000;
		do {
			await new Promise( ( resolve ) => window.requestAnimationFrame( resolve ) );
		} while ( ! isReady() && Date.now() < end );
	}

	/**
	 * Writes what it kept, and lets the browser do that from here on.
	 *
	 * @return {Promise} Resolves when it is done.
	 */
	function releaseInput() {
		takesKeys = false;
		releasing = releasing ?? writeInput().finally( () => ( releasing = undefined ) );
		return releasing;
	}

	/**
	 * Writes what it kept, one after another. What someone enters meanwhile waits too, so that
	 * everything is in its order.
	 */
	async function writeInput() {
		const source = getCanvas()?.contentDocument ?? document;
		await waitForCaret();
		while ( heldInput.length ) {
			const { key, html, isInTitle, text = '', x, y } = heldInput.shift();
			if ( x !== undefined ) {
				placeCaret( source, x, y );
			} else if ( isInTitle !== undefined ) {
				focusField( isInTitle );
			} else if ( 'Backspace' === key ) {
				source.execCommand( 'delete' );
			} else if ( 'Enter' === key ) {
				const { getBlockIndex, getSelectedBlockClientId } = window.wp.data.select( 'core/block-editor' );
				const selected = getSelectedBlockClientId();
				insertParagraphs( [ '' ], selected ? getBlockIndex( selected ) + 1 : 0 );
			} else if ( html !== undefined ) {
				paste( source, text, html );
			} else if ( text || 1 === key?.length ) {
				let written = text || key;
				while ( 1 === heldInput[ 0 ]?.key?.length ) {
					written += heldInput.shift().key;
				}
				await write( source, written );
			}
			// Something can arrive while it waits.
			await waitForCaret();
		}
		takesKeys = true;
	}

	/**
	 * Pastes something, out of which the editor makes blocks.
	 *
	 * @param {Document} source The document with the content.
	 * @param {string}   text   The text.
	 * @param {string}   html   The HTML.
	 */
	function paste( source, text, html ) {
		const clipboardData = new window.DataTransfer();
		clipboardData.setData( 'text/plain', text );
		clipboardData.setData( 'text/html', html );
		replayedPaste = new window.ClipboardEvent( 'paste', { bubbles: true, cancelable: true } );
		// Firefox leaves it empty in an event from a script.
		Object.defineProperty( replayedPaste, 'clipboardData', { value: clipboardData } );
		if ( source.activeElement.dispatchEvent( replayedPaste ) ) {
			source.execCommand( 'insertText', false, text );
		}
	}

	/**
	 * Adds paragraphs, and puts the caret at the end of the last one.
	 *
	 * @param {string[]} lines     Their texts.
	 * @param {number}   index     Where they go.
	 * @param {boolean}  takeCaret Whether to move the caret.
	 */
	function insertParagraphs( lines, index, takeCaret = true ) {
		const { blocks, data, richText } = window.wp;
		const { insertBlocks, selectBlock } = data.dispatch( 'core/block-editor' );
		const paragraphs = lines.map( ( line ) =>
			blocks.createBlock( 'core/paragraph', { content: richText.RichTextData.fromPlainText( line ) } )
		);
		insertBlocks( paragraphs, index, '', false );
		if ( takeCaret ) {
			selectBlock( paragraphs.at( -1 ).clientId, -1 );
		}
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
		if ( title ) {
			// First, so that Undo takes back the text first.
			window.wp.data.dispatch( 'core/editor' ).editPost( { title } );
		}
		if ( text || ! isInTitle ) {
			// A new post has no blocks, only a button that looks like one.
			insertParagraphs( text.split( '\n' ), 0, ! isInTitle );
		}
		if ( isInTitle ) {
			titleCaret = { title, caret };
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
				releaseInput().then( function() {
					focusDialog();
					// The focus can still be on its way.
					setTimeout( () => ( passesFocus = false ), 1000 );
				} );
				break;
			case 'leave':
				sendPlace();
				send( 'left', { hasChanges: leave() } );
				break;
			case 'replace':
				isOpen = false;
				takesKeys = takesFocus = passesFocus = false;
				root.classList.add( 'is-admin-app-editor-replaced' );
				break;
			case 'close':
				isOpen = false;
				takesKeys = takesFocus = passesFocus = false;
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
