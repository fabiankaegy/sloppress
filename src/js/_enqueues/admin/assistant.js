/**
 * Opens and closes the assistant, and loads it the first time. See `assistant.php`.
 *
 * The panel belongs to the page and not to a screen of the admin app, so it stays when another one opens.
 *
 * @output wp-admin/js/assistant.js
 */

( function() {
	const { __ } = wp.i18n;
	const KEY = 'wp-assistant-panel';
	const root = document.documentElement;
	/** The page with all requests, where the panel is large. See `admin-app-assistant-requests.php`. */
	const isPage = () => document.body.classList.contains( 'admin_page_assistant' );
	const updatePage = () => root.classList.toggle( 'has-assistant-page', isPage() );
	const hasRoom = () => window.matchMedia( '(min-width: 783px)' ).matches;

	const panel = document.createElement( 'aside' );
	panel.id = 'wp-assistant';
	panel.hidden = true;
	panel.setAttribute( 'aria-label', __( 'Assistant' ) );
	const stage = document.createElement( 'div' );
	stage.id = 'wp-assistant-stage';
	document.body.append( stage, panel );

	/** What the package returned. */
	let assistant;
	let loading;

	// The admin app can replace the toolbar.
	const getButton = () => document.querySelector( '#wp-admin-bar-assistant > .ab-item' );
	const isOpen = () => ! panel.hidden;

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
	const run = ( code ) => code && document.head.append( Object.assign( document.createElement( 'script' ), { textContent: code } ) );

	/**
	 * Loads the panel, once.
	 *
	 * @return {Promise} Fails when it does not load.
	 */
	function load() {
		loading = loading || ( async () => {
			if ( 'loading' === document.readyState ) {
				// The list of files is at the end of the page, after the scripts that other parts need too.
				await new Promise( ( resolve ) => document.addEventListener( 'DOMContentLoaded', resolve, { once: true } ) );
			}
			let config;
			while ( ! ( config = document.getElementById( 'wp-assistant-config' ) ) ) {
				// The admin app adds it a moment after the next screen shows.
				await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
			}
			const { scripts, style, ...settings } = JSON.parse( config.textContent );
			// All at the same time, and then each one after those that it needs.
			scripts.forEach( ( { id, src } ) => document.getElementById( `${ id }-js` ) || document.head.append( Object.assign( document.createElement( 'link' ), { rel: 'preload', as: 'script', href: src } ) ) );
			const styles = addElement( 'link', { rel: 'stylesheet', href: style } );
			for ( const { id, src, before, after } of scripts ) {
				// Another part of the admin can have loaded it in the meantime.
				if ( ! document.getElementById( `${ id }-js` ) ) {
					run( before );
					await addElement( 'script', { id: `${ id }-js`, src, async: false } );
					run( after );
				}
			}
			await styles;
			assistant = wp.adminAppAssistant.mount( panel, stage, () => setOpen( false ), settings );
		} )();
		loading.catch( () => {
			loading = undefined;
		} );
		return loading;
	}

	/**
	 * Opens or closes the panel.
	 *
	 * @param {boolean} shouldOpen Whether it is open after this.
	 */
	async function setOpen( shouldOpen ) {
		const hadFocus = panel.contains( document.activeElement ) || stage.contains( document.activeElement );
		panel.hidden = ! shouldOpen;
		root.classList.toggle( 'has-assistant', shouldOpen );
		getButton()?.setAttribute( 'aria-expanded', String( shouldOpen ) );
		window.sessionStorage.setItem( KEY, shouldOpen ? 'open' : '' );
		if ( ! shouldOpen && hadFocus ) {
			getButton()?.focus();
		}
		try {
			if ( shouldOpen ) {
				await load();
			}
			// Somebody can have closed it while it was loading.
			assistant?.setOpen( isOpen() );
		} catch ( error ) {
			window.console.error( error );
			const text = document.createElement( 'p' );
			text.setAttribute( 'role', 'alert' );
			text.textContent = __( 'This could not be loaded. Close it and try again.' );
			panel.replaceChildren( text );
		}
	}

	document.addEventListener( 'click', ( event ) => {
		if ( event.target.closest?.( '#wp-admin-bar-assistant > .ab-item' ) ) {
			event.preventDefault();
			// On a phone, the item is in the menu "More" of the toolbar, which would stay open on top of the panel.
			document.querySelectorAll( '#wpadminbar .menupop.hover' ).forEach( ( menu ) => {
				menu.classList.remove( 'hover' );
				menu.querySelector( ':scope > .ab-item[aria-expanded]' )?.setAttribute( 'aria-expanded', 'false' );
			} );
			setOpen( ! isOpen() );
		}
	} );
	document.addEventListener( 'pointerover', ( event ) => {
		if ( event.target.closest?.( '#wp-admin-bar-assistant > .ab-item' ) ) {
			load().catch( () => {} );
		}
	} );
	let wasPage = isPage();
	updatePage();
	document.addEventListener( 'wp-admin-screen-shown', () => {
		getButton()?.setAttribute( 'aria-expanded', String( isOpen() ) );
		if ( isPage() && ! wasPage ) {
			// On a phone, the panel would cover the list.
			setOpen( hasRoom() );
		} else if ( wasPage && ! isPage() && ! getButton() ) {
			setOpen( false );
		}
		wasPage = isPage();
		updatePage();
	} );
	document.addEventListener( 'wp-assistant-show', async ( { detail: { id = '', text } } ) => {
		const isLoaded = !! assistant;
		// It opens this one when it loads.
		window.sessionStorage.setItem( 'wp-assistant', id );
		if ( id || text || hasRoom() ) {
			await setOpen( true );
		}
		if ( isLoaded || text ) {
			assistant?.assistant.open( id );
		}
		if ( text ) {
			assistant?.ask( text );
		}
	} );
	getButton()?.setAttribute( 'aria-expanded', 'false' );

	if ( isPage() ? hasRoom() : 'open' === window.sessionStorage.getItem( KEY ) ) {
		setOpen( true );
	}
}() );
