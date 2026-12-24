/**
 * Says why no story shows up. Storybook only shows that it is loading, also when its own code has an error or when the
 * server does not answer. This runs before all other scripts.
 */
( () => {
	const isLoading = () => document.body && ! [ 'sb-show-main', 'sb-show-errordisplay', 'sb-show-nopreview' ].some( ( name ) => document.body.classList.contains( name ) );
	/** Around a story, Storybook covers all of this while it loads. So `manager.jsx` shows the message there. */
	const tell = ( message ) => window.parent !== window && window.parent.postMessage( { loadingError: message }, window.location.origin );
	const show = ( message ) => {
		if ( ! isLoading() || document.getElementById( 'loading-error' ) ) {
			return;
		}
		const element = document.createElement( 'pre' );
		element.id = 'loading-error';
		element.setAttribute( 'role', 'alert' );
		element.style.cssText = 'position:fixed;inset:0;z-index:99999;margin:0;padding:24px;overflow:auto;white-space:pre-wrap;font:14px/1.6 ui-monospace,monospace;color:#8a2424;background:#fff';
		element.textContent = message;
		document.body.append( element );
		tell( message );
	};
	// Other errors are not a reason to stop. If a story shows up after all, nobody has to know.
	const handle = ( reason ) => setTimeout( () => show( `Storybook cannot start: ${ reason?.message ?? reason }\n\nLoad the page again. If that does not help, stop Storybook in the terminal and start it again.` ), 2000 );
	window.addEventListener( 'error', ( { error, message } ) => ( error || message ) && handle( error ?? message ) );
	window.addEventListener( 'unhandledrejection', ( { reason } ) => handle( reason ) );
	tell( null );
	setTimeout( () => show( 'This takes longer than usual.\n\nThe terminal in which Storybook runs may say why. If it does not run anymore, start it again, and load this page again.' ), 20000 );
	const hide = () => {
		const element = document.getElementById( 'loading-error' );
		if ( element && ! isLoading() ) {
			element.remove();
			tell( null );
		}
	};
	new MutationObserver( hide ).observe( document, { attributes: true, attributeFilter: [ 'class' ], subtree: true } );
} )();
