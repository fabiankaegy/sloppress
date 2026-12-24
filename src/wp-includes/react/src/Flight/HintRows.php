<?php

declare( strict_types = 1 );

namespace WordPress\React\Flight;

use WordPress\React\Hints;
use WordPress\React\JS\Json;

use function count, is_string;

/** Sends hints to the browser as rows, each one only once. */
final class HintRows implements Hints {
	/** @var array<string, true> */
	private array $sent = array();

	/** @param \Closure(string): void $emit */
	public function __construct( private readonly \Closure $emit ) {}

	/** @param array<string, ?string> $options */
	private function send( string $key, string $code, array $values, array $options = array() ): void {
		if ( isset( $this->sent[ $key ] ) ) {
			return;
		}
		$this->sent[ $key ] = true;

		$options = array_filter( $options, static fn ( ?string $value ): bool => null !== $value );
		if ( $options ) {
			$values[] = $options;
		}
		( $this->emit )( ":H$code" . Json::encode( 1 === count( $values ) ? $values[0] : $values ) . "\n" );
	}

	public function connect( string $rel, string $href, ?string $cross_origin = null ): void {
		if ( 'dns-prefetch' === $rel ) {
			if ( '' !== $href ) {
				$this->send( "D|$href", 'D', array( $href ) );
			}
			return;
		}
		$this->send( 'C|' . ( $cross_origin ?? 'null' ) . "|$href", 'C', null === $cross_origin ? array( $href ) : array( $href, $cross_origin ) );
	}

	public function preload( string $href, string $as, array $options ): void {
		$file = $href;
		if ( 'image' === $as ) {
			$srcset = $options['imageSrcSet'] ?? '';
			$file   = '' === $srcset ? "[][]$href" : "[$srcset]" . ( isset( $options['imageSizes'] ) ? "[{$options['imageSizes']}]" : '' );
		}
		$this->send( "L[$as]$file", 'L', array( $href, $as ), $options );
	}

	public function preload_module( string $href, array $options ): void {
		$this->send( "m|$href", 'm', array( $href ), $options );
	}

	public function preinit_style( string $href, ?string $precedence, array $options ): void {
		$has_options = (bool) array_filter( $options, is_string( ... ) );
		$this->send( "S|$href", 'S', null === $precedence && ! $has_options ? array( $href ) : array( $href, $precedence ?? 0 ), $options );
	}

	public function preinit_script( string $src, array $options, bool $is_module = false ): void {
		$code = $is_module ? 'M' : 'X';
		$this->send( "$code|$src", $code, array( $src ), $options );
	}
}
