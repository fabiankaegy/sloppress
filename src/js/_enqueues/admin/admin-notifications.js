/**
 * The notifications in the toolbar: how many are new, and what the user has seen.
 *
 * PHP prints the tray, and the browser opens it. See `admin-notifications.php`. The admin app
 * replaces what is in the tray when another screen opens, so nothing here keeps an element of it.
 *
 * @output wp-admin/js/admin-notifications.js
 */

/* global ajaxurl, jQuery */

( function() {
	const { __, _n, sprintf } = wp.i18n;
	const SEEN_KEY = 'wp-admin-seen-notifications';
	const SPOKEN_KEY = 'wp-admin-spoken-notification';
	const tray = document.getElementById( 'wp-admin-notifications' );

	/**
	 * What the user has seen in this tab. The next page can be on its way before the server knows, and
	 * a screen that was open before still has them as new.
	 */
	const seenKeys = new Set( JSON.parse( window.sessionStorage.getItem( SEEN_KEY ) ) );

	/** What is gone on this page. A screen that was open before still has it. */
	const goneKeys = new Set();

	const getButton = () => document.getElementById( 'wp-admin-notifications-button' );
	const getItems = ( selector = '' ) => Array.from( tray.querySelectorAll( `.wp-admin-notifications__item:not([hidden])${ selector }` ) );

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
	 * @param {string[]} keys  The notifications.
	 * @param {string}   state `seen` or `closed`.
	 */
	function send( keys, state ) {
		// If it does not arrive, they are new again.
		request( 'admin-notifications', [ [ 'state', state ], ...keys.map( ( key ) => [ 'keys[]', key ] ) ] ).catch( () => {} );
	}

	/**
	 * Gets the notices that WordPress keeps again, because a script created or removed one.
	 */
	async function refreshStored() {
		const response = await request( 'admin-notifications-stored' );
		const template = document.createElement( 'template' );
		template.innerHTML = response.ok ? await response.text() : '';
		if ( ! response.ok ) {
			return;
		}
		const known = getItems( '.is-stored' ).map( ( item ) => item.dataset.key );
		getItems( '.is-stored' ).forEach( ( item ) => item.remove() );
		const [ problems, others ] = tray.querySelectorAll( '.wp-admin-notifications__content > ul' );
		// The newest one is the first.
		Array.from( template.content.children ).reverse().forEach( ( item ) => {
			( item.matches( '.is-error' ) ? problems : others ).prepend( item );
			if ( ! known.includes( item.dataset.key ) ) {
				wp.a11y.speak( item.querySelector( 'strong' ).textContent );
			}
		} );
		update();
		jQuery( document ).trigger( 'wp-notice-added' );
	}

	/** Shows how many are new, and whether there is a problem. */
	function update() {
		const items = getItems( '.is-new' );
		const button = getButton();
		tray.querySelector( '.wp-admin-notifications__empty' ).hidden = getItems().length > 0;
		tray.querySelectorAll( 'h3' ).forEach( ( title ) => {
			title.hidden = ! getItems( '.is-error' ).length || ! title.nextElementSibling.querySelector( ':scope > :not([hidden])' );
		} );
		if ( ! button ) {
			return;
		}
		const count = button.querySelector( '.wp-admin-notifications__count' );
		count.hidden = ! items.length;
		count.textContent = items.length.toLocaleString();
		count.classList.toggle( 'has-problem', items.some( ( item ) => item.matches( '.is-error' ) ) );
		button.setAttribute( 'aria-label', __( 'Notifications' ) );
		if ( items.length ) {
			/* translators: %d: Number of new notifications. */
			button.setAttribute( 'aria-label', sprintf( _n( 'Notifications, %d new', 'Notifications, %d new', items.length ), items.length ) );
		}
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

	/**
	 * Removes the marks of the new ones.
	 *
	 * @param {Function} filter Which of them. All by default.
	 */
	function markAsOld( filter = () => true ) {
		getItems( '.is-new' ).filter( filter ).forEach( ( item ) => {
			item.classList.remove( 'is-new' );
			item.querySelector( '.wp-admin-notifications__source .screen-reader-text' )?.remove();
		} );
	}

	/** Runs when the page shows a screen. */
	function start() {
		if ( tray.matches( ':popover-open' ) ) {
			tray.hidePopover();
		}
		getItems().filter( ( item ) => goneKeys.has( item.dataset.key ) ).forEach( ( item ) => item.remove() );
		hideEmptyItems();
		markAsOld( ( item ) => seenKeys.has( item.dataset.key ) );
		update();
	}

	/** Marks the buttons that close a notice, for the styles. `common.js` adds some, and plugins have their own. */
	function markCloseButtons() {
		// An observer also hears about a class that was there before, and would never stop.
		const mark = ( element, name ) => element && ! element.classList.contains( name ) && element.classList.add( name );
		tray.querySelectorAll( '.notice-dismiss, [class*="dismiss"]:empty' ).forEach( ( button ) => {
			mark( button, 'wp-admin-notifications__dismiss' );
			mark( button.closest( '.wp-admin-notifications__item' ), 'can-close' );
		} );
	}

	/** Hides the items whose notice a plugin has removed or hidden. A script can show it again. */
	function hideEmptyItems() {
		tray.querySelectorAll( '.wp-admin-notifications__item' ).forEach( ( item ) => {
			const parts = item.querySelectorAll( '.wp-admin-notifications__notice > :not(script, style, link)' );
			const isEmpty = Array.from( parts ).every( ( part ) => 'none' === window.getComputedStyle( part ).display );
			if ( isEmpty === item.hidden ) {
				return;
			}
			const hadFocus = item.contains( document.activeElement ) || document.activeElement === document.body;
			item.hidden = isEmpty;
			goneKeys[ isEmpty ? 'add' : 'delete' ]( item.dataset.key );
			update();
			if ( isEmpty && hadFocus && tray.matches( ':popover-open' ) ) {
				tray.focus();
			}
		} );
	}

	// Not `toggle`: it comes later, and only once when the tray closes right after it opened.
	tray.addEventListener( 'beforetoggle', ( event ) => {
		const isOpen = 'open' === event.newState;
		getButton()?.setAttribute( 'aria-expanded', isOpen );
		getButton()?.closest( 'li' ).classList.toggle( 'is-open', isOpen );
		if ( ! isOpen ) {
			// They stay marked while the user reads.
			markAsOld();
			return;
		}
		const keys = getItems( '.is-new' ).map( ( item ) => item.dataset.key );
		const problem = document.querySelector( '.wp-admin-notifications-problem' );
		if ( problem ) {
			// The browser can not give the focus back to its button.
			const hadFocus = problem.contains( document.activeElement );
			problem.remove();
			if ( hadFocus ) {
				getButton()?.focus();
			}
		}
		if ( keys.length ) {
			keys.forEach( ( key ) => seenKeys.add( key ) );
			window.sessionStorage.setItem( SEEN_KEY, JSON.stringify( Array.from( seenKeys ) ) );
			send( keys, 'seen' );
			const button = getButton();
			button.querySelector( '.wp-admin-notifications__count' ).hidden = true;
			button.setAttribute( 'aria-label', __( 'Notifications' ) );
		}
	} );

	// Some plugins show a notice again that was closed, because they never save it.
	tray.addEventListener( 'click', ( event ) => {
		const item = event.target.closest( '.wp-admin-notifications__dismiss' )?.closest( '.wp-admin-notifications__item' );
		if ( item ) {
			send( [ item.dataset.key ], 'closed' );
		}
	}, true );

	new MutationObserver( () => {
		hideEmptyItems();
		markCloseButtons();
	} ).observe( tray, { childList: true, subtree: true, attributeFilter: [ 'class', 'hidden', 'style' ] } );
	// From the store `core/notices`.
	document.addEventListener( 'wp-persistent-notices-changed', refreshStored );
	document.addEventListener( 'wp-admin-screen-shown', () => {
		start();
		speakProblem();
	} );
	start();
	markCloseButtons();
	// A screen reader first has to know the element that it is read out from.
	window.addEventListener( 'load', () => setTimeout( speakProblem, 500 ) );
}() );
