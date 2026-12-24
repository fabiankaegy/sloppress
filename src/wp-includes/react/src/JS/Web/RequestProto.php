<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Arr, Nil, Obj, Rt};

use function in_array, preg_match;

/** `Request` */
final class RequestProto extends HasBody {
	public const LENGTH  = 1;
	public const TAG     = 'Request';
	public const METHODS = self::READERS + array( 'clone' => 0 );
	public const GETTERS = array( 'body', 'bodyUsed', 'cache', 'credentials', 'destination', 'duplex', 'headers', 'integrity', 'isHistoryNavigation', 'isReloadNavigation', 'keepalive', 'method', 'mode', 'redirect', 'referrer', 'referrerPolicy', 'signal', 'url' );

	/** The words that an option can be. */
	private const CHOICES = array(
		'cache'          => array( 'default', 'no-store', 'reload', 'no-cache', 'force-cache', 'only-if-cached' ),
		'credentials'    => array( 'omit', 'same-origin', 'include' ),
		'mode'           => array( 'navigate', 'same-origin', 'no-cors', 'cors' ),
		'redirect'       => array( 'follow', 'error', 'manual' ),
		'referrerPolicy' => array( '', 'no-referrer', 'no-referrer-when-downgrade', 'same-origin', 'origin', 'strict-origin', 'origin-when-cross-origin', 'strict-origin-when-cross-origin', 'unsafe-url' ),
	);

	public static function make( Obj $target, mixed ...$arguments ): Request {
		self::need( $arguments, 1 );
		return self::create( $arguments[0], self::options( $arguments[1] ?? null ), Rt::targetPrototype( $target, 'Request' ) );
	}

	public static function create( mixed $input, Obj $options, ?Obj $proto = null ): Request {
		$source = $input instanceof Request ? $input : null;
		if ( $source ) {
			$request           = new Request( $source->address, $proto );
			$request->method   = $source->method;
			$request->settings = $source->settings;
		} else {
			$address = Address::parse( Rt::str( $input ), Fetch::base() ) ?? Rt::fail( 'TypeError', 'Failed to parse URL from ' . Rt::str( $input ) );
			if ( '' !== $address->username || '' !== $address->password ) {
				Rt::fail( 'TypeError', 'The URL of a request cannot have a user. Use the header Authorization.' );
			}
			$request = new Request( $address, $proto );
		}

		if ( ! self::isMissing( $options->get( 'window' ) ) ) {
			Rt::fail( 'TypeError', "The option 'window' can only be null" );
		}
		foreach ( self::CHOICES as $name => $values ) {
			$request->settings[ $name ] = self::choice( $options, $name, $values, $request->settings[ $name ] );
		}
		self::choice( $options, 'priority', array( 'high', 'low', 'auto' ), 'auto' );
		self::choice( $options, 'duplex', array( 'half' ), 'half' );
		if ( 'navigate' === $request->settings['mode'] ) {
			Rt::fail( 'TypeError', 'Only browsers can navigate' );
		}
		if ( 'only-if-cached' === $request->settings['cache'] && 'same-origin' !== $request->settings['mode'] ) {
			Rt::fail( 'TypeError', "The cache 'only-if-cached' needs the mode 'same-origin'" );
		}
		$referrer = $options->get( 'referrer' );
		if ( null !== $referrer ) {
			$referrer                      = Rt::str( $referrer );
			$request->settings['referrer'] = '' === $referrer ? '' : ( Address::parse( $referrer, Fetch::base() ) ?? Rt::fail( 'TypeError', 'The referrer is not a URL' ) )->href();
		}
		if ( null !== $options->get( 'integrity' ) ) {
			$request->settings['integrity'] = Rt::str( $options->get( 'integrity' ) );
		}
		if ( null !== $options->get( 'keepalive' ) ) {
			$request->settings['keepalive'] = Rt::truthy( $options->get( 'keepalive' ) );
		}
		if ( null !== $options->get( 'method' ) ) {
			$request->method = self::toMethod( Rt::str( $options->get( 'method' ) ) );
		}

		$signal = self::isMissing( $options->get( 'signal' ) ) ? null : AbortSignalProto::option( $options );
		$signal = $signal || Nil::Null === $options->get( 'signal' ) ? $signal : $source?->signal;
		if ( $signal ) {
			$request->signal = AbortSignalProto::any( null, new Arr( array( $signal ) ) );
		}

		$headers = $options->get( 'headers' );
		if ( null !== $headers ) {
			$request->headers->fill( $headers );
		} elseif ( $source ) {
			$request->headers->entries = $source->headers->entries;
		}

		$content = $options->get( 'body' );
		$body    = self::isMissing( $content ) ? null : Body::from( $content );
		if ( ( $body || $source?->body ) && in_array( $request->method, array( 'GET', 'HEAD' ), true ) ) {
			Rt::fail( 'TypeError', "A request with the method $request->method cannot have a body" );
		}
		if ( $body ) {
			if ( $body->isStream() && null === $options->get( 'duplex' ) ) {
				Rt::fail( 'TypeError', "A body that is a stream needs the option duplex: 'half'" );
			}
			if ( null !== $body->type && null === $request->headers->find( 'content-type' ) ) {
				$request->headers->append( 'content-type', $body->type );
			}
		} elseif ( $source?->body ) {
			if ( $source->body->isUnusable() ) {
				Rt::fail( 'TypeError', 'Something already used the body of the request' );
			}
			$body = $source->body->take();
		}
		$request->body = $body;
		return $request;
	}

	private static function toMethod( string $method ): string {
		if ( ! preg_match( '/^[!#$%&\'*+\-.^_`|~\da-z]+$/iD', $method ) || in_array( strtoupper( $method ), array( 'CONNECT', 'TRACE', 'TRACK' ), true ) ) {
			Rt::fail( 'TypeError', "'$method' is not a method for requests" );
		}
		$upper = strtoupper( $method );
		return in_array( $upper, array( 'DELETE', 'GET', 'HEAD', 'OPTIONS', 'POST', 'PUT' ), true ) ? $upper : $method;
	}

	public static function clone( Request $self ): Request {
		$body                   = $self->body?->copy();
		$copy                   = new Request( $self->address );
		$copy->method           = $self->method;
		$copy->settings         = $self->settings;
		$copy->headers->entries = $self->headers->entries;
		$copy->signal           = AbortSignalProto::any( null, new Arr( array( $self->signal ) ) );
		$copy->body             = $body;
		return $copy;
	}

	public static function cache( Request $self ): string {
		return $self->settings['cache'];
	}

	public static function credentials( Request $self ): string {
		return $self->settings['credentials'];
	}

	public static function destination( Request $self ): string {
		return '';
	}

	public static function duplex( Request $self ): string {
		return 'half';
	}

	public static function integrity( Request $self ): string {
		return $self->settings['integrity'];
	}

	public static function isHistoryNavigation( Request $self ): bool {
		return false;
	}

	public static function isReloadNavigation( Request $self ): bool {
		return false;
	}

	public static function keepalive( Request $self ): bool {
		return $self->settings['keepalive'];
	}

	public static function method( Request $self ): string {
		return $self->method;
	}

	public static function mode( Request $self ): string {
		return $self->settings['mode'];
	}

	public static function redirect( Request $self ): string {
		return $self->settings['redirect'];
	}

	public static function referrer( Request $self ): string {
		return $self->settings['referrer'];
	}

	public static function referrerPolicy( Request $self ): string {
		return $self->settings['referrerPolicy'];
	}

	public static function signal( Request $self ): AbortSignal {
		return $self->signal;
	}

	public static function url( Request $self ): string {
		return $self->address->href();
	}
}
