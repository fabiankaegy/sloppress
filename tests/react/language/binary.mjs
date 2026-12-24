// Buffers, typed arrays, data views, blobs and text as bytes.

const all = [ Int8Array, Uint8Array, Uint8ClampedArray, Int16Array, Uint16Array, Int32Array, Uint32Array, Float16Array, Float32Array, Float64Array, BigInt64Array, BigUint64Array ];
const numbers = all.slice( 0, 10 );
const hex = ( view ) => [ ...new Uint8Array( view.buffer ?? view, view.byteOffset ?? 0, view.byteLength ) ].map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
const show = ( value ) => ( Object.is( value, -0 ) ? '-0' : typeof value === 'bigint' ? `${ value }n` : ArrayBuffer.isView( value ) && ! ( value instanceof DataView ) ? `${ value.constructor.name } [${ [ ...value ].map( show ) }]` : String( value ) );
const print = ( label, ...values ) => console.log( label, values.map( show ).join( ' ' ) );
const attempt = ( label, run ) => {
	try {
		print( label, run() );
	} catch ( error ) {
		print( label, error.name );
	}
};

// How numbers become bytes.
const values = [ 0, -0, 1, -1, 127, 128, 255, 256, 1.5, 2.5, 0.5, -0.5, 1e10, -1e10, 65504, 65519.99, 65520, 1e-8, 6e-8, 0.1, 1 / 3, 5e-324, 1.7976931348623157e308, 2 ** 53, NaN, Infinity, -Infinity, '12', '', 'x', true, null, undefined, { valueOf: () => 7 } ];
for ( const Type of numbers ) {
	const array = new Type( values );
	print( Type.name, array, Type.BYTES_PER_ELEMENT, array.byteLength, hex( new Type( values.filter( ( value ) => value !== undefined ) ) ) ); // The bits of `undefined` are not defined.
}
for ( const Type of all.slice( 10 ) ) {
	const array = new Type( [ 0n, 1n, -1n, 2n ** 63n, 2n ** 64n + 5n, -( 2n ** 70n ) - 3n, '9', true ] );
	print( Type.name, array, hex( array ) );
}

// Creating them.
const buffer = new ArrayBuffer( 16 );
print( 'views', new Uint8Array( buffer, 4, 2 ).byteOffset, new Uint16Array( buffer ).length, new Float64Array( buffer, 8 ).length );
print( 'sources', new Uint8Array( 3 ), new Uint8Array( [ 1, 2 ] ), new Uint8Array( { length: 2, 0: 5 } ), new Uint8Array( new Set( [ 3, 4 ] ) ), new Uint8Array( new Float32Array( [ 1.7, -1 ] ) ), new Uint8Array(), new Uint8Array( null ) );
print( 'from', Uint8Array.from( 'abc123' ), Uint8Array.from( { length: 3 }, ( _, index ) => index * 100 ), Float32Array.of( 1, 2.5 ) );
attempt( 'offset', () => new Uint16Array( buffer, 1 ) );
attempt( 'odd', () => new Uint32Array( new ArrayBuffer( 6 ) ) );
attempt( 'too long', () => new Uint8Array( buffer, 8, 9 ) );
attempt( 'negative', () => new Uint8Array( -1 ) );
attempt( 'no new', () => Uint8Array( 1 ) );
attempt( 'mixed', () => new BigInt64Array( [ 1 ] ) );
attempt( 'mixed arrays', () => new BigInt64Array( new Uint8Array( 1 ) ) );
attempt( 'abstract', () => new ( Object.getPrototypeOf( Uint8Array ) )() );

// Items and other properties.
const items = new Uint8Array( [ 1, 2, 3 ] );
items[ 1 ] = 300;
items[ 3 ] = 1;
items[ -1 ] = 1;
items[ '1.5' ] = 1;
items.name = 'n';
print( 'items', items, items[ 1 ], items[ 3 ], items[ -1 ], items[ '-0' ], items[ '1.5' ], items.name, 3 in items, '0' in items );
print( 'keys', Object.keys( items ), JSON.stringify( items ), JSON.stringify( Object.getOwnPropertyDescriptor( items, 0 ) ) );
attempt( 'delete', () => delete items[ 0 ] );
attempt( 'freeze', () => Object.freeze( new Uint8Array( 1 ) ) );
print( 'names', Object.prototype.toString.call( items ), items.toString(), items.constructor.name, items[ Symbol.toStringTag ], ArrayBuffer.isView( items ), Array.isArray( items ) );
print( 'spread', [ ...items ].length, Math.max( ...items ), Array.from( items, ( value ) => value * 2 ), { ...new Uint8Array( [ 9 ] ) }[ 0 ] );
const [ first, ...others ] = items;
print( 'destructuring', first, others );
let total = 0;
for ( const value of items ) {
	total += value;
}
for ( const index in new Uint8Array( 2 ) ) {
	total += Number( index );
}
print( 'loops', total );

// Methods.
const list = new Int16Array( [ 5, -1, 300, 10, 9 ] );
print( 'map', list.map( ( value ) => value * 200 ), list.filter( ( value ) => value > 5 ), list.reduce( ( sum, value ) => sum + value ), list.reduceRight( ( text, value ) => text + value, '' ) );
print( 'sort', list.toSorted(), list.toSorted( ( a, b ) => b - a ), new Float64Array( [ 3, NaN, 0, -0, -Infinity ] ).sort(), new BigInt64Array( [ 3n, -3n, 2n ] ).sort() );
print( 'copies', list.toReversed(), list.with( 0, 7 ), list.with( -1, 70000 ), list.slice( 1, -1 ), list.slice().reverse() );
print( 'search', list.indexOf( 10 ), list.includes( 9 ), list.lastIndexOf( 5 ), list.find( ( value ) => value > 5 ), list.findIndex( ( value ) => value > 5 ), list.findLast( ( value ) => value < 10 ), list.at( -2 ), list.some( ( value ) => value < 0 ), list.every( ( value ) => value < 0 ) );
print( 'change', new Uint8Array( 5 ).fill( 7, 1, -1 ), Uint8Array.of( 1, 2, 3, 4, 5 ).copyWithin( 0, 3 ), Uint8Array.of( 1, 2, 3, 4, 5 ).copyWithin( 1, 0, 3 ) );
print( 'join', list.join( '-' ), [ ...list.entries() ].join( ';' ), [ ...list.keys() ], new Float32Array( [ 1234.5 ] ).toLocaleString( 'en' ) );
const target = new Uint8Array( 6 );
target.set( [ 1, 2 ] );
target.set( new Int16Array( [ -1, 257 ] ), 3 );
target.subarray( 1, 3 )[ 1 ] = 9;
target.set( target.subarray( 0, 3 ), 1 );
print( 'set', target, target.subarray( 2 ).byteOffset );
attempt( 'set too much', () => target.set( [ 1, 2 ], 5 ) );
attempt( 'with outside', () => target.with( 6, 1 ) );

// A class that extends one.
class Pixels extends Uint8ClampedArray {
	get rows() {
		return this.length / 4;
	}
}
const pixels = new Pixels( [ 300, -5, 1.5, 2.5 ] );
print( 'class', pixels, pixels.rows, pixels.map( ( value ) => value + 1 ).rows, pixels.slice() instanceof Pixels, pixels.toSorted() instanceof Pixels );

// `ArrayBuffer`
const part = new Uint8Array( [ 1, 2, 3, 4 ] ).buffer.slice( 1, -1 );
print( 'buffer', part.byteLength, hex( part ), part, part.resizable, part.detached );
const growing = new ArrayBuffer( 2, { maxByteLength: 8 } );
const view = new Uint8Array( growing );
const fixed = new Uint8Array( growing, 0, 2 );
growing.resize( 4 );
view[ 3 ] = 5;
print( 'resize', view, fixed, growing.maxByteLength );
growing.resize( 1 );
print( 'smaller', view, fixed.length, fixed[ 0 ] );
attempt( 'resize too much', () => growing.resize( 9 ) );
const moved = view.buffer.transfer( 3 );
print( 'transfer', moved.byteLength, moved.resizable, growing.detached, growing.byteLength, view.length );
attempt( 'detached', () => view.fill( 1 ) );

// `DataView`
const data = new DataView( new ArrayBuffer( 24 ), 2 );
data.setInt16( 0, -2 );
data.setInt16( 2, -2, true );
data.setFloat32( 4, 0.1 );
data.setFloat64( 8, Math.PI, true );
data.setBigUint64( 14, 2n ** 64n - 2n );
print( 'data', hex( data ), data.getUint8( 1 ), data.getUint16( 0 ), data.getInt16( 2, true ), data.getInt16( 2 ), data.getFloat32( 4 ), data.getFloat64( 8 ), data.getBigInt64( 14 ), data.getFloat16( 4 ), data.byteLength, data.byteOffset );
attempt( 'data outside', () => data.getInt32( 20 ) );
attempt( 'data negative', () => data.getInt8( -1 ) );

// Text.
const encoder = new TextEncoder();
print( 'encode', encoder.encode( 'aé€😀' ), encoder.encode( '\ud800!' ), encoder.encode(), encoder.encoding );
const small = new Uint8Array( 6 );
print( 'encode into', JSON.stringify( encoder.encodeInto( 'aé€😀', small ) ), small, JSON.stringify( encoder.encodeInto( 'x😀', new Uint8Array( 9 ) ) ) );
const decoder = new TextDecoder();
print( 'decode', decoder.decode( encoder.encode( 'aé€😀' ) ), decoder.decode( Uint8Array.of( 0xef, 0xbb, 0xbf, 65 ) ), decoder.decode( Uint8Array.of( 65, 0xff, 0xe2, 0x82, 66, 0xf0, 0x9f, 0x98 ) ), decoder.decode( Uint8Array.of( 0xed, 0xa0, 0x80, 0xc0, 0x80 ) ), decoder.decode( encoder.encode( 'buffer' ).buffer ), decoder.decode() );
print( 'mark', new TextDecoder( 'utf-8', { ignoreBOM: true } ).decode( Uint8Array.of( 0xef, 0xbb, 0xbf, 65 ) ).length );
attempt( 'fatal', () => new TextDecoder( 'utf8', { fatal: true } ).decode( Uint8Array.of( 0xff ) ) );
attempt( 'unknown', () => new TextDecoder( 'nothing' ) );
print( 'encodings', new TextDecoder( 'latin1' ).encoding, new TextDecoder( 'latin1' ).decode( Uint8Array.of( 0xe9, 0x80, 0xa4 ) ), new TextDecoder( 'utf-16le' ).decode( new Uint8Array( new Uint16Array( [ 0x41, 0xd83d, 0xde00 ] ).buffer ) ), new TextDecoder( 'shift_jis' ).decode( Uint8Array.of( 0x82, 0xa0 ) ) );
const stream = new TextDecoder();
print( 'stream', [ ...encoder.encode( '\ufeffaé€😀!' ) ].map( ( byte ) => stream.decode( Uint8Array.of( byte ), { stream: true } ) ).join( '|' ), stream.decode( Uint8Array.of( 0xe2 ) ), stream.decode( Uint8Array.of( 65 ) ) );

// Copies.
const original = { a: new Uint8Array( [ 1, 2, 3, 4 ] ) };
original.b = original.a.subarray( 1, 3 );
original.c = new DataView( original.a.buffer, 1 );
const copy = structuredClone( original );
copy.a[ 1 ] = 9;
print( 'clone', original.a, copy.a, copy.b, copy.c.getUint8( 0 ), copy.b.buffer === copy.a.buffer );
print( 'random', crypto.getRandomValues( new Uint32Array( 2 ) ).length, crypto.getRandomValues( new Uint8Array( 64 ) ).some( Boolean ) );

// `Blob` and `File`
const blob = new Blob( [ 'aé', new Uint8Array( [ 66 ] ), new Uint16Array( [ 67 ] ).buffer, new Blob( [ 'x' ] ) ], { type: 'Text/Plain' } );
print( 'blob', blob.size, blob.type, blob, hex( await blob.arrayBuffer() ), await blob.slice( 0, 4, 'a/b' ).text(), blob.slice( -1 ).size, await new Blob( [ blob.slice( 1 ) ] ).bytes() );
const file = new File( [ 'content' ], 'n.txt', { type: 'text/plain', lastModified: 5 } );
print( 'file', file.name, file.lastModified, file.size, file, file instanceof Blob, await file.text(), new File( [], 'x' ).type === '' );
const form = new FormData();
form.append( 'a', new Blob( [ 'x' ] ) );
form.append( 'b', file );
form.append( 'c', file, 'other' );
form.set( 'd', new Blob( [ 'x' ] ), 'named' );
print( 'form', ...[ ...form ].map( ( [ name, value ] ) => `${ name }:${ value.name }` ) );

// Numbers that need the bytes.
print( 'math', Math.f16round( 0.1 ), Math.f16round( 65520 ), Math.sign( -0 ), Math.min( 0, -0 ), Math.max( -0, 0 ), Math.round( -0.4 ), Math.pow( 1, NaN ), Math.pow( -0, -1 ) );
