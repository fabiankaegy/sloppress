import * as React from 'react';
import { c } from 'react/compiler-runtime';
import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import {
	createContext,
	use,
	useContext,
	useState,
	useReducer,
	useMemo,
	useCallback,
	useRef,
	useId,
	useEffect,
	useLayoutEffect,
	useDeferredValue,
	useTransition,
	useSyncExternalStore,
	useOptimistic,
	useActionState,
	useImperativeHandle,
	useInsertionEffect,
	useDebugValue,
	useEffectEvent,
	forwardRef,
	Component,
} from 'react';
import { useFormStatus } from 'react-dom';
const Theme = createContext( 'light' ),
	Other = createContext();
const Show = () => (
	<i>
		{ useContext( Theme ) }
		{ String( useContext( Other ) ) }
		{ use( Theme ) }
	</i>
);
export const context = () => (
	<>
		<Show />
		<Theme value="dark">
			<Show />
			<Theme.Provider value="blue">
				<Other value={ 1 }>
					<Show />
				</Other>
				<Theme.Consumer>{ ( v ) => <b>{ v }</b> }</Theme.Consumer>
			</Theme.Provider>
			<Show />
		</Theme>
		<Show />
		{ Theme }
	</>
);
class C extends Component {
	static contextType = Theme;
	render() {
		return this.context;
	}
}
export const classContext = () => (
	<Theme value="x">
		<C />
		<C />
	</Theme>
);
const Id = ( { children } ) => <a id={ useId() }>{ children }</a>;
const Ids = () => {
	const a = useId(),
		b = useId();
	return (
		<p a={ a } b={ b }>
			<Id />
			<Id>
				<Id />
			</Id>
		</p>
	);
};
export const ids = () => ( {
	node: (
		<>
			<Id />
			<Ids />
			{ [
				<Id key="a" />,
				<Id key="b">
					<Ids />
				</Id>,
				null,
				<Id key="c" />,
			] }
			<div>
				<div>
					<Ids />
				</div>
			</div>
		</>
	),
	options: { identifierPrefix: 'p"-' },
} );
const Deep = ( { n } ) => ( n ? [ 'x', <Deep key="1" n={ n - 1 } />, n % 3 ? null : <Id key="2" /> ] : <Ids /> );
export const deepIds = () => <Deep n={ 40 } />;
export const manyIds = () => Array.from( { length: 200 }, ( _, i ) => ( i % 17 ? null : <Ids key={ i } /> ) );
function Counter() {
	const [ n, set ] = useState( 0 );
	if ( n < 3 ) set( ( x ) => x + 1 );
	const [ m, dispatch ] = useReducer(
		( s, a ) => s + a,
		5,
		( x ) => x * 2
	);
	if ( m < 20 ) {
		dispatch( 3 );
		dispatch( 4 );
	}
	const r = useRef( 0 );
	r.current++;
	const calls = useRef( [] );
	const memo = useMemo( () => {
		calls.current.push( 'm' );
		return n;
	}, [ n > 2 ] );
	const cb = useCallback( () => n, [] );
	const id = useId();
	return <p id={ id }>{ [ n, m, r.current, memo, calls.current.length, cb() ].join() }</p>;
}
export const rerender = () => (
	<>
		<Counter />
		<Counter />
	</>
);
function Loop() {
	const [ n, set ] = useState( 0 );
	set( n + 1 );
	return n;
}
export const infinite = () => <Loop />;
const X = forwardRef( function X( p, ref ) {
	useEffect( () => {
		throw 1;
	} );
	useLayoutEffect( () => {
		throw 1;
	} );
	useInsertionEffect( () => {
		throw 1;
	} );
	useImperativeHandle( ref, () => 1 );
	useDebugValue( 1 );
	const [ pending, start ] = useTransition();
	const [ o ] = useOptimistic( 'o', () => 'x' );
	const store = useSyncExternalStore(
		() => {},
		() => 'client',
		() => 'server'
	);
	const [ s, action, p2 ] = useActionState( async () => 1, 'init' );
	const f = useFormStatus(),
		e = useEffectEvent( () => {} );
	const errors = [ () => start( () => {} ), e ].map( ( g ) => {
		try {
			g();
		} catch ( x ) {
			return x.message;
		}
	} );
	return (
		<>
			<form action={ action }>
				{ [ pending, o, store, s, p2, f.pending, f.data, useDeferredValue( 'a' ), useDeferredValue( 'b', 'c' ), typeof e, ...errors ]
					.map( String )
					.join( '|' ) }
			</form>
		</>
	);
} );
export const rest = () => <X ref={ null } />;
export const outside = () => {
	try {
		useState( 1 );
	} catch ( e ) {
		return e instanceof Error && 'thrown';
	}
	return 'no';
};
export const noServerSnapshot = () =>
	React.createElement( () =>
		useSyncExternalStore(
			() => {},
			() => 1
		)
	);
export const lazyInit = () =>
	React.createElement( () => {
		const [ a ] = useState( () => 'lazy' );
		const [ b ] = useState();
		return a + b;
	} );
export const moreHooks = () =>
	React.createElement( () => {
		const [ a, s ] = useState( 0 );
		if ( ! a ) s( 1 );
		else useRef( 1 );
		return 'x';
	} );
export const useWrong = () => React.createElement( () => use( 5 ) );
export const compiled = () =>
	React.createElement( () => {
		const $ = c( 2 );
		let t;
		if ( $[ 0 ] === Symbol.for( 'react.memo_cache_sentinel' ) ) {
			t = <b>c</b>;
			$[ 0 ] = t;
		} else {
			t = $[ 0 ];
		}
		return t;
	} );
const Outer = React.createContext( 'default' );
const Label = () => (
	<b id={ React.useId() }>
		{ React.useContext( Outer ) } { React.useState( 1 )[ 0 ] }
	</b>
);
export const rendersInside = () => {
	const Parent = () => {
		const before = React.useId();
		const html = [ renderToString( <Label />, { identifierPrefix: 'x' } ), renderToStaticMarkup( <Label /> ) ];
		return (
			<div id={ before } title={ html[ 0 ] } dangerouslySetInnerHTML={ React.useState( 0 )[ 0 ] ? undefined : { __html: html[ 1 ] } } />
		);
	};
	return (
		<Outer value="outer">
			<Parent />
			<Label />
		</Outer>
	);
};
export const refreshesCache = () =>
	React.createElement( () => {
		const refresh = React.unstable_useCacheRefresh();
		try {
			refresh();
		} catch ( error ) {
			return error.message;
		}
	} );
const CopiedReact = { ...React };
const useLibraryEffect = typeof document === 'undefined' ? useEffect : useLayoutEffect;
export const effectsOfLibraries = () =>
	React.createElement( () => {
		const fail = () => {
			throw 1;
		};
		const useNewestEffect = CopiedReact.useInsertionEffect ?? ( ( callback ) => callback() );
		const calls = [];
		useNewestEffect( () => fail() );
		CopiedReact.useLayoutEffect( () => fail(), [ calls.push( 'dependency' ) ] );
		useLibraryEffect( () => fail() );
		React.useEffect( fail );
		// This one has no code, but still calls its argument.
		const useNow = ( callback, result = callback() ) => {};
		useNow( () => calls.push( 'now' ) );
		return calls;
	} );
