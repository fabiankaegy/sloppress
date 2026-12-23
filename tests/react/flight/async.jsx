import { Suspense, use, cache, lazy } from 'react';
import { client, server } from '@wordpress/react-server';
import { preload, preinit, preconnect, prefetchDNS, preloadModule, preinitModule } from 'react-dom';
const c = ( name ) => client( '/clients.js', name );
const Await = c( 'Await' ),
	Show = c( 'Show' ),
	Same = c( 'Same' ),
	Box = c( 'Box' ),
	Form = c( 'Form' );
const wait = ( ms, v ) => new Promise( ( r ) => setTimeout( () => r( v ), 5 * ms ) );
async function Slow( { ms = 5, children, v = 'slow' } ) {
	await wait( ms );
	return (
		<b>
			{ v }
			{ children }
		</b>
	);
}
async function Now( { v } ) {
	return <u>{ v }</u>;
}
export const asyncNow = () => (
	<div>
		<Now v="a" />
		<Now key="k" v="b" />
	</div>
);
export const asyncSlow = () => (
	<div>
		x<Slow>y</Slow>
	</div>
);
export const asyncRoot = () => (
	<Slow>
		<Slow ms={ 2 }>inner</Slow>
	</Slow>
);
export const suspense = () => (
	<Suspense fallback="wait">
		<Slow />
	</Suspense>
);
export const order = () => (
	<div>
		{ [ 9, 3, 6 ].map( ( ms ) => (
			<Suspense key={ ms } fallback="…">
				<Slow ms={ ms } v={ ms } />
			</Suspense>
		) ) }
	</div>
);
export const promiseProp = () => (
	<Suspense fallback="w">
		<Await promise={ wait( 4, { a: [ 1, new Date( 5 ) ] } ) } />
	</Suspense>
);
export const promiseShared = () => {
	const p = wait( 3, { x: 1 } );
	return (
		<Suspense>
			<Await promise={ p } />
			<Await promise={ p } />
		</Suspense>
	);
};
export const promiseReject = () => (
	<Suspense fallback="w">
		<Await
			promise={ wait( 1 ).then( () => {
				throw new Error( 'no' );
			} ) }
		/>
	</Suspense>
);
export const promiseText = () => (
	<Suspense>
		<Await promise={ wait( 1, 'z'.repeat( 1200 ) ) } />
	</Suspense>
);
function Uses( { p } ) {
	const a = use( p ),
		b = use( wait( 1, 'two' ) );
	return (
		<i>
			{ a }
			{ b }
		</i>
	);
}
export const useHook = () => (
	<Suspense fallback="u">
		<Uses p={ wait( 2, 'one' ) } />
	</Suspense>
);
let calls = 0;
const get = cache( ( k ) => {
	calls++;
	return k + calls;
} );
const obj = {};
const getObj = cache( ( o, k ) => ( { k } ) );
async function Cached( { k } ) {
	const a = get( k );
	await wait( 1 );
	const b = get( k );
	return (
		<q>
			{ String( a === b ) }
			{ String( getObj( obj, 1 ) === getObj( obj, 1 ) ) }
			{ String( getObj( obj, 1 ) === getObj( obj, 2 ) ) }
		</q>
	);
}
export const cached = () => (
	<div>
		<Cached k="a" />
		<Cached k="b" />
	</div>
);
export const lazyComponent = () => {
	const L = lazy( async () => {
		await wait( 1 );
		return { default: Slow };
	} );
	return (
		<Suspense>
			<L />
		</Suspense>
	);
};
export const throwLate = () => (
	<Suspense fallback="f">
		<Late />
	</Suspense>
);
async function Late() {
	await wait( 1 );
	throw new Error( 'late' );
}
export const hints = () => <Hints />;
async function Hints() {
	preload( '/a.js', { as: 'script' } );
	preload( '/a.js', { as: 'script' } );
	preload( '/i.png', { as: 'image', imageSrcSet: '/i2.png 2x', imageSizes: '5px', fetchPriority: 'high' } );
	preload( '/f.woff', { as: 'font', type: 'font/woff2' } );
	preinit( '/s.css', { as: 'style' } );
	preinit( '/t.css', { as: 'style', precedence: 'high', crossOrigin: 'anonymous' } );
	preinit( '/u.css', { as: 'style', integrity: 'x' } );
	preinit( '/b.js', { as: 'script' } );
	preinit( '/c.js', { as: 'script', crossOrigin: 'use-credentials' } );
	preconnect( 'https://a.test' );
	preconnect( 'https://a.test', { crossOrigin: '' } );
	prefetchDNS( 'https://b.test' );
	preloadModule( '/m.js' );
	preloadModule( '/n.js', { as: 'serviceworker', integrity: 'q' } );
	preinitModule( '/o.js' );
	preinitModule( '/p.js', { nonce: 'n' } );
	await wait( 1 );
	prefetchDNS( 'https://late.test' );
	return 'h';
}
async function* gen() {
	yield 1;
	await wait( 1 );
	yield { a: 'b' };
	yield 'text';
	return 'end';
}
async function Iterate( { of } ) {
	const out = [];
	for await ( const x of of ) out.push( JSON.stringify( x ) );
	return out.join();
}
export const iterateServer = () => <Iterate of={ gen() } />;
export const actionAfter = () => {
	const f = server( async () => 1, 'actions', 'late' );
	return (
		<Suspense>
			<Slow>
				<Form action={ f.bind( null, wait( 1, 'x' ) ) } />
			</Slow>
		</Suspense>
	);
};
export const abort = () => ( {
	node: (
		<div>
			a
			<Suspense fallback="never">
				<Slow ms={ 100000 } />
			</Suspense>
			<Suspense fallback="p">
				<Await promise={ new Promise( () => {} ) } />
			</Suspense>
		</div>
	),
	abort: 20,
} );
export const nestedShared = () => {
	const o = { q: 1 };
	return (
		<div>
			<Show o={ o } />
			<Suspense>
				<Slow>
					<Show o={ o } />
				</Slow>
			</Suspense>
		</div>
	);
};
export const asyncInProp = () => (
	<Box x={ 1 }>
		<Suspense fallback="s">
			<Slow v={ <Slow ms={ 1 } /> } />
		</Suspense>
	</Box>
);
