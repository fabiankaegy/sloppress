// Parts of the language that few components use.

const base = {
	hi() {
		return `base ${ this.name }`;
	},
	get size() {
		return 5;
	},
};
const make = ( name ) => {
	const o = {
		name,
		hi() {
			return `${ super.hi() }!`;
		},
		get size() {
			return super.size + 1;
		},
		inner: { a: 1 },
	};
	return Object.setPrototypeOf( o, base );
};
console.log( make( 'x' ).hi(), make( 'y' ).size );
const a = {
	b() {
		return this?._b;
	},
	_b: 42,
};
const none = undefined;
console.log( ( a?.b )(), a?.b?.() );
try {
	( none?.b )();
} catch ( error ) {
	console.log( error.name );
}
const list = [];
for ( let i = 0; i < 3; i++ )
	list.push( function f( n ) {
		return n ? f( n - 1 ) + i : i;
	} );
console.log( list.map( ( f ) => f( 2 ) ).join() );
const loop = [];
for ( let i = 0; i < 3; i++ )
	loop.push(
		Object.setPrototypeOf(
			{
				hi() {
					return super.hi() + i;
				},
				name: i,
			},
			{
				hi() {
					return 'p' + i;
				},
			}
		)
	);
console.log( loop.map( ( o ) => o.hi() ).join() );
async function* inner() {
	try {
		const got = yield 1;
		yield got;
	} finally {
		yield 'end';
	}
	return 'done';
}
async function* outer() {
	try {
		const r = yield* inner();
		yield r;
		yield Promise.reject( new Error( 'no' ) );
	} catch ( error ) {
		yield error.message;
	}
	yield* [ Promise.resolve( 7 ), 8 ];
}
const it = outer();
const out = [ await it.next(), await it.next( 'g' ) ];
for await ( const v of it ) out.push( v );
console.log( JSON.stringify( out ) );
const it2 = outer();
await it2.next();
console.log( JSON.stringify( [ await it2.return( Promise.resolve( 'r' ) ), await it2.next(), await it2.next() ] ) );
const log = [];
{
	const stack = new DisposableStack();
	stack.defer( () => log.push( 1 ) );
	stack.adopt( 'v', ( v ) => log.push( v ) );
	stack.use( {
		[ Symbol.dispose ]() {
			log.push( 'u' );
		},
	} );
	const moved = stack.move();
	console.log( stack.disposed, moved.disposed );
	moved.dispose();
	console.log( moved.disposed, log.join() );
	try {
		moved.defer( () => {} );
	} catch ( e ) {
		console.log( e.name );
	}
}
{
	const stack = new DisposableStack();
	stack.defer( () => {
		throw new Error( 'a' );
	} );
	stack.defer( () => {
		throw new Error( 'b' );
	} );
	try {
		stack.dispose();
	} catch ( e ) {
		console.log( e.name, e.error.message, e.suppressed.message );
	}
}
{
	const stack = new AsyncDisposableStack();
	const order = [];
	stack.defer( async () => {
		await null;
		order.push( 1 );
	} );
	stack.defer( async () => {
		await null;
		order.push( 2 );
	} );
	await stack.disposeAsync();
	console.log( order.join(), stack.disposed );
}
console.log(
	JSON.stringify( {
		id: JSON.rawJSON( '12345678901234567890' ),
		s: JSON.rawJSON( '"x"' ),
	} ),
	JSON.isRawJSON( {} ),
	JSON.isRawJSON( JSON.rawJSON( '1' ) )
);
console.log( JSON.stringify( JSON.parse( '{"id":12345678901234567890,"list":[1.0,-0,"a"],"o":{"x":null}}', ( key, value, { source } ) => ( typeof value === 'number' ? source : value ) ) ) );
for ( const bad of [ '{}', '[1]', '', ' 1', 'x' ] ) {
	try {
		JSON.rawJSON( bad );
		console.log( 'ok' );
	} catch ( e ) {
		console.log( e.name );
	}
}
const d = new Date( 0 );
d.setUTCDate( 5, 9 );
console.log( d.toISOString(), d.setUTCHours() );
console.log( JSON.stringify( { a: 1, b: 2 }, [ 'a', 'a', 1 ] ), JSON.stringify( [ 1 ], null, 2.7 ) );

// Default values that use what comes later.
const later = ( { get = () => value, value = 1, both = () => get() + last() } = {}, last = () => end, end = 3 ) => [ get(), both() ];
function own( me = () => typeof me ) {
	return me();
}
console.log( ...later(), ...later( { value: 5 } ), own() );

// Loops over something that functions change.
{
	const seen = [];
	const queue = [ 1 ];
	const visit = ( n ) => {
		seen.push( n );
		if ( n < 4 ) {
			queue.push( n + 1 );
		}
	};
	for ( const n of queue ) {
		visit( n );
	}
	const object = { a: 1, b: 2, c: 3 };
	for ( const key in object ) {
		seen.push( key );
		delete object.b;
	}
	for ( const index in '' ) {
		seen.push( 'never', index );
	}
	for ( const index in 'ab' ) {
		seen.push( index );
	}
	console.log( seen.join() );
}

// These only assign when they have to.
{
	const log = [];
	const frozen = Object.freeze( { a: 1, zero: 0 } );
	const accessor = {
		get a() {
			log.push( 'get' );
			return 1;
		},
		set b( value ) {
			log.push( value );
		},
		get b() {
			return null;
		},
	};
	const key = () => log.push( 'key' ) && 'b';
	console.log( ( frozen.a ??= 2 ), ( frozen.a ||= 2 ), ( frozen.zero &&= 2 ), ( accessor.a ||= 2 ), ( accessor[ key() ] ??= 3 ), log.join() );
	class Base {
		count = 0;
	}
	class Counter extends Base {
		#hits = 0;
		hit() {
			this.#hits ||= 5;
			this.#hits &&= this.#hits + 1;
			super.count ??= 7;
			return [ this.#hits, this.count ];
		}
	}
	console.log( new Counter().hit().join() );
	const named = {};
	named.make ??= () => 1;
	console.log( named.make() );
}

// `delete`
{
	const object = { a: { b: 1, c: 2 }, list: [ 1, 2 ] };
	const missing = null;
	const log = [];
	console.log( delete object?.a.b, delete object.a?.[ 'c' ], delete missing?.x.y, JSON.stringify( object ) );
	console.log( delete log.push( 1 ), log.length );
	try {
		console.log( delete missing.x );
	} catch ( error ) {
		console.log( error.name );
	}
}

// Native functions that objects inherit, dates without a number, large numbers and proxies.
console.log( Object.hasOwnProperty( 'keys' ), Math.toString(), JSON.hasOwnProperty( 'nothing' ), Object.groupBy( [ 1, 2, 3 ], ( n ) => ( n % 2 ? 'odd' : 'even' ) ).odd.join() );
console.log( [ '', 'tomorrow', 'x', 'now' ].map( ( text ) => new Date( text ).getTime() ).join(), Date.parse( 'monday' ) );
console.log( Number( '0x20000000000001' ), Number( '0b11' ), Number( '0o17' ) );
console.log( JSON.stringify( { list: new Proxy( [ 1, undefined, [ 2 ] ], {} ), object: new Proxy( { a: 1 }, {} ) } ) );
{
	let reads = 0;
	const source = {
		get a() {
			reads++;
			return 1;
		},
		b: 2,
		[ Symbol.for( 'c' ) ]: 3,
	};
	const { a, ...rest } = source;
	const { b, ...plain } = { b: 1, c: 2, d: 3 };
	console.log( a, reads, rest.b, rest[ Symbol.for( 'c' ) ], b, JSON.stringify( plain ) );
}
for ( const make of [ () => new Map( [ 1 ] ), () => new Set( 1 ), () => new WeakMap( [ [ 1, 2 ] ] ), () => new WeakSet( [ 'x' ] ), () => 'a'.matchAll( /a/ ), () => new Int8Array( 2 ).sort( 1 ) ] ) {
	try {
		make();
		console.log( 'ok' );
	} catch ( error ) {
		console.log( error.name );
	}
}
console.log( new Map( [ [ 1, 2 ] ] ).get( 1 ), new Set( 'aab' ).size, 'x1y2'.match( /\d/ )[ 0 ], [ ...'x1y2'.matchAll( /\d/g ) ].join(), 'x1'.search( '1' ), new Int8Array( [ 3, 1, 2 ] ).toSorted( ( x, y ) => y - x ).join() );

// What has a faster way when nothing changed the native functions.
{
	class Loud extends Set {
		add( value ) {
			return super.add( `${ value }!` );
		}
	}
	console.log( [ ...new Loud( [ 1, 2 ] ) ].join(), [ ...new Set( [ 3, 3, 4 ] ) ].join(), [ ...new Map( [ [ 1, 'a' ], [ 2, 'b' ] ] ) ].join( ';' ), [ ...new Map( new Map( [ [ 'x', 1 ] ] ) ).keys() ].join() );
	const prototype = Object.getPrototypeOf( new Set().values() );
	const { next } = prototype;
	prototype.next = function () {
		const result = next.call( this );
		return result.done ? result : { done: false, value: result.value * 10 };
	};
	console.log( [ ...new Set( [ 1, 2 ] ) ].join() );
	prototype.next = next;
	console.log( [ ...new Set( [ 1, 2 ] ) ].join() );
	const { add } = Set.prototype;
	Set.prototype.add = function ( value ) {
		return add.call( this, -value );
	};
	console.log( [ ...new Set( [ 1, 2 ] ) ].join() );
	Set.prototype.add = add;
	const { trim } = String.prototype;
	String.prototype.trim = () => 'trimmed';
	console.log( ' a '.trim() );
	String.prototype.trim = trim;
	console.log( ' a '.trim() );
}
console.log( [ 0, 1, 255, -255, 4096, 2 ** 53 - 1, -( 2 ** 53 - 1 ), 0.5, -2.75 ].map( ( n ) => [ 2, 7, 16, 36 ].map( ( radix ) => n.toString( radix ) ).join() ).join( ' ' ) );
console.log( JSON.stringify( [ 1, 0, '', 'a', null, undefined, {}, NaN ].filter( ( value ) => value ) ), JSON.stringify( [ 'a', 'b' ].filter( ( _, index ) => index ) ) );
console.log( JSON.stringify( [ 'a b  c'.split( / / ), 'abc'.split( /(?:)/ ), 'a1b2'.split( /(\d)/ ), 'aXbxc'.split( /x/i ), 'ä,ö'.split( /,/ ), 'abc'.replace( /x*/g, '-' ) ] ) );
for ( const [ source, flags ] of [ [ 'word' ], [ 'word', 'gg' ], [ 'word', 'x' ], [ '(', '' ], [ 'a{2,1}' ], [ '\\', 'u' ], [ ']', 'u' ], [ '', 'uv' ], [ 'a|b', 'i' ] ] ) {
	try {
		console.log( String( new RegExp( source, flags ) ), new RegExp( source, flags ).test( 'A word' ) );
	} catch ( error ) {
		console.log( error.name );
	}
}
