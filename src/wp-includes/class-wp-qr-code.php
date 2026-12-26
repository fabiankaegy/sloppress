<?php
/**
 * QR codes, made without another service.
 *
 * @package WordPress
 */

/**
 * Makes a QR code (ISO/IEC 18004) for a text such as an address.
 *
 * It only has what WordPress needs: bytes, the error correction level M, and the versions 1 to 15, which is up to
 * 412 bytes.
 *
 * @access private
 */
final class WP_QR_Code {
	/**
	 * For each version, the number of error correction bytes in a block, and the number of blocks.
	 */
	const BLOCKS = array(
		1 => array( 10, 1 ),
		array( 16, 1 ),
		array( 26, 1 ),
		array( 18, 2 ),
		array( 24, 2 ),
		array( 16, 4 ),
		array( 18, 4 ),
		array( 22, 4 ),
		array( 22, 5 ),
		array( 26, 5 ),
		array( 30, 5 ),
		array( 22, 8 ),
		array( 22, 9 ),
		array( 24, 9 ),
		array( 24, 10 ),
	);

	/**
	 * The modules, by row and column. True is dark, and null is not decided yet.
	 *
	 * @var array<int, array<int, bool|null>>
	 */
	private array $modules;

	/**
	 * The modules that have a function, and are not data.
	 *
	 * @var array<int, array<int, bool>>
	 */
	private array $is_fixed = array();

	private int $size;

	private function __construct( private readonly int $version ) {
		$this->size    = 17 + 4 * $version;
		$this->modules = array_fill( 0, $this->size, array_fill( 0, $this->size, null ) );
	}

	/**
	 * Returns the code as an SVG image, which has no size of its own.
	 *
	 * @param string $text  The text.
	 * @param string $label What the image is, for screen readers.
	 * @return string The image, or an empty string when the text is too long.
	 */
	public static function get_svg( string $text, string $label ): string {
		$rows = self::get_modules( $text );
		$path = '';
		foreach ( $rows as $y => $row ) {
			preg_match_all( '/1+/', implode( '', array_map( 'intval', $row ) ), $runs, PREG_OFFSET_CAPTURE );
			foreach ( $runs[0] as list( $run, $x ) ) {
				$path .= sprintf( 'M%d %dh%dv1h-%3$dz', $x + 4, $y + 4, strlen( $run ) );
			}
		}

		// Four modules around the code have to be empty. It is always black on white, or many cameras do not read it.
		$size = count( $rows ) + 8;
		return $rows ? sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" role="img" aria-label="%2$s" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h%1$dv%1$dH0z"/><path fill="#000" d="%3$s"/></svg>',
			$size,
			esc_attr( $label ),
			$path
		) : '';
	}

	/**
	 * Returns the code as rows of modules.
	 *
	 * @param string   $text The text.
	 * @param int|null $mask Optional. The pattern to use, from 0 to 7. Default the best one.
	 * @return bool[][] The rows. True is dark. Empty when the text is too long.
	 */
	public static function get_modules( string $text, ?int $mask = null ): array {
		$length = strlen( $text );
		foreach ( self::BLOCKS as $version => $blocks ) {
			$bytes = intdiv( self::count_data_modules( $version ), 8 ) - $blocks[0] * $blocks[1];
			if ( $length + ( $version < 10 ? 2 : 3 ) <= $bytes ) {
				$code = new self( $version );
				$code->draw_patterns();
				$code->draw_data( self::add_error_correction( self::encode( $text, $version, $bytes ), $version ) );
				$code->draw_mask( $mask );
				return array_map( static fn( $row ) => array_map( 'boolval', $row ), $code->modules );
			}
		}
		return array();
	}

	/**
	 * Returns how many modules a version has for data and error correction.
	 */
	private static function count_data_modules( int $version ): int {
		$count = ( 16 * $version + 128 ) * $version + 64;
		if ( $version >= 2 ) {
			$align  = intdiv( $version, 7 ) + 2;
			$count -= ( 25 * $align - 10 ) * $align - 55;
			if ( $version >= 7 ) {
				$count -= 36;
			}
		}
		return $count;
	}

	/**
	 * Returns the bytes of the data: the mode, the length, the text and the padding.
	 *
	 * @return int[]
	 */
	private static function encode( string $text, int $version, int $bytes ): array {
		$bits = '0100' . str_pad( decbin( strlen( $text ) ), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT );
		foreach ( unpack( 'C*', $text ) ? unpack( 'C*', $text ) : array() as $byte ) {
			$bits .= str_pad( decbin( $byte ), 8, '0', STR_PAD_LEFT );
		}
		$bits .= str_repeat( '0', min( 4, $bytes * 8 - strlen( $bits ) ) );
		$bits  = str_pad( $bits, (int) ceil( strlen( $bits ) / 8 ) * 8, '0' );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );
		for ( $padding = 236; count( $data ) < $bytes; $padding ^= 236 ^ 17 ) {
			$data[] = $padding;
		}
		return $data;
	}

	/**
	 * Splits the data into blocks, adds the error correction to each, and mixes them.
	 *
	 * @param int[] $data The data.
	 * @return int[]
	 */
	private static function add_error_correction( array $data, int $version ): array {
		list( $length, $count ) = self::BLOCKS[ $version ];

		$short   = intdiv( count( $data ), $count );
		$long    = count( $data ) % $count;
		$divisor = self::get_divisor( $length );
		$blocks  = array();
		$checks  = array();
		$start   = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$size     = $short + ( $i >= $count - $long ? 1 : 0 );
			$block    = array_slice( $data, $start, $size );
			$blocks[] = $block;
			$checks[] = self::get_remainder( $block, $divisor );
			$start   += $size;
		}

		$result = array();
		foreach ( array( $blocks, $checks ) as $parts ) {
			for ( $i = 0; $i < max( array_map( 'count', $parts ) ); $i++ ) {
				foreach ( $parts as $part ) {
					if ( isset( $part[ $i ] ) ) {
						$result[] = $part[ $i ];
					}
				}
			}
		}
		return $result;
	}

	/**
	 * Multiplies in the field that the error correction uses, GF(2^8) with 0x11D.
	 */
	private static function multiply( int $a, int $b ): int {
		$result = 0;
		for ( $i = 7; $i >= 0; $i-- ) {
			$result  = ( $result << 1 ) ^ ( ( $result >> 7 ) * 0x11D );
			$result ^= ( ( $b >> $i ) & 1 ) * $a;
		}
		return $result;
	}

	/**
	 * Returns the polynomial for a number of error correction bytes, without its first coefficient.
	 *
	 * @return int[]
	 */
	private static function get_divisor( int $degree ): array {
		$result = array_pad( array(), $degree - 1, 0 );
		$result = array_merge( $result, array( 1 ) );
		$root   = 1;
		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$result[ $j ] = self::multiply( $result[ $j ], $root ) ^ ( $result[ $j + 1 ] ?? 0 );
			}
			$root = self::multiply( $root, 2 );
		}
		return $result;
	}

	/**
	 * Returns the error correction bytes of a block.
	 *
	 * @param int[] $data    The block.
	 * @param int[] $divisor The polynomial.
	 * @return int[]
	 */
	private static function get_remainder( array $data, array $divisor ): array {
		$result = array_fill( 0, count( $divisor ), 0 );
		foreach ( $data as $byte ) {
			$factor   = $byte ^ array_shift( $result );
			$result[] = 0;
			foreach ( $divisor as $i => $coefficient ) {
				$result[ $i ] ^= self::multiply( $coefficient, $factor );
			}
		}
		return $result;
	}

	private function set( int $x, int $y, bool $is_dark ): void {
		if ( $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size ) {
			$this->modules[ $y ][ $x ]  = $is_dark;
			$this->is_fixed[ $y ][ $x ] = true;
		}
	}

	/**
	 * Draws everything that a camera needs to find and read the code.
	 */
	private function draw_patterns(): void {
		for ( $i = 0; $i < $this->size; $i++ ) {
			$this->set( 6, $i, 0 === $i % 2 );
			$this->set( $i, 6, 0 === $i % 2 );
		}

		foreach ( array( array( 3, 3 ), array( $this->size - 4, 3 ), array( 3, $this->size - 4 ) ) as list( $x, $y ) ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$distance = max( abs( $dx ), abs( $dy ) );
					$this->set( $x + $dx, $y + $dy, 2 !== $distance && 4 !== $distance );
				}
			}
		}

		$places = $this->get_alignment_places();
		$last   = count( $places ) - 1;
		foreach ( $places as $i => $x ) {
			foreach ( $places as $j => $y ) {
				// The corners have the large patterns.
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $last === $j ) || ( $last === $i && 0 === $j ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$distance = max( abs( $dx ), abs( $dy ) );
						$this->set( $x + $dx, $y + $dy, 1 !== $distance );
					}
				}
			}
		}

		// The place of the format is not for data.
		$this->draw_format( 0 );

		if ( $this->version >= 7 ) {
			$rest = $this->version;
			for ( $i = 0; $i < 12; $i++ ) {
				$rest = ( $rest << 1 ) ^ ( ( $rest >> 11 ) * 0x1F25 );
			}
			$bits = ( $this->version << 12 ) | $rest;
			for ( $i = 0; $i < 18; $i++ ) {
				$a = $this->size - 11 + $i % 3;
				$b = intdiv( $i, 3 );
				$this->set( $a, $b, (bool) ( ( $bits >> $i ) & 1 ) );
				$this->set( $b, $a, (bool) ( ( $bits >> $i ) & 1 ) );
			}
		}
	}

	/**
	 * Returns where the small patterns are, in both directions.
	 *
	 * @return int[]
	 */
	private function get_alignment_places(): array {
		if ( 1 === $this->version ) {
			return array();
		}
		$count  = intdiv( $this->version, 7 ) + 2;
		$step   = (int) ceil( ( $this->size - 13 ) / ( 2 * $count - 2 ) ) * 2;
		$places = array( 6 );
		for ( $i = $count - 2; $i >= 0; $i-- ) {
			$places[] = $this->size - 7 - $i * $step;
		}
		return $places;
	}

	/**
	 * Draws the level of error correction and the mask, twice.
	 */
	private function draw_format( int $mask ): void {
		// Level M is 0, so only the mask is left.
		$rest = $mask;
		for ( $i = 0; $i < 10; $i++ ) {
			$rest = ( $rest << 1 ) ^ ( ( $rest >> 9 ) * 0x537 );
		}
		$bits = ( ( $mask << 10 ) | $rest ) ^ 0x5412;
		$get  = static fn( $i ) => (bool) ( ( $bits >> $i ) & 1 );

		for ( $i = 0; $i < 6; $i++ ) {
			$this->set( 8, $i, $get( $i ) );
		}
		$this->set( 8, 7, $get( 6 ) );
		$this->set( 8, 8, $get( 7 ) );
		$this->set( 7, 8, $get( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$this->set( 14 - $i, 8, $get( $i ) );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->set( $this->size - 1 - $i, 8, $get( $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$this->set( 8, $this->size - 15 + $i, $get( $i ) );
		}
		$this->set( 8, $this->size - 8, true );
	}

	/**
	 * Draws the bytes, in two columns at a time, up and down from the right.
	 *
	 * @param int[] $data The bytes.
	 */
	private function draw_data( array $data ): void {
		$i     = 0;
		$total = count( $data ) * 8;
		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $step = 0; $step < $this->size; $step++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x = $right - $j;
					$y = 0 === ( ( $right + 1 ) & 2 ) ? $this->size - 1 - $step : $step;
					if ( ! isset( $this->is_fixed[ $y ][ $x ] ) ) {
						$this->modules[ $y ][ $x ] = $i < $total && 1 === ( ( $data[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) ) & 1 );
						++$i;
					}
				}
			}
		}
	}

	/**
	 * Changes the data with the pattern that makes the code easiest to read.
	 */
	private function draw_mask( ?int $mask ): void {
		$data = $this->modules;
		$best = PHP_INT_MAX;
		foreach ( null === $mask ? range( 0, 7 ) : array( $mask ) as $candidate ) {
			$this->modules = $data;
			$this->draw_format( $candidate );
			for ( $y = 0; $y < $this->size; $y++ ) {
				for ( $x = 0; $x < $this->size; $x++ ) {
					if ( ! isset( $this->is_fixed[ $y ][ $x ] ) && self::is_masked( $candidate, $x, $y ) ) {
						$this->modules[ $y ][ $x ] = ! $this->modules[ $y ][ $x ];
					}
				}
			}
			$penalty = $this->get_penalty();
			if ( $penalty < $best ) {
				$best   = $penalty;
				$result = $this->modules;
			}
		}
		$this->modules = $result;
	}

	private static function is_masked( int $mask, int $x, int $y ): bool {
		return 0 === match ( $mask ) {
			0 => ( $x + $y ) % 2,
			1 => $y % 2,
			2 => $x % 3,
			3 => ( $x + $y ) % 3,
			4 => ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2,
			5 => $x * $y % 2 + $x * $y % 3,
			6 => ( $x * $y % 2 + $x * $y % 3 ) % 2,
			7 => ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2,
		};
	}

	/**
	 * Returns how hard the code is to read: long lines, squares, what looks like a corner, and too much of one color.
	 */
	private function get_penalty(): int {
		$lines = array();
		$dark  = 0;
		for ( $i = 0; $i < $this->size; $i++ ) {
			$row     = implode( '', array_map( 'intval', $this->modules[ $i ] ) );
			$lines[] = $row;
			$lines[] = implode( '', array_map( 'intval', array_column( $this->modules, $i ) ) );
			$dark   += substr_count( $row, '1' );
		}

		$penalty = 0;
		foreach ( $lines as $line ) {
			preg_match_all( '/0{5,}|1{5,}/', $line, $runs );
			foreach ( $runs[0] as $run ) {
				$penalty += strlen( $run ) - 2;
			}
			$penalty += 40 * preg_match_all( '/(?=00001011101|10111010000)/', $line );
		}
		for ( $y = 1; $y < $this->size; $y++ ) {
			for ( $x = 1; $x < $this->size; $x++ ) {
				$color = $this->modules[ $y ][ $x ];
				if ( $color === $this->modules[ $y ][ $x - 1 ] && $color === $this->modules[ $y - 1 ][ $x ] && $color === $this->modules[ $y - 1 ][ $x - 1 ] ) {
					$penalty += 3;
				}
			}
		}
		return $penalty + 10 * (int) floor( abs( $dark * 20 / $this->size ** 2 - 10 ) );
	}
}
