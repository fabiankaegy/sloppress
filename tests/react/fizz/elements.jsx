import * as React from 'react';
import {
	Fragment,
	Children,
	cloneElement,
	createElement,
	isValidElement,
	memo,
	forwardRef,
	StrictMode,
	Profiler,
	Activity,
	Component,
	PureComponent,
} from 'react';
export const text = () => 'a < b & "c" \'d\'';
export const numbers = () => [ 1, 2.5, -0, 1e21, NaN, 10n, 'x', '', null, undefined, true, false, 'y' ];
export const attributes = () => (
	<div
		className="a b"
		id="x"
		title={ 'a"b' }
		tabIndex={ 0 }
		hidden
		aria-hidden={ false }
		aria-label="l"
		data-foo={ true }
		data-n={ 5 }
		data-u={ undefined }
		role="button"
		onClick={ () => {} }
		foo="bar"
		bool={ true }
		fn={ () => {} }
		sym={ Symbol( 'x' ) }
		dir="ltr"
		contentEditable
		draggable={ false }
		spellCheck="true"
		lang="en"
		itemScope
		itemProp="x"
		suppressHydrationWarning
	>
		<b>1</b> 2 { 3 }
		{ 4 }
	</div>
);
export const styles = () => (
	<div
		style={ {
			color: 'red',
			fontSize: 12,
			lineHeight: 1.5,
			'--foo': 3,
			'--bar': 'a"b',
			WebkitTransition: 'all',
			msTransform: 'x',
			marginTop: 0,
			flexGrow: 2,
			padding: null,
			margin: undefined,
			border: false,
			display: '',
			width: ' 10px ',
			gridRow: 3,
			zIndex: 5,
			opacity: 0.5,
			height: -5,
		} }
	>
		<p style={ {} } />
	</div>
);
export const voids = () => (
	<>
		<br />
		<hr className="x" />
		<img src="a.png" alt="" />
		<input />
		<col span={ 2 } />
		<wbr />
		<source src="x" />
		<track />
		<area />
		<embed />
		<param name="x" />
	</>
);
export const booleans = () => (
	<>
		<input disabled checked readOnly required multiple autoFocus />
		<button disabled={ false } formNoValidate>
			x
		</button>
		<video controls autoPlay loop muted playsInline={ false } />
		<details open>
			<summary>s</summary>
		</details>
		<script async src="a.js" onLoad={ () => {} } />
		<ol start={ 3 } reversed />
		<td rowSpan={ 0 } colSpan={ 2 } />
		<textarea rows={ 0 } cols={ 5 } />
		<a download />
		<a download="x" />
		<a download={ false } />
		<input capture="user" size={ 0 } />
	</>
);
export const svg = () => (
	<svg viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg" xmlnsXlink="x" strokeWidth={ 2 } fillOpacity=".5" preserveAspectRatio="none" focusable="false">
		<path d="M0" strokeLinecap="round" clipPath="url(#a)" />
		<use xlinkHref="#a" href="#b" />
		<linearGradient gradientTransform="x" id="g">
			<stop stopColor="red" />
		</linearGradient>
		<foreignObject>
			<div tabIndex={ -1 }>x</div>
		</foreignObject>
		<title>t</title>
		<style>{ 'a > b {}' }</style>
	</svg>
);
export const math = () => (
	<math>
		<mi>x</mi>
		<annotation-xml encoding="x">
			<p>y</p>
		</annotation-xml>
	</math>
);
export const urls = () => (
	<>
		<a href="javascript:alert(1)">x</a>
		<a href=" java\nscript:alert(1)">x</a>
		<a href="">e</a>
		<a href="/a?b=1&c=2">x</a>
		<img src="" alt="x" />
		<form action="javascript:x" />
		<iframe src="javascript:x" />
		<object data="" />
		<object data="x" />
		<a href={ null } />
		<a href="" className="b" title="c">
			k
		</a>
	</>
);
export const customElement = () => (
	<my-el
		className="a"
		foo="bar"
		fooBar="x"
		bool={ true }
		no={ false }
		obj={ { a: 1 } }
		fn={ () => {} }
		onClick={ () => {} }
		num={ 3 }
		style={ { color: 'red' } }
		nil={ null }
		ref={ null }
	>
		x
	</my-el>
);
export const isAttribute = () => (
	<button is="x-y" className="a">
		x
	</button>
);
export const innerHTML = () => (
	<>
		<div dangerouslySetInnerHTML={ { __html: '<b>x</b>' } } />
		<p dangerouslySetInnerHTML={ { __html: null } } />
		<script dangerouslySetInnerHTML={ { __html: 'a</script>' } } />
		<script>{ 'if (a < b) "</script><SCRIPT>"' }</script>
		<style>{ '</style><STYLE> a > b' }</style>
		<style dangerouslySetInnerHTML={ { __html: 'x' } } />
	</>
);
export const pre = () => (
	<>
		<pre>{ '\nx' }</pre>
		<pre>x</pre>
		<pre>
			{ '\n' }
			{ 'y' }
		</pre>
		<listing>{ '\nz' }</listing>
		<textarea defaultValue={ '\nq' } />
		<pre dangerouslySetInnerHTML={ { __html: '\nx' } } />
	</>
);
export const texts = () => (
	<p>
		{ 'a' }
		{ 'b' }
		<b>c</b>
		{ 'd' }
		{ '' }
		{ 'e' }
		{ 0 }
		{ [ 'f', [ 'g', <i key="1">h</i>, 'i' ] ] }
	</p>
);
export const nested = () => (
	<ul>
		{ [ 1, 2, 3 ].map( ( n ) => (
			<li key={ n }>
				{ n } { n * 2 }
			</li>
		) ) }
	</ul>
);
export const iterables = () => (
	<>
		{ new Set( [ 'a', 'b' ] ) }
		{ new Map( [ [ 'k', 'v' ] ] ) }
		{ ( function* () {
			yield 'x';
			yield <b key="1">y</b>;
		} )() }
	</>
);
export const title = () => (
	<div>
		<title>a &lt; { 'b' }</title>
		<p>x</p>
	</div>
);
export const titleOne = () => (
	<div>
		<title>{ `a ${ 1 } < b` }</title>x
	</div>
);
export const wrappers = () => (
	<StrictMode>
		<Profiler id="x" onRender={ () => {} }>
			<Fragment key="a">
				x<Activity>y</Activity>
				<Activity mode="hidden">z</Activity>
				<Activity mode="visible">
					<b>w</b>
				</Activity>
			</Fragment>
		</Profiler>
	</StrictMode>
);
const Memo = memo( ( { a } ) => <i>{ a }</i> ),
	Ref = forwardRef( ( props, ref ) => (
		<b ref={ ref } { ...props }>
			{ String( ref === null ) }
			{ 'ref' in props ? 'has' : 'no' }
		</b>
	) );
function Plain( props ) {
	return (
		<u>
			{ Object.keys( props ).join() }
			{ typeof props.ref }
		</u>
	);
}
export const components = () => (
	<>
		<Memo a={ 1 } />
		<Ref id="x" />
		<Ref id="x" ref={ { current: null } } />
		<Plain a={ 1 } key="k" ref={ () => {} }>
			c
		</Plain>
		<Plain />
	</>
);
const M2 = memo( Ref );
export const memoRef = () => <M2 id="1" />;
class A extends Component {
	static defaultProps = { d: 'def' };
	state = { n: 1 };
	static getDerivedStateFromProps( props, state ) {
		return { m: props.d + state.n };
	}
	render() {
		return (
			<p>
				{ this.props.d }
				{ this.state.n }
				{ this.state.m }
				{ String( this.context && Object.keys( this.context ).length ) }
			</p>
		);
	}
}
class B extends PureComponent {
	constructor( props ) {
		super( props );
		this.state = { a: 1 };
		this.h = this.h.bind( this );
	}
	h() {
		return this.state.a;
	}
	UNSAFE_componentWillMount() {
		this.setState( { b: 2 } );
		this.setState( ( s, p ) => ( { a: s.a + s.b + p.x } ) );
	}
	componentDidMount() {
		throw new Error( 'no' );
	}
	render() {
		return [ this.h(), this.state.b, this instanceof PureComponent, this instanceof Component, this.isPureReactComponent ].map( String ).join();
	}
}
class NoState extends Component {
	render() {
		return (
			<i>
				{ String( this.state ) }
				{ this.props.children }
			</i>
		);
	}
}
export const classes = () => (
	<>
		<A />
		<A d="z" />
		<B x={ 10 } />
		<NoState>q</NoState>
	</>
);
function Old( props ) {
	this.props = props;
}
Old.prototype = Object.create( Component.prototype );
Old.prototype.render = function () {
	return this.props.x;
};
export const oldClass = () => <Old x="old" />;
const Kids = ( { children } ) => (
	<ul data-count={ Children.count( children ) }>
		{ Children.map( children, ( c, i ) => ( isValidElement( c ) ? cloneElement( c, { i, className: 'c' }, c.key, c.props.children ) : [ c, i ] ) ) }
		<li>
			{ Children.toArray( children )
				.map( ( c ) => ( isValidElement( c ) ? c.key : typeof c ) )
				.join( '|' ) }
		</li>
	</ul>
);
export const children = () => (
	<>
		<Kids>
			<li>1</li>text{ null }
			{ false }
			{ 5 }
			<li key="a/b=:">2</li>
			<>{ 'x' }</>
			{ [ <li key="1">3</li>, [ <li key="1">4</li> ] ] }
		</Kids>
		<Kids />
		<Kids>{ [] }</Kids>
	</>
);
export const keys = () => {
	const out = [];
	Children.forEach( [ <a key="x" />, 'a', null, undefined ], ( c, i ) => out.push( String( c?.key ?? c ) + i ) );
	const l = Children.map( [ <a key="x" />, <b /> ], ( c ) => [ c, <i key="y" />, <i key="/" /> ] ).map( ( c ) => c.key );
	let e;
	try {
		Children.only( [] );
	} catch ( x ) {
		e = x.message;
	}
	return [ ...out, ...l, e, Children.only( <b /> ).type ].join( ' ' );
};
export const create = () =>
	createElement( 'div', { id: 'a', key: 'k', children: 'no' }, 'x', createElement( 'b', null ), createElement( Plain, { key: 1 }, 1, 2 ) );
export const unicode = () => <p title="日本語 😀">日本語 😀 é \u0000</p>;
export const longText = () => (
	<div>
		{ 'lorem '.repeat( 3000 ) }
		<p>{ 'x'.repeat( 20 ) }</p>
	</div>
);
export const documentCase = () => (
	<html lang="en">
		<head>
			<title>t</title>
			<meta name="a" content="b" />
		</head>
		<body className="x">
			<p>hi</p>
		</body>
	</html>
);
export const documentNoHead = () => (
	<html>
		<body>
			<title>t</title>
			<meta charSet="utf-8" />
			<meta name="viewport" content="w" />
			<link rel="icon" href="i" />x
		</body>
	</html>
);
export const headOnly = () => (
	<>
		<head>
			<meta name="x" />
		</head>
		<p>1</p>
	</>
);
