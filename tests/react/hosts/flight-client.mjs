/** Turns rows into HTML with React. */

import fs from 'node:fs';
import { PassThrough } from 'node:stream';
import { createElement, use } from 'react';
import { renderToPipeableStream } from 'react-dom/server';

const [ , , clients, file ] = process.argv;
const modules = await import( clients );
globalThis.__webpack_require__ = Object.assign( () => modules, { u: ( id ) => id } );
globalThis.__webpack_chunk_load__ = () => Promise.resolve();
const { createFromNodeStream } = await import( 'react-server-dom-webpack/client.node' );

const names = ( id ) => new Proxy( {}, { get: ( _, name ) => ( { id, chunks: [], name } ) } );
const moduleMap = new Proxy( {}, { get: ( _, id ) => names( id ) } );

async function render( rows ) {
	const input = new PassThrough();
	const value = createFromNodeStream( input, { moduleMap, serverModuleMap: null, moduleLoading: null } );
	input.end( Buffer.from( rows, 'latin1' ) );
	await new Promise( ( resolve ) => setTimeout( resolve, 2 ) );
	return new Promise( ( resolve ) => {
		const errors = [];
		const output = new PassThrough();
		let html = '';
		output.on( 'data', ( data ) => ( html += data ) );
		output.on( 'end', () => resolve( [ html, ...errors ].join( '\n' ) ) );
		const stream = renderToPipeableStream( createElement( () => use( value ) ), {
			onError( error ) {
				errors.push( error?.message?.startsWith( 'An error occurred in the Server' ) ? `SERVER ${ error.digest }` : String( error?.message ?? error ) );
				return error?.digest;
			},
			onShellError( error ) {
				resolve( [ `SHELL ${ error?.digest ?? error }`, ...errors ].join( '\n' ) );
			},
			onAllReady() {
				stream.pipe( output );
			},
		} );
		setTimeout( () => stream.abort( new Error( 'stuck' ) ), 3000 ).unref();
	} );
}

const cases = fs
	.readFileSync( file, 'utf8' )
	.split( '\n' )
	.filter( Boolean )
	.map( ( line ) => JSON.parse( line ) );
const results = await Promise.all( cases.map( async ( { name, rows } ) => ( { name, html: await render( rows ) } ) ) );
fs.writeSync( 1, results.map( ( result ) => JSON.stringify( result ) + '\n' ).join( '' ) );
process.exit( 0 );
