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
