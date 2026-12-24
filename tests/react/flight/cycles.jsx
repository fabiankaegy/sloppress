import { Suspense, lazy } from 'react';
import { client } from '@wordpress/react-server';
const c = ( name ) => client( '/clients.js', name );
const Await = c( 'Await' ),
	Show = c( 'Show' ),
	Same = c( 'Same' ),
	Box = c( 'Box' );
const wait = ( ms, v ) => new Promise( ( r ) => setTimeout( () => r( v ), 5 * ms ) );
export const promiseCycle = () => {
	const o = { n: 1 };
	o.p = wait( 1, o );
	return (
		<Suspense>
			<Await promise={ o.p } />
			<Same a={ o } b={ o } />
		</Suspense>
	);
};
export const mapInMap = () => {
	const m = new Map( [ [ 'a', 1 ] ] );
	return <Same a={ { m, list: [ m ] } } b={ m } />;
};
export const deepRef = () => {
	const o = { q: { r: { s: 1 } } };
	return (
		<div>
			<Show o={ o } />
			{ Array.from( { length: 90 }, ( _, i ) => (
				<Box key={ i } n={ 'padding text ' + i + 'x'.repeat( 40 ) }>
					<Show s={ o.q.r } o={ o.q } />
				</Box>
			) ) }
		</div>
	);
};
export const refAcrossSuspense = () => {
	const o = { q: { r: 1 } };
	const first = wait( 1 );
	async function A() {
		// Always after the other one, no matter how busy the computer is.
		await first;
		await wait( 1 );
		return <Show v={ o.q } />;
	}
	async function B() {
		await first;
		return <Show v={ o } w={ o.q } />;
	}
	return (
		<div>
			<Suspense fallback="a">
				<A />
			</Suspense>
			<Suspense fallback="b">
				<B />
			</Suspense>
		</div>
	);
};
export const lateValue = () => {
	const L = lazy( async () => {
		await wait( 2 );
		return { default: 'late' };
	} );
	return <Box a={ { text: <Suspense fallback="z">{ L }</Suspense> } }>{ L }</Box>;
};
export const sharedPromiseObject = () => {
	const o = { k: 5 };
	const p = wait( 2, { inner: o, again: [ o, o ] } );
	return (
		<div>
			<Suspense>
				<Await promise={ p } />
			</Suspense>
			<Show o={ o } />
		</div>
	);
};
export const elementInObject = () => {
	const e = <i>shared</i>;
	return <Box a={ 1 }>{ [ <b key="1">{ e }</b>, <b key="2">{ e }</b> ] }</Box>;
};
