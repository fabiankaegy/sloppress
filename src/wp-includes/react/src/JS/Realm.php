<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

use function array_key_exists, str_starts_with, substr;

/** The objects that the language has, created when something uses them. */
final class Realm {
	// The prototypes that the runtime needs all the time.

	public static ?Obj $object    = null;
	public static ?Obj $array     = null;
	public static ?Obj $function  = null;
	public static ?Obj $string    = null;
	public static ?Obj $number    = null;
	public static ?Obj $boolean   = null;
	public static ?Obj $symbol    = null;
	public static ?Obj $bigint    = null;
	public static ?Obj $regexp    = null;
	public static ?Obj $promise   = null;
	public static ?Obj $map       = null;
	public static ?Obj $set       = null;
	public static ?Obj $date      = null;
	public static ?Obj $generator = null;

	// Keys of symbols, and functions that code almost never replaces.

	public static ?string $iterator          = null;
	public static ?string $to_primitive      = null;
	public static ?string $has_instance      = null;
	public static ?Obj $array_values         = null;
	public static ?Obj $default_has_instance = null;

	/** @var array<string, class-string<Builtin>> */
	private const CLASSES = array(
		'Array'                => ArrayProto::class,
		'ArrayBuffer'          => ArrayBufferProto::class,
		'AsyncDisposableStack' => AsyncDisposableStackProto::class,
		'BigInt'               => BigIntProto::class,
		'BigInt64Array'        => TypedArrayType::class,
		'BigUint64Array'       => TypedArrayType::class,
		'Boolean'              => BooleanProto::class,
		'DataView'             => DataViewProto::class,
		'Date'                 => DateProto::class,
		'DisposableStack'      => DisposableStackProto::class,
		'FinalizationRegistry' => FinalizationRegistryProto::class,
		'Float16Array'         => TypedArrayType::class,
		'Float32Array'         => TypedArrayType::class,
		'Float64Array'         => TypedArrayType::class,
		'Function'             => FunctionProto::class,
		'Int16Array'           => TypedArrayType::class,
		'Int32Array'           => TypedArrayType::class,
		'Int8Array'            => TypedArrayType::class,
		'Iterator'             => IteratorProto::class,
		'Map'                  => MapProto::class,
		'Number'               => NumberProto::class,
		'Object'               => ObjectApi::class,
		'Promise'              => PromiseProto::class,
		'Proxy'                => ProxyApi::class,
		'RegExp'               => RegExpProto::class,
		'Set'                  => SetProto::class,
		'String'               => StringProto::class,
		'Symbol'               => SymbolProto::class,
		'Uint16Array'          => TypedArrayType::class,
		'Uint32Array'          => TypedArrayType::class,
		'Uint8Array'           => Uint8ArrayProto::class,
		'Uint8ClampedArray'    => TypedArrayType::class,
		'WeakMap'              => WeakMapProto::class,
		'WeakRef'              => WeakRefProto::class,
		'WeakSet'              => WeakSetProto::class,
	);

	/** @var array<string, class-string> Objects that only have functions. */
	private const NAMESPACES = array(
		'JSON'    => Json::class,
		'Math'    => MathApi::class,
		'Reflect' => ReflectApi::class,
	);

	private const CONSTANTS = array(
		'Infinity'  => INF,
		'NaN'       => NAN,
		'undefined' => null,
	);

	/** @var array<string, Obj> */
	private static array $prototypes = array();

	/** @var array<string, mixed> */
	private static array $intrinsics = array();

	/** @var array<string, Obj> */
	private static array $iterators = array();

	/** @var array<string, mixed> What code sees, and can change. */
	private static array $globals = array();

	/** @var array<string, true> */
	private static array $deleted = array();

	public static function object(): Obj {
		return self::prototype( 'Object' );
	}

	public static function array(): Obj {
		return self::prototype( 'Array' );
	}

	public static function function(): Obj {
		return self::prototype( 'Function' );
	}

	public static function string(): Obj {
		return self::prototype( 'String' );
	}

	public static function number(): Obj {
		return self::prototype( 'Number' );
	}

	public static function boolean(): Obj {
		return self::prototype( 'Boolean' );
	}

	public static function symbol(): Obj {
		return self::prototype( 'Symbol' );
	}

	public static function bigint(): Obj {
		return self::prototype( 'BigInt' );
	}

	public static function regexp(): Obj {
		return self::prototype( 'RegExp' );
	}

	public static function promise(): Obj {
		return self::prototype( 'Promise' );
	}

	public static function map(): Obj {
		return self::prototype( 'Map' );
	}

	public static function set(): Obj {
		return self::prototype( 'Set' );
	}

	public static function date(): Obj {
		return self::prototype( 'Date' );
	}

	/** Returns the prototype for objects of a class. */
	public static function prototype( string $name ): Obj {
		if ( isset( self::$prototypes[ $name ] ) ) {
			return self::$prototypes[ $name ];
		}
		$class = self::classOf( $name );
		// The prototype of all objects has to exist before the functions that it contains.
		$parent = match ( true ) {
			'Object' === $name => null,
			isset( ErrorProto::TYPES[ $name ] ) && 'Error' !== $name => self::prototype( 'Error' ),
			defined( "$class::PARENT" ) => self::prototype( $class::PARENT ),
			default => self::$object ??= self::object(),
		};
		$is_error = ErrorProto::class === $class;
		$proto    = new Native(
			$class,
			$is_error && 'Error' !== $name ? array() : $class::METHODS,
			$is_error ? array(
				'name'    => $name,
				'message' => '',
			) : array(),
			$parent,
			$name,
			$class::GETTERS,
			$class::SYMBOLS,
			$class::TAG,
			$class::IS_WEB && defined( "$class::CONSTANTS" ) ? $class::CONSTANTS : array(),
			setters: $class::SETTERS,
			is_web: $class::IS_WEB
		);

		self::$prototypes[ $name ] = $proto;
		$property                  = strtolower( $name );
		if ( 'Iterator' !== $name && property_exists( self::class, $property ) ) {
			self::$$property = $proto;
		}
		if ( method_exists( $class, 'setUp' ) ) {
			$class::setUp( $proto, $name );
		}
		return $proto;
	}

	/** @return class-string<Builtin>|null */
	private static function classOf( string $name ): ?string {
		return self::CLASSES[ $name ] ?? Intl::CLASSES[ $name ] ?? match ( true ) {
			isset( ErrorProto::TYPES[ $name ] ) => ErrorProto::class,
			'TypedArray' === $name => TypedArrayProto::class,
			default => Web::classOf( $name ),
		};
	}

	/** Returns something that the language has, even if code replaced the global variable. */
	public static function intrinsic( string $name ): mixed {
		return self::$intrinsics[ $name ] ??= self::create( $name );
	}

	private static function create( string $name ): mixed {
		$class = self::classOf( $name );
		if ( $class ) {
			return self::constructor( $name, $class );
		}
		if ( isset( self::NAMESPACES[ $name ] ) ) {
			$class = self::NAMESPACES[ $name ];
			return new Native( $class, $class::METHODS, proto: self::$object ??= self::object(), tag: $name, constants: defined( "$class::CONSTANTS" ) ? $class::CONSTANTS : array() );
		}
		return match ( $name ) {
			'Intl' => Intl::create(),
			'globalThis' => new GlobalObj(),
			'import.meta' => Obj::bare(),
			default => Web::create( $name ),
		};
	}

	/** @param class-string<Builtin> $class_name */
	private static function constructor( string $name, string $class_name ): Func {
		$is_error = ErrorProto::class === $class_name;
		$make     = match ( true ) {
			$is_error => static fn ( Obj $target, mixed ...$arguments ): Err => ErrorProto::create( $name, $target, $arguments ),
			defined( "$class_name::NAMED" ) => static fn ( Obj $target, mixed ...$arguments ): Obj => $class_name::make( $name, $target, ...$arguments ),
			method_exists( $class_name, 'make' ) => $class_name::make( ... ),
			default => static fn (): never => Rt::fail( 'TypeError', "$name is not a constructor" ),
		};
		$convert  = match ( true ) {
			method_exists( $class_name, 'convert' ) => $class_name::convert( ... ),
			// The older ones of `Intl` also work without `new`.
			defined( "$class_name::IS_FUNCTION" ) => static fn ( mixed $self, mixed ...$arguments ): Obj => $class_name::adopt( $self, $class_name::make( self::$intrinsics[ $name ], ...$arguments ) ),
			default => static fn (): never => Rt::fail( 'TypeError', "Constructor $name requires 'new'" ),
		};
		$length   = match ( true ) {
			$is_error => ErrorProto::TYPES[ $name ],
			default => $class_name::LENGTH,
		};
		$function = Func::constructor( $convert, str_starts_with( $name, 'Intl.' ) ? substr( $name, 5 ) : $name, $length, $make );
		if ( $is_error ) {
			$function->call = static fn ( mixed $self, mixed ...$arguments ): Err => $make( $function, ...$arguments );
		}

		// Other code can need it while it is not complete.
		self::$intrinsics[ $name ] = $function;
		if ( 'Proxy' !== $name ) {
			$function->props['prototype']      = self::prototype( $name );
			$function->attributes['prototype'] = Obj::NOT_ENUMERABLE | Obj::NOT_CONFIGURABLE | Obj::NOT_WRITABLE;
		}
		if ( $is_error && 'Error' !== $name ) {
			$function->proto = self::intrinsic( 'Error' );
			return $function;
		}
		if ( defined( "$class_name::PARENT" ) ) {
			$function->proto = self::intrinsic( $class_name::PARENT );
		}
		foreach ( $class_name::STATIC_METHODS as $method => $arguments ) {
			$call = method_exists( $class_name, "static$method" ) ? "static$method" : $method;
			$function->define( $method, new Func( $class_name::$call( ... ), $method, $arguments, is_arrow: true ), $class_name::IS_WEB ? 0 : Obj::NOT_ENUMERABLE );
		}
		if ( defined( "$class_name::SPECIES" ) ) {
			$function->define( Sym::wellKnown( 'species' )->key, new Accessor( new Func( static fn ( mixed $self ): mixed => $self, 'get [Symbol.species]', is_arrow: true ) ), Obj::NOT_ENUMERABLE );
		}
		if ( defined( "$class_name::CONSTANTS" ) ) {
			foreach ( $class_name::CONSTANTS as $constant => $value ) {
				$function->define( $constant, $value, ( $class_name::IS_WEB ? 0 : Obj::NOT_ENUMERABLE ) | Obj::NOT_WRITABLE | Obj::NOT_CONFIGURABLE );
			}
		}
		if ( method_exists( $class_name, 'setUpConstructor' ) ) {
			$class_name::setUpConstructor( $function, $name );
		}
		return $function;
	}

	// Iterators and special functions.

	/** Returns the prototype of a kind of native iterator, such as "Array Iterator". */
	public static function iterator( string $tag ): Obj {
		if ( isset( self::$iterators[ $tag ] ) ) {
			return self::$iterators[ $tag ];
		}
		$is_wrapper = 'Wrap For Valid Iterator' === $tag;
		$is_helper  = 'Iterator Helper' === $tag;
		$proto      = new Obj( array(), self::prototype( 'Iterator' ) );
		$next       = new Func( $is_wrapper ? static fn ( Obj $self ): mixed => Rt::call( $self->props["\0next"], $self->props["\0iterator"] ) : static fn ( mixed $self ): Obj => Gen::nextNative( $tag, $self ), 'next', is_arrow: true );

		$next->is_native_next = ! $is_wrapper;
		$proto->define( 'next', $next, str_starts_with( $tag, 'Headers' ) || str_starts_with( $tag, 'URL' ) || str_starts_with( $tag, 'FormData' ) ? 0 : Obj::NOT_ENUMERABLE );
		if ( $is_wrapper || $is_helper ) {
			$return = $is_helper ? static fn ( mixed $self ): Obj => Gen::returnNative( $tag, $self ) : static function ( Obj $self ): Obj {
				$return = Rt::getMethod( $self->props["\0iterator"], 'return' );
				return $return ? Rt::call( $return, $self->props["\0iterator"] ) : Gen::result( null, true );
			};
			$proto->define( 'return', new Func( $return, 'return', is_arrow: true ), Obj::NOT_ENUMERABLE );
		}
		if ( ! $is_wrapper ) {
			$proto->define( Sym::wellKnown( 'toStringTag' )->key, $tag, Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE );
		}
		return self::$iterators[ $tag ] = $proto;
	}

	/** Returns the function that iterators have for `Symbol.iterator`. */
	public static function iteratorIdentity(): Obj {
		return self::$iterators['%identity'] ??= self::prototype( 'Iterator' )->get( Sym::wellKnown( 'iterator' )->key );
	}

	public static function generator(): Obj {
		self::functionPrototype( 'GeneratorFunction' );
		return self::$generator;
	}

	/**
	 * Returns the prototype of generator functions or async functions.
	 *
	 * @param 'AsyncFunction'|'GeneratorFunction'|'AsyncGeneratorFunction' $kind
	 */
	public static function functionPrototype( string $kind ): Obj {
		if ( isset( self::$prototypes[ $kind ] ) ) {
			return self::$prototypes[ $kind ];
		}
		$tag         = Sym::wellKnown( 'toStringTag' )->key;
		$fixed       = Obj::NOT_ENUMERABLE | Obj::NOT_WRITABLE;
		$proto       = new Obj( array(), self::$function ??= self::function() );
		$fail        = FunctionProto::make( ... );
		$constructor = Func::constructor( FunctionProto::convert( ... ), $kind, 1, $fail );

		self::$prototypes[ $kind ] = $proto;
		$constructor->proto        = self::intrinsic( 'Function' );
		$constructor->define( 'prototype', $proto, $fixed | Obj::NOT_CONFIGURABLE );
		$proto->define( 'constructor', $constructor, $fixed );
		$proto->define( $tag, $kind, $fixed );
		if ( 'AsyncFunction' === $kind ) {
			return $proto;
		}
		$is_async  = 'AsyncGeneratorFunction' === $kind;
		$class     = $is_async ? AsyncGen::class : Gen::class;
		$generator = new Native( $class, $class::METHODS, proto: $is_async ? AsyncGen::iteratorPrototype() : self::prototype( 'Iterator' ), tag: $is_async ? 'AsyncGenerator' : 'Generator' );
		if ( ! $is_async ) {
			$generator->get( 'next' )->is_native_next = true;
			self::$generator                          = $generator;
		}
		$generator->define( 'constructor', $proto, $fixed );
		$proto->define( 'prototype', $generator, $fixed );
		return $proto;
	}

	// Global variables.

	public static function has( string $name ): bool {
		return array_key_exists( $name, self::$globals ) || ( ! isset( self::$deleted[ $name ] ) && self::isKnown( $name ) );
	}

	private static function isKnown( string $name ): bool {
		return isset( self::CLASSES[ $name ] ) || isset( self::NAMESPACES[ $name ] ) || array_key_exists( $name, self::CONSTANTS ) || isset( ErrorProto::TYPES[ $name ] )
			|| 'Intl' === $name || 'globalThis' === $name || Web::has( $name );
	}

	/** @return list<string> */
	public static function names(): array {
		return array_values(
			array_filter(
				array_unique( array( ...array_keys( self::CLASSES ), ...array_keys( self::NAMESPACES ), ...array_keys( self::CONSTANTS ), ...array_keys( ErrorProto::TYPES ), ...Web::names(), 'Intl', 'globalThis', ...array_keys( self::$globals ) ) ),
				self::has( ... )
			)
		);
	}

	public static function global( string $name ): mixed {
		if ( isset( self::$globals[ $name ] ) || array_key_exists( $name, self::$globals ) ) {
			return self::$globals[ $name ];
		}
		return self::$globals[ $name ] = array_key_exists( $name, self::CONSTANTS ) ? self::CONSTANTS[ $name ] : self::intrinsic( $name );
	}

	/** Reads a global variable that code does not declare. */
	public static function read( string $name ): mixed {
		return self::$globals[ $name ] ?? ( self::has( $name ) ? self::global( $name ) : Rt::fail( 'ReferenceError', "$name is not defined" ) );
	}

	public static function isConstant( string $name ): bool {
		return array_key_exists( $name, self::CONSTANTS );
	}

	public static function define( string $name, mixed $value ): void {
		self::$globals[ $name ] = $value;
	}

	public static function delete( string $name ): void {
		unset( self::$globals[ $name ] );
		self::$deleted[ $name ] = true;
	}

	/** Assigns to a global variable, which has to exist, because modules run in strict mode. */
	public static function assign( string $name, mixed $value ): mixed {
		if ( ! self::has( $name ) ) {
			Rt::fail( 'ReferenceError', "$name is not defined" );
		}
		if ( self::isConstant( $name ) ) {
			Rt::fail( 'TypeError', "Cannot assign to read only property '$name' of object" );
		}
		return self::$globals[ $name ] = $value;
	}
}
