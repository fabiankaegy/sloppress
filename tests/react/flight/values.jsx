import { Suspense, Fragment, memo, forwardRef, lazy, useId, useMemo, useCallback, StrictMode } from 'react';
import { client, server } from '@wordpress/react-server';
const c = ( name ) => client( '/clients.js', name );
const Counter = c( 'Counter' ),
	Box = c( 'Box' ),
	Show = c( 'Show' ),
	Same = c( 'Same' ),
	Themed = c( 'Themed' ),
	ThemeProvider = c( 'ThemeProvider' ),
	Form = c( 'Form' ),
	State = c( 'State' ),
	Main = c( 'default' );
const act = server( async ( a ) => a, 'actions', 'act' );
export const text = () => 'hello';
export const number = () => 5;
export const nul = () => null;
export const undef = () => undefined;
export const bool = () => true;
export const dollar = () => '$money';
export const list = () => [ 'a', 1, null, <b key="x">x</b> ];
export const tag = () => (
	<div className="a" id={ undefined } data-x={ null }>
		<span>1</span>
		{ 2 }
		{ '$3' }
	</div>
);
export const fragment = () => (
	<>
		<i>1</i>
		<i>2</i>
	</>
);
export const keyedFragment = () => (
	<Fragment key="k">
		<i>1</i>
	</Fragment>
);
function Hello( { name, children } ) {
	return (
		<p>
			Hello { name }
			{ children }
		</p>
	);
}
export const component = () => (
	<Hello name="you">
		<b>!</b>
	</Hello>
);
export const keyed = () => (
	<ul>
		{ [ 1, 2, 3 ].map( ( n ) => (
			<Item key={ n } n={ n } />
		) ) }
	</ul>
);
function Item( { n } ) {
	return <li>{ n }</li>;
}
function Two() {
	return [ <i key="a">1</i>, <i key="b">2</i> ];
}
export const arrays = () => (
	<div>
		<Two />
		<Two key="z" />
		<Item key="q" n={ <Two key="w" /> } />
	</div>
);
function Nested( { depth } ) {
	return depth ? <Nested key={ 'd' + depth } depth={ depth - 1 } /> : <em>end</em>;
}
export const nestedKeys = () => <Nested depth={ 4 } />;
function Un() {
	return <Two />;
}
export const slots = () => (
	<>
		<Un />
		<Un key="u" />
		<Hello name="a">
			<Un />
		</Hello>
	</>
);
const M = memo( function M( { a } ) {
		return <u>{ a }</u>;
	} ),
	F = forwardRef( function F( { a }, ref ) {
		return (
			<s>
				{ a }
				{ String( ref ) }
			</s>
		);
	} );
export const wrappers = () => (
	<div>
		<M a={ 1 } />
		<F a={ 2 } />
		<StrictMode>
			<M a={ 3 } />
		</StrictMode>
	</div>
);
export const clients = () => (
	<div>
		<Counter start={ 3 }>c</Counter>
		<Counter key="k" />
		<Box a={ 1 } b="two" c={ [ 1, { d: null } ] }>
			<Hello name="in" />
		</Box>
		<Main title="t" />
	</div>
);
export const suspense = () => (
	<Suspense fallback={ <i>wait</i> }>
		<Hello name="s" />
	</Suspense>
);
export const suspenseKey = () => (
	<Suspense key="s" fallback={ null }>
		<Un />
	</Suspense>
);
export const values = () => (
	<Show
		a={ undefined }
		b={ null }
		c={ -0 }
		d={ 0 }
		e={ Infinity }
		f={ -Infinity }
		g={ NaN }
		h={ 1.5 }
		i={ 1e21 }
		j={ true }
		k="$x"
		l={ 12345678901234567890n }
		m={ new Date( 1700000000123 ) }
		n={ new Date( NaN ) }
		o={ Symbol.for( 'hi' ) }
		p={ new Error( 'secret' ) }
		q={ 1e-7 }
		r={ 0.1 + 0.2 }
	/>
);
export const collections = () => (
	<Show
		a={
			new Map( [
				[ 'x', 1 ],
				[ { y: 1 }, new Set( [ 1, 'b' ] ) ],
			] )
		}
		b={ new Set( [ '$a', null, undefined ] ) }
		c={ [ [], {}, [ [] ] ] }
	/>
);
export const formData = () => {
	const f = new FormData();
	f.append( 'a', '1' );
	f.append( 'a', '2' );
	f.append( 'b', '$' );
	return <Show f={ f } />;
};
export const iterators = () => {
	const it = [ 1, 2 ][ Symbol.iterator ]();
	return (
		<Show
			a={ it }
			b={ ( function* () {
				yield 'x';
				yield 'y';
			} )() }
		/>
	);
};
export const iterableChild = () => (
	<div>
		{ new Set( [ 'a', 'b' ] ) }
		{ ( function* () {
			yield 'x';
			yield 'y';
		} )() }
	</div>
);
export const shared = () => {
	const o = { deep: { x: 1 } };
	return <Same a={ o } b={ o } list={ [ o.deep, o.deep, o.deep ] } />;
};
export const sharedAcross = () => {
	const o = { x: [ 1 ] };
	return (
		<div>
			<Show v={ o } />
			<Show v={ o } w={ o.x } />
		</div>
	);
};
export const sharedElement = () => {
	const e = <b>same</b>;
	return (
		<div>
			{ e }
			{ e }
			<Box x={ 1 }>{ e }</Box>
		</div>
	);
};
export const sharedProps = () => {
	const p = { style: { color: 'red' } };
	return (
		<div>
			<p { ...p } />
			<p { ...p } />
		</div>
	);
};
export const colonNames = () => {
	const o = { z: 1 };
	return <Show v={ { 'a:b': o, c: o, 'q\'"': o, d: o } } />;
};
export const cycle = () => {
	const o = { name: 'o' };
	o.self = o;
	return <Same a={ o } b={ o.self } />;
};
export const cycleDeep = () => {
	const a = { n: 1 },
		b = { a, n: 2 };
	a.b = b;
	return <Same a={ a } b={ b.a } />;
};
const bytes = Uint8Array.of( 0, 200, 10, 255 );
export const binary = () => (
	<Show
		a={ bytes }
		b={ bytes.subarray( 1, 3 ) }
		c={ bytes.buffer }
		d={ new DataView( bytes.buffer, 1, 2 ) }
		e={ [ Int8Array.of( -1 ), Uint8ClampedArray.of( 300 ), Int16Array.of( -2 ), Uint16Array.of( 3 ), Int32Array.of( -4 ), Uint32Array.of( 5 ) ] }
		f={ [ Float32Array.of( 0.5 ), Float64Array.of( 0.1, NaN, -0 ), BigInt64Array.of( -5n ), BigUint64Array.of( 6n ), Float16Array.of( 1.5 ) ] }
		g={ bytes }
		h={ new Uint8Array() }
	>
		{ Uint8Array.of( 1, 2 ) }
		é
	</Show>
);
export const cycleMap = () => {
	const m = new Map();
	const o = { m, n: 1 };
	m.set( 'o', o );
	return <Same a={ o } b={ o } />;
};
export const cycleSet = () => {
	const o = { n: 1 };
	o.s = new Set( [ o ] );
	return <Same a={ o } b={ o } />;
};
export const longText = () => <p title={ 'x'.repeat( 2000 ) }>{ 'é'.repeat( 1500 ) }</p>;
export const longSame = () => {
	const t = 'y'.repeat( 1100 );
	return (
		<div>
			{ t }
			{ t }
		</div>
	);
};
export const manyRows = () => (
	<ul>
		{ Array.from( { length: 200 }, ( _, i ) => (
			<li key={ i } className="item">
				{ 'text number ' + i }
			</li>
		) ) }
	</ul>
);
export const manyComponents = () => (
	<ul>
		{ Array.from( { length: 120 }, ( _, i ) => (
			<Hello key={ i } name={ 'person number ' + i }>
				<Counter start={ i } />
			</Hello>
		) ) }
	</ul>
);
export const manyObjects = () => {
	const all = Array.from( { length: 150 }, ( _, i ) => ( { id: i, label: 'object ' + i } ) );
	return (
		<div>
			<Show all={ all } />
			<Show some={ all.slice( 100, 105 ) } />
		</div>
	);
};
export const context = () => (
	<ThemeProvider value="dark">
		<Themed />
	</ThemeProvider>
);
export const actions = () => (
	<div>
		<Form action={ act }>x</Form>
		<Form action={ act.bind( null, 1, { a: [ 2 ] } ) } />
		<State action={ act } />
		<State action={ act.bind( null, new Map( [ [ 1, 'x' ] ] ), '$y' ) } />
	</div>
);
export const actionTwice = () => (
	<div>
		<Show a={ act } b={ act } />
		<form action={ act } />
	</div>
);
function Id() {
	return (
		<label htmlFor={ useId() }>
			{ useId() }
			{ useMemo( () => 4, [] ) }
			{ useCallback( () => 5 )() }
		</label>
	);
}
export const ids = () => ( {
	node: (
		<div>
			<Id />
			<Id />
		</div>
	),
	options: { identifierPrefix: 'p-' },
} );
export const toJson = () => (
	<Show
		v={ {
			toJSON() {
				return { shown: 1 };
			},
		} }
	/>
);
export const noscript = () => (
	<div>
		<noscript>
			<img src="/a.png" />
		</noscript>
		<picture>
			<img src="/b.png" />
		</picture>
		<img src="/c.png" />
		<img src="/c.png" />
		<img src="/d.png" loading="lazy" />
		<img src="data:x" />
		<img srcSet="/e.png 2x" sizes="1px" crossOrigin="anonymous" />
	</div>
);
export const links = () => (
	<div>
		<link rel="preload" href="/a.woff" as="font" type="font/woff2" />
		<link rel="stylesheet" href="/s.css" precedence="default" />
		<link rel="modulepreload" href="/m.js" />
		<link rel="stylesheet" href="/t.css" itemProp="x" />
	</div>
);
export const lazyElement = () => (
	<div>
		{ lazy( () => ( {
			then( r ) {
				r( { default: <b>lazy</b> } );
			},
		} ) ) }
	</div>
);
export const zeroKeys = () => <Show v={ { 2: 'b', 1: 'a', z: 0, __proto: 1 } } />;
export const unicode = () => <Show v={ 'a\u2028b\u0000c\u{1F600}</script>' } />;
export const title = () => (
	<>
		<title>x</title>
		<meta name="a" content="b" />
	</>
);
