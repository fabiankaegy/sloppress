// Properties that code reads together, calls, and comparisons, which the compiler has shorter code for.

const log = [];
const attempt = ( callback ) => {
	try {
		return String( callback() );
	} catch ( error ) {
		return `${ error.name }: ${ error.message }`;
	}
};

// Patterns.
{
	const source = {
		a: 1,
		b: undefined,
		c: null,
		get d() {
			log.push( 'd' );
			return this.a + 3;
		},
	};
	const { a, b = 'none', c = 'none', d, missing = [], toString, constructor: { name } } = source;
	console.log( a, b, c, d, missing.length, toString === Object.prototype.toString, name, log.join() );
	const { a: first, hasOwnProperty, ...rest } = source;
	console.log( first, typeof hasOwnProperty, JSON.stringify( rest ) );
}
{
	const inherited = Object.create( { x: 'inherited', y: 2 }, { y: { value: 'own' } } );
	const { x, y, z = -1 } = inherited;
	console.log( x, y, z );
	const { length, 0: zero, at } = [ 'zero' ];
	console.log( length, zero, typeof at );
	const { length: size, 1: letter } = 'word';
	console.log( size, letter );
	const { a, b } = new Proxy( {}, { get: ( _, key ) => ( log.push( key ), key + key ) } );
	console.log( a, b, log.join() );
	const { name, length: count } = function named( one, two ) {};
	console.log( name, count );
	class Point {
		#x = 5;
		get x() {
			return this.#x;
		}
		y = 6;
	}
	const { x: px, y: py } = new Point();
	console.log( px, py );
}
{
	// The parts of a pattern run in order.
	const order = [];
	const object = {
		get a() {
			order.push( 'read a' );
		},
		get b() {
			order.push( 'read b' );
		},
	};
	const next = ( name ) => ( order.push( `default ${ name }` ), name );
	const { a = next( 'a' ), b = next( 'b' ) } = object;
	console.log( a, b, order.join() );
	let left = 1;
	let right = 2;
	( { left = right, right } = { right: 3 } );
	console.log( left, right );
	const { p, q = p } = { p: 1 };
	console.log( p, q );
}
{
	const read = ( value ) => {
		const { a, b } = value;
		return [ a, b ];
	};
	console.log( attempt( () => read( undefined ) ).slice( 0, 9 ), attempt( () => read( null ) ).slice( 0, 9 ), read( 1 ).length, read( true ).length );
	Object.prototype.a = 'from the prototype';
	Object.prototype.z = undefined;
	const plain = {};
	console.log( read( {} )[ 0 ], plain.a, plain.z, 'z' in plain );
	delete Object.prototype.a;
	delete Object.prototype.z;
	console.log( read( {} )[ 0 ], plain.a );
}

// Writes.
{
	const object = { a: undefined };
	object.a = 1;
	object.b = 2;
	Object.prototype.__defineSetter__( 'c', function ( value ) {
		log.push( `set ${ value }` );
	} );
	object.c = 3;
	delete Object.prototype.c;
	object.c = 4;
	console.log( JSON.stringify( object ), log.at( -1 ) );
	console.log( attempt( () => ( Object.freeze( object ).a = 5 ) ).slice( 0, 9 ), attempt( () => ( object.d = 5 ) ).slice( 0, 9 ) );
	const fixed = Object.defineProperty( {}, 'a', { value: 1 } );
	console.log( attempt( () => ( fixed.a = 2 ) ).slice( 0, 9 ), fixed.a );
}

// Calls.
{
	const nothing = undefined;
	const text = 'text';
	const object = {
		name: 'object',
		who() {
			return this?.name;
		},
	};
	const order = [];
	const argument = () => order.push( 'argument' );
	console.log( attempt( () => nothing( argument() ) ).slice( 0, 9 ), attempt( () => text( argument() ) ).slice( 0, 9 ), order.length );
	console.log( attempt( () => object.missing( argument() ) ).slice( 0, 9 ), order.length );
	console.log( attempt( () => nothing.missing( argument() ) ).slice( 0, 9 ), order.length );
	const { who } = object;
	console.log( object.who(), who(), object.who?.(), object.nope?.( argument() ), order.length );
	console.log( text.charCodeAt( 1 ), text.charCodeAt( 9 ), text.charCodeAt( -1 ), 'é€'.charCodeAt( 1 ), text.charCodeAt() );
	const proxy = new Proxy( who, { apply: ( target, self, list ) => `proxy ${ list.length }` } );
	console.log( proxy( 1, 2 ) );
	String.prototype.shout = function () {
		return this.toUpperCase() + '!';
	};
	console.log( text.shout() );
	delete String.prototype.shout;
	console.log( attempt( () => text.shout() ).slice( 0, 9 ) );
}
{
	// Functions with a type that is known, and some that look like it.
	const isFunction = ( value ) => typeof value === 'function';
	function kind( value ) {
		if ( isFunction( value ) ) {
			return 'function';
		}
		return typeof value !== 'string' ? 'other' : 'string';
	}
	function maybe( value ) {
		if ( value ) {
			return true;
		}
	}
	function count( value ) {
		return value ? count( value - 1 ) : 0;
	}
	console.log( kind( kind ), kind( 'a' ), kind( 1 ), kind( class {} ), kind( new Proxy( kind, {} ) ), maybe( 0 ) === undefined, maybe( 1 ) === true, count( 3 ) );
	console.log( isFunction( /a/ ) ? 1 : 2, typeof null === 'undefined', typeof undefined === 'undefined', typeof notDeclared === 'undefined', typeof true !== 'boolean' );
}
{
	const values = [ 0, -0, 0.0, 1, 1.0, '1', NaN, null, undefined, 1n, true, 4 / 4 ];
	console.log( values.map( ( value ) => ( value === 1 ? 'one' : value === 0 ? 'zero' : '-' ) ).join() );
	console.log( values.map( ( value ) => ( value !== 1 ? 0 : 1 ) ).join( '' ) );
}

// A function that does nothing never calls another one, but the other arguments run.
{
	const noop = () => {};
	const calls = [];
	noop( () => calls.push( 'no' ), calls.push( 'yes' ) );
	const run = ( callback ) => callback();
	const either = calls.length ? noop : run;
	either( () => calls.push( 'no' ) );
	const always = calls.length ? run : noop;
	always( () => calls.push( 'yes' ) );
	console.log( calls.join() );
}
{
	// The type of a variable that a function returns, while the variable gets other values.
	let value = 'text';
	const read = () => value;
	value = read();
	const before = typeof read() === 'string' && read() === 'text';
	value = 0;
	console.log( before, read() === 0, read() ? 'yes' : 'no' );
	value = '0';
	console.log( read() ? 'yes' : 'no', read() + 1 );
}
