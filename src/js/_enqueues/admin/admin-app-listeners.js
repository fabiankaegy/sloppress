/**
 * Keeps track of what scripts listen to on the whole page, for the admin app.
 *
 * Scripts of the admin expect that everything they did is gone with the next page.
 * The app opens the next screen on the same page, so it removes the listeners of
 * the last one, and starts the scripts that wait for the page to load.
 *
 * A script that did nothing with the page while it ran only defines something, such as
 * a jQuery plugin. That is still there on the next screen, so it does not run again.
 *
 * WordPress prints this script right after jQuery. See wp_admin_app_enqueue().
 *
 * @output wp-admin/js/admin-app-listeners.js
 */

/* global jQuery */

( function( $ ) {
	const { add } = $.event;
	const { ready } = $.fn;
	let records = [];
	let waiting = [];
	let isJQuery = false;

	const ownScript = document.currentScript;
	// The scripts that did something with the page.
	const activeScripts = new WeakSet();

	// The script of a callback that runs later, where `document.currentScript` is empty.
	let currentScript = null;

	function getScript() {
		return currentScript || document.currentScript;
	}

	function markActive() {
		const script = getScript();
		if ( script ) {
			activeScripts.add( script );
		}
	}

	function markCallsOf( object, names ) {
		names.forEach( function( name ) {
			const original = object[ name ];
			object[ name ] = function() {
				markActive();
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
	markCallsOf( window, [ 'setTimeout', 'setInterval', 'requestAnimationFrame' ] );
	markCallsOf( window.MutationObserver.prototype, [ 'observe' ] );

	[ window, document ].forEach( function( target ) {
		const { addEventListener } = target;
		target.addEventListener = function( type, listener, options ) {
			const script = getScript();
			markActive();
			// jQuery has one listener for all of its callbacks.
			if ( script && ! isJQuery ) {
				records.push( {
					script,
					remove: function() {
						target.removeEventListener( type, listener, options );
					}
				} );
				if ( 'complete' === document.readyState && listener && ( 'DOMContentLoaded' === type || ( 'load' === type && target === window ) ) ) {
					waiting.push( { target, type, listener } );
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

	window.wpAdminAppListeners = {
		/**
		 * Checks whether a script did nothing with the page while it ran.
		 *
		 * @param {HTMLScriptElement} script The element of the script. One that ran before this file, and a module,
		 *                                   can have done something.
		 */
		isLibrary: function( script ) {
			return 'module' !== script.type &&
				! activeScripts.has( script ) &&
				Boolean( ownScript.compareDocumentPosition( script ) & Node.DOCUMENT_POSITION_FOLLOWING );
		},

		/**
		 * Removes the listeners of scripts.
		 *
		 * @param {Function} isDone Returns whether a script element is not used any more.
		 */
		release: function( isDone ) {
			records = records.filter( function( record ) {
				const done = isDone( record.script );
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
			listeners.forEach( function( { target, type, listener } ) {
				const event = new Event( type );
				try {
					if ( 'function' === typeof listener ) {
						listener.call( target, event );
					} else {
						listener.handleEvent( event );
					}
				} catch ( error ) {
					window.reportError( error );
				}
			} );
		}
	};
}( jQuery ) );
