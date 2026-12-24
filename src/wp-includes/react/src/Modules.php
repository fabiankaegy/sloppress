<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\ServerReference;
use WordPress\React\JS\{Err, Interop, JsThrow, Loop, Native, Obj, Promise, Rt};

use function strstr;

/** The modules that compiled code can import, and the compiled modules themselves. */
final class Modules {
	/** @var array<string, Obj> */
	private static array $modules = array();

	/** @var array<string, Obj|\Closure|\Throwable> The exports of the files that ran, a function that returns them, or why one failed. */
	private static array $files = array();

	/** @var array<string, array{0: string, 1: list<string>}> */
	private static array $clients = array();

	/** @var array<string, string> */
	private static array $servers = array();

	public static function get( string $name ): Obj {
		return self::$modules[ $name ] ??= self::builtin( $name ) ?? throw new JsThrow( Err::create( 'Error', "Cannot find module '$name'" ) );
	}

	private static function builtin( string $name ): ?Obj {
		if ( '@wordpress/i18n' === $name ) {
			return Interop::toJs( Api\I18n::exports() );
		}
		$class = array(
			'react'                    => Api\React::class,
			'react-dom'                => Api\ReactDom::class,
			'react-dom/client'         => Api\ReactDomClient::class,
			'react-dom/server'         => Api\ReactDomServer::class,
			'react/compiler-runtime'   => Api\CompilerRuntime::class,
			'react/jsx-runtime'        => Api\JsxRuntime::class,
			'react/jsx-dev-runtime'    => Api\JsxRuntime::class,
			'wordpress'                => Api\WordPress::class,
			'@wordpress/date'          => Api\Date::class,
			'@wordpress/html-entities' => Api\HtmlEntities::class,
			'@wordpress/react-server'  => Api\ReactServer::class,
			Api\Interactivity::MODULE  => Api\Interactivity::class,
			'wordpress:clsx'           => Api\Clsx::class,
			'wordpress:codec'          => JS\Web\Codec::class,
		)[ $name ] ?? null;
		if ( ! $class ) {
			return null;
		}
		if ( Api\WordPress::class === $class ) {
			return new Api\WordPress();
		}
		$module = new Native( $class, $class::METHODS, method_exists( $class, 'constants' ) ? $class::constants() : array(), is_module: true );
		$module->define( 'default', $module, Obj::NOT_ENUMERABLE );
		return $module;
	}

	/**
	 * Makes a module with components for the browser available to server components.
	 *
	 * @param string       $id   The name of the module in `client( $id, $export )`.
	 * @param string       $file The compiled file, which renders its HTML.
	 * @param list<string> $urls The module for the browser, and then those that it imports. None if `runtime.js` has it.
	 */
	public static function register_client( string $id, string $file, array $urls ): void {
		self::$clients[ $id ] = array( $file, $urls );
	}

	/** @return list<string> The URLs of a module for the browser, and of those that it imports. */
	public static function client_urls( string $id ): array {
		return self::$clients[ $id ][1] ?? throw new \LogicException( "The client module '$id' is not registered." );
	}

	/** Returns an export of a client module, to render its HTML. */
	public static function client( string $id, string $export ): mixed {
		if ( Api\Interactivity::MODULE === $id ) {
			return self::get( $id )->get( $export );
		}
		return self::load( self::$clients[ $id ][0] )->get( $export );
	}

	/**
	 * Lets the browser call the server functions of a module.
	 *
	 * @param string $id   The module, which is the part of the id of a function before `#`.
	 * @param string $file The compiled file. It creates its functions with `server()`.
	 */
	public static function register_server( string $id, string $file ): void {
		self::$servers[ $id ] = $file;
	}

	/** Returns a function that the browser wants to call. */
	public static function server( string $id ): ServerReference {
		$reference = ServerReference::find( $id );
		$module    = strstr( $id, '#', true );
		if ( ! $reference && isset( self::$servers[ $module ] ) ) {
			self::load( self::$servers[ $module ] );
			$reference = ServerReference::find( $id );
		}
		return $reference ?? throw new \OutOfBoundsException( 'The server function does not exist. The page might be from an older version of the site.' );
	}

	/** Runs a compiled file once. */
	public static function run( string $file ): void {
		if ( ! isset( self::$files[ $file ] ) ) {
			self::$files[ $file ] = new Obj(); // Two files can import each other.
			try {
				self::$files[ $file ] = require $file;
			} catch ( \Throwable $error ) {
				// PHP cannot run a file with a class twice.
				self::$files[ $file ] = $error;
			}
		}
		if ( self::$files[ $file ] instanceof \Throwable ) {
			throw self::$files[ $file ];
		}
	}

	/** Runs a compiled file once, and returns its exports. */
	public static function load( string $file ): Obj {
		self::run( $file );
		if ( self::$files[ $file ] instanceof \Closure ) {
			self::$files[ $file ] = self::$files[ $file ]();
		}
		return self::$files[ $file ];
	}

	/** `import()` of a module, or of a compiled file. */
	public static function import( mixed $name ): Promise {
		$promise = new Promise();
		// The code after `import()` always runs first.
		Loop::enqueue(
			static function () use ( $name, $promise ): void {
				try {
					$promise->resolve( $name instanceof \Closure ? $name() : self::get( (string) $name ) );
				} catch ( \Throwable $error ) {
					$promise->reject( Rt::caught( $error ) );
				}
			}
		);
		return $promise;
	}
}
