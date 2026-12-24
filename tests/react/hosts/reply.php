<?php
/** Decodes arguments of server functions, encodes and decodes them again, and tries what an attacker could send. */

use WordPress\React\Flight\{Reply, ReplyEncoder, ServerReference};
use WordPress\React\JS\{Arr, BigInt, BlobProto, Buffer, DataViewObj, DateObj, File, FormData, Func, Json, MapObj, Nil, Obj, Promise, Rt, SetObj, Sym, TypedArray};
use WordPress\React\JS\Web\Streams;

require __DIR__ . '/host.php';

ServerReference::register( 'a#act', new Func( static fn () => null ) );

/** Returns the values of an async iterable. */
function read_all( Obj $iterable ): array {
	$iterator = Rt::invoke( $iterable, Sym::wellKnown( 'asyncIterator' ) );
	$values   = array();
	do {
		$result   = Promise::await( Rt::invoke( $iterator, 'next' ) );
		$values[] = $result->get( 'value' );
	} while ( ! $result->get( 'done' ) );
	return $values;
}

/** `reply.mjs` has the same function. */
function show( mixed $value ): string {
	$all = static fn ( array $values ): string => implode( ',', array_map( show( ... ), $values ) );
	return match ( true ) {
		null === $value => 'undefined',
		Nil::Null === $value => 'null',
		is_string( $value ) => Json::quote( $value ),
		is_float( $value ) && 0.0 === $value && fdiv( 1, $value ) < 0 => '-0',
		is_scalar( $value ) => Rt::str( $value ),
		$value instanceof BigInt => "{$value->digits}n",
		$value instanceof ServerReference => "fn $value->id(" . ( $value->bound ? $all( $value->bound->value->list ) : '' ) . ')',
		$value instanceof Promise => 'Promise ' . show( $value->value ),
		$value instanceof DateObj => 'Date ' . Rt::str( $value->time ),
		$value instanceof MapObj => 'Map [' . $all( iterator_to_array( $value->entries() ) ) . ']',
		$value instanceof SetObj => 'Set [' . $all( iterator_to_array( $value->entries() ) ) . ']',
		$value instanceof FormData => 'FormData [' . $all( array_map( static fn ( array $entry ): Arr => new Arr( $entry ), $value->entries ) ) . ']',
		$value instanceof File => "File $value->name $value->type " . $value->content(),
		$value instanceof Buffer, $value instanceof DataViewObj => $value->className() . ' ' . show( TypedArray::of( 'Uint8', BlobProto::bytesOf( $value ) ) ),
		$value instanceof TypedArray => $value->className() . ' [' . $all( $value->items() ) . ']',
		$value instanceof Obj && $value->get( Sym::wellKnown( 'asyncIterator' )->key ) instanceof Func => ( Streams::isReadable( $value ) ? 'Stream' : 'Iterable' ) . ' [' . $all( read_all( $value ) ) . ']',
		$value instanceof Arr => '[' . $all( $value->list ) . ']',
		$value instanceof Obj => '{' . implode( ',', array_map( static fn ( string $key ): string => "$key:" . show( $value->get( $key ) ), $value->keys() ) ) . '}',
	};
}

$files = array();
$field = static function ( array $field ) use ( &$files ): array {
	[ $name, $value ] = $field;
	if ( is_array( $value ) ) {
		$files[] = $path = tempnam( sys_get_temp_dir(), 'reply' );
		file_put_contents( $path, base64_decode( $value['content'] ) );
		$value = new File( $path, $value['type'], $value['name'] );
	}
	return array( (string) $name, $value );
};

$results = array();
foreach ( json_decode( file_get_contents( $argv[1] ), true ) as $name => $case ) {
	$value                       = Reply::decode( new FormData( array_map( $field, $case['fields'] ) ) );
	$results['decoded'][ $name ] = show( $value );
	if ( $case['isOnce'] ) {
		continue;
	}
	$parts                       = array_map( static fn ( array $part ): array => array( (string) $part[0], $part[1] ), new ReplyEncoder()->encode( $value ) );
	$results['again'][ $name ]   = show( Reply::decode( new FormData( array( array( '0', '["$1"]' ), ...$parts ) ) )->list[0] );
}
array_map( unlink( ... ), $files );

$function = '{"id":"a#act","bound":null}';
$bomb     = array();
for ( $index = 1; $index < 40; $index++ ) {
	$bomb[ $index ] = '[' . implode( ',', array_fill( 0, 10, '"$' . dechex( $index + 1 ) . '"' ) ) . ']';
}
$attacks = array(
	'many values from few'      => array( '["$1"]' ) + $bomb + array( 40 => '[1]' ),
	'a value in itself'         => array( '[{"a":"$0:0:a"}]' ),
	'properties of prototypes'  => array( '["$1:constructor"]', '{}' ),
	'methods'                   => array( '["$1:map"]', '[]' ),
	'an unknown function'       => array( '["$h1"]', '{"id":"system","bound":null}' ),
	'no function'               => array( '["$h1"]', '{"id":["a#act"],"bound":null}' ),
	'broken JSON'               => array( '[' ),
	'a missing part'            => array( '["$5"]' ),
	'an unknown type'           => array( '["$j5"]' ),
	'bytes that are missing'    => array( '["$o5"]' ),
	'bytes that are JSON'       => array( '["$o1"]', '[1]' ),
	'an incomplete typed array' => array( '["$g1"]', new File( null, '', 'blob', 'abc' ) ),
	'bytes as a value'          => array( '["$o1","$1"]', new File( null, '', 'blob', '1' ) ),
	'bound that is not a list'  => array( '["$h1"]', '{"id":"a#act","bound":{"length":5}}' ),
	'a stream that is missing'  => array( '["$R5"]' ),
	'a stream in itself'        => array( 0 => '["$X1"]', 'S1' => '"$X1"' ),
	'the same stream again'     => array( 0 => '["$X1","$X1"]', 'S1' => '1' ),
	'the same set again'        => array( '["$W1","$W1"]', '[1]' ),
	'the same map again'        => array( '["$Q1","$Q1"]', '[[1,2]]' ),
	'the same form again'       => array( 0 => '["$K1","$K1"]', '_1_a' => 'b' ),
	'a stream with no bytes'    => array( 0 => '["$r1"]', 'S1' => '1' ),
	'too deep'                  => array( str_repeat( '[', 600 ) . str_repeat( ']', 600 ) ),
	'arguments that are no list' => array( '{"length":1}' ),
	'a promise of an attacker'  => array( '[{"then":"$h1"}]', $function ),
);
foreach ( $attacks as $name => $parts ) {
	$fields = array_map( static fn ( int|string $id, string|File $part ): array => array( (string) $id, $part ), array_keys( $parts ), $parts );
	try {
		$shown = show( Reply::decode( new FormData( $fields ) ) );
		// A function that `await` would call is removed.
		$results['attacks'][ $name ] = '[{then:null}]' === $shown ? 'refused' : $shown;
	} catch ( InvalidArgumentException | OutOfBoundsException ) {
		$results['attacks'][ $name ] = 'refused';
	}
}
echo json_encode( $results );
