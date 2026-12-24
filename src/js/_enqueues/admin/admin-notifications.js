/**
 * The notifications in the toolbar: how many are new, and what the user has seen.
 *
 * PHP prints the tray, and the browser opens it. See `admin-notifications.php`. The admin app
 * replaces what is in the tray when another screen opens, so nothing here keeps an element of it.
 *
 * @output wp-admin/js/admin-notifications.js
 */

/* global ajaxurl */

( function() {
	const { __, _n, sprintf } = wp.i18n;
	const SPOKEN_KEY = 'wp-admin-spoken-notification';
	const tray = document.getElementById( 'wp-admin-notifications' );

	/** A screen that was open before still has them as new. */
	const seenKeys = new Set();

	const getButton = () => document.getElementById( 'wp-admin-notifications-button' );
	const getItems = ( selector = '' ) => Array.from( tray.querySelectorAll( `.wp-admin-notifications__item${ selector }` ) );

	/**
	 * Saves what the user did.
	 *
	 * @param {string[]} keys  The notifications.
	 * @param {string}   state `seen` or `closed`.
	 */
	function send( keys, state ) {
		const body = new FormData();
		body.append( 'action', 'admin-notifications' );
		body.append( '_ajax_nonce', tray.dataset.nonce );
		body.append( 'state', state );
		keys.forEach( ( key ) => body.append( 'keys[]', key ) );
		// It also has to arrive when a link in the tray leaves the page. If it does not, they are new again.
		window.fetch( ajaxurl, { method: 'POST', body, keepalive: true } ).catch( () => {} );
	}

	/** Shows how many are new, and whether there is a problem. */
	function update() {
		const items = getItems( '.is-new' );
		const button = getButton();
		tray.querySelector( '.wp-admin-notifications__empty' ).hidden = getItems().length > 0;
		if ( ! button ) {
			return;
		}
		const count = button.querySelector( '.wp-admin-notifications__count' );
		count.hidden = ! items.length;
		count.textContent = items.length.toLocaleString();
		count.classList.toggle( 'has-problem', items.some( ( item ) => item.matches( '.is-error' ) ) );
		button.setAttribute(
			'aria-label',
			items.length
				/* translators: %d: Number of new notifications. */
				? sprintf( _n( 'Notifications, %d new', 'Notifications, %d new', items.length ), items.length )
				: __( 'Notifications' )
		);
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
		markAsOld( ( item ) => seenKeys.has( item.dataset.key ) );
		update();
	}

	/** Removes the items whose notice a plugin has removed. */
	function removeEmptyItems() {
		getItems().forEach( ( item ) => {
			const notice = item.querySelector( '.wp-admin-notifications__notice' );
			if ( ! notice.querySelector( ':scope > :not(script, style, link)' ) ) {
				const hadFocus = item.contains( document.activeElement ) || document.activeElement === document.body;
				item.remove();
				update();
				if ( hadFocus && tray.matches( ':popover-open' ) ) {
					tray.focus();
				}
			}
		} );
	}

	tray.addEventListener( 'toggle', ( event ) => {
		const isOpen = 'open' === event.newState;
		getButton()?.setAttribute( 'aria-expanded', isOpen );
		if ( ! isOpen ) {
			// They stay marked while the user reads.
			markAsOld();
			return;
		}
		const keys = getItems( '.is-new' ).map( ( item ) => item.dataset.key );
		document.querySelectorAll( '.wp-admin-notifications-problem' ).forEach( ( element ) => element.remove() );
		if ( keys.length ) {
			keys.forEach( ( key ) => seenKeys.add( key ) );
			send( keys, 'seen' );
			const button = getButton();
			button.querySelector( '.wp-admin-notifications__count' ).hidden = true;
			button.setAttribute( 'aria-label', __( 'Notifications' ) );
		}
	} );

	// Some plugins show a notice again that was closed, because they never save it.
	tray.addEventListener( 'click', ( event ) => {
		const item = event.target.closest( '.notice-dismiss, [class*="dismiss"]:empty' )?.closest( '.wp-admin-notifications__item' );
		if ( item ) {
			send( [ item.dataset.key ], 'closed' );
		}
	}, true );

	new MutationObserver( removeEmptyItems ).observe( tray, { childList: true, subtree: true } );
	document.addEventListener( 'wp-admin-screen-shown', () => {
		start();
		speakProblem();
	} );
	start();
	// A screen reader first has to know the element that it is read out from.
	window.addEventListener( 'load', () => setTimeout( speakProblem, 500 ) );
}() );
