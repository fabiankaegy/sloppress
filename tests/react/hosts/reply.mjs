/** Encodes arguments with React, and describes them as text. */

import { PassThrough } from 'node:stream';

globalThis.__webpack_require__ = Object.assign( () => {}, { u: ( id ) => id } );
const { createFromNodeStream, encodeReply } = await import( 'react-server-dom-webpack/client.node' );

const input = new PassThrough();
const functions = createFromNodeStream( input, { moduleMap: {}, serverModuleMap: null, moduleLoading: null }, {} );
input.end( '1:{"id":"a#act","bound":null}\n2:{"id":"a#act","bound":"$@3"}\n3:[1,"b"]\n0:["$h1","$h2"]\n' );
const [ act, bound ] = await functions;

const object = { q: { r: 1 } };
const promise = Promise.resolve( 1 );
const form = new FormData();
form.append( 'n', 'v' );
form.append( 'n', '$w' );
form.append( 'f', new File( [ 'hello' ], 'h.txt', { type: 'text/plain' } ) );

async function* iterate() {
	yield 1;
	yield { b: 'c' };
	return [ 'end' ];
}

const cases = {
	simple: [ 1, 'a', null, undefined, true, '$x' ],
	numbers: [ NaN, Infinity, -Infinity, -0, 1.5, 123n ],
	dates: [ new Date( 5 ) ],
	nested: [ { a: [ { b: {} } ], c: undefined } ],
	shared: [ object, object.q, object, [ object.q ] ],
	collections: [
		new Map( [
			[ 'a', new Set( [ 1 ] ) ],
			[ { x: 1 }, 2 ],
		] ),
		new Set( [ '$' ] ),
	],
	form: [ form, 'after' ],
	promise: [ Promise.resolve( { later: [ 1 ] } ), object ],
	refs: [ act, bound, { act } ],
	sharedPromise: [ promise, promise ],
	binary: [ Uint8Array.of( 1, 255 ), new Uint8Array( [ 1, 2, 3 ] ).subarray( 1 ), new ArrayBuffer( 2 ), new DataView( Uint8Array.of( 7 ).buffer ), Float64Array.of( 0.1, NaN ), BigInt64Array.of( -5n ), { a: [ Uint8ClampedArray.of( 9 ), Int8Array.of( -1 ), Int16Array.of( -2 ), Uint16Array.of( 3 ), Int32Array.of( -4 ), Uint32Array.of( 5 ), Float32Array.of( 0.5 ), BigUint64Array.of( 6n ) ] }, new Uint8Array() ],
	// Reading these empties them, so there are two.
	streams: () => [ ReadableStream.from( [ 1, { a: object } ] ), new Response( 'bytes' ).body, iterate(), { [ Symbol.asyncIterator ]: iterate }, object ],
	blob: [ new Blob( [ 'x' ], { type: 'a/b' } ) ],
	// The promise refers to what comes after it.
	later: [ Promise.resolve( { b: [ object.q ] } ), { a: object }, object ],
	empty: [],
	deep: [ [ [ [ [ [ 1 ] ] ] ] ] ],
};

/** `reply.php` has the same function. */
async function show( value ) {
	const all = async ( values ) => ( await Promise.all( [ ...values ].map( show ) ) ).join();
	switch ( true ) {
		case typeof value === 'bigint':
			return `${ value }n`;
		case Object.is( value, -0 ):
			return '-0';
		case value === act:
			return 'fn a#act()';
		case value === bound:
			return 'fn a#act(1,"b")';
		case typeof value === 'string':
			return JSON.stringify( value );
		case typeof value !== 'object' || value === null:
			return String( value );
		case value instanceof Promise:
			return `Promise ${ await show( await value ) }`;
		case value instanceof Date:
			return `Date ${ value.getTime() }`;
		case value instanceof ArrayBuffer:
			return `ArrayBuffer ${ await show( new Uint8Array( value ) ) }`;
		case value instanceof DataView:
			return `DataView ${ await show( new Uint8Array( value.buffer, value.byteOffset, value.byteLength ) ) }`;
		case Symbol.asyncIterator in value: {
			const iterator = value[ Symbol.asyncIterator ]();
			const results = [];
			do {
				results.push( await iterator.next() );
			} while ( ! results.at( -1 ).done );
			return `${ value instanceof ReadableStream ? 'Stream' : 'Iterable' } [${ await all( results.map( ( result ) => result.value ) ) }]`;
		}
		case value instanceof Blob && ! ( value instanceof File ):
			return `File blob ${ value.type } ${ await value.text() }`; // Forms give it a name.
		case value instanceof File:
			return `File ${ value.name } ${ value.type } ${ await value.text() }`;
		case Array.isArray( value ):
			return `[${ await all( value ) }]`;
		case Symbol.iterator in value:
			return `${ value.constructor.name } [${ await all( value ) }]`;
	}
	const entries = Object.entries( value ).filter( ( [ , item ] ) => item !== undefined );
	return `{${ ( await Promise.all( entries.map( async ( [ key, item ] ) => `${ key }:${ await show( item ) }` ) ) ).join() }}`;
}

const result = {};
for ( const [ name, args ] of Object.entries( cases ) ) {
	const isOnce = typeof args === 'function';
	const body = await encodeReply( isOnce ? args() : args );
	const fields = [];
	for ( const [ key, value ] of typeof body === 'string' ? [ [ '0', body ] ] : body ) {
		fields.push( [ key, typeof value === 'string' ? value : { content: Buffer.from( await value.arrayBuffer() ).toString( 'base64' ), type: value.type, name: value.name } ] );
	}
	result[ name ] = { fields, isOnce, expected: await show( isOnce ? args() : args ) };
}
console.log( JSON.stringify( result ) );
