/**
 * Keeps track of what scripts listen to on the whole page, for the admin app.
 *
 * Scripts of the admin expect that everything they did is gone with the next page.
 * The app opens the next screen on the same page, so it removes the listeners of
 * the last one, and starts the scripts that wait for the page to load.
 *
 * A script that did nothing with the page while it ran only defines something, such as
 * a jQuery plugin. That is still there on the next screen, so it does not run again. One
 * that left something that this script can not remove can not run again either.
 *
 * WordPress prints this script right after jQuery. See wp_admin_app_enqueue().
 *
 * @output wp-admin/js/admin-app-listeners.js
 */

/* global jQuery */

( function( $ ) {
	// A plugin can add code after jQuery for one screen, which is in the same element.
	if ( window.wpAdminAppListeners ) {
		return;
	}

	const { add } = $.event;
	const { ready } = $.fn;
	let records = [];
	let waiting = [];
	let isJQuery = false;
	let isReady = false;
	document.addEventListener( 'DOMContentLoaded', function() {
		isReady = true;
	} );

	const ownScript = document.currentScript;
	// The scripts that did something with the page.
	const activeScripts = new WeakSet();
	// Those that left something that stays, such as a timer or a hook.
	const lastingScripts = new WeakSet();

	// The script of a callback that runs later, where `document.currentScript` is empty.
	let currentScript = null;

	function getScript() {
		return currentScript || document.currentScript;
	}

	function markActive( isLasting ) {
		const script = getScript();
		if ( script ) {
			activeScripts.add( script );
			if ( true === isLasting ) {
				lastingScripts.add( script );
			}
		}
	}

	// These are about the page as a whole, and not about what is on a screen. A script that only
	// listens to them can stay. Some libraries send `pushstate` and `replacestate`.
	const pageEvents = [ 'popstate', 'pushstate', 'replacestate', 'hashchange', 'error', 'unhandledrejection' ];

	function markCallsOf( object, names, isLasting ) {
		names.forEach( function( name ) {
			const original = object[ name ];
			object[ name ] = function() {
				markActive( isLasting );
				return original.apply( this, arguments );
			};
		} );
	}
	markCallsOf( document, [
		'getElementById',
		'getElementsByClassName',
		'getElementsByName',
		'getElementsByTagName',
		'querySelector',
		'querySelectorAll'
	] );
	// It does something later.
	markCallsOf( window, [ 'setTimeout', 'requestAnimationFrame' ] );
	markCallsOf( window, [ 'setInterval' ], true );
	markCallsOf( window.MutationObserver.prototype, [ 'observe' ], true );
	markCallsOf( window.customElements, [ 'define' ], true );

	// The hooks of WordPress load later, and call this hook for each new callback.
	const wp = window.wp = window.wp || {};
	let hooks = wp.hooks;
	const watchHooks = function() {
		if ( hooks ) {
			hooks.addAction( 'hookAdded', 'wp-admin-app/listeners', function() {
				markActive( true );
			} );
		}
	};
	watchHooks();
	Object.defineProperty( wp, 'hooks', {
		configurable: true,
		enumerable: true,
		get: function() {
			return hooks;
		},
		set: function( value ) {
			hooks = value;
			watchHooks();
		}
	} );

	// Dynamically added scripts may still be loading when a template needs them.
	const loadingScripts = new WeakMap();
	const trackScript = function( node ) {
		if ( node && Node.ELEMENT_NODE === node.nodeType && 'SCRIPT' === node.tagName && node.hasAttribute( 'src' ) && ! loadingScripts.has( node ) ) {
			const done = new Promise( function( resolve ) {
				const finish = function() {
					loadingScripts.delete( node );
					resolve();
				};
				node.addEventListener( 'load', finish, { once: true } );
				node.addEventListener( 'error', finish, { once: true } );
			} );
			loadingScripts.set( node, done );
		}
	};

	// Such as a dialog, which many scripts add to the end of the page.
	const { appendChild } = Node.prototype;
	Node.prototype.appendChild = function( node ) {
		trackScript( node );
		const script = this === document.body && getScript();
		if ( script ) {
			// jQuery adds several elements in a fragment.
			const nodes = Node.DOCUMENT_FRAGMENT_NODE === node.nodeType ? Array.from( node.children ) : [ node ];
			nodes.forEach( function( element ) {
				if ( element !== script && Node.ELEMENT_NODE === element.nodeType && 'SCRIPT' !== element.tagName ) {
					activeScripts.add( script );
					records.push( {
						script,
						remove: function() {
							element.remove();
						}
					} );
				}
			} );
		}
		return appendChild.call( this, node );
	};

	const { append } = Element.prototype;
	Element.prototype.append = function() {
		for ( let i = 0; i < arguments.length; i++ ) {
			trackScript( arguments[ i ] );
		}
		return append.apply( this, arguments );
	};

	[ window, document ].forEach( function( target ) {
		const { addEventListener } = target;
		target.addEventListener = function( type, listener, options ) {
			const script = getScript();
			if ( ! pageEvents.includes( type ) ) {
				markActive();
			}
			// jQuery has one listener for all of its callbacks.
			if ( script && ! isJQuery ) {
				records.push( {
					script,
					remove: function() {
						target.removeEventListener( type, listener, options );
					}
				} );
				const isLate = 'DOMContentLoaded' === type ? isReady : 'load' === type && target === window && 'complete' === document.readyState;
				if ( isLate && listener ) {
					waiting.push( { script, target, listener, event: new Event( type ) } );
				}
			}
			return addEventListener.apply( target, arguments );
		};
	} );

	$.event.add = function( element, types, handler, data, selector ) {
		const script = getScript();
		markActive();
		if ( script && ( element === window || element === document || element === document.body ) ) {
			records.push( {
				script,
				remove: function() {
					$.event.remove( element, types, handler, selector );
				}
			} );
			// The page is there already, so jQuery would never call it.
			if ( element === window && 'complete' === document.readyState && 'string' === typeof types && /(^|\s)load(\.|\s|$)/.test( types ) ) {
				waiting.push( { script, target: window, listener: handler.handler || handler, event: $.Event( 'load', { data } ) } );
			}
		}
		isJQuery = true;
		try {
			return add.apply( this, arguments );
		} finally {
			isJQuery = false;
		}
	};

	$.fn.ready = function( callback ) {
		const script = getScript();
		markActive();
		return ready.call( this, function() {
			const lastScript = currentScript;
			currentScript = script;
			try {
				return callback.apply( this, arguments );
			} finally {
				currentScript = lastScript;
			}
		} );
	};

	const isKnown = function( script ) {
		return 'module' !== script.type && Boolean( ownScript.compareDocumentPosition( script ) & Node.DOCUMENT_POSITION_FOLLOWING );
	};

	// Files load at the same time and run in their order. Code in the page needs the files before it.
	const runTemplate = async function( template ) {
		let files = [];
		for ( const script of template ? template.content.querySelectorAll( 'script' ) : [] ) {
			const existing = script.id ? document.getElementById( script.id ) : null;
			if ( existing ) {
				const pending = loadingScripts.get( existing );
				if ( pending ) {
					files.push( pending );
				}
				continue;
			}
			// A script that was parsed in a template does not run, but its copy does.
			const copy = document.createElement( 'script' );
			for ( const { name, value } of script.attributes ) {
				copy.setAttribute( name, value );
			}
			copy.text = script.text;
			copy.async = false;
			if ( script.hasAttribute( 'src' ) ) {
				files.push( new Promise( function( resolve ) {
					copy.onload = copy.onerror = resolve;
				} ) );
			} else {
				await Promise.all( files );
				files = [];
			}
			document.body.append( copy );
		}
		await Promise.all( files );
		if ( template ) {
			// They can wait for the page to load, which it did already.
			window.wpAdminAppListeners.start();
		}
	};
	let running = Promise.resolve();

	window.wpAdminAppListeners = {
		/**
		 * Runs the scripts in a template that the page does not have, after the ones that run already.
		 *
		 * @param {HTMLTemplateElement|null} [template] The element. Without it, this only waits for the others.
		 * @return {Promise} Resolves when they ran.
		 */
		run: function( template ) {
			running = running.then( function() {
				return runTemplate( template );
			} );
			return running;
		},

		/**
		 * Checks whether a script did nothing with the page while it ran.
		 *
		 * @param {HTMLScriptElement} script The element of the script. One that ran before this file, and a module,
		 *                                   can have done something.
		 */
		isLibrary: function( script ) {
			return isKnown( script ) && ! activeScripts.has( script );
		},

		/**
		 * Checks whether a script can run again, because `release()` removes what it did.
		 *
		 * @param {HTMLScriptElement} script The element of the script.
		 */
		canRepeat: function( script ) {
			return isKnown( script ) && ! lastingScripts.has( script );
		},

		/**
		 * Removes the listeners of scripts.
		 *
		 * @param {Function} isDone Returns whether a script element is not used any more.
		 */
		release: function( isDone ) {
			records = records.filter( function( record ) {
				// One that stays, because it did nothing with the page, keeps its listeners.
				const done = activeScripts.has( record.script ) && isDone( record.script );
				if ( done ) {
					record.remove();
				}
				return ! done;
			} );
		},

		/**
		 * Calls the listeners of scripts that wait for the page to load, which it did
		 * before they were there.
		 */
		start: function() {
			const listeners = waiting;
			waiting = [];
			listeners.forEach( function( { script, target, listener, event } ) {
				const lastScript = currentScript;
				currentScript = script;
				try {
					if ( 'function' === typeof listener ) {
						listener.call( target, event );
					} else {
						listener.handleEvent( event );
					}
				} catch ( error ) {
					window.reportError( error );
				} finally {
					currentScript = lastScript;
				}
			} );
		}
	};
}( jQuery ) );
