<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{Json, Nil, Obj, Rt, TextEncoderProto};

use function in_array, preg_match;

/** `Response` */
final class ResponseProto extends HasBody {
	public const TAG            = 'Response';
	public const METHODS        = self::READERS + array( 'clone' => 0 );
	public const GETTERS        = array( 'body', 'bodyUsed', 'headers', 'ok', 'redirected', 'status', 'statusText', 'type', 'url' );
	public const STATIC_METHODS = array(
		'error'    => 0,
		'json'     => 1,
		'redirect' => 1,
	);

	/** Responses with these numbers have no body. */
	private const EMPTY = array( 101, 103, 204, 205, 304 );

	public static function make( Obj $target, mixed $body = null, mixed $options = null ): Response {
		$content = self::isMissing( $body ) ? null : Body::from( $body );
		return self::create( $content, self::options( $options ), Rt::targetPrototype( $target, 'Response' ) );
	}

	private static function create( ?Body $body, Obj $options, ?Obj $proto = null ): Response {
		$status = $options->get( 'status' );
		$status = null === $status ? 200 : Rt::int( $status );
		$reason = $options->get( 'statusText' );
		$reason = null === $reason ? '' : Rt::str( $reason );
		if ( $status < 200 || $status > 599 ) {
			Rt::fail( 'RangeError', 'The status has to be a number from 200 to 599' );
		}
		if ( ! preg_match( '/^[\t\x20-\x7E\x{80}-\x{FF}]*$/uD', $reason ) ) {
			Rt::fail( 'TypeError', 'The statusText has a character that is not possible there' );
		}
		$response = new Response( $status, $reason, $proto );
		$headers  = $options->get( 'headers' );
		if ( null !== $headers ) {
			$response->headers->fill( $headers );
		}
		if ( $body ) {
			if ( in_array( $status, self::EMPTY, true ) ) {
				Rt::fail( 'TypeError', "A response with the status $status cannot have a body" );
			}
			$response->body = $body;
			if ( null !== $body->type && null === $response->headers->find( 'content-type' ) ) {
				$response->headers->append( 'content-type', $body->type );
			}
		}
		return $response;
	}

	public static function error(): Response {
		$response                    = new Response( 0 );
		$response->type              = 'error';
		$response->headers->is_fixed = true;
		return $response;
	}

	public static function staticJson( mixed $self, mixed ...$arguments ): Response {
		self::need( $arguments, 1 );
		$text = Json::stringify( null, $arguments[0] ) ?? Rt::fail( 'TypeError', 'The value has no JSON' );
		return self::create( new Body( TextEncoderProto::utf8( $text ), 'application/json' ), self::options( $arguments[1] ?? null ) );
	}

	public static function redirect( mixed $self, mixed ...$arguments ): Response {
		self::need( $arguments, 1 );
		$address = Address::parse( Rt::str( $arguments[0] ), Fetch::base() ) ?? Rt::fail( 'TypeError', 'Invalid URL' );
		$status  = isset( $arguments[1] ) ? Rt::int( $arguments[1] ) : 302;
		if ( ! in_array( $status, Fetch::REDIRECTS, true ) ) {
			Rt::fail( 'RangeError', "The status $status is not a redirect" );
		}
		$response = new Response( $status );
		$response->headers->append( 'location', $address->href() );
		$response->headers->is_fixed = true;
		return $response;
	}

	public static function clone( Response $self ): Response {
		$copy                    = new Response( $self->status, $self->reason );
		$copy->body              = $self->body?->copy();
		$copy->type              = $self->type;
		$copy->url               = $self->url;
		$copy->is_redirected     = $self->is_redirected;
		$copy->headers->entries  = $self->headers->entries;
		$copy->headers->is_fixed = $self->headers->is_fixed;
		return $copy;
	}

	public static function ok( Response $self ): bool {
		return $self->status >= 200 && $self->status < 300;
	}

	public static function redirected( Response $self ): bool {
		return $self->is_redirected;
	}

	public static function status( Response $self ): int {
		return $self->status;
	}

	public static function statusText( Response $self ): string {
		return $self->reason;
	}

	public static function type( Response $self ): string {
		return $self->type;
	}

	public static function url( Response $self ): string {
		return $self->url;
	}
}
