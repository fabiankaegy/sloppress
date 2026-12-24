/** Renders the exports of a module with React. */

import fs from 'node:fs';
import { PassThrough } from 'node:stream';
import { renderToPipeableStream, renderToStaticMarkup, renderToString } from 'react-dom/server';

const cases = await import( process.argv[ 2 ] );

function render( value, all ) {
	return new Promise( ( resolve ) => {
		const { node, options = {}, abort } = value?.node !== undefined ? value : { node: value };
		const errors = [];
		const output = new PassThrough();
		let html = '';
		let hasFailed = false;
		output.on( 'data', ( data ) => ( html += data ) );
		output.on( 'end', () => resolve( { html, errors } ) );
		const stream = renderToPipeableStream( node, {
			...options,
			onError( error, { componentStack } ) {
				// PHP does not know the positions in the source.
				const stack = componentStack?.replace( / \(.*?\)$/gm, '' ).replace( /at file:.*$/gm, 'at <anonymous>' );
				errors.push( [ String( error?.message ?? error ), stack ?? null ] );
				return options.digest?.( error );
			},
			onShellError( error ) {
				hasFailed = true;
				resolve( { html: `SHELL ERROR ${ error?.message ?? error }`, errors } );
			},
			onShellReady() {
				if ( ! all ) {
					queueMicrotask( () => stream.pipe( output ) );
				}
			},
			onAllReady() {
				if ( all && ! hasFailed ) {
					stream.pipe( output );
				}
			},
		} );
		if ( abort !== undefined ) {
			setTimeout( () => stream.abort( new Error( 'stop' ) ), 5 * abort );
		}
	} );
}

/** Renders without waiting. */
function renderNow( value, method ) {
	const { node, options = {} } = value?.node !== undefined ? value : { node: value };
	try {
		return method( node, { identifierPrefix: options.identifierPrefix } );
	} catch ( error ) {
		return `ERROR ${ error?.message ?? error }`;
	}
}

for ( const [ name, make ] of Object.entries( cases ) ) {
	if ( typeof make === 'function' ) {
		const all = await render( make(), true );
		const stream = await render( make(), false );
		fs.writeSync( 1, JSON.stringify( { name, all: all.html, stream: stream.html, string: renderNow( make(), renderToString ), static: renderNow( make(), renderToStaticMarkup ), errors: JSON.stringify( [ all.errors, stream.errors ] ) } ) + '\n' );
	}
}
process.exit( 0 );
