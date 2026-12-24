<?php

use WordPress\React\JS\Arr;
use WordPress\React\JS\BigInt;
use WordPress\React\JS\BigMath;
use WordPress\React\JS\MathApi;

/**
 * Tests whole numbers of any size. `tests/react/language/numbers.mjs` compares them with Node.js.
 *
 * @package WordPress
 * @subpackage React
 *
 * @group react
 *
 * @requires PHP 8.4
 */
class Tests_React_Numbers extends WP_UnitTestCase {

	/**
	 * Not all servers have the GMP extension, so the results have to be the same without it.
	 *
	 * @dataProvider data_calculations
	 *
	 * @covers WordPress\React\JS\BigInt::calculate
	 * @covers WordPress\React\JS\BigMath::operate
	 */
	public function test_calculates_without_the_extension( string $a, string $operator, string $b, string $expected ) {
		$this->assertSame( $expected, BigMath::operate( $operator, $a, $b ) );
		$this->assertSame( $expected, BigInt::calculate( $operator, $a, $b ) );
	}

	public function data_calculations(): array {
		return array(
			'carries'             => array( '99999999999999999999', '+', '1', '100000000000000000000' ),
			'changes the sign'    => array( '1', '-', '100000000000000000000', '-99999999999999999999' ),
			'becomes zero'        => array( '-100000000000000000000', '+', '100000000000000000000', '0' ),
			'too large for PHP'   => array( '999999999999999999', '*', '-999999999999999999', '-999999999999999998000000000000000001' ),
			'rounds to zero'      => array( '-100000000000000000001', '/', '3', '-33333333333333333333' ),
			'rest has the sign'   => array( '-100000000000000000001', '%', '3', '-2' ),
			'smaller than divisor' => array( '5', '%', '100000000000000000000', '5' ),
			// The first guess for a digit is too high here.
			'corrects a digit' => array( '38685626083552945514741760', '/', '144115188075855873', '268435454' ),
			'power'               => array( '-3', '**', '41', '-36472996377170786403' ),
			'negative and'        => array( '-18446744073709551616', '&', '36893488147419103231', '18446744073709551616' ),
			'negative or'         => array( '-18446744073709551617', '|', '1', '-18446744073709551617' ),
			'negative xor'        => array( '-1', '^', '18446744073709551615', '-18446744073709551616' ),
			'shifts'              => array( '-5', '<<', '64', '-92233720368547758080' ),
			'rounds down'         => array( '-18446744073709551617', '>>', '64', '-2' ),
		);
	}

	/**
	 * The version of Node.js in CI does not have this function.
	 *
	 * @covers WordPress\React\JS\MathApi::sumPrecise
	 */
	public function test_sums_without_errors() {
		$sum = static fn( int|float ...$values ): int|float => MathApi::sumPrecise( null, new Arr( $values ) );

		$this->assertSame( 0.6, $sum( 0.1, 0.2, 0.3 ) );
		$this->assertSame( 1, $sum( 1e308, 1, 1e308, -1e308, -1e308 ) );
		$this->assertSame( INF, $sum( 1e308, 1e308 ) );
		$this->assertSame( 5.0E-324, $sum( 1.0E-323, -5.0E-324 ) );
		// Nothing is -0, and only the division tells it from 0.
		$this->assertSame( -INF, fdiv( 1, $sum() ) );
		$this->assertSame( 0, $sum( -0.0, 0 ) );
		$this->assertSame( array_sum( range( 1, 5000 ) ), $sum( ...range( 1, 5000 ) ) );
	}
}
