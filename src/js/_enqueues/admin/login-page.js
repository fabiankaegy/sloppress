/**
 * The login page, without a new page for an error and between the forms.
 *
 * Everything works without this script. It asks for the same pages as the browser would, and only takes over an answer
 * that it knows. Any other answer, for example the second step of a plugin, is shown as it is. It never sends a form again,
 * because a password that is sent twice counts as two attempts.
 *
 * @output wp-admin/js/login-page.js
 */

/* `document.write()` shows an answer of the server as a page. */
/* jshint evil: true */

( function() {
	const IN_PLACE = 'login-in-place';
	const parser   = new window.DOMParser();

	/** What was open before, by address, with the elements and what listens to them. */
	const pages  = new Map();
	let login    = document.getElementById( 'loginform' ) ? window.location.href : null;
	let current  = window.location.href;
	let isBusy   = false;
	let isByKey  = false;
	let requests = 0;

	const status = document.createElement( 'div' );
	status.className = 'screen-reader-text';
	status.setAttribute( 'role', 'status' );
	document.body.append( status );

	const getForm = ( page ) => page.querySelector( '#login > form' );

	/**
	 * Requests a page. The server puts the address of a redirect into a header, because browsers do not tell it.
	 *
	 * @param {string} url       The address.
	 * @param {Object} [options] What fetch() takes.
	 * @return {Promise<Response>} The answer.
	 */
	const request = ( url, options ) => window.fetch( url, {
		...options,
		redirect: 'manual',
		headers: { 'X-WP-Login': '1' }
	} );

	/**
	 * Checks if a page has the same form, and nothing that needs a page of its own.
	 *
	 * @param {Document}        page The page.
	 * @param {HTMLFormElement} form The form that is open.
	 * @return {boolean} Whether it does.
	 */
	const hasSameForm = ( page, form ) => {
		const other    = getForm( page );
		const getNames = ( element ) => [ element.id, element.getAttribute( 'action' ), ...[ ...element.elements ].map( ( field ) => field.name ).filter( Boolean ) ].join( ' ' );

		return !! page.getElementById( IN_PLACE ) && !! other && getNames( other ) === getNames( form );
	};

	/** Returns the elements between the title and the form, which are the messages. */
	const getMessages = ( page ) => {
		const messages = [];
		let element    = getForm( page ).previousElementSibling;

		while ( element && ! element.matches( 'h1' ) ) {
			messages.unshift( element );
			element = element.previousElementSibling;
		}
		return messages;
	};

	const showMessages = ( form, messages ) => {
		getMessages( document ).forEach( ( element ) => element.remove() );
		messages.forEach( ( element ) => {
			if ( 'login_error' === element.id ) {
				element.setAttribute( 'role', 'alert' );
			}
			form.before( document.importNode( element, true ) );
		} );
	};

	const setBusy = ( form, value ) => {
		isBusy = value;
		form.querySelector( '.submit' )?.classList.toggle( 'is-busy', value );
		form.setAttribute( 'aria-busy', value );
	};

	/**
	 * Shows what the server says about the form that is open.
	 *
	 * @param {HTMLFormElement} form The form.
	 * @param {Document}        page The answer.
	 */
	const showAnswer = ( form, page ) => {
		showMessages( form, getMessages( page ) );

		for ( const field of form.elements ) {
			const other = field.id && page.getElementById( field.id );
			if ( ! other ) {
				continue;
			}
			for ( const name of [ 'aria-invalid', 'aria-describedby' ] ) {
				if ( other.hasAttribute( name ) ) {
					field.setAttribute( name, other.getAttribute( name ) );
				} else {
					field.removeAttribute( name );
				}
			}
		}

		const login    = form.querySelector( '#user_login' );
		const password = form.querySelector( '#user_pass' );
		login.value    = page.getElementById( 'user_login' ).value;
		if ( password ) {
			password.value = '';
		}
		( password && login.value ? password : login ).focus();
	};

	/**
	 * Shows an answer that this script does not know, as if the browser had loaded it.
	 *
	 * @param {string} html The answer.
	 */
	const showPage = ( html ) => {
		document.open();
		document.write( html );
		document.close();
	};

	document.addEventListener( 'submit', async ( event ) => {
		const form = event.target;
		if ( event.defaultPrevented || form !== getForm( document ) || ! document.getElementById( IN_PLACE ) || new URL( form.action ).origin !== window.location.origin ) {
			return;
		}
		event.preventDefault();
		if ( isBusy ) {
			return;
		}

		const data   = new URLSearchParams( new window.FormData( form ) );
		const button = event.submitter || form.querySelector( '#wp-submit' );
		data.append( button.name, button.value );
		setBusy( form, true );

		let answer, html;
		try {
			answer = await request( form.action, { method: 'POST', body: data } );
			html   = await answer.text();
		} catch ( error ) {
			setBusy( form, false );
			const message = document.getElementById( 'login-offline' ).content.cloneNode( true );
			showMessages( form, [ ...message.children ] );
			return;
		}

		const address = answer.headers.get( 'X-WP-Login-Redirect' );
		if ( address && /^https?:$/.test( new URL( address, window.location.href ).protocol ) ) {
			// It stays busy until the next page is there.
			window.location.assign( address );
			return;
		}
		if ( address || 'opaqueredirect' === answer.type || ! ( answer.headers.get( 'Content-Type' ) || '' ).includes( 'html' ) ) {
			// A plugin leads somewhere, and only a new request without the password can find out where.
			window.location.assign( window.location.href );
			return;
		}

		const page = parser.parseFromString( html, 'text/html' );
		if ( ! answer.ok || ! hasSameForm( page, form ) ) {
			showPage( html );
			return;
		}
		setBusy( form, false );
		showAnswer( form, page );
	} );

	/* From one form to the other. */

	const getElements = ( page ) => [ page.getElementById( 'login' ), page.querySelector( '.language-switcher' ) ];

	/**
	 * Shows another form.
	 *
	 * @param {string} url Its address.
	 */
	const openPage = ( url ) => {
		const page     = pages.get( url );
		const elements = getElements( document );
		const name     = document.getElementById( 'user_login' ).value;
		pages.set( current, { title: document.title, className: document.body.className, elements } );
		current = url;

		document.title          = page.title;
		document.body.className = page.className;
		elements.forEach( ( element, index ) => {
			if ( element && page.elements[ index ] ) {
				element.replaceWith( page.elements[ index ] );
			}
		} );

		// An error was about what someone sent before.
		const error = document.getElementById( 'login_error' );
		if ( error ) {
			error.remove();
			document.querySelectorAll( '#login [aria-describedby="login_error"]' ).forEach( ( field ) => {
				field.removeAttribute( 'aria-describedby' );
				field.removeAttribute( 'aria-invalid' );
			} );
		}

		const title     = document.querySelector( '.login-title' );
		const field     = document.getElementById( 'user_login' );
		field.value     = name || field.value;
		title.tabIndex  = -1;
		// On a touch screen, the keyboard would cover the form.
		( window.matchMedia( '(pointer: coarse)' ).matches ? title : field ).focus();
		status.textContent = title.textContent;
	};

	document.addEventListener( 'click', async ( event ) => {
		const link = event.target.closest( '#nav a' );
		if ( ! link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target || ! document.getElementById( IN_PLACE ) ) {
			return;
		}

		// The scripts of the login only run when it opens as a page. So it has to be there from before, with its address.
		const isLogin = link.matches( '.wp-login-log-in' );
		const url     = isLogin ? login : link.href;
		if ( isBusy || ! url || ! ( isLogin ? pages.has( url ) : link.matches( '.wp-login-lost-password' ) ) || new URL( url ).origin !== window.location.origin ) {
			return;
		}
		event.preventDefault();

		if ( ! pages.has( url ) ) {
			const number = ++requests;
			try {
				const answer = await request( url );
				const page   = parser.parseFromString( await answer.text(), 'text/html' );
				if ( number !== requests ) {
					return;
				}
				if ( ! answer.ok || ! page.getElementById( IN_PLACE ) || ! page.getElementById( 'lostpasswordform' ) ) {
					throw new Error();
				}
				pages.set( url, {
					title: page.title,
					className: page.body.className.replace( 'no-js', 'js' ),
					elements: getElements( page ).map( ( element ) => element && document.importNode( element, true ) )
				} );
			} catch ( error ) {
				window.location.assign( url );
				return;
			}
		}

		window.history.replaceState( { login: current }, '' );
		window.history.pushState( { login: url }, '', url );
		openPage( url );
	} );

	window.addEventListener( 'popstate', ( event ) => {
		const url = event.state && event.state.login;
		if ( ! url || url === current ) {
			return;
		}
		if ( pages.has( url ) ) {
			openPage( url );
		} else {
			window.location.reload();
		}
	} );

	/* A step after the password, such as a code. Each one that is done gives the browser a new cookie, so it is sent once. */

	const step = document.getElementById( 'loginstepform' );
	if ( step ) {
		const code  = step.querySelector( '[data-digits]' );
		const error = document.getElementById( 'login_error' );

		// The script for passkeys sends the form on its own.
		document.addEventListener( 'submit', ( event ) => {
			if ( event.target !== step || event.defaultPrevented ) {
				return;
			}
			if ( isBusy ) {
				event.preventDefault();
				return;
			}
			setBusy( step, true );
		} );

		// Someone stopped the request, with the Escape key or in the browser.
		const stop = () => setBusy( step, false );
		document.addEventListener( 'keydown', ( event ) => 'Escape' === event.key && stop() );
		window.navigation?.addEventListener( 'navigateerror', stop );

		window.addEventListener( 'pageshow', ( event ) => {
			if ( ! event.persisted ) {
				return;
			}
			// Someone came back, and the answer from before does not work anymore. A reload could send the old code again.
			const url = new URL( step.action );
			for ( const name of [ 'redirect_to', 'interim-login', 'customize-login', 'way', 'for' ] ) {
				const field = step.elements.namedItem( name );
				if ( field ) {
					url.searchParams.set( name, field.value );
				}
			}
			window.location.replace( url );
		} );

		if ( code && error ) {
			code.setAttribute( 'aria-invalid', 'true' );
			code.setAttribute( 'aria-describedby', 'login_error' );
		} else if ( code ) {
			// Not after a wrong code: a browser that fills it in again would use up all attempts.
			const sendWhenComplete = () => {
				if ( ! isBusy && code.value.replace( /\D/g, '' ).length === Number( code.dataset.digits ) ) {
					step.requestSubmit( document.getElementById( 'wp-submit' ) );
				}
			};
			code.addEventListener( 'input', ( event ) => event.isComposing || sendWhenComplete() );

			// It can be there before this script. After a new code, a reload or a step back, it is an old one.
			const [ navigation ] = window.performance.getEntriesByType( 'navigation' );
			if ( navigation && 'navigate' === navigation.type && ! document.getElementById( 'login-message' ) ) {
				sendWhenComplete();
			}
		}
	}

	/* The language changes right after the choice. */

	document.addEventListener( 'pointerdown', () => {
		isByKey = false;
	} );
	document.addEventListener( 'keydown', () => {
		isByKey = true;
	} );
	document.addEventListener( 'change', ( event ) => {
		if ( 'language-switcher-locales' !== event.target.id ) {
			return;
		}
		// With the arrow keys, each language on the way is a choice in some browsers. So there is a button for that.
		if ( isByKey ) {
			event.target.form.querySelector( '[type="submit"]' ).classList.remove( 'hide-if-js' );
		} else {
			event.target.form.submit();
		}
	} );
}() );
