<?php

declare( strict_types = 1 );

namespace WordPress\React\JS\Web;

use WordPress\React\JS\{TextDecoderProto, TextEncoderProto};

use function array_key_exists, array_slice, count, explode, implode, in_array, is_array, is_string, ord, preg_match, sprintf, str_contains, str_ends_with, str_replace, str_starts_with, strlen, substr, trim;

/** The parts of a URL, and the parser of https://url.spec.whatwg.org. Its states have the names from there. */
final class Address {
	private const PORTS = array(
		'file'  => null,
		'ftp'   => 21,
		'http'  => 80,
		'https' => 443,
		'ws'    => 80,
		'wss'   => 443,
	);

	// What has to be escaped in each part, apart from control characters and everything that is not ASCII.
	private const FRAGMENT  = ' "<>`';
	private const QUERY     = ' "#<>';
	private const PATH      = ' "#<>?^`{}';
	private const USER_INFO = ' "#<>?^`{}/:;=@[\\]|';

	private const FORBIDDEN_HOST = "\0\t\n\r #/:<>?@[\\]^|";

	public string $scheme    = '';
	public string $username  = '';
	public string $password  = '';
	public ?string $host     = null;
	public ?int $port        = null;
	public ?string $query    = null;
	public ?string $fragment = null;

	/** @var string|list<string> A string for URLs such as `mailto:`, which have no folders. */
	public string|array $path = array();

	/** Returns the parts of a URL, or `null` if it is wrong. */
	public static function parse( string $input, ?self $base = null ): ?self {
		$address = new self();
		return $address->read( trim( TextEncoderProto::utf8( $input ), "\0..\x20" ), $base ) ? $address : null;
	}

	public function isSpecial(): bool {
		return array_key_exists( $this->scheme, self::PORTS );
	}

	/** Changes one part. Mistakes change nothing, or only what is before them. */
	public function change( string $input, string $state ): void {
		$copy = clone $this;
		if ( $this->read( TextEncoderProto::utf8( $input ), null, $state ) ) {
			return;
		}
		foreach ( get_object_vars( $copy ) as $name => $value ) {
			$this->$name = $value;
		}
	}

	private static function escape( string $text, string $set ): string {
		return preg_replace_callback( '/[\x00-\x1F\x7F-\xFF' . preg_quote( $set, '/' ) . ']/', static fn ( array $match ): string => sprintf( '%%%02X', ord( $match[0] ) ), $text );
	}

	/** Returns a name or a password as it is in a URL. */
	public static function user( string $text ): string {
		return self::escape( TextEncoderProto::utf8( $text ), self::USER_INFO );
	}

	/**
	 * Reads text into the parts. Returns whether it is correct.
	 *
	 * @param string|null $only The state for one part. Without it, the text is a complete URL.
	 */
	private function read( string $input, ?self $base, ?string $only = null ): bool {
		$input  = str_replace( array( "\t", "\n", "\r" ), '', $input );
		$length = strlen( $input );
		$state  = $only ?? 'scheme start';
		$buffer = '';
		$at     = false;
		$inside = false;
		$secret = false;
		for ( $i = 0; $i <= $length; $i++ ) {
			$char  = $input[ $i ] ?? '';
			$slash = '/' === $char || ( '\\' === $char && $this->isSpecial() );
			switch ( $state ) {
				case 'scheme start':
					if ( ctype_alpha( $char ) ) {
						$buffer = strtolower( $char );
						$state  = 'scheme';
					} elseif ( $only ) {
						return false;
					} else {
						$state = 'no scheme';
						--$i;
					}
					break;

				case 'scheme':
					if ( '' !== $char && ( ctype_alnum( $char ) || str_contains( '+-.', $char ) ) ) {
						$buffer .= strtolower( $char );
					} elseif ( ':' === $char ) {
						if ( $only ) {
							$is_other = array_key_exists( $buffer, self::PORTS ) !== $this->isSpecial();
							if ( $is_other || ( 'file' === $buffer && ( '' !== $this->username || '' !== $this->password || null !== $this->port ) ) || ( 'file' === $this->scheme && ! $this->host ) ) {
								return true;
							}
							$this->scheme = $buffer;
							if ( ( self::PORTS[ $buffer ] ?? null ) === $this->port ) {
								$this->port = null;
							}
							return true;
						}
						$this->scheme = $buffer;
						$buffer       = '';
						if ( 'file' === $this->scheme ) {
							$state = 'file';
						} elseif ( $this->isSpecial() ) {
							$state = $base && $base->scheme === $this->scheme ? 'special relative or authority' : 'special authority slashes';
						} elseif ( '/' === ( $input[ $i + 1 ] ?? '' ) ) {
							$state = 'path or authority';
							++$i;
						} else {
							$this->path = '';
							$state      = 'opaque path';
						}
					} elseif ( $only ) {
						return false;
					} else {
						$buffer = '';
						$state  = 'no scheme';
						$i      = -1;
					}
					break;

				case 'no scheme':
					if ( ! $base || ( is_string( $base->path ) && '#' !== $char ) ) {
						return false;
					}
					if ( is_string( $base->path ) ) {
						$this->scheme   = $base->scheme;
						$this->path     = $base->path;
						$this->query    = $base->query;
						$this->fragment = '';
						$state          = 'fragment';
					} else {
						$state = 'file' === $base->scheme ? 'file' : 'relative';
						--$i;
					}
					break;

				case 'special relative or authority':
					if ( '/' === $char && '/' === ( $input[ $i + 1 ] ?? '' ) ) {
						$state = 'special authority ignore slashes';
						++$i;
					} else {
						$state = 'relative';
						--$i;
					}
					break;

				case 'path or authority':
					$state = '/' === $char ? 'authority' : 'path';
					$i    -= '/' === $char ? 0 : 1;
					break;

				case 'relative':
					$this->scheme = $base->scheme;
					if ( '/' === $char || ( '\\' === $char && $this->isSpecial() ) ) {
						$state = 'relative slash';
						break;
					}
					$this->copyAuthority( $base );
					$this->path  = $base->path;
					$this->query = $base->query;
					if ( '?' === $char ) {
						$this->query = '';
						$state       = 'query';
					} elseif ( '#' === $char ) {
						$this->fragment = '';
						$state          = 'fragment';
					} elseif ( '' !== $char ) {
						$this->query = null;
						$this->shorten();
						$state = 'path';
						--$i;
					}
					break;

				case 'relative slash':
					if ( $this->isSpecial() && $slash ) {
						$state = 'special authority ignore slashes';
					} elseif ( '/' === $char ) {
						$state = 'authority';
					} else {
						$this->copyAuthority( $base );
						$state = 'path';
						--$i;
					}
					break;

				case 'special authority slashes':
					$state = 'special authority ignore slashes';
					if ( '/' === $char && '/' === ( $input[ $i + 1 ] ?? '' ) ) {
						++$i;
					} else {
						--$i;
					}
					break;

				case 'special authority ignore slashes':
					if ( '/' !== $char && '\\' !== $char ) {
						$state = 'authority';
						--$i;
					}
					break;

				case 'authority':
					if ( '@' === $char ) {
						$buffer = ( $at ? '%40' : '' ) . $buffer;
						$at     = true;
						foreach ( str_split( $buffer ) as $part ) {
							if ( ':' === $part && ! $secret ) {
								$secret = true;
							} elseif ( $secret ) {
								$this->password .= self::escape( $part, self::USER_INFO );
							} else {
								$this->username .= self::escape( $part, self::USER_INFO );
							}
						}
						$buffer = '';
					} elseif ( '' === $char || $slash || '?' === $char || '#' === $char ) {
						if ( $at && '' === $buffer ) {
							return false;
						}
						$i     -= strlen( $buffer ) + 1;
						$buffer = '';
						$state  = 'host';
					} else {
						$buffer .= $char;
					}
					break;

				case 'host':
				case 'hostname':
					if ( $only && 'file' === $this->scheme ) {
						$state = 'file host';
						--$i;
					} elseif ( ':' === $char && ! $inside ) {
						if ( '' === $buffer || 'hostname' === $only ) {
							return false;
						}
						$host = $this->parseHost( $buffer );
						if ( null === $host ) {
							return false;
						}
						$this->host = $host;
						$buffer     = '';
						$state      = 'port';
					} elseif ( '' === $char || $slash || '?' === $char || '#' === $char ) {
						--$i;
						if ( '' === $buffer && ( $this->isSpecial() || ( $only && ( '' !== $this->username || '' !== $this->password || null !== $this->port ) ) ) ) {
							return false;
						}
						$host = $this->parseHost( $buffer );
						if ( null === $host ) {
							return false;
						}
						$this->host = $host;
						$buffer     = '';
						$state      = 'path start';
						if ( $only ) {
							return true;
						}
					} else {
						$inside  = '[' === $char || ( $inside && ']' !== $char );
						$buffer .= $char;
					}
					break;

				case 'port':
					if ( ctype_digit( $char ) ) {
						$buffer .= $char;
					} elseif ( '' === $char || $slash || '?' === $char || '#' === $char || $only ) {
						if ( '' !== $buffer ) {
							$port = ltrim( $buffer, '0' );
							if ( strlen( $port ) > 5 || (int) $port > 65535 ) {
								// The host is correct then.
								return null !== $only && 'port' !== $only;
							}
							$this->port = ( self::PORTS[ $this->scheme ] ?? null ) === (int) $port ? null : (int) $port;
							$buffer     = '';
							if ( $only ) {
								return true;
							}
						}
						if ( $only ) {
							return 'port' !== $only;
						}
						$state = 'path start';
						--$i;
					} else {
						return false;
					}
					break;

				case 'file':
					$this->scheme = 'file';
					$this->host   = '';
					if ( '/' === $char || '\\' === $char ) {
						$state = 'file slash';
					} elseif ( $base && 'file' === $base->scheme ) {
						$this->host  = $base->host;
						$this->path  = $base->path;
						$this->query = $base->query;
						if ( '?' === $char ) {
							$this->query = '';
							$state       = 'query';
						} elseif ( '#' === $char ) {
							$this->fragment = '';
							$state          = 'fragment';
						} elseif ( '' !== $char ) {
							$this->query = null;
							if ( self::startsWithDrive( substr( $input, $i ) ) ) {
								$this->path = array();
							} else {
								$this->shorten();
							}
							$state = 'path';
							--$i;
						}
					} else {
						$state = 'path';
						--$i;
					}
					break;

				case 'file slash':
					if ( '/' === $char || '\\' === $char ) {
						$state = 'file host';
						break;
					}
					if ( $base && 'file' === $base->scheme ) {
						$this->host = $base->host;
						if ( ! self::startsWithDrive( substr( $input, $i ) ) && preg_match( '/^[a-z]:$/iD', $base->path[0] ?? '' ) ) {
							$this->path[] = $base->path[0];
						}
					}
					$state = 'path';
					--$i;
					break;

				case 'file host':
					if ( '' === $char || str_contains( '/\\?#', $char ) ) {
						--$i;
						if ( ! $only && preg_match( '/^[a-z][:|]$/iD', $buffer ) ) {
							$state = 'path';
						} elseif ( '' === $buffer ) {
							$this->host = '';
							if ( $only ) {
								return true;
							}
							$state = 'path start';
						} else {
							$host = $this->parseHost( $buffer );
							if ( null === $host ) {
								return false;
							}
							$this->host = 'localhost' === $host ? '' : $host;
							if ( $only ) {
								return true;
							}
							$buffer = '';
							$state  = 'path start';
						}
					} else {
						$buffer .= $char;
					}
					break;

				case 'path start':
					if ( $this->isSpecial() ) {
						$state = 'path';
						$i    -= $slash ? 0 : 1;
					} elseif ( ! $only && '?' === $char ) {
						$this->query = '';
						$state       = 'query';
					} elseif ( ! $only && '#' === $char ) {
						$this->fragment = '';
						$state          = 'fragment';
					} elseif ( '' !== $char ) {
						$state = 'path';
						$i    -= '/' === $char ? 0 : 1;
					} elseif ( $only && null === $this->host ) {
						$this->path[] = '';
					}
					break;

				case 'path':
					if ( '' === $char || $slash || ( ! $only && ( '?' === $char || '#' === $char ) ) ) {
						$plain = str_ireplace( '%2e', '.', $buffer );
						if ( '..' === $plain ) {
							$this->shorten();
							if ( ! $slash ) {
								$this->path[] = '';
							}
						} elseif ( '.' === $plain ) {
							if ( ! $slash ) {
								$this->path[] = '';
							}
						} else {
							if ( 'file' === $this->scheme && ! $this->path && preg_match( '/^[a-z][:|]$/iD', $buffer ) ) {
								$buffer[1] = ':';
							}
							$this->path[] = $buffer;
						}
						$buffer = '';
						if ( '?' === $char ) {
							$this->query = '';
							$state       = 'query';
						} elseif ( '#' === $char ) {
							$this->fragment = '';
							$state          = 'fragment';
						}
					} else {
						$buffer .= self::escape( $char, self::PATH );
					}
					break;

				case 'opaque path':
					$rest       = substr( $input, $i );
					$size       = strcspn( $rest, '?#' );
					$path       = substr( $rest, 0, $size );
					$is_end     = $size === strlen( $rest );
					$this->path = self::escape( $path, '' );
					if ( ! $is_end && str_ends_with( $path, ' ' ) ) {
						$this->path = substr( $this->path, 0, -1 ) . '%20';
					}
					$i += $size;
					if ( ! $is_end ) {
						if ( '?' === $rest[ $size ] ) {
							$this->query = '';
							$state       = 'query';
						} else {
							$this->fragment = '';
							$state          = 'fragment';
						}
					}
					break;

				case 'query':
					$rest        = substr( $input, $i );
					$size        = $only ? strlen( $rest ) : strcspn( $rest, '#' );
					$this->query = self::escape( substr( $rest, 0, $size ), $this->isSpecial() ? self::QUERY . "'" : self::QUERY );
					$i          += $size;
					if ( $size < strlen( $rest ) ) {
						$this->fragment = '';
						$state          = 'fragment';
					}
					break;

				case 'fragment':
					$this->fragment = self::escape( substr( $input, $i ), self::FRAGMENT );
					return true;
			}
		}
		return true;
	}

	private function copyAuthority( self $base ): void {
		$this->username = $base->username;
		$this->password = $base->password;
		$this->host     = $base->host;
		$this->port     = $base->port;
	}

	/** Removes the last part of the path, but not the drive of Windows. */
	private function shorten(): void {
		if ( 'file' !== $this->scheme || 1 !== count( $this->path ) || ! preg_match( '/^[a-z]:$/iD', $this->path[0] ) ) {
			array_pop( $this->path );
		}
	}

	private static function startsWithDrive( string $text ): bool {
		return 1 === preg_match( '~^[a-z][:|](?:$|[/\\\\?#])~iD', $text );
	}

	// Hosts.

	private function parseHost( string $input ): ?string {
		if ( str_starts_with( $input, '[' ) ) {
			$address = str_ends_with( $input, ']' ) ? substr( $input, 1, -1 ) : '';
			$bytes   = filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $address ) : false;
			return $bytes ? '[' . self::ipv6( $bytes ) . ']' : null;
		}
		if ( ! $this->isSpecial() ) {
			return strcspn( $input, self::FORBIDDEN_HOST ) === strlen( $input ) ? self::escape( $input, '' ) : null;
		}
		$domain = self::ascii( TextDecoderProto::scrub( rawurldecode( $input ) ) );
		if ( null === $domain || '' === $domain || preg_match( '/[\x00-\x20%\x7F]/', $domain ) || strcspn( $domain, self::FORBIDDEN_HOST ) !== strlen( $domain ) ) {
			return null;
		}
		return preg_match( '/(?:^|\.)(?:\d+|0x[\da-f]*)\.?$/iD', $domain ) ? self::ipv4( $domain ) : $domain;
	}

	/** Converts a domain with any characters to the letters that domains can have. */
	private static function ascii( string $domain ): ?string {
		if ( ! preg_match( '/[^\x00-\x7F]/', $domain ) ) {
			return strtolower( $domain );
		}
		if ( ! function_exists( 'idn_to_ascii' ) ) {
			return null;
		}
		idn_to_ascii( $domain, IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46, $info );
		// Only registrars check the length and the places of hyphens.
		$ignored = IDNA_ERROR_EMPTY_LABEL | IDNA_ERROR_LABEL_TOO_LONG | IDNA_ERROR_DOMAIN_NAME_TOO_LONG | IDNA_ERROR_LEADING_HYPHEN | IDNA_ERROR_TRAILING_HYPHEN | IDNA_ERROR_HYPHEN_3_4;
		return $info && ! ( $info['errors'] & ~$ignored ) ? $info['result'] : null;
	}

	private static function ipv4( string $domain ): ?string {
		$parts   = explode( '.', str_ends_with( $domain, '.' ) ? substr( $domain, 0, -1 ) : $domain );
		$numbers = array();
		foreach ( $parts as $part ) {
			if ( count( $parts ) > 4 || ! preg_match( '/^(?:0x([\da-f]*)|0([0-7]*)|([1-9]\d*))$/iD', $part, $match, PREG_UNMATCHED_AS_NULL ) ) {
				return null;
			}
			// Too many digits become a number that is too large.
			$numbers[] = null !== $match[1] ? hexdec( $match[1] ) : ( null !== $match[2] ? octdec( $match[2] ) : (float) $match[3] );
		}
		$last  = array_pop( $numbers );
		$value = 0;
		foreach ( $numbers as $index => $number ) {
			if ( $number > 255 ) {
				return null;
			}
			$value += (int) $number * 256 ** ( 3 - $index );
		}
		return $last >= 256 ** ( 4 - count( $numbers ) ) ? null : long2ip( $value + (int) $last );
	}

	private static function ipv6( string $bytes ): string {
		$pieces = array_map( dechex( ... ), array_values( unpack( 'n8', $bytes ) ) );
		$best   = array( 0, 1 );
		for ( $start = 0; $start < 8; $start++ ) {
			$size = 0;
			while ( '0' === ( $pieces[ $start + $size ] ?? '' ) ) {
				++$size;
			}
			$best = $size > $best[1] ? array( $start, $size ) : $best;
		}
		return $best[1] > 1
			? implode( ':', array_slice( $pieces, 0, $best[0] ) ) . '::' . implode( ':', array_slice( $pieces, $best[0] + $best[1] ) )
			: implode( ':', $pieces );
	}

	// Text.

	public function hostAndPort(): string {
		return $this->host . ( null === $this->port ? '' : ":$this->port" );
	}

	public function pathname(): string {
		return is_string( $this->path ) ? $this->path : implode( '', array_map( static fn ( string $part ): string => "/$part", $this->path ) );
	}

	public function origin(): string {
		if ( 'blob' === $this->scheme ) {
			$inner = is_string( $this->path ) ? self::parse( $this->path ) : null;
			return $inner && in_array( $inner->scheme, array( 'http', 'https' ), true ) ? $inner->origin() : 'null';
		}
		return $this->isSpecial() && 'file' !== $this->scheme ? "$this->scheme://" . $this->hostAndPort() : 'null';
	}

	public function href( bool $with_fragment = true ): string {
		$user = '' === $this->username && '' === $this->password ? '' : $this->username . ( '' === $this->password ? '' : ":$this->password" ) . '@';
		return "$this->scheme:"
			// Without a host, a path that starts with two slashes would look like one.
			. ( null === $this->host ? ( is_array( $this->path ) && count( $this->path ) > 1 && '' === $this->path[0] ? '/.' : '' ) : '//' . $user . $this->hostAndPort() )
			. $this->pathname()
			. ( null === $this->query ? '' : "?$this->query" )
			. ( null === $this->fragment || ! $with_fragment ? '' : "#$this->fragment" );
	}
}
