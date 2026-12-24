import { Component, createContext, Suspense, use, useContext, useId, useState, useSyncExternalStore } from 'react';

/* PHP repeats the HTML of the same element in an `<svg>`, but not when it can be different. */

const Color = createContext( 'red' );
const Path = ( props ) => <path { ...props } />;
const Id = () => <path id={ useId() } />;
const Context = () => <path fill={ useContext( Color ) } />;
const Used = () => <path fill={ use( Color ) } />;
let count = 0;
const State = () => <path d={ useState( () => count++ )[ 0 ] } />;
const store = [ () => () => {}, () => count, () => count ];
const Store = () => <path d={ useSyncExternalStore( ...store ) } />;
class Old extends Component {
	static contextType = Color;
	render() {
		return <path fill={ this.context } />;
	}
}
const Text = () => 'text';
const Late = ( { promise } ) => <path d={ use( promise ) } />;

const Twice = ( { children } ) => (
	<>
		<svg>{ children }</svg>
		<Color value="blue">
			<svg>
				{ children }
				{ children }
			</svg>
		</Color>
	</>
);
const twice = ( ...shapes ) => () => shapes.map( ( shape, index ) => <Twice key={ index }>{ shape }</Twice> );

export const repeats = twice(
	<Path d="M0 0" />,
	<g>
		<Path key="a" />
		<title>A &amp; b</title>
	</g>,
	[ <Path key="a" d="1" />, <Path key="b" d="2" /> ]
);
export const differs = () => {
	count = 0;
	return twice(
		<g>
			<Id />
		</g>,
		<Context />,
		<Used />,
		<g>
			<Color.Consumer>{ ( color ) => <path fill={ color } /> }</Color.Consumer>
		</g>,
		<Old />,
		<State />,
		<Store />
	)();
};
export const texts = twice( <Text />, <><Text /><Path /></>, <><Path /><Text /></>, <g><Text /></g> );

const After = ( { promise, children } ) => use( promise ) && children;

/** Both need the stylesheet, and the second one is ready first. */
export const html = () => {
	const wait = ( delay ) => new Promise( ( resolve ) => setTimeout( resolve, delay, 'M1 1' ) );
	const [ first, last ] = [ wait( 5 ), wait( 15 ) ];
	const inside = (
		<foreignObject>
			<link rel="stylesheet" href="a.css" precedence="b" />
			<p>Text</p>
		</foreignObject>
	);
	return (
		<main>
			<Suspense fallback="…">
				<After promise={ first }>
					<svg>{ inside }</svg>
				</After>
				<After promise={ last }>End</After>
			</Suspense>
			<Suspense fallback="…">
				<After promise={ first }>
					<svg>{ inside }</svg>
				</After>
			</Suspense>
		</main>
	);
};
export const waits = () => {
	const promise = new Promise( ( resolve ) => setTimeout( resolve, 5, 'M1 1' ) );
	const inside = (
		<g>
			<Late promise={ promise } />
			<Suspense fallback={ <Path d="…" /> }>
				<Late promise={ promise } />
			</Suspense>
		</g>
	);
	return (
		<Suspense fallback="…">
			<svg>{ inside }</svg>
			<svg>{ inside }</svg>
		</Suspense>
	);
};
