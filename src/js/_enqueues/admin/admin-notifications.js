/**
 * The box at the bell in the toolbar: opens and closes it, and loads what is in it.
 *
 * PHP prints the notices of plugins, see `admin-notifications.php`. The notifications of the user are
 * the package `admin-app-notifications`, which loads in a quiet moment after the page. The admin app
 * replaces the notices when another screen opens, so nothing here keeps an element of them.
 *
 * @output wp-admin/js/admin-notifications.js
 */

/* global ajaxurl, jQuery */

( function() {
	const { __, _n, sprintf } = wp.i18n;
	const SEEN_KEY = 'wp-admin-seen-notifications';
	const SPOKEN_KEY = 'wp-admin-spoken-notification';
	const tray = document.getElementById( 'wp-admin-notifications' );
	const deck = tray.querySelector( '.wp-admin-notifications__deck' );
	const foot = tray.querySelector( '.wp-admin-notifications__foot' );

	/**
	 * What the user has seen in this tab. The next page can be on its way before the server knows, and
	 * a screen that was open before still has them as new.
	 */
	const seenKeys = new Set( JSON.parse( window.sessionStorage.getItem( SEEN_KEY ) ) );

	/** What is gone on this page. A screen that was open before still has it. */
	const goneKeys = new Set();

	/** The address of the screen on which the box opened. */
	let openedAt = '';

	/** The notifications, while they load and after that. */
	let loading;

	const getButton = () => document.getElementById( 'wp-admin-notifications-button' );
	const getItems = ( selector = '' ) => Array.from( tray.querySelectorAll( `.wp-admin-notifications__item:not([hidden])${ selector }` ) );
	const isOpen = () => tray.matches( ':popover-open' );

	// The browser would close it with a click on "Undo", which is outside of it.
	tray.popover = 'manual';

	/**
	 * Sends a request, which also arrives when a link in the tray leaves the page.
	 *
	 * @param {string}     action The action.
	 * @param {string[][]} data   The names and values.
	 * @return {Promise<Response>} The response.
	 */
	function request( action, data = [] ) {
		const body = new FormData();
		[ [ 'action', action ], [ '_ajax_nonce', tray.dataset.nonce ], ...data ].forEach( ( [ name, value ] ) => body.append( name, value ) );
		return window.fetch( ajaxurl, { method: 'POST', body, keepalive: true } );
	}

	/**
	 * Saves what the user did.
	 *
	 * @param {string[]} keys  The notices.
	 * @param {string}   state `seen`, `closed`, or `open` after it was closed.
	 */
	function send( keys, state ) {
		// If it does not arrive, they are new again.
		request( 'admin-notifications', [ [ 'state', state ], ...keys.map( ( key ) => [ 'keys[]', key ] ) ] ).catch( () => {} );
	}

	/* ── What waits for the user ── */

	/**
	 * Adds an element to the page, and waits until it has loaded.
	 *
	 * @param {string} name  `script` or `link`.
	 * @param {Object} props Its properties.
	 * @return {Promise} Fails when it does not load.
	 */
	const addElement = ( name, props ) => new Promise( ( resolve, reject ) => {
		const element = Object.assign( document.createElement( name ), props );
		element.onload = resolve;
		element.onerror = () => {
			element.remove();
			reject( new Error( `Failed to load ${ props.src || props.href }` ) );
		};
		document.head.append( element );
	} );

	/** Loads the notifications, once. */
	function load() {
		if ( loading ) {
			return loading;
		}
		const count = getButton()?.querySelector( '.wp-admin-notifications__count:not([hidden])' );
		const number = Number( count?.textContent.replace( /\D/g, '' ) ?? 0 );
		deck.querySelector( 'p' )?.remove();
		if ( number ) {
			const wait = document.createElement( 'div' );
			// From this number on, the package has filters.
			wait.className = `wp-admin-notifications__wait${ number >= 6 ? ' has-filters' : '' }`;
			wait.ariaHidden = 'true';
			wait.innerHTML = '<i></i><b></b><b></b><b></b>';
			deck.append( wait );
		}
		loading = ( async () => {
			const { scripts, style } = JSON.parse( document.getElementById( 'wp-admin-notifications-config' ).textContent );
			const styles = addElement( 'link', { rel: 'stylesheet', href: style } );
			for ( const { id, src, before, after } of scripts ) {
				// Another part of the admin can have loaded it in the meantime.
				if ( document.getElementById( `${ id }-js` ) ) {
					continue;
				}
				if ( before ) {
					document.head.append( Object.assign( document.createElement( 'script' ), { textContent: before } ) );
				}
				await addElement( 'script', { id: `${ id }-js`, src, async: false } );
				if ( after ) {
					document.head.append( Object.assign( document.createElement( 'script' ), { textContent: after } ) );
				}
			}
			await styles;
			wp.adminAppNotifications.mount( deck, tray, number );
		} )().catch( ( error ) => {
			window.console.error( error );
			loading = undefined;
			const text = document.createElement( 'p' );
			text.textContent = __( 'Your notifications could not be loaded. Close this and try again.' );
			deck.querySelector( '.wp-admin-notifications__wait' )?.remove();
			deck.append( text );
		} );
		return loading;
	}

	/**
	 * Shows how many wait for the user.
	 *
	 * @param {Object}  summary          See `wp_get_notification_summary()`.
	 * @param {number}  summary.number   How many.
	 * @param {boolean} summary.isBroken Whether something does not work.
	 */
	function showNumber( { number, isBroken } ) {
		const button = getButton();
		const count = button?.querySelector( '.wp-admin-notifications__count' );
		if ( ! count ) {
			return;
		}
		count.hidden = ! number;
		count.textContent = number > 99 ? '99+' : number.toLocaleString( document.documentElement.lang || undefined );
		count.classList.toggle( 'has-problem', isBroken );
		/* translators: %s: Number of notifications. */
		const label = sprintf( _n( 'Notifications, %s waits for you', 'Notifications, %s wait for you', number ), number.toLocaleString( document.documentElement.lang || undefined ) );
		button.setAttribute( 'aria-label', number ? label : __( 'Notifications' ) );
	}

	/* ── The notices of plugins ── */

	/**
	 * Shows the notices of plugins in the box, or what waits for the user.
	 *
	 * @param {boolean} isPlugins Whether to show the notices.
	 */
	function showPlugins( isPlugins ) {
		tray.classList.toggle( 'is-plugins', isPlugins );
		if ( isOpen() ) {
			( isPlugins ? tray.querySelector( '.wp-admin-notifications__back' ) : tray ).focus( { preventScroll: true } );
		}
	}

	/** Shows how many notices each plugin has, after some came or went. */
	function update() {
		const items = getItems();
		const plugins = Array.from( tray.querySelectorAll( '.wp-admin-notifications__plugin' ) );
		plugins.forEach( ( plugin ) => {
			const own = items.filter( ( item ) => plugin.contains( item ) );
			plugin.hidden = ! own.length;
			plugin.querySelector( '.wp-admin-notifications__number' ).textContent = own.length > 1 ? own.length.toLocaleString() : '';
			if ( own.length && own[ 0 ].previousElementSibling ) {
				const copy = own[ 0 ].cloneNode( true );
				copy.querySelectorAll( 'script, style, .screen-reader-text, .notice-dismiss, .wp-admin-notifications__dismiss' ).forEach( ( element ) => element.remove() );
				// The same as `OWN_LINE` in PHP.
				copy.querySelectorAll( 'p, div, h1, h2, h3, h4, h5, h6, li, br, tr, button, .button' ).forEach( ( element ) => {
					element.before( ' ' );
					element.after( ' ' );
				} );
				plugin.querySelector( '.wp-admin-notifications__first' ).textContent = copy.textContent.replace( /\s+/g, ' ' ).trim();
			}
		} );
		const number = plugins.filter( ( { hidden } ) => ! hidden ).length;
		tray.querySelector( '.wp-admin-notifications__empty' ).hidden = number > 0;
		foot.hidden = ! number;
		foot.querySelector( 'span' ).textContent = sprintf(
			/* translators: 1: Such as "8 messages", 2: Such as "7 plugins". */
			__( '%1$s from %2$s' ),
			/* translators: %s: Number of messages. */
			sprintf( _n( '%s message', '%s messages', items.length ), items.length.toLocaleString() ),
			/* translators: %s: Number of plugins. */
			sprintf( _n( '%s plugin', '%s plugins', number ), number.toLocaleString() )
		);
	}

	/**
	 * Gets the notices that WordPress keeps again, because a script created or removed one.
	 */
	async function refreshStored() {
		const response = await request( 'admin-notifications-stored' );
		const { success, data } = response.ok ? await response.json() : {};
		if ( ! success ) {
			return;
		}
		const template = document.createElement( 'template' );
		template.innerHTML = data.html;
		const known = getItems( '.is-stored' ).map( ( item ) => item.dataset.key );
		tray.querySelectorAll( '.wp-admin-notifications__item.is-stored' ).forEach( ( item ) => item.remove() );
		Array.from( template.content.children ).reverse().forEach( ( plugin ) => {
			const items = Array.from( plugin.querySelectorAll( '.wp-admin-notifications__item' ) );
			const current = Array.from( tray.querySelectorAll( '.wp-admin-notifications__plugin' ) ).find( ( { dataset } ) => dataset.source === plugin.dataset.source );
			if ( current ) {
				current.querySelector( 'ul' ).prepend( ...items );
				current.querySelector( '.wp-admin-notifications__first' ).textContent = plugin.querySelector( '.wp-admin-notifications__first' ).textContent;
			} else {
				tray.querySelector( '.wp-admin-notifications__sources' ).prepend( plugin );
			}
			items.filter( ( { dataset } ) => ! known.includes( dataset.key ) ).forEach( ( item ) => wp.a11y.speak( item.querySelector( 'strong' ).textContent ) );
		} );
		update();
		showNumber( data );
		tray.dispatchEvent( new Event( 'wp-notifications-changed' ) );
		jQuery( document ).trigger( 'wp-notice-added' );
	}

	/** Reads out the problem on the page once, because it is there before a screen reader listens. */
	function speakProblem() {
		const problem = document.querySelector( '.wp-admin-notifications-problem' );
		if ( ! problem ) {
			return;
		}
		if ( seenKeys.has( problem.dataset.key ) ) {
			problem.remove();
		} else if ( problem.dataset.key !== window.sessionStorage.getItem( SPOKEN_KEY ) ) {
			window.sessionStorage.setItem( SPOKEN_KEY, problem.dataset.key );
			wp.a11y.speak( Array.from( problem.querySelectorAll( 'strong, span' ), ( { textContent } ) => textContent ).join( ': ' ) );
		}
	}

	/** Marks the buttons that close a notice, for the styles. `common.js` adds some, and plugins have their own. */
	function markCloseButtons() {
		// An observer also hears about a class that was there before, and would never stop.
		const mark = ( element, name ) => element && ! element.classList.contains( name ) && element.classList.add( name );
		tray.querySelectorAll( '.notice-dismiss, .wp-admin-notifications__notice [class*="dismiss"]:empty' ).forEach( ( button ) => {
			mark( button, 'wp-admin-notifications__dismiss' );
			mark( button.closest( '.wp-admin-notifications__item' ), 'can-close' );
		} );
	}

	/** Hides the items whose notice a plugin has removed or hidden. A script can show it again. */
	function hideEmptyItems() {
		tray.querySelectorAll( '.wp-admin-notifications__item' ).forEach( ( item ) => {
			const parts = item.querySelectorAll( '.wp-admin-notifications__notice > :not(script, style, link)' );
			const isEmpty = goneKeys.has( item.dataset.key ) || Array.from( parts ).every( ( part ) => 'none' === window.getComputedStyle( part ).display );
			if ( isEmpty === item.hidden ) {
				return;
			}
			const hadFocus = item.contains( document.activeElement ) || document.activeElement === document.body;
			item.hidden = isEmpty;
			update();
			if ( isEmpty && hadFocus && isOpen() ) {
				tray.focus();
			}
		} );
	}

	/**
	 * Hides the notices of a plugin, or shows them again.
	 *
	 * @param {string[]} keys     The notices.
	 * @param {boolean}  isHidden Whether to hide them.
	 */
	function hide( keys, isHidden ) {
		keys.forEach( ( key ) => goneKeys[ isHidden ? 'add' : 'delete' ]( key ) );
		send( keys, isHidden ? 'closed' : 'open' );
		hideEmptyItems();
	}

	/* ── The box ── */

	/** Closes the box, and gives the focus back. */
	function close() {
		const hadFocus = tray.contains( document.activeElement );
		tray.hidePopover();
		if ( hadFocus ) {
			getButton()?.focus( { preventScroll: true } );
		}
	}

	/** Runs when the page shows a screen, also when it is the same one with new data. */
	function start() {
		if ( isOpen() && openedAt !== window.location.href ) {
			tray.hidePopover();
		}
		hideEmptyItems();
		update();
	}

	// Not `toggle`: it comes later, and only once when the box closes right after it opened.
	tray.addEventListener( 'beforetoggle', ( event ) => {
		const willOpen = 'open' === event.newState;
		getButton()?.setAttribute( 'aria-expanded', willOpen );
		getButton()?.closest( 'li' ).classList.toggle( 'is-open', willOpen );
		if ( ! willOpen ) {
			return;
		}
		openedAt = window.location.href;
		const problem = document.querySelector( '.wp-admin-notifications-problem' );
		// Its button leads to the notice.
		const isProblem = !! problem?.contains( document.activeElement );
		const plugin = isProblem && getItems().find( ( { dataset } ) => dataset.key === problem.dataset.key )?.closest( 'details' );
		if ( plugin ) {
			plugin.open = true;
			// The browser first moves the focus to the box.
			setTimeout( () => plugin.querySelector( 'summary' ).focus() );
		}
		showPlugins( isProblem );
		problem?.remove();
		load();
		tray.dispatchEvent( new Event( 'wp-notifications-open' ) );

		const keys = getItems( '.is-new' ).map( ( item ) => {
			item.classList.remove( 'is-new' );
			return item.dataset.key;
		} );
		if ( keys.length ) {
			keys.forEach( ( key ) => seenKeys.add( key ) );
			window.sessionStorage.setItem( SEEN_KEY, JSON.stringify( Array.from( seenKeys ) ) );
			send( keys, 'seen' );
		}
	} );

	tray.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '.wp-admin-notifications__foot' ) ) {
			showPlugins( true );
		} else if ( event.target.closest( '.wp-admin-notifications__back' ) ) {
			showPlugins( false );
			foot.focus( { preventScroll: true } );
		} else if ( event.target.closest( '.wp-admin-notifications__hide' ) ) {
			const plugin = event.target.closest( '.wp-admin-notifications__plugin' );
			const keys = getItems().filter( ( item ) => plugin.contains( item ) ).map( ( item ) => item.dataset.key );
			hide( keys, true );
			tray.focus( { preventScroll: true } );
			wp.adminAppNotifications?.showMessage( {
				content: __( 'Hidden for 30 days' ),
				actions: [ { label: __( 'Undo' ), onClick: () => hide( keys, false ) } ],
			} );
		}
	} );

	// Some plugins show a notice again that was closed, because they never save it.
	tray.addEventListener( 'click', ( event ) => {
		const item = event.target.closest( '.wp-admin-notifications__dismiss' )?.closest( '.wp-admin-notifications__item' );
		if ( item ) {
			goneKeys.add( item.dataset.key );
			send( [ item.dataset.key ], 'closed' );
		}
	}, true );

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' !== event.key || event.defaultPrevented || ! isOpen() ) {
			return;
		}
		event.preventDefault();
		if ( tray.classList.contains( 'is-plugins' ) ) {
			showPlugins( false );
		} else {
			close();
		}
	} );

	document.addEventListener( 'pointerdown', ( event ) => {
		if ( isOpen() && ! tray.contains( event.target ) && ! event.target.closest( '#wp-admin-bar-notifications, .components-snackbar-list, .wp-admin-notifications__message' ) ) {
			tray.hidePopover();
		}
	}, true );

	// The button can be another element on the next screen.
	[ 'pointerover', 'focusin' ].forEach( ( name ) => document.addEventListener( name, ( event ) => {
		if ( event.target.closest?.( '#wp-admin-notifications-button' ) ) {
			load();
		}
	} ) );

	new MutationObserver( () => {
		hideEmptyItems();
		markCloseButtons();
	} ).observe( tray.querySelector( '#wp-admin-notifications-plugins' ), { childList: true, subtree: true, attributeFilter: [ 'class', 'hidden', 'style' ] } );
	// From the store `core/notices`.
	document.addEventListener( 'wp-persistent-notices-changed', refreshStored );
	// From the notifications, after the user finished one.
	tray.addEventListener( 'wp-notifications-number', ( { detail } ) => showNumber( detail ) );
	document.addEventListener( 'wp-admin-screen-shown', () => {
		start();
		speakProblem();
	} );
	start();
	markCloseButtons();
	// A screen reader first has to know the element that it is read out from.
	window.addEventListener( 'load', () => {
		setTimeout( speakProblem, 500 );
		// The box should have the first ones when it opens, also on a phone, where nothing comes close to the bell before.
		if ( ! window.navigator.connection?.saveData ) {
			( window.requestIdleCallback || setTimeout )( load );
		}
	} );
}() );
