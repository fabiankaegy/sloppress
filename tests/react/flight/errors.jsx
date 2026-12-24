import * as React from 'react';
const { Suspense, use } = React;
import { client } from '@wordpress/react-server';
const Box = client( '/clients.js', 'Box' ),
	Show = client( '/clients.js', 'Show' );
function Throws() {
	throw new Error( 'server' );
}
class Thing {}
const H = ( { hook } ) => hook();
export const thrown = () => (
	<div>
		<Throws />
	</div>
);
export const thrownRoot = () => <Throws />;
export const thrownInSuspense = () => (
	<Suspense fallback="f">
		<Throws />
	</Suspense>
);
export const thrownProp = () => <Show a={ <Throws /> } />;
export const functionProp = () => <Show a={ () => 1 } />;
export const eventHandler = () => (
	<Suspense>
		<button onClick={ () => 1 }>x</button>
	</Suspense>
);
export const classInstance = () => <Show a={ new Thing() } b={ 1 } />;
export const localSymbol = () => <Show a={ { x: Symbol( 'local' ) } } b={ 1 } />;
export const refProp = () => <div ref={ { current: null } }>x</div>;
export const clientCall = () => (
	<div>
		<H hook={ () => Box() } />
	</div>
);
export const digest = () => ( {
	node: (
		<div>
			<Throws />
		</div>
	),
	options: { digest: ( e ) => 'D:' + e.message },
} );
export const throwNull = () => (
	<div>
		<H
			hook={ () => {
				throw null;
			} }
		/>
		<H
			hook={ () => {
				throw 'text';
			} }
		/>
	</div>
);
