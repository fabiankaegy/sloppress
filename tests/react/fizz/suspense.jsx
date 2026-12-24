import * as React from 'react';
import { Suspense, use, lazy, useId, useState, useMemo, createContext, useContext, Component, Activity, memo } from 'react';
import { browser } from 'react-dom';
const delay = ( ms, value ) => new Promise( ( resolve ) => setTimeout( resolve, 5 * ms, value ) );
const fail = ( ms, message ) => new Promise( ( _, reject ) => setTimeout( () => reject( new Error( message ) ), 5 * ms ) );
const Read = ( { p, children } ) => (
	<b>
		{ use( p ) }
		{ children }
	</b>
);
const Throw = ( { m } ) => {
	throw new Error( m );
};
const Id = () => <i id={ useId() } />;
const big = 'lorem ipsum '.repeat( 100 ),
	huge = 'lorem ipsum '.repeat( 1500 );
const digest = ( e ) => 'D-' + e.message + '"<';
export const ready = () => (
	<div>
		a
		<Suspense fallback="no">
			b<p>c</p>
		</Suspense>
		d<Suspense>e</Suspense>
	</div>
);
export const shellWaits = () => {
	const p = delay( 5, 'v' );
	return (
		<div>
			x{ 'y' }
			<Read p={ p }>z</Read>w<Id />
		</div>
	);
};
export const textAround = () => {
	const p = delay( 5, 'v' );
	const T = () => use( p );
	return (
		<div>
			a<T />b<T />
			{ 'c' }
		</div>
	);
};
export const simple = () => {
	const p = delay( 5, 'v' );
	return (
		<div>
			<Suspense
				fallback={
					<i>
						load
						<Id />
					</i>
				}
			>
				<Read p={ p } />
				<Id />
			</Suspense>
			<Id />
			after
		</div>
	);
};
export const several = () => {
	const p = delay( 5, 'one' ),
		q = delay( 15, 'two' ),
		r = delay( 25, big );
	return (
		<main>
			<Suspense fallback="1">
				<Read p={ p } />
			</Suspense>
			<Suspense fallback="2">
				<Read p={ q } />
				<Suspense fallback="3">
					<Read p={ r } />
				</Suspense>
			</Suspense>
		</main>
	);
};
export const partial = () => {
	const p = delay( 5, 'one' ),
		q = delay( 20, 'two' ),
		r = delay( 35, 'three' );
	return (
		<main>
			<Suspense fallback="1">
				<p>first</p>
				<Read p={ p } />
				<section>
					<Read p={ q } />x<Read p={ r } />
				</section>
			</Suspense>
		</main>
	);
};
export const fallbackWaits = () => {
	const p = delay( 25, 'content' ),
		q = delay( 5, 'fallback' );
	return (
		<main>
			<Suspense fallback={ <Read p={ q } /> }>
				<Read p={ p } />
			</Suspense>
		</main>
	);
};
export const fallbackLate = () => {
	const p = delay( 5, 'content' ),
		q = delay( 25, 'fallback' );
	return (
		<main>
			<Suspense fallback={ <Read p={ q } /> }>
				<Read p={ p } />
			</Suspense>
		</main>
	);
};
export const bigContent = () => (
	<main>
		<Suspense fallback="f">
			<p>{ big }</p>
		</Suspense>
		<Suspense fallback="g">
			<p>{ huge }</p>
		</Suspense>
		<Suspense fallback="h">
			<p>{ huge }</p>
		</Suspense>
		x
	</main>
);
export const bigNested = () => (
	<main>
		<Suspense fallback="f">
			<p>{ huge }</p>
			<Suspense fallback="g">
				<p>{ huge }</p>
				<Suspense fallback="h">
					<p>{ huge }</p>
				</Suspense>
			</Suspense>
		</Suspense>
	</main>
);
export const chunkSize = () => ( {
	node: (
		<main>
			<Suspense fallback="f">
				<p>{ big }</p>
			</Suspense>
			<Suspense fallback="g">
				<p>{ big }</p>
			</Suspense>
		</main>
	),
	options: { progressiveChunkSize: 1000 },
} );
export const throws = () => ( {
	node: (
		<div>
			<Suspense fallback={ <i>oops</i> }>
				a<Throw m="bad" />b
			</Suspense>
			c
		</div>
	),
	options: { digest },
} );
export const throwsNoDigest = () => (
	<div>
		<Suspense fallback={ <i>oops</i> }>
			<p>
				<Throw m="bad" />
			</p>
		</Suspense>
		c
	</div>
);
export const throwsLate = () => {
	const p = fail( 5, 'late' );
	return {
		node: (
			<div>
				<Suspense fallback={ <i>oops</i> }>
					a<Read p={ p } />b
				</Suspense>
				<Suspense fallback="x">
					<Read p={ p } />
				</Suspense>
			</div>
		),
		options: { digest },
	};
};
export const throwsLater = () => {
	const p = delay( 5, 'x' ),
		q = fail( 15, 'late' );
	return (
		<div>
			<Suspense fallback={ <i>oops</i> }>
				a<Read p={ p } />
				<Read p={ q } />b
			</Suspense>
		</div>
	);
};
export const throwsShell = () => (
	<div>
		<Throw m="shell" />
	</div>
);
export const throwsShellLate = () => {
	const p = fail( 5, 'shell' );
	return (
		<div>
			<Read p={ p } />
			<Suspense fallback="x">y</Suspense>
		</div>
	);
};
export const throwsFallback = () => {
	const p = delay( 5, 'x' );
	return (
		<div>
			<Suspense fallback="outer">
				<Suspense fallback={ <Throw m="fb" /> }>
					<Read p={ p } />
				</Suspense>
			</Suspense>
		</div>
	);
};
export const throwsNested = () => (
	<Suspense fallback="outer">
		<Suspense fallback="inner">
			<Throw m="x" />
		</Suspense>
		ok
	</Suspense>
);
export const throwsValue = () => {
	const T = () => {
		throw 'str';
	};
	const N = () => {
		throw null;
	};
	return (
		<>
			<Suspense fallback="1">
				<T />
			</Suspense>
			<Suspense fallback="2">
				<N />
			</Suspense>
		</>
	);
};
const B = ( { r } ) => {
	use( browser( r ) );
	return 'x';
};
export const browserOnly = () => (
	<div>
		<Suspense fallback="b">
			a<B r="why" />
		</Suspense>
	</div>
);
export const browserShell = () => (
	<div>
		<B r={ () => 'why' } />
	</div>
);
export const lazyComponent = () => {
	const L = lazy( () => delay( 5, { default: ( { a } ) => <u>{ a }</u> } ) );
	return (
		<div>
			<Suspense fallback="l">
				<L a="1" />
				<L a="2" />
			</Suspense>
		</div>
	);
};
export const lazyFails = () => {
	const L = lazy( () => fail( 5, 'no module' ) );
	return (
		<div>
			<Suspense fallback="l">
				<L a="1" />
			</Suspense>
		</div>
	);
};
export const lazyMemo = () => {
	const L = lazy( () => delay( 2, { default: memo( ( { a } ) => <u>{ a }</u> ) } ) );
	return (
		<div>
			<L a="1" />
		</div>
	);
};
const Ctx = createContext( 'none' ),
	Show = ( { p } ) => {
		const v = p && use( p );
		return (
			<em>
				{ useContext( Ctx ) }
				{ v }
			</em>
		);
	};
export const contexts = () => {
	const p = delay( 5, 'p' ),
		q = delay( 10, 'q' );
	return (
		<Ctx value="a">
			<Show p={ p } />
			<Ctx value="b">
				<Suspense fallback={ <Show /> }>
					<Show p={ q } />
					<Ctx value="c">
						<Show p={ p } />
					</Ctx>
					<Show p={ p } />
				</Suspense>
			</Ctx>
			<Show />
		</Ctx>
	);
};
const Twice = ( { p, q } ) => {
	const [ n ] = useState( () => 'init' ),
		a = use( p ),
		m = useMemo( () => a + '!', [ a ] ),
		b = use( q ),
		id = useId();
	return (
		<p id={ id }>
			{ n }
			{ a }
			{ m }
			{ b }
		</p>
	);
};
export const twice = () => {
	const p = delay( 5, 'p' ),
		q = delay( 10, 'q' );
	return (
		<Suspense fallback="t">
			<Twice p={ p } q={ q } />
			<Id />
		</Suspense>
	);
};
const Uncached = () => <b>{ use( delay( 3, 'u' ) ) }</b>;
export const uncached = () => (
	<Suspense fallback="t">
		<Uncached />
	</Suspense>
);
export const promiseChild = () => {
	const p = delay( 5, <b>x</b> ),
		q = delay( 5, [ 'l', <i key="1">m</i> ] );
	return (
		<div>
			a{ p }b<Suspense fallback="c">{ q }d</Suspense>
		</div>
	);
};
export const thrown = () => {
	let v;
	const p = delay( 5 ).then( () => {
		v = 'done';
	} );
	const T = () => {
		if ( ! v ) throw p;
		return v;
	};
	return (
		<Suspense fallback="t">
			a<T />
		</Suspense>
	);
};
export const abortShell = () => {
	const p = delay( 500, 'x' );
	return {
		node: (
			<div>
				<Read p={ p } />
			</div>
		),
		abort: 5,
	};
};
export const abortBoundary = () => {
	const p = delay( 500, 'x' ),
		q = delay( 3, 'q' );
	return {
		node: (
			<div>
				<Suspense fallback="f">
					<Read p={ p } />
				</Suspense>
				<Suspense fallback="g">
					<Read p={ q } />
					<Read p={ p } />
				</Suspense>
				<Suspense fallback={ <Read p={ p } /> }>ok</Suspense>
			</div>
		),
		abort: 40, // Late enough for a busy machine.
		options: { digest },
	};
};
export const abortFallback = () => {
	const p = delay( 500, 'x' );
	return {
		node: (
			<div>
				<Suspense fallback="outer">
					<p>1</p>
					<Suspense fallback={ <Read p={ p } /> }>
						<Read p={ p } />
					</Suspense>
				</Suspense>
			</div>
		),
		abort: 10,
	};
};
export const table = () => {
	const p = delay( 5, 'c' ),
		W = ( { children } ) => {
			use( p );
			return children;
		};
	return (
		<>
			<table>
				<tbody>
					<Suspense
						fallback={
							<tr>
								<td>f</td>
							</tr>
						}
					>
						<W>
							<tr>
								<td>r</td>
							</tr>
						</W>
					</Suspense>
					<tr>
						<Suspense fallback={ <td>f</td> }>
							<W>
								<td>t</td>
							</W>
						</Suspense>
					</tr>
				</tbody>
				<Suspense fallback={ <tbody /> }>
					<W>
						<tbody />
					</W>
				</Suspense>
				<colgroup>
					<Suspense>
						<W>
							<col />
						</W>
					</Suspense>
				</colgroup>
			</table>
			<svg>
				<Suspense>
					<W>
						<path />
					</W>
				</Suspense>
			</svg>
			<math>
				<Suspense>
					<W>
						<mi />
					</W>
				</Suspense>
			</math>
		</>
	);
};
export const options = () => {
	const p = delay( 5, 'c' );
	return {
		node: (
			<main>
				<Suspense fallback="x">
					<Read p={ p } />
				</Suspense>
			</main>
		),
		options: {
			identifierPrefix: 'pre-',
			nonce: 'n1',
			bootstrapScripts: [ '/a.js', { src: '/b.js', integrity: 'i', crossOrigin: 'anonymous' } ],
			bootstrapModules: [ '/m.js', { src: '/n.js', crossOrigin: 'use-credentials' } ],
			bootstrapScriptContent: 'go()',
			importMap: { imports: { a: '/<a.js' } },
		},
	};
};
export const documentWaits = () => {
	const p = delay( 5, 'c' );
	return (
		<html>
			<head>
				<title>t</title>
			</head>
			<body>
				<Suspense fallback="x">
					<Read p={ p } />
				</Suspense>
			</body>
		</html>
	);
};
export const documentInBoundary = () => {
	const p = delay( 5, 'c' );
	return (
		<Suspense
			fallback={
				<html>
					<body>loading</body>
				</html>
			}
		>
			<html lang="x">
				<head>
					<meta name="a" />
				</head>
				<body>
					<Read p={ p } />
				</body>
			</html>
		</Suspense>
	);
};
export const documentInBoundaryFails = () => (
	<Suspense
		fallback={
			<html>
				<body>error</body>
			</html>
		}
	>
		<html lang="x">
			<body>
				<Throw m="doc" />
			</body>
		</html>
	</Suspense>
);
export const activity = () => {
	const p = delay( 5, 'c' );
	return (
		<>
			<Activity>
				<Read p={ p } />
			</Activity>
			<Activity mode="hidden">
				<Throw />
			</Activity>
			<Suspense fallback="q">
				<Activity>
					t<Read p={ p } />
				</Activity>
			</Suspense>
		</>
	);
};
export const classWaits = () => {
	const p = delay( 5, 'c' );
	class K extends Component {
		render() {
			return (
				<p>
					<Read p={ p } />
					{ this.props.x }
				</p>
			);
		}
	}
	return (
		<Suspense fallback="q">
			<K x="1" />
		</Suspense>
	);
};
export const listWaits = () => {
	const ps = [ 9, 3, 6, 1 ].map( ( n ) => delay( n * 4, 'v' + n ) );
	return (
		<ul>
			{ ps.map( ( p, i ) => (
				<li key={ i }>
					<Suspense fallback={ i }>
						<Read p={ p } />
						<Id />
					</Suspense>
				</li>
			) ) }
		</ul>
	);
};
export const readyInside = () => {
	const [ a, b ] = [ delay( 10, 'a' ), delay( 40, 'b' ) ];
	return (
		<main>
			<Suspense fallback="1">
				<Read p={ a } />
				<Suspense fallback="2">
					ready
					<Read p={ b } />
				</Suspense>
			</Suspense>
		</main>
	);
};
export const childless = () => {
	const p = delay( 5, null ),
		N = () => use( p );
	return (
		<div>
			<Suspense fallback="f">
				<N />
			</Suspense>
			<Suspense fallback="f">
				<>
					<N />
				</>
			</Suspense>
		</div>
	);
};
