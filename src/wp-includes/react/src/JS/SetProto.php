<?php

declare( strict_types = 1 );

namespace WordPress\React\JS;

/** `Set.prototype` */
final class SetProto {
	public const METHODS = array(
		'add'                 => 1,
		'clear'               => 0,
		'delete'              => 1,
		'difference'          => 1,
		'entries'             => 0,
		'forEach'             => 1,
		'has'                 => 1,
		'intersection'        => 1,
		'isDisjointFrom'      => 1,
		'isSubsetOf'          => 1,
		'isSupersetOf'        => 1,
		'keys'                => 0,
		'symmetricDifference' => 1,
		'union'               => 1,
		'values'              => 0,
	);

	public static function add( SetObj $self, mixed $value = null ): SetObj {
		$self->entries[ MapObj::hash( $value ) ] ??= array( $value );
		return $self;
	}

	public static function clear( SetObj $self ): void {
		$self->entries = array();
	}

	public static function delete( SetObj $self, mixed $value = null ): bool {
		$hash  = MapObj::hash( $value );
		$found = isset( $self->entries[ $hash ] );
		unset( $self->entries[ $hash ] );
		return $found;
	}

	public static function entries( SetObj $self ): Gen {
		return Gen::from(
			( static function () use ( $self ) {
				foreach ( $self->entries() as $value ) {
					yield new Arr( array( $value, $value ) );
				}
			} )()
		);
	}

	public static function forEach( SetObj $self, mixed $callback = null, mixed $this_arg = null ): void {
		foreach ( $self->entries() as $value ) {
			Rt::call( $callback, $this_arg, $value, $value, $self );
		}
	}

	public static function has( SetObj $self, mixed $value = null ): bool {
		return isset( $self->entries[ MapObj::hash( $value ) ] );
	}

	public static function keys( SetObj $self ): Gen {
		return self::values( $self );
	}

	public static function values( SetObj $self ): Gen {
		return Gen::from( $self->entries() );
	}

	private static function combine( array $entries ): SetObj {
		$set          = new SetObj();
		$set->entries = $entries;
		return $set;
	}

	/** @return array<int|string, array{0: mixed}> */
	private static function other( mixed $value ): array {
		return $value instanceof SetObj || $value instanceof MapObj ? $value->entries : Rt::fail( 'TypeError', 'The argument must be a Set' );
	}

	public static function union( SetObj $self, mixed $other = null ): SetObj {
		return self::combine( $self->entries + self::other( $other ) );
	}

	public static function intersection( SetObj $self, mixed $other = null ): SetObj {
		return self::combine( array_intersect_key( $self->entries, self::other( $other ) ) );
	}

	public static function difference( SetObj $self, mixed $other = null ): SetObj {
		return self::combine( array_diff_key( $self->entries, self::other( $other ) ) );
	}

	public static function symmetricDifference( SetObj $self, mixed $other = null ): SetObj {
		$other = self::other( $other );
		return self::combine( array_diff_key( $self->entries, $other ) + array_diff_key( $other, $self->entries ) );
	}

	public static function isSubsetOf( SetObj $self, mixed $other = null ): bool {
		return ! array_diff_key( $self->entries, self::other( $other ) );
	}

	public static function isSupersetOf( SetObj $self, mixed $other = null ): bool {
		return ! array_diff_key( self::other( $other ), $self->entries );
	}

	public static function isDisjointFrom( SetObj $self, mixed $other = null ): bool {
		return ! array_intersect_key( $self->entries, self::other( $other ) );
	}
}
