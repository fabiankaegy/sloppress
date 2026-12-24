<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, count, is_array, is_bool, is_float, is_int, is_nan, is_object, is_string, max, min, preg_match, str_starts_with, strlen, strval, substr;

/**
 * The operators of JavaScript, for everything where PHP differs.
 *
 * Compiled code calls these, so they have short names and take the most frequent types first.
 */
final class Rt {
	// Errors.

	public static function fail( string $type, string $message ): never {
		throw new JsThrow( Err::create( $type, $message ) );
	}

	/** Returns what a `catch` clause gets. */
	public static function caught( \Throwable $error ): mixed {
		if ( $error instanceof JsThrow ) {
			return $error->value;
		}
		if ( $error instanceof GeneratorReturn ) {
			throw $error;
		}
		$value         = Err::create(
			match ( true ) {
				$error instanceof \TypeError, 'Error' === $error::class => 'TypeError',
				default => 'Error',
			},
			$error->getMessage()
		);
		$value->native = $error;
		return $value;
	}

	/** Returns what to throw for a value, which is the original exception if PHP code threw it. */
	public static function throwable( mixed $value ): \Throwable {
		return $value instanceof Err && $value->native ? $value->native : ( $value instanceof \Throwable ? $value : new JsThrow( $value ) );
	}

	public static function describe( mixed $value ): string {
		return match ( true ) {
			$value instanceof Func => $value->is_class ? "class $value->name" : "function $value->name",
			$value instanceof Arr => '[object Array]',
			is_object( $value ) && ! $value instanceof Nil && ! $value instanceof Sym => '#<' . ( $value instanceof Obj ? $value->className() : $value::class ) . '>',
			is_string( $value ) => json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ),
			default => self::display( $value ),
		};
	}

	public static function keyName( int|string $key ): string {
		return is_string( $key ) && str_starts_with( $key, "\0" ) ? (string) ( Sym::fromKey( $key ) ?? strtok( substr( $key, 1 ), ':' ) ) : (string) $key;
	}

	// Types and conversions.

	public static function truthy( mixed $value ): bool {
		if ( null === $value || is_bool( $value ) ) {
			return (bool) $value;
		}
		if ( is_string( $value ) ) {
			return '' !== $value;
		}
		if ( is_object( $value ) ) {
			return Nil::Null !== $value && ! ( $value instanceof BigInt && '0' === $value->digits );
		}
		return is_float( $value ) ? 0.0 !== $value && ! is_nan( $value ) : (bool) $value;
	}

	/** Turns `null` into `undefined`, for `??` and `?.`. */
	public static function nn( mixed $value ): mixed {
		return Nil::Null === $value ? null : $value;
	}

	public static function typeof( mixed $value ): string {
		return match ( true ) {
			null === $value => 'undefined',
			is_string( $value ) => 'string',
			is_int( $value ), is_float( $value ) => 'number',
			is_bool( $value ) => 'boolean',
			$value instanceof Func, $value instanceof \Closure => 'function',
			$value instanceof Proxy => $value->isCallable() ? 'function' : 'object',
			$value instanceof Sym => 'symbol',
			$value instanceof BigInt => 'bigint',
			default => 'object',
		};
	}

	public static function isObject( mixed $value ): bool {
		return is_array( $value ) || ( is_object( $value ) && ! $value instanceof Nil && ! $value instanceof Sym && ! $value instanceof BigInt );
	}

	/** Whether it is something that code can call. */
	public static function callable( mixed $value ): bool {
		return $value instanceof Func || $value instanceof \Closure || ( $value instanceof Proxy && $value->isCallable() );
	}

	public static function isConstructor( mixed $value ): bool {
		return $value instanceof Func ? ! $value->is_arrow : $value instanceof Proxy && self::isConstructor( $value->target );
	}

	/** Converts a value like `Object()`, but fails for `undefined` and `null`. */
	public static function object( mixed $value ): Obj {
		if ( $value instanceof Obj ) {
			return $value;
		}
		if ( null === $value || Nil::Null === $value ) {
			self::fail( 'TypeError', 'Cannot convert undefined or null to object' );
		}
		if ( ! self::isObject( $value ) ) {
			return new Boxed( $value );
		}
		return $value instanceof \Closure
			? new Func( static fn ( mixed $self, mixed ...$arguments ): mixed => self::call( $value, $self, ...$arguments ) )
			: new Obj( array_map( Interop::toJs( ... ), get_object_vars( $value ) ) );
	}

	/** Converts a value to a length. */
	public static function length( mixed $value ): int {
		return is_int( $value ) ? max( 0, $value ) : max( 0, min( 9007199254740991, self::int( $value ) ) );
	}

	/** Converts a value to a position in something, such as an index for `new DataView()`. */
	public static function index( mixed $value ): int {
		$index = self::int( $value );
		return $index >= 0 && $index <= 9007199254740991 ? $index : self::fail( 'RangeError', 'Invalid index: ' . self::display( $value ) );
	}

	/** Converts an argument that can count from the end to a position between 0 and the length. */
	public static function position( mixed $value, int $length, int $default = 0 ): int {
		$index = self::int( $value, $default );
		return $index < 0 ? max( 0, $length + $index ) : min( $index, $length );
	}

	/** @return list<mixed> The items of an object with a length, such as `arguments`. */
	public static function arrayLike( mixed $value ): array {
		if ( $value instanceof Arr ) {
			return $value->items();
		}
		if ( ! $value instanceof Obj ) {
			self::fail( 'TypeError', 'CreateListFromArrayLike called on non-object' );
		}
		$list   = array();
		$length = self::length( $value->get( 'length' ) );
		for ( $index = 0; $index < $length; $index++ ) {
			$list[] = $value->get( $index );
		}
		return $list;
	}

	/** Returns the method of an object, or `null` if it has none. */
	public static function getMethod( mixed $object, int|string $key ): mixed {
		$method = self::get( $object, $key );
		if ( null === $method || Nil::Null === $method ) {
			return null;
		}
		return self::callable( $method ) ? $method : self::fail( 'TypeError', self::describe( $method ) . ' is not a function' );
	}

	/** Returns the class for new objects that a method of an object creates. */
	public static function species( Obj $object, string $default ): Obj {
		$constructor = $object->get( 'constructor' );
		if ( null === $constructor ) {
			return Realm::intrinsic( $default );
		}
		if ( ! $constructor instanceof Obj ) {
			self::fail( 'TypeError', 'The constructor property is not an object' );
		}
		$species = $constructor->get( Sym::wellKnown( 'species' )->key );
		if ( null === $species || Nil::Null === $species ) {
			return Realm::intrinsic( $default );
		}
		return self::isConstructor( $species ) ? $species : self::fail( 'TypeError', 'object.constructor[Symbol.species] is not a constructor' );
	}

	/** Converts a value like `String()`, which also accepts symbols. */
	public static function display( mixed $value ): string {
		return $value instanceof Sym ? (string) $value : self::str( $value );
	}

	public static function str( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			return self::floatToString( $value );
		}
		if ( null === $value ) {
			return 'undefined';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( Nil::Null === $value ) {
			return 'null';
		}
		if ( $value instanceof BigInt ) {
			return $value->digits;
		}
		if ( $value instanceof Sym ) {
			self::fail( 'TypeError', 'Cannot convert a Symbol value to a string' );
		}
		return self::str( self::primitive( $value, 'string' ) );
	}

	public static function floatToString( float $value, int $precision = 0 ): string {
		if ( is_nan( $value ) ) {
			return 'NaN';
		}
		if ( is_infinite( $value ) ) {
			return $value > 0 ? 'Infinity' : '-Infinity';
		}
		if ( 0.0 === $value ) {
			return '0';
		}
		// PHP finds the shortest digits that give the same number too, but writes them differently.
		preg_match( '/^(-?)(\d+)(?:\.(\d+))?(?:e([+-]\d+))?$/i', var_export( $value, true ), $match );
		$fraction = $match[3] ?? '';
		$digits   = $match[2] . $fraction;
		$point    = strlen( $match[2] ) + (int) ( $match[4] ?? 0 );
		$trimmed  = ltrim( $digits, '0' );
		$point   -= strlen( $digits ) - strlen( $trimmed );
		$digits   = rtrim( $trimmed, '0' );
		$count    = strlen( $digits );

		return $match[1] . match ( true ) {
			$count <= $point && $point <= 21 => $digits . str_repeat( '0', $point - $count ),
			0 < $point && $point <= 21 => substr( $digits, 0, $point ) . '.' . substr( $digits, $point ),
			-6 < $point && $point <= 0 => '0.' . str_repeat( '0', -$point ) . $digits,
			default => $digits[0] . ( $count > 1 ? '.' . substr( $digits, 1 ) : '' ) . 'e' . ( $point > 0 ? '+' : '-' ) . abs( $point - 1 ),
		};
	}

	public static function num( mixed $value ): int|float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return self::stringToNumber( $value );
		}
		if ( is_bool( $value ) ) {
			return (int) $value;
		}
		if ( null === $value ) {
			return NAN;
		}
		if ( Nil::Null === $value ) {
			return 0;
		}
		if ( $value instanceof Sym ) {
			self::fail( 'TypeError', 'Cannot convert a Symbol value to a number' );
		}
		if ( $value instanceof BigInt ) {
			self::fail( 'TypeError', 'Cannot convert a BigInt value to a number' );
		}
		return self::num( self::primitive( $value, 'number' ) );
	}

	private static function stringToNumber( string $value ): int|float {
		$value = Str::trim( $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( preg_match( '/^[+-]?(?:\d+\.?\d*(?:e[+-]?\d+)?|\.\d+(?:e[+-]?\d+)?)$/iD', $value ) ) {
			return self::norm( (float) $value );
		}
		if ( preg_match( '/^0(?:x([\da-f]+)|o([0-7]+)|b([01]+))$/iD', $value, $match ) ) {
			return self::round(
				match ( strtolower( $value[1] ) ) {
					'x' => hexdec( $match[1] ),
					'o' => octdec( $match[2] ),
					'b' => bindec( $match[3] ),
				}
			);
		}
		return match ( $value ) {
			'Infinity', '+Infinity' => INF,
			'-Infinity' => -INF,
			default => NAN,
		};
	}

	/** Stores whole numbers as integers, which makes everything after it faster. */
	public static function norm( int|float $value ): int|float {
		if ( is_int( $value ) ) {
			return self::round( $value );
		}
		return $value < 9007199254740992 && $value > -9007199254740992 && floor( $value ) === $value && ( 0.0 !== $value || INF === fdiv( 1, $value ) )
			? (int) $value
			: $value;
	}

	/** Rounds a whole number like JavaScript, whose numbers are all floats. PHP is exact up to 2^63, not 2^53. */
	public static function round( int|float $value ): int|float {
		return $value <= 9007199254740992 && $value >= -9007199254740992 ? $value : (float) $value;
	}

	/** Converts an argument to a whole number. */
	public static function int( mixed $value, int $default = 0 ): int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( null === $value ) {
			return $default;
		}
		$value = self::num( $value );
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_nan( $value ) ? 0 : ( abs( $value ) >= 9.0e18 ? ( $value > 0 ? PHP_INT_MAX : PHP_INT_MIN ) : (int) $value );
	}

	public static function numeric( mixed $value ): int|float|BigInt {
		if ( is_object( $value ) ) {
			$value = self::primitive( $value, 'number' );
		}
		return $value instanceof BigInt ? $value : self::num( $value );
	}

	public static function primitive( mixed $value, string $hint = 'default' ): mixed {
		if ( ! self::isObject( $value ) ) {
			return $value;
		}
		if ( $value instanceof Obj ) {
			$convert = $value->get( Realm::$to_primitive ??= Sym::wellKnown( 'toPrimitive' )->key );
			if ( null !== $convert && Nil::Null !== $convert ) {
				$result = self::call( $convert, $value, $hint );
				return self::isObject( $result ) ? self::fail( 'TypeError', 'Cannot convert object to primitive value' ) : $result;
			}
			return self::ordinaryPrimitive( $value, $hint );
		}
		return $value instanceof \Stringable ? (string) $value : '[object Object]';
	}

	/** Converts an object with its `toString()` and `valueOf()`. */
	public static function ordinaryPrimitive( Obj $value, string $hint ): mixed {
		foreach ( 'string' === $hint ? array( 'toString', 'valueOf' ) : array( 'valueOf', 'toString' ) as $method ) {
			$function = $value->get( $method );
			if ( self::callable( $function ) ) {
				$result = self::call( $function, $value );
				if ( ! self::isObject( $result ) ) {
					return $result;
				}
			}
		}
		self::fail( 'TypeError', 'Cannot convert object to primitive value' );
	}

	public static function i32( mixed $value ): int {
		if ( ! is_int( $value ) ) {
			$value = self::num( $value );
			if ( is_float( $value ) ) {
				if ( is_nan( $value ) || is_infinite( $value ) ) {
					return 0;
				}
				$value = (int) fmod( $value, 4294967296 );
			}
		}
		$value &= 0xFFFFFFFF;
		return $value > 0x7FFFFFFF ? $value - 0x100000000 : $value;
	}

	// Operators.

	public static function add( mixed $a, mixed $b ): mixed {
		if ( ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ) {
			$sum = $a + $b;
			return $sum <= 9007199254740992 && $sum >= -9007199254740992 ? $sum : (float) $sum;
		}
		if ( ! is_string( $a ) || ! is_string( $b ) ) {
			$a = self::primitive( $a );
			$b = self::primitive( $b );
			if ( ! is_string( $a ) && ! is_string( $b ) ) {
				return $a instanceof BigInt || $b instanceof BigInt ? BigInt::operate( '+', $a, $b ) : self::round( self::num( $a ) + self::num( $b ) );
			}
		}
		return Str::join( self::str( $a ), self::str( $b ) );
	}

	public static function sub( mixed $a, mixed $b ): int|float|BigInt {
		$a = is_int( $a ) || is_float( $a ) ? $a : self::numeric( $a );
		$b = is_int( $b ) || is_float( $b ) ? $b : self::numeric( $b );
		return is_object( $a ) || is_object( $b ) ? BigInt::operate( '-', $a, $b ) : self::round( $a - $b );
	}

	public static function mul( mixed $a, mixed $b ): int|float|BigInt {
		$a = is_int( $a ) || is_float( $a ) ? $a : self::numeric( $a );
		$b = is_int( $b ) || is_float( $b ) ? $b : self::numeric( $b );
		if ( is_object( $a ) || is_object( $b ) ) {
			return BigInt::operate( '*', $a, $b );
		}
		$product = $a * $b;
		return 0 === $product && ( $a < 0 || $b < 0 ) ? -0.0 : self::round( $product );
	}

	public static function div( mixed $a, mixed $b ): int|float|BigInt {
		$a = self::numeric( $a );
		$b = self::numeric( $b );
		if ( is_object( $a ) || is_object( $b ) ) {
			return BigInt::operate( '/', $a, $b );
		}
		return 0 == $a || 0 == $b ? self::norm( fdiv( $a, $b ) ) : $a / $b;
	}

	public static function mod( mixed $a, mixed $b ): int|float|BigInt {
		$a = self::numeric( $a );
		$b = self::numeric( $b );
		if ( is_object( $a ) || is_object( $b ) ) {
			return BigInt::operate( '%', $a, $b );
		}
		if ( ! is_int( $a ) || ! is_int( $b ) || 0 === $b ) {
			return fmod( $a, $b );
		}
		$rest = $a % $b;
		return 0 === $rest && $a < 0 ? -0.0 : $rest;
	}

	public static function pow( mixed $a, mixed $b ): int|float|BigInt {
		$a = self::numeric( $a );
		$b = self::numeric( $b );
		if ( is_object( $a ) || is_object( $b ) ) {
			return BigInt::operate( '**', $a, $b );
		}
		if ( ( 1 === $a || -1 === $a ) && ! is_finite( (float) $b ) ) {
			return NAN;
		}
		return 0 == $a && $b < 0 ? fpow( $a, $b ) : self::round( $a ** $b );
	}

	public static function neg( mixed $value ): int|float|BigInt {
		$value = self::numeric( $value );
		if ( $value instanceof BigInt ) {
			return new BigInt( '-' === $value->digits[0] ? substr( $value->digits, 1 ) : '-' . $value->digits );
		}
		return 0 === $value ? -0.0 : -$value;
	}

	/** `~` */
	public static function not( mixed $value ): int|BigInt {
		$value = self::numeric( $value );
		return $value instanceof BigInt ? BigInt::operate( '-', self::neg( $value ), new BigInt( '1' ) ) : ~self::i32( $value );
	}

	/** `++` and `--` */
	public static function increase( mixed $value, int $change ): int|float|BigInt {
		$value = self::numeric( $value );
		return $value instanceof BigInt ? BigInt::operate( '+', $value, new BigInt( (string) $change ) ) : self::round( $value + $change );
	}

	public static function bit( string $operator, mixed $a, mixed $b ): int|BigInt {
		$a = self::numeric( $a );
		$b = self::numeric( $b );
		if ( is_object( $a ) || is_object( $b ) ) {
			return BigInt::operate( $operator, $a, $b );
		}
		$a = self::i32( $a );
		$b = self::i32( $b );
		return match ( $operator ) {
			'|' => $a | $b,
			'&' => $a & $b,
			'^' => $a ^ $b,
			'<<' => self::i32( $a << ( $b & 31 ) ),
			'>>' => $a >> ( $b & 31 ),
			'>>>' => ( $a & 0xFFFFFFFF ) >> ( $b & 31 ),
		};
	}

	/** `===` */
	public static function same( mixed $a, mixed $b ): bool {
		return $a === $b
			|| ( is_float( $a ) && ( is_int( $b ) || is_float( $b ) ) && $a == $b )
			|| ( is_int( $a ) && is_float( $b ) && $a == $b )
			|| ( $a instanceof BigInt && $b instanceof BigInt && $a->digits === $b->digits );
	}

	/** `==` */
	public static function loose( mixed $a, mixed $b ): bool {
		$a = self::nn( $a );
		$b = self::nn( $b );
		if ( null === $a || null === $b ) {
			return $a === $b;
		}
		if ( self::same( $a, $b ) ) {
			return true;
		}
		$a_is_object = self::isObject( $a );
		$b_is_object = self::isObject( $b );
		if ( $a_is_object && $b_is_object ) {
			return false;
		}
		if ( $a_is_object || $b_is_object ) {
			return self::loose( self::primitive( $a ), self::primitive( $b ) );
		}
		if ( is_string( $a ) && is_string( $b ) || $a instanceof Sym || $b instanceof Sym ) {
			return false;
		}
		if ( $a instanceof BigInt || $b instanceof BigInt ) {
			return 0 === self::compare( $a, $b );
		}
		return self::num( $a ) == self::num( $b );
	}

	/** `Object.is()` */
	public static function is( mixed $a, mixed $b ): bool {
		if ( is_float( $a ) || is_float( $b ) ) {
			if ( ! ( is_int( $a ) || is_float( $a ) ) || ! ( is_int( $b ) || is_float( $b ) ) ) {
				return false;
			}
			return is_nan( (float) $a ) ? is_nan( (float) $b ) : $a == $b && ( 0 != $a || fdiv( 1, $a ) === fdiv( 1, $b ) );
		}
		return self::same( $a, $b );
	}

	/** `SameValueZero`, which `Map`, `Set` and `includes()` use. */
	public static function sameZero( mixed $a, mixed $b ): bool {
		return self::same( $a, $b ) || ( is_float( $a ) && is_float( $b ) && is_nan( $a ) && is_nan( $b ) );
	}

	/** Compares for `<`, `>`, `<=` and `>=`, or returns `null` when one is not a number. */
	private static function compare( mixed $a, mixed $b ): ?int {
		$a = self::primitive( $a, 'number' );
		$b = self::primitive( $b, 'number' );
		if ( is_string( $a ) && is_string( $b ) ) {
			return Str::compare( $a, $b );
		}
		if ( $a instanceof BigInt ) {
			$b = is_string( $b ) ? BigInt::parse( $b ) : self::numeric( $b );
			return null === $b ? null : BigInt::compare( $a, $b );
		}
		if ( $b instanceof BigInt ) {
			$order = self::compare( $b, $a );
			return null === $order ? null : -$order;
		}
		$a = self::num( $a );
		$b = self::num( $b );
		return is_nan( (float) $a ) || is_nan( (float) $b ) ? null : $a <=> $b;
	}

	public static function lt( mixed $a, mixed $b ): bool {
		return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ? $a < $b : -1 === self::compare( $a, $b );
	}

	public static function gt( mixed $a, mixed $b ): bool {
		return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ? $a > $b : 1 === self::compare( $a, $b );
	}

	public static function le( mixed $a, mixed $b ): bool {
		return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ? $a <= $b : ( self::compare( $a, $b ) ?? 1 ) <= 0;
	}

	public static function ge( mixed $a, mixed $b ): bool {
		return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ? $a >= $b : ( self::compare( $a, $b ) ?? -1 ) >= 0;
	}

	public static function in( mixed $key, mixed $object ): bool {
		if ( ! $object instanceof Obj ) {
			self::fail( 'TypeError', "Cannot use 'in' operator to search for '" . self::display( $key ) . "' in " . self::display( $object ) );
		}
		return $object->has( self::key( $key ) );
	}

	public static function instanceof( mixed $value, mixed $constructor ): bool {
		if ( ! $constructor instanceof Obj ) {
			self::fail( 'TypeError', "Right-hand side of 'instanceof' is not callable" );
		}
		$check = $constructor->get( Realm::$has_instance ??= Sym::wellKnown( 'hasInstance' )->key );
		if ( null !== $check && Nil::Null !== $check && Realm::$default_has_instance !== $check ) {
			return self::truthy( self::call( $check, $constructor, $value ) );
		}
		if ( ! self::callable( $constructor ) ) {
			self::fail( 'TypeError', "Right-hand side of 'instanceof' is not callable" );
		}
		return self::hasInstance( $constructor, $value );
	}

	/** Whether an object inherits from the prototype of a constructor. */
	public static function hasInstance( mixed $constructor, mixed $value ): bool {
		if ( ! self::callable( $constructor ) ) {
			return false;
		}
		if ( $constructor instanceof Func && $constructor->bound_target ) {
			return self::instanceof( $value, $constructor->bound_target );
		}
		if ( ! $value instanceof Obj ) {
			return false;
		}
		$prototype = $constructor->get( 'prototype' );
		if ( ! $prototype instanceof Obj ) {
			self::fail( 'TypeError', "Function has non-object prototype '" . self::display( $prototype ) . "' in instanceof check" );
		}
		for ( $object = $value->parent(); $object; $object = $object->parent() ) {
			if ( $object === $prototype ) {
				return true;
			}
		}
		return false;
	}

	// Properties.

	public static function key( mixed $key ): int|string {
		if ( is_string( $key ) || is_int( $key ) ) {
			return $key;
		}
		if ( $key instanceof Sym ) {
			return $key->key;
		}
		$key = self::primitive( $key, 'string' );
		return $key instanceof Sym ? $key->key : self::str( $key );
	}

	public static function get( mixed $object, mixed $key ): mixed {
		if ( ! is_string( $key ) && ! is_int( $key ) ) {
			$key = self::key( $key );
		}
		if ( $object instanceof Obj ) {
			// Most reads are of plain objects, and of properties that they have or that nothing has.
			if ( Obj::class === $object::class ) {
				$value = $object->props[ $key ] ?? null;
				if ( null === $value ) {
					$proto = $object->proto;
					if ( $proto === Realm::$object && ! isset( $proto->props[ $key ] ) && ! isset( $proto->pending[ $key ] ) ) {
						return null;
					}
				} elseif ( ! $value instanceof Accessor ) {
					return $value;
				}
			}
			return $object->get( $key );
		}
		if ( is_string( $object ) ) {
			$method = Realm::$string->props[ $key ] ?? null;
			if ( $method instanceof Func ) {
				return $method;
			}
			if ( 'length' === $key ) {
				return Str::length( $object );
			}
			if ( is_int( $key ) || ctype_digit( $key ) ) {
				return Str::at( $object, (int) $key );
			}
		}
		if ( null === $object || Nil::Null === $object ) {
			self::fail( 'TypeError', 'Cannot read properties of ' . self::str( $object ) . " (reading '" . self::keyName( $key ) . "')" );
		}
		if ( is_object( $object ) && ! $object instanceof Nil && ! $object instanceof Sym && ! $object instanceof BigInt && ! $object instanceof \Closure ) {
			return self::getPhp( $object, (string) $key );
		}
		return self::prototypeOf( $object )?->get( $key, $object );
	}

	/**
	 * Reads several properties, for `const { a, b } = value`.
	 *
	 * @param list<string> $keys
	 * @return list<mixed>
	 */
	public static function pick( mixed $value, array $keys ): array {
		$values = array();
		if ( $value instanceof Obj && Obj::class === $value::class && $value->proto && $value->proto === Realm::$object ) {
			$props   = $value->props;
			$proto   = $value->proto;
			$pending = $proto->pending;
			foreach ( $keys as $key ) {
				$item     = $props[ $key ] ?? null;
				$is_known = null === $item ? ! isset( $proto->props[ $key ] ) && ! isset( $pending[ $key ] ) : ! $item instanceof Accessor;
				$values[] = $is_known ? $item : $value->get( $key );
			}
			return $values;
		}
		self::pattern( $value );
		foreach ( $keys as $key ) {
			$values[] = self::get( $value, $key );
		}
		return $values;
	}

	/** Reads a property or method of an object from PHP code. */
	private static function getPhp( object $object, string $key ): mixed {
		if ( is_callable( array( $object, $key ) ) && method_exists( $object, $key ) ) {
			return Interop::toJs( $object->$key( ... ) );
		}
		return isset( $object->$key ) ? Interop::toJs( $object->$key ) : null;
	}

	/** The prototype of a value that is not an object of JavaScript. */
	public static function prototypeOf( mixed $value ): ?Obj {
		return match ( true ) {
			is_string( $value ) => Realm::$string ??= Realm::prototype( 'String' ),
			is_int( $value ), is_float( $value ) => Realm::$number ??= Realm::prototype( 'Number' ),
			is_bool( $value ) => Realm::$boolean ??= Realm::prototype( 'Boolean' ),
			$value instanceof Sym => Realm::$symbol ??= Realm::prototype( 'Symbol' ),
			$value instanceof BigInt => Realm::$bigint ??= Realm::prototype( 'BigInt' ),
			$value instanceof \Closure => Realm::$function ??= Realm::prototype( 'Function' ),
			$value instanceof Obj => $value->proto,
			default => null,
		};
	}

	public static function set( mixed $object, mixed $key, mixed $value ): mixed {
		if ( ! is_string( $key ) && ! is_int( $key ) ) {
			$key = self::key( $key );
		}
		if ( $object instanceof Obj ) {
			if ( Obj::class === $object::class && ! $object->integrity && ! isset( $object->attributes[ $key ] ) ) {
				$current = $object->props[ $key ] ?? null;
				$proto   = $object->proto;
				if ( null === $current ? $proto && $proto === Realm::$object && ! isset( $proto->props[ $key ] ) && ! isset( $proto->pending[ $key ] ) : ! $current instanceof Accessor ) {
					$object->props[ $key ] = $value;
					return $value;
				}
			}
			$object->set( $key, $value );
			return $value;
		}
		if ( null === $object || Nil::Null === $object ) {
			self::fail( 'TypeError', 'Cannot set properties of ' . self::str( $object ) . " (setting '" . self::keyName( $key ) . "')" );
		}
		self::fail( 'TypeError', "Cannot create property '" . self::keyName( $key ) . "' on " . self::typeof( $object ) );
	}

	public static function delete( mixed $object, mixed $key ): bool {
		if ( null === $object || Nil::Null === $object ) {
			self::fail( 'TypeError', 'Cannot convert undefined or null to object' );
		}
		return ! $object instanceof Obj || $object->delete( self::key( $key ) );
	}

	/** Reads a private member, which objects have only when their class defined it. */
	public static function getPrivate( mixed $object, string $key ): mixed {
		if ( ! $object instanceof Obj || ! array_key_exists( $key, $object->props ) ) {
			self::fail( 'TypeError', 'Cannot read private member ' . self::keyName( $key ) . ' from an object whose class did not declare it' );
		}
		$value = $object->props[ $key ];
		if ( ! $value instanceof Accessor ) {
			return $value;
		}
		return $value->get ? ( $value->get->call )( $object ) : self::fail( 'TypeError', self::keyName( $key ) . ' was defined without a getter' );
	}

	public static function setPrivate( mixed $object, string $key, mixed $value ): mixed {
		if ( ! $object instanceof Obj || ! array_key_exists( $key, $object->props ) ) {
			self::fail( 'TypeError', 'Cannot write private member ' . self::keyName( $key ) . ' to an object whose class did not declare it' );
		}
		if ( isset( $object->attributes[ $key ] ) ) {
			self::fail( 'TypeError', 'Private method ' . self::keyName( $key ) . ' is not writable' );
		}
		$current = $object->props[ $key ];
		if ( $current instanceof Accessor ) {
			$current->set ? ( $current->set->call )( $object, $value ) : self::fail( 'TypeError', self::keyName( $key ) . ' was defined without a setter' );
		} else {
			$object->props[ $key ] = $value;
		}
		return $value;
	}

	// Calls.

	public static function call( mixed $function, mixed $self = null, mixed ...$arguments ): mixed {
		if ( $function instanceof Func ) {
			return ( $function->call )( $self, ...$arguments );
		}
		if ( $function instanceof \Closure ) {
			return Interop::toJs( $function( ...array_map( Interop::toPhp( ... ), $arguments ) ) );
		}
		if ( $function instanceof Proxy ) {
			return $function->call( $self, $arguments );
		}
		self::fail( 'TypeError', self::describe( $function ) . ' is not a function' );
	}

	/** Returns what to call for a value that is not a `Func`, which fails when it is not a function. */
	public static function callee( mixed $function ): \Closure {
		return static fn ( mixed $self, mixed ...$arguments ): mixed => self::call( $function, $self, ...$arguments );
	}

	/** Returns the closure of a method, which gets the object and then the arguments. */
	public static function methodOf( mixed $object, mixed $key ): \Closure {
		// Two of three calls are of a method of a string.
		$function = is_string( $object ) && is_string( $key ) ? Realm::$string->props[ $key ] ?? null : null;
		if ( ! $function instanceof Func ) {
			$function = self::get( $object, $key );
		}
		if ( $function instanceof Func ) {
			return $function->call;
		}
		if ( null === $function || Nil::Null === $function ) {
			$name = self::keyName( self::key( $key ) );
			return static fn (): never => self::fail( 'TypeError', "$name is not a function" );
		}
		return self::callee( $function );
	}

	/** Calls a method. */
	public static function invoke( mixed $object, mixed $key, mixed ...$arguments ): mixed {
		$function = $object instanceof Obj && is_string( $key ) ? $object->get( $key ) : self::get( $object, $key );
		if ( $function instanceof Func ) {
			return ( $function->call )( $object, ...$arguments );
		}
		if ( null === $function || Nil::Null === $function ) {
			self::fail( 'TypeError', self::keyName( self::key( $key ) ) . ' is not a function' );
		}
		return self::call( $function, $object, ...$arguments );
	}

	public static function construct( mixed $constructor, array $arguments = array(), ?Obj $target = null ): mixed {
		if ( $constructor instanceof Proxy ) {
			return $constructor->construct( $arguments, $target ?? $constructor );
		}
		if ( ! $constructor instanceof Func || $constructor->is_arrow ) {
			self::fail( 'TypeError', self::describe( $constructor ) . ' is not a constructor' );
		}
		$target ??= $constructor;
		if ( $constructor->construct ) {
			return ( $constructor->construct )( $target, ...$arguments );
		}
		$object = new Obj( array(), self::targetPrototype( $target ) );
		$result = ( $constructor->call )( $object, ...$arguments );
		return self::isObject( $result ) ? $result : $object;
	}

	/** Returns the prototype for the objects that `new` creates. */
	public static function targetPrototype( Obj $target, string $default = 'Object' ): Obj {
		$prototype = $target->get( 'prototype' );
		return $prototype instanceof Obj ? $prototype : Realm::prototype( $default );
	}

	/** Creates a template object for a tagged template. */
	public static function template( array $cooked, array $raw ): Arr {
		$template = new Arr( $cooked );
		$template->define( 'raw', ObjectApi::freeze( null, new Arr( $raw ) ), Obj::NOT_ENUMERABLE );
		return ObjectApi::freeze( null, $template );
	}

	// Iteration.

	/** Whether iterating over an array gives its items, which is almost always the case. */
	private static function isOrdinary( Arr|TypedArray $value ): bool {
		$key = Realm::$iterator ??= Sym::wellKnown( 'iterator' )->key;
		if ( $value instanceof TypedArray ) {
			return $value->get( $key ) === Realm::prototype( 'TypedArray' )->get( 'values' );
		}
		return $value->get( $key ) === ( Realm::$array_values ??= Realm::$array->get( 'values' ) );
	}

	/** Returns something for `foreach` that has the values of an iterable. */
	public static function iterate( mixed $value ): iterable {
		if ( $value instanceof Arr && self::isOrdinary( $value ) ) {
			return self::iterateArray( $value );
		}
		if ( $value instanceof Gen && $value->isOrdinary() ) {
			return $value->iterate();
		}
		if ( is_string( $value ) ) {
			return Str::characters( $value );
		}
		$iterator = self::iterator( $value );
		return $iterator instanceof Gen && $iterator->isOrdinary() ? $iterator->iterate() : self::iterateObject( $iterator );
	}

	private static function iterateArray( Arr $value ): \Generator {
		for ( $index = 0; $index < $value->length(); $index++ ) {
			yield $value->list[ $index ] ?? $value->get( $index );
		}
	}

	public static function iterator( mixed $value ): Obj {
		$method = null === $value || Nil::Null === $value ? null : self::get( $value, Realm::$iterator ??= Sym::wellKnown( 'iterator' )->key );
		if ( ! self::callable( $method ) ) {
			self::fail( 'TypeError', self::describe( $value ) . ' is not iterable' );
		}
		$iterator = self::call( $method, $value );
		return $iterator instanceof Obj ? $iterator : self::fail( 'TypeError', 'Result of the Symbol.iterator method is not an object' );
	}

	/** Goes through the values of an iterator. Tells it when the loop ends early. */
	public static function iterateObject( Obj $iterator, mixed ...$next ): \Generator {
		$next = $next ? $next[0] : $iterator->get( 'next' );
		$done = false;
		try {
			while ( true ) {
				$done   = true;
				$result = self::call( $next, $iterator );
				if ( ! $result instanceof Obj ) {
					self::fail( 'TypeError', 'Iterator result ' . self::display( $result ) . ' is not an object' );
				}
				if ( self::truthy( $result->get( 'done' ) ) ) {
					return;
				}
				$item = $result->get( 'value' );
				$done = false;
				yield $item;
			}
		} catch ( GeneratorReturn $return ) {
			$done = true;
			self::close( $iterator, true );
			throw $return;
		} finally {
			if ( ! $done ) {
				self::close( $iterator );
			}
		}
	}

	/** Ends a loop because of an exception, which is more important than what the iterator does then. */
	public static function abort( iterable $items, \Throwable $error ): never {
		if ( $items instanceof \Generator && ! $error instanceof GeneratorReturn ) {
			try {
				$items->throw( new GeneratorReturn( null ) );
			} catch ( \Throwable ) {
				// Nothing is interested in it.
			}
		}
		throw $error;
	}

	/** Tells an iterator that nothing needs its next values. */
	public static function close( Obj $iterator, bool $failed = false ): void {
		try {
			$return = self::getMethod( $iterator, 'return' );
			$result = $return ? self::call( $return, $iterator ) : $iterator;
		} catch ( \Throwable $error ) {
			// What went wrong in the loop is more important.
			if ( $failed ) {
				return;
			}
			throw $error;
		}
		if ( ! $failed && ! $result instanceof Obj ) {
			self::fail( 'TypeError', self::display( $result ) . ' is not an object' );
		}
	}

	/** @return list<mixed> */
	public static function list( mixed $value ): array {
		$list = self::each( $value );
		return is_array( $list ) ? $list : iterator_to_array( $list, false );
	}

	/**
	 * Reads the first values for a destructuring pattern.
	 *
	 * @return list<mixed>
	 */
	public static function take( mixed $value, int $count ): array {
		if ( $value instanceof Arr && self::isOrdinary( $value ) ) {
			return $value->items();
		}
		if ( 0 === $count ) {
			self::close( self::iterator( $value ) );
			return array();
		}
		$list = array();
		foreach ( self::iterate( $value ) as $item ) {
			$list[] = $item;
			if ( count( $list ) === $count ) {
				break;
			}
		}
		return $list;
	}

	/** The keys for `for…in`, in a loop that can delete some of them. */
	public static function forInLive( mixed $value ): \Generator {
		foreach ( self::forIn( $value ) as $key ) {
			if ( ! $value instanceof Obj || $value->has( $key ) ) {
				yield $key;
			}
		}
	}

	/** The keys for `for…in`. */
	public static function forIn( mixed $value ): array {
		if ( is_string( $value ) ) {
			return '' === $value ? array() : array_map( strval( ... ), range( 0, Str::length( $value ) - 1 ) );
		}
		if ( ! $value instanceof Obj ) {
			return array();
		}
		$keys = $value->keys();
		$seen = null;
		for ( $object = $value->proto; $object; $object = $object->proto ) {
			$inherited = $object->props || $object instanceof Arr ? $object->keys() : array();
			if ( $inherited ) {
				$seen ??= array_fill_keys( $value->keys( false ), true );
				foreach ( $inherited as $key ) {
					if ( ! isset( $seen[ $key ] ) ) {
						$keys[]       = $key;
						$seen[ $key ] = true;
					}
				}
			}
		}
		return $keys;
	}

	// Literals.

	/**
	 * Copies the properties of a value to an object literal.
	 *
	 * @param array<int|string, mixed> $props
	 * @param array<int|string, mixed> $without The names of properties to leave out, as keys.
	 */
	public static function spread( array &$props, mixed $value, array $without = array() ): void {
		if ( $value instanceof Obj ) {
			if ( Obj::class === $value::class && ! $value->attributes ) {
				$plain = true;
				foreach ( $value->props as $key => $item ) {
					if ( $item instanceof Accessor || ( is_string( $key ) && isset( $key[1] ) && "\0" === $key[0] && '@' !== $key[1] ) ) {
						$plain = false;
						break;
					}
				}
				if ( $plain ) {
					$added = $without ? array_diff_key( $value->props, $without ) : $value->props;
					$props = $props ? array_replace( $props, $added ) : $added;
					return;
				}
			}
			foreach ( $value->keys() as $key ) {
				if ( ! isset( $without[ $key ] ) ) {
					$props[ $key ] = $value->get( $key );
				}
			}
			foreach ( $value->symbols() as $symbol ) {
				if ( ! isset( $without[ $symbol->key ] ) && ! ( ( $value->attributes[ $symbol->key ] ?? 0 ) & Obj::NOT_ENUMERABLE ) ) {
					$props[ $symbol->key ] = $value->get( $symbol->key );
				}
			}
		} elseif ( is_string( $value ) ) {
			for ( $index = 0, $length = Str::length( $value ); $index < $length; $index++ ) {
				$props[ $index ] = Str::at( $value, $index );
			}
		}
	}

	/** Returns the other properties for `{ a, ...rest }`. */
	public static function rest( mixed $value, array $without ): Obj {
		$props = array();
		self::spread( $props, $value, array_flip( $without ) );
		return new Obj( $props );
	}

	/** Checks a value that a pattern reads from. */
	public static function pattern( mixed $value ): mixed {
		if ( null === $value || Nil::Null === $value ) {
			self::fail( 'TypeError', 'Cannot destructure ' . self::str( $value ) . ' as it is ' . self::str( $value ) . '.' );
		}
		return $value;
	}

	/** Adds a getter or a setter to an object. */
	public static function accessor( Obj $object, mixed $key, ?Func $get, ?Func $set, int $attributes = 0 ): void {
		$key     = self::key( $key );
		$current = $object->props[ $key ] ?? null;
		if ( $current instanceof Accessor ) {
			$get ??= $current->get;
			$set ??= $current->set;
		}
		$object->define( $key, new Accessor( $get, $set ), $attributes );
	}

	/**
	 * Returns the properties of an object literal with spreads. PHP arrays are properties, and
	 * everything else is a value to copy from.
	 *
	 * @return array<int|string, mixed>
	 */
	public static function merge( mixed ...$parts ): array {
		$props = array();
		foreach ( $parts as $part ) {
			if ( is_array( $part ) ) {
				$props = $props ? array_replace( $props, $part ) : $part;
			} else {
				self::spread( $props, $part );
			}
		}
		return $props;
	}

	// Classes.

	public static function defineClass( string $name, int $length, mixed $parent, bool $is_derived ): Func {
		$class = new Func( static fn (): never => self::fail( 'TypeError', "Class constructor $name cannot be invoked without 'new'" ), $name, $length );

		$class->is_class = true;
		$prototype       = $class->prototype();

		$class->attributes['prototype'] |= Obj::NOT_WRITABLE;
		if ( $is_derived ) {
			if ( Nil::Null === $parent ) {
				$prototype->proto = null;
			} elseif ( ! $parent instanceof Func || $parent->is_arrow ) {
				self::fail( 'TypeError', 'Class extends value ' . self::describe( $parent ) . ' is not a constructor or null' );
			} else {
				$prototype->proto = $parent->prototype();
				$class->proto     = $parent;
			}
		}
		return $class;
	}

	public static function method( Obj $target, int|string $key, Func $method ): void {
		$target->define( $key, $method, Obj::NOT_ENUMERABLE );
	}

	public static function privateMethod( Obj $target, string $key, Func $method ): void {
		$target->props[ $key ]      = $method;
		$target->attributes[ $key ] = Obj::NOT_WRITABLE;
	}

	public static function superGet( Obj $home, mixed $key, mixed $self ): mixed {
		return $home->proto?->get( self::key( $key ), $self );
	}

	/** Returns a new reference, for a variable that a closure needs before it has its value. In a loop, each closure needs its own. */
	public static function &slot(): mixed {
		$slot = null;
		return $slot;
	}

	/** Returns the result of a constructor with a `return` statement. */
	public static function constructed( mixed $value, mixed $self ): mixed {
		return self::isObject( $value ) ? $value : $self;
	}

	public static function hasPrivate( mixed $object, string $key ): bool {
		return $object instanceof Obj && array_key_exists( $key, $object->props );
	}

	// Functions that do not run to their end at once.

	public static function async( \Closure $function ): \Closure {
		return static fn ( mixed ...$arguments ): Promise => Promise::async( static fn (): mixed => $function( ...$arguments ) );
	}

	/** Creates the object of an async function. */
	public static function asyncFunction( \Closure $function, string $name, int $length ): Func {
		$result        = new Func( $function, $name, $length, is_arrow: true );
		$result->proto = Realm::functionPrototype( 'AsyncFunction' );
		return $result;
	}

	/** An async function without `await`. */
	public static function sync( \Closure $function ): \Closure {
		return static fn ( mixed ...$arguments ): Promise => Promise::sync( static fn (): mixed => $function( ...$arguments ) );
	}

	/** Creates a function that runs in parts. The closure returns a PHP generator. */
	public static function generator( \Closure $function, string $name, int $length ): Func {
		return self::special( 'GeneratorFunction', $name, $length, static fn ( Obj $proto, array $arguments ): Gen => Gen::from( $function( ...$arguments ), $proto ) );
	}

	public static function asyncGenerator( \Closure $function, string $name, int $length ): Func {
		return self::special( 'AsyncGeneratorFunction', $name, $length, static fn ( Obj $proto, array $arguments ): AsyncGen => new AsyncGen( Gen::from( $function( ...$arguments ) ), $proto ) );
	}

	private static function special( string $kind, string $name, int $length, \Closure $create ): Func {
		$parent = Realm::functionPrototype( $kind );
		$result = new Func( static fn (): mixed => null, $name, $length, is_arrow: true );

		$result->proto            = $parent;
		$result->result_prototype = $parent->get( 'prototype' );

		// A weak reference, because otherwise only the garbage collector could free it.
		$reference    = \WeakReference::create( $result );
		$result->call = static function ( mixed ...$arguments ) use ( $reference, $parent, $create ): Obj {
			$prototype = $reference->get()?->props['prototype'] ?? null;
			return $create( $prototype instanceof Obj ? $prototype : $parent->get( 'prototype' ), $arguments );
		};
		return $result;
	}

	/** Like `iterate()`, for loops that do not change the array. */
	public static function each( mixed $value ): iterable {
		return ( $value instanceof Arr || $value instanceof TypedArray ) && self::isOrdinary( $value ) ? $value->items() : self::iterate( $value );
	}
}
