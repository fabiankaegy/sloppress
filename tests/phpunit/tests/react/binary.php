<?php

use WordPress\React\App;
use WordPress\React\Flight\Reply;
use WordPress\React\JS\Buffer;
use WordPress\React\JS\File;
use WordPress\React\JS\Interop;
use WordPress\React\JS\JsThrow;
use WordPress\React\JS\Loop;
use WordPress\React\JS\Obj;
use WordPress\React\JS\TypedArray;
use WordPress\React\JS\Uint8ArrayProto;

/**
 * Tests buffers and typed arrays. `tests/react/language/binary.mjs` compares them with Node.js.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 *
 * @requires PHP 8.4
 */
class Tests_React_Binary extends WP_UnitTestCase {

	private function base64( string $text, array $options = array() ): string {
		return bin2hex( Uint8ArrayProto::fromBase64( null, $text, new Obj( $options ) )->bytes() );
	}

	/**
	 * The version of Node.js in CI does not have these methods.
	 *
	 * @covers WordPress\React\JS\Uint8ArrayProto
	 */
	public function test_base64_and_hexadecimal_text() {
		$bytes = TypedArray::of( 'Uint8', "\xFB\xFF\x01\x02" );
		$this->assertSame( '+/8BAg==', Uint8ArrayProto::toBase64( $bytes ) );
		$this->assertSame(
			'-_8BAg',
			Uint8ArrayProto::toBase64(
				$bytes,
				new Obj(
					array(
						'alphabet'    => 'base64url',
						'omitPadding' => true,
					)
				)
			)
		);
		$this->assertSame( 'fbff0102', Uint8ArrayProto::toHex( $bytes ) );
		$this->assertSame( 'ff00ab', bin2hex( Uint8ArrayProto::fromHex( null, 'ff00Ab' )->bytes() ) );
		$this->assertSame( '01020304', $this->base64( " AQ ID\nBA = = " ) );
		$this->assertSame( '01020304', $this->base64( 'AQIDBA' ) );
		$this->assertSame( 'ffef', $this->base64( '_-8', array( 'alphabet' => 'base64url' ) ) );
		$this->assertSame( '010203', $this->base64( 'AQIDBA', array( 'lastChunkHandling' => 'stop-before-partial' ) ) );
	}

	/**
	 * @covers WordPress\React\JS\Uint8ArrayProto::setFromBase64
	 */
	public function test_writes_as_much_base64_as_fits() {
		$target = TypedArray::of( 'Uint8', "\0\0\0\0" );
		$result = Uint8ArrayProto::setFromBase64( $target, 'AQIDBAUGBwgJ' );
		$this->assertSame( array( 4, 3 ), array( $result->get( 'read' ), $result->get( 'written' ) ) );
		$this->assertSame( "\1\2\3\0", $target->bytes() );
	}

	/**
	 * @dataProvider data_wrong_base64
	 *
	 * @covers WordPress\React\JS\Uint8ArrayProto::fromBase64
	 */
	public function test_refuses_wrong_base64( string $text, string $last = 'loose' ) {
		$this->expectException( JsThrow::class );
		$this->base64( $text, array( 'lastChunkHandling' => $last ) );
	}

	public function data_wrong_base64(): array {
		return array(
			'one character'       => array( 'A' ),
			'half of the padding' => array( 'AQ=' ),
			'more after it'       => array( 'AQ==A' ),
			'another character'   => array( 'A*==' ),
			'only padding'        => array( '=' ),
			'no padding'          => array( 'AQ', 'strict' ),
			'bits that are lost'  => array( 'AR==', 'strict' ),
		);
	}

	/**
	 * @covers WordPress\React\App::portable
	 */
	public function test_pages_have_bytes_as_base64() {
		$this->assertSame( '1:"é"', App::portable( '1:"é"' ) );
		$this->assertSame( array( base64_encode( "1:o1,\xFF" ) ), App::portable( "1:o1,\xFF" ) );
	}

	/**
	 * @covers WordPress\React\JS\Interop::toPhp
	 */
	public function test_php_functions_get_bytes_as_a_string() {
		$this->assertSame( "a\0", Interop::toPhp( TypedArray::of( 'Uint8', "a\0" ) ) );
		$this->assertSame( "a\0", Interop::toPhp( new Buffer( "a\0" ) ) );
		$this->assertSame( array( 1, -1 ), Interop::toPhp( TypedArray::of( 'Int16', "\1\0\xFF\xFF" ) ) );
	}

	/**
	 * A server function gets an upload without reading it to memory first.
	 *
	 * @covers WordPress\React\JS\File
	 */
	public function test_uploads_have_their_bytes() {
		$path = wp_tempnam();
		file_put_contents( $path, "\x89PNG" );
		$file = Reply::decode( new WordPress\React\JS\FormData( array( array( '0', '["$B1"]' ), array( '1', new File( $path, 'image/png', 'a.png' ) ) ) ) )->list[0];
		$this->assertSame( array( 'a.png', 'image/png', 4 ), array( $file->get( 'name' ), $file->get( 'type' ), $file->get( 'size' ) ) );
		$bytes = WordPress\React\JS\Rt::invoke( $file, 'bytes' );
		Loop::run();
		$this->assertSame( "\x89PNG", $bytes->value->bytes() );
		unlink( $path );
	}
}
