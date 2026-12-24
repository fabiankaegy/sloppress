import { useState, useId, createContext, useContext, use, useActionState } from 'react';
export function Counter( { start = 0, children } ) {
	const [ n ] = useState( start );
	const id = useId();
	return (
		<button id={ id }>
			{ n }
			{ children }
		</button>
	);
}
export function Box( { children, ...rest } ) {
	return <div data-props={ JSON.stringify( rest ) }>{ children }</div>;
}
const Theme = createContext( 'light' );
export function ThemeProvider( { value, children } ) {
	return <Theme value={ value }>{ children }</Theme>;
}
export function Themed() {
	return <b>{ useContext( Theme ) }</b>;
}
export function Await( { promise } ) {
	return <i>{ show( use( promise ) ) }</i>;
}
function show( v ) {
	if ( v === undefined ) return 'undefined';
	if ( v === null ) return 'null';
	if ( typeof v === 'bigint' ) return v + 'n';
	if ( typeof v === 'symbol' ) return String( v );
	if ( typeof v === 'function' ) return 'function';
	if ( typeof v === 'number' ) return Object.is( v, -0 ) ? '-0' : String( v );
	if ( typeof v !== 'object' ) return JSON.stringify( v );
	if ( v instanceof ArrayBuffer ) return 'ArrayBuffer ' + show( new Uint8Array( v ) );
	if ( v instanceof DataView ) return 'DataView ' + show( v.buffer.slice( v.byteOffset, v.byteOffset + v.byteLength ) );
	if ( ArrayBuffer.isView( v ) ) return v.constructor.name + ' ' + show( [ ...v ] );
	if ( v instanceof Date ) return 'Date ' + v.getTime();
	if ( v instanceof Map ) return 'Map ' + show( [ ...v ] );
	if ( v instanceof Set ) return 'Set ' + show( [ ...v ] );
	if ( v instanceof Error ) return 'Error';
	if ( v instanceof FormData ) return 'FormData ' + show( [ ...v ] );
	if ( Array.isArray( v ) ) return '[' + v.map( show ).join() + ']';
	if ( v[ Symbol.iterator ] ) return 'Iterator ' + show( [ ...v ] );
	if ( v.$$typeof ) return 'node';
	return (
		'{' +
		Object.keys( v )
			.map( ( k ) => k + ':' + show( v[ k ] ) )
			.join() +
		'}'
	);
}
export function Show( props ) {
	const { children, ...rest } = props;
	return (
		<pre>
			{ show( rest ) }
			{ children }
		</pre>
	);
}
export function Same( { a, b, list } ) {
	return (
		<p>
			{ String( a === b ) }
			{ list ? list.map( ( x ) => String( x === list[ 0 ] ) ).join() : '' }
		</p>
	);
}
export function Form( { action, children } ) {
	return (
		<form action={ action }>
			{ children }
			<button formAction={ action }>go</button>
		</form>
	);
}
export function State( { action } ) {
	const [ state, dispatch ] = useActionState( action, 'first' );
	return <form action={ dispatch }>{ show( state ) }</form>;
}
export default function Main( { title } ) {
	return <main>{ title }</main>;
}
export function Broken() {
	throw new Error( 'client' );
}
const contents = new WeakMap();
async function read( from ) {
	if ( from instanceof Blob ) {
		return [ from.type, from.size, ( await from.text() ).slice( 0, 20 ) ];
	}
	const items = [ from.constructor.name ];
	try {
		const iterator = from[ Symbol.asyncIterator ]();
		for ( ;; ) {
			const { done, value } = await iterator.next();
			items.push( value );
			if ( done ) {
				return items;
			}
		}
	} catch ( error ) {
		return [ ...items, `failed ${ error.digest }` ];
	}
}
export function Read( { from } ) {
	if ( ! contents.has( from ) ) {
		contents.set( from, read( from ) );
	}
	return <i>{ show( use( contents.get( from ) ) ) }</i>;
}
