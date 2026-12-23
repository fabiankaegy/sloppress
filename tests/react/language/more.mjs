class C {
	static async *gen() {
		yield { a: 1, ...{ b: 2 } };
	}
	#$_ = 7;
	get d() {
		return this.#$_;
	}
	#m() {
		return 42;
	}
	*#g() {
		yield 1;
	}
	get m() {
		return this.#m();
	}
	get g() {
		return this.#g().next().value;
	}
	#p = 3;
	get p() {
		return this.#p++;
	}
}
C.gen()
	.next()
	.then( ( { value, done } ) => {
		console.log( value.a, value.b, done );
	} );
const c = new C();
console.log( c.m, c.g, c.p, c.p, c.d );
console.log(
	[].constructor === Array,
	'a'.constructor === String,
	{}.constructor === Object,
	( () => 1 ).constructor === Function,
	new Map().constructor === Map,
	Array.prototype.constructor === Array
);
console.log( Array.from( Map.groupBy( [ 1, 2, 3 ], ( x ) => ( x % 2 ? 'odd' : 'even' ) ).keys() ).join() );
let i = 1.5;
const f = () => i++;
f();
console.log( i );
try {
	nope = 1;
} catch ( e ) {
	console.log( e.name, e.message );
}
function d( a = arguments.length, { b = 2, ...r } = {} ) {
	return [ a, b, Object.keys( r ).length ].join();
}
console.log( d(), d( undefined, { b: 1, z: 1, y: 2 } ) );
function* g( a = 3, [ x ] = [ 4 ] ) {
	const y = yield a + x;
	return y;
}
const it = g();
console.log( it.next().value, it.next( 9 ).value );
console.log( ~5, ~~3.7, ~5n );
