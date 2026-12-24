// Whole numbers of any size. PHP calculates with its own integers, the GMP extension, or `BigMath.php`.

const numbers = [ 0n, 1n, -1n, 7n, -255n, 2n ** 28n, 2n ** 31n, -( 2n ** 63n ), 2n ** 64n - 1n, 10n ** 18n, -( 10n ** 30n ) + 1n, 3n ** 150n, -( 2n ** 200n ) ];
const operators = {
	'+': ( a, b ) => a + b,
	'-': ( a, b ) => a - b,
	'*': ( a, b ) => a * b,
	'/': ( a, b ) => a / b,
	'%': ( a, b ) => a % b,
	'&': ( a, b ) => a & b,
	'|': ( a, b ) => a | b,
	'^': ( a, b ) => a ^ b,
};

for ( const [ name, calculate ] of Object.entries( operators ) ) {
	for ( const a of numbers ) {
		console.log( name, a, numbers.map( ( b ) => ( b || ! '/%'.includes( name ) ? calculate( a, b ) : '' ) ).join() );
	}
}

for ( const a of numbers ) {
	console.log(
		a,
		[ 0n, 1n, 28n, 65n, 300n, -3n, -90n ].map( ( bits ) => `${ a << bits } ${ a >> bits }` ).join(),
		[ 0n, 1n, 2n, 5n ].map( ( exponent ) => a ** exponent ).join(),
		[ 2, 7, 16, 36 ].map( ( radix ) => a.toString( radix ) ).join(),
		[ 0, 1, 8, 63, 64, 129 ].map( ( bits ) => `${ BigInt.asIntN( bits, a ) } ${ BigInt.asUintN( bits, a ) }` ).join(),
		`${ ~a } ${ -a } ${ Number( a ) }`
	);
}

console.log( ( -1n ) ** ( 2n ** 80n + 1n ), 1n ** ( 2n ** 80n ), 0n ** 0n, 5n >> ( 2n ** 80n ), -5n >> ( 2n ** 80n ), 0n << ( 2n ** 80n ) );
console.log( BigInt( '0xffffffffffffffffffffFF' ), BigInt( '0o7777777777777777777777777' ), BigInt( `0b1${ '01'.repeat( 50 ) }` ), BigInt( '0x0' ) );

for ( const run of [ () => 1n / 0n, () => 1n % 0n, () => 2n ** -1n, () => 1n >>> 0n, () => 1n + 1, () => 2n << ( 2n ** 80n ) ] ) {
	try {
		console.log( run() );
	} catch ( error ) {
		console.log( error.name );
	}
}

console.log( ( 0.1 ).toFixed( 100 ), ( 123.456 ).toFixed( 60 ), ( 5e-324 ).toPrecision( 100 ), ( 1.7976931348623157e308 ).toPrecision( 100 ) );

const others = [ '', '0', '0.', ' 1 ', '0x1', '1n', 'x', '18446744073709551616', true, false, null, undefined, NaN, Infinity, -Infinity, 0, -0, 1, 1.5, 2 ** 64, {}, [ 1 ] ];
for ( const a of [ 0n, 1n, 2n ** 64n ] ) {
	console.log( a, others.map( ( b ) => [ a == b, b == a, a != b, a < b, b < a, a <= b, b <= a, a > b, a >= b, a === b ].map( Number ).join( '' ) ).join() );
}

// Numbers are floats in JavaScript, which are not exact above 2^53. A hash depends on that.
const hash = ( text ) => {
	let value = 2166136261;
	for ( const character of text ) {
		value = ( ( value ^ character.charCodeAt( 0 ) ) * 16777619 ) >>> 0;
	}
	return value.toString( 36 );
};
const random = ( seed ) => ( seed * 6364136223 + 1442695 ) % 2147483647;
console.log( [ 'wp-block-group', 'Größe', '' ].map( hash ).join(), random( random( 987654321 ) ) );

const { MAX_SAFE_INTEGER: largest } = Number;
let counter = largest;
counter++;
counter += 1;
counter += 1;
console.log(
	counter,
	largest + 2,
	largest + 3,
	-largest - 2,
	largest * 3,
	3 ** 39,
	2 ** 53 + 1,
	( 2 ** 53 + 1 ) % 10,
	9007199254740993,
	[ largest, 1, 1 ].reduce( ( a, b ) => a + b )
);
console.log( JSON.stringify( JSON.parse( '[9007199254740993,-9223372036854775807,12345678901234567890]' ) ), Number( '9007199254740993' ), parseInt( '9007199254740993' ) );
const two = 2;
console.log( [ 0 * -two, -two * 0, -4 % two, 0 / -two, 0 * two, 4 % -two, 0 / two, 0 * 0 ].map( ( value ) => Object.is( value, -0 ) ).join() );
