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
