import { Suspense } from 'react';
import { client } from '@wordpress/react-server';
const Read = client( '/clients.js', 'Read' );
const Show = client( '/clients.js', 'Show' );
const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, 5 * ms ) );
const values = [ 1, 'text', '$', 'long '.repeat( 300 ), null, { a: [ new Date( 5 ), 2n ] }, Uint8Array.of( 1, 2 ), Float64Array.of( 0.5 ), <b key="k">element</b> ];
const render = ( from ) => (
	<Suspense fallback="…">
		<Read from={ from } />
	</Suspense>
);
const stream = ( chunks, options = {} ) => {
	const rest = [ ...chunks ];
	return new ReadableStream( {
		...options,
		pull( controller ) {
			if ( rest.length ) {
				controller.enqueue( rest.shift() );
			} else {
				controller.close();
			}
		},
	} );
};
async function* generate() {
	yield* values;
	return 'end';
}
export const ofValues = () => render( stream( values.slice( 0, 6 ) ) );
export const ofBytes = () => render( stream( [ Uint8Array.of( 10, 255 ), new Uint8Array( 5000 ).fill( 65 ).subarray( 4998 ) ], { type: 'bytes' } ) );
export const ofNothing = () => render( stream( [] ) );
export const typedArrays = () => render( stream( [ Uint8Array.of( 1 ), new ArrayBuffer( 2 ), Int16Array.of( -5 ) ] ) );
export const iterator = () => render( generate() );
export const iterable = () => render( { [ Symbol.asyncIterator ]: generate } );
export const fails = () => ( {
	node: render(
		new ReadableStream( {
			start( controller ) {
				controller.enqueue( 'before' );
			},
			async pull( controller ) {
				await wait( 1 );
				controller.error( new Error( 'broken' ) );
			},
		} )
	),
	options: { digest: ( error ) => `D-${ error.message }` },
} );
export const iteratorFails = () => ( {
	node: render(
		( async function* () {
			yield 1;
			await wait( 1 );
			throw new Error( 'broken' );
		} )()
	),
	options: { digest: ( error ) => `D-${ error.message }` },
} );
export const refusesValue = () => ( { node: render( stream( [ 1, () => {}, 2 ] ) ), options: { digest: () => 'D' } } );
export const locked = () => {
	const used = stream( [ 1 ] );
	used.getReader();
	return { node: <Show used={ used } />, options: { digest: () => 'D' } };
};
export const slowly = () =>
	render(
		( async function* () {
			for ( let index = 0; index < 3; index++ ) {
				await wait( 1 );
				yield { index };
			}
		} )()
	);
export const aborted = () => ( {
	node: render(
		( async function* () {
			yield 1;
			await new Promise( () => {} );
		} )()
	),
	abort: 10,
	options: { digest: () => 'D' },
} );
export const blob = () => render( new Blob( [ 'cöntent' ], { type: 'text/plain' } ) );
export const largeFile = () => render( new File( [ 'a'.repeat( 70000 ) ], 'a.txt' ) );
export const emptyBlob = () => render( new Blob() );
export const response = () => render( new Response( 'body' ).body );
