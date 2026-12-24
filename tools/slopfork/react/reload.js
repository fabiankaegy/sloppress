/**
 * Shows changes to an app while someone works on it. `watch.js` provides this script.
 *
 * In the editor, the new component replaces the old one, so that what people wrote stays. Everything
 * else loads the page again.
 */

const source = new EventSource( new URL( 'events', import.meta.url ) );
const message = document.createElement( 'pre' );
message.style.cssText = 'position:fixed;inset:auto 16px 16px;z-index:999999;margin:0;padding:16px;max-height:50vh;overflow:auto;white-space:pre-wrap;font:13px/1.5 ui-monospace,monospace;color:#fff;background:#1e1e1e;border-left:4px solid #cc1818';
message.setAttribute( 'role', 'alert' );

let current;

function show( text ) {
	message.textContent = text;
	if ( text ) {
		document.body.append( message );
	} else {
		message.remove();
	}
}

/** Loads the page again, unless that would lose what someone wrote. */
function reload() {
	if ( window.wp?.data?.select( 'core/editor' )?.isEditedPostDirty() ) {
		show( 'To see this change, save the post and load the page again.' );
	} else {
		window.location.reload();
	}
}

/** Returns the documents that can have the blocks: the page, and the canvas of the editor. */
const documents = () => [ document, ...[ ...document.querySelectorAll( 'iframe' ) ].map( ( frame ) => frame.contentDocument ).filter( Boolean ) ];

function update( { name, script, style } ) {
	const id = `react-${ name.replaceAll( '/', '-' ) }`;
	const old = document.getElementById( `${ id }-editor-js` );
	const links = documents().flatMap( ( root ) => [ ...root.querySelectorAll( `link[id^="${ id }-css"]` ) ] );
	if ( ! old || ! script || ( style && ! links.length ) ) {
		reload();
		return;
	}
	const base = old.src.replace( /assets\/[^/]+$/, '' );
	links.forEach( ( link ) => ( link.href = base + style ) );
	const next = document.createElement( 'script' );
	next.src = `${ base }${ script }?${ Date.now() }`;
	old.replaceWith( next );
	next.id = old.id;
}

source.onmessage = ( { data } ) => {
	const previous = current;
	current = JSON.parse( data );
	show( current.error ?? '' );
	// The first message is about what the page has already.
	if ( current.error || ! previous ) {
		return;
	}
	if ( current.version === previous.version ) {
		update( current );
	} else {
		reload();
	}
};
