/**
 * What the view of an ability can use, as `wpView`. It speaks the protocol of MCP Apps with the app around it.
 *
 * - `wpView.data`: what the `data` function of the view returned.
 * - `wpView.onResult( callback )`: gets the result of the ability, and its input. Runs again when there is a new one.
 * - `wpView.run( ability, input )`: runs an ability that the view can use. Resolves with its result.
 * - `wpView.sendMessage( text )`: writes to the agent, as the person.
 * - `wpView.tell( text )`: gives the agent something to know, without an answer.
 * - `wpView.open( url )`: opens a page in the browser.
 * - `wpView.host`: what the app says about itself, such as `theme`, `locale` and `displayMode`.
 */
window.wpView = ( function ( info ) {
	const waiting = new Map();
	const callbacks = [];
	let lastId = 0;
	let input;
	let result;

	function send( message ) {
		window.parent.postMessage( Object.assign( { jsonrpc: '2.0' }, message ), '*' );
	}

	function request( method, params ) {
		return new Promise( function ( resolve, reject ) {
			const id = ++lastId;
			waiting.set( id, { resolve, reject } );
			send( { id, method, params } );
		} );
	}

	// The value of an ability is in `structuredContent`. Some apps only pass on the text, which is the same as JSON.
	function getValue( answer ) {
		const text = ( answer.content || [] ).filter( ( part ) => part.type === 'text' ).map( ( part ) => part.text );
		if ( answer.isError ) {
			throw new Error( text.join( ' ' ) );
		}
		if ( answer.structuredContent ) {
			return answer.structuredContent;
		}
		try {
			return JSON.parse( text[ text.length - 1 ] );
		} catch ( error ) {
			return text.join( ' ' );
		}
	}

	function showResult() {
		if ( result ) {
			callbacks.forEach( ( callback ) => callback( result.value, input, result.error ) );
		}
	}

	function setHost( context ) {
		Object.assign( view.host, context );
		const root = document.documentElement;
		const styles = context.styles || {};
		if ( context.theme ) {
			root.style.colorScheme = context.theme;
			root.dataset.theme = context.theme;
		}
		Object.entries( styles.variables || {} ).forEach( function ( [ name, value ] ) {
			if ( value && name.startsWith( '--' ) ) {
				root.style.setProperty( name, value );
			}
		} );
		if ( styles.css && styles.css.fonts ) {
			const fonts = document.createElement( 'style' );
			fonts.textContent = styles.css.fonts;
			document.head.append( fonts );
		}
		root.dispatchEvent( new CustomEvent( 'wp-view-host-change' ) );
	}

	const listeners = {
		'ui/notifications/tool-input': function ( params ) {
			input = params.arguments || {};
		},
		'ui/notifications/tool-result': function ( params ) {
			try {
				result = { value: getValue( params ) };
			} catch ( error ) {
				result = { error };
			}
			showResult();
		},
		'ui/notifications/tool-cancelled': function () {
			result = { error: new Error( '' ) };
			showResult();
		},
		'ui/notifications/host-context-changed': setHost,
	};

	window.addEventListener( 'message', function ( event ) {
		const message = event.data;
		if ( event.source !== window.parent || ! message || message.jsonrpc !== '2.0' ) {
			return;
		}
		if ( message.method ) {
			if ( listeners[ message.method ] ) {
				listeners[ message.method ]( message.params || {} );
			}
			if ( message.id !== undefined ) {
				// The app says that it closes the view, or asks if it is still there.
				send( { id: message.id, result: {} } );
			}
		} else if ( waiting.has( message.id ) ) {
			const { resolve, reject } = waiting.get( message.id );
			waiting.delete( message.id );
			if ( message.error ) {
				reject( new Error( message.error.message ) );
			} else {
				resolve( message.result || {} );
			}
		}
	} );

	const view = {
		data: info.data,
		host: {},
		onResult( callback ) {
			callbacks.push( callback );
			showResult();
		},
		run( ability, value ) {
			return request( 'tools/call', { name: ability.replace( '/', '-' ), arguments: value } ).then( getValue );
		},
		sendMessage( text ) {
			return request( 'ui/message', { role: 'user', content: [ { type: 'text', text } ] } ).then( function ( answer ) {
				if ( answer.isError ) {
					throw new Error();
				}
			} );
		},
		tell( text ) {
			return request( 'ui/update-model-context', { content: [ { type: 'text', text } ] } ).catch( function () {} );
		},
		open( url ) {
			return request( 'ui/open-link', { url } );
		},
	};

	window.addEventListener( 'DOMContentLoaded', function () {
		request( 'ui/initialize', {
			protocolVersion: '2026-01-26',
			appInfo: { name: info.name, version: info.version },
			appCapabilities: { availableDisplayModes: [ 'inline' ] },
		} ).then( function ( answer ) {
			view.capabilities = answer.hostCapabilities || {};
			setHost( answer.hostContext || {} );
			send( { method: 'ui/notifications/initialized' } );
			new ResizeObserver( function () {
				send( {
					method: 'ui/notifications/size-changed',
					params: { width: Math.ceil( document.documentElement.scrollWidth ), height: Math.ceil( document.body.getBoundingClientRect().height ) },
				} );
			} ).observe( document.body );
		} );
	} );

	return view;
} )( __INFO__ );
