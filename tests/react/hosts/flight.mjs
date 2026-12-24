/** Renders the exports of a module to rows with React. */

import fs from 'node:fs';
import { PassThrough } from 'node:stream';
import { renderToPipeableStream } from 'react-server-dom-webpack/server';

const cases = await import( process.argv[ 2 ] );
const manifest = new Proxy(
	{},
	{
		get( _, key ) {
			const [ id, name ] = key.split( '#' );
			return name === undefined ? undefined : { id, chunks: [ id, `https://example.test${ id }` ], name };
		},
	}
);

for ( const [ name, make ] of Object.entries( cases ) ) {
	if ( typeof make !== 'function' ) {
		continue;
	}
	const value = make();
	const { node, options = {}, abort } = value?.node !== undefined ? value : { node: value };
	const errors = [];
	let rows = ''; // One character for each byte.
	await new Promise( ( resolve ) => {
		const output = new PassThrough();
		output.on( 'data', ( data ) => ( rows += data.toString( 'latin1' ) ) );
		output.on( 'end', resolve );
		const stream = renderToPipeableStream( node, manifest, {
			identifierPrefix: options.identifierPrefix,
			onError( error ) {
				errors.push( String( error?.message ?? error ).split( '\n  ' )[ 0 ] );
				return options.digest?.( error );
			},
		} );
		queueMicrotask( () => stream.pipe( output ) );
		if ( abort !== undefined ) {
			setTimeout( () => stream.abort( new Error( 'stop' ) ), 5 * abort );
		}
	} );
	fs.writeSync( 1, JSON.stringify( { name, rows, errors: errors.sort().join( '\n' ) } ) + '\n' );
}
process.exit( 0 );
