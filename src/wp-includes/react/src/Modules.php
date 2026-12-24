<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\ServerReference;
use WordPress\React\JS\{Err, Interop, JsThrow, Native, Obj, Promise};

/** The modules that compiled code can import, and the compiled modules themselves. */
final class Modules {
	/** @var array<string, Obj|\Closure> */
	private static array $modules = array();

	/** @var array<string, Obj> */
	private static array $files = array();

	/** @var array<string, array{0: string, 1: string, 2: string}> */
	private static array $clients = array();

	/** @var array<string, string> */
	private static array $servers = array();

	/**
	 * Makes a module available to `import`.
	 *
	 * @param string                     $name    The name, such as `@wordpress/i18n`.
	 * @param Obj|array|\Closure(): mixed $exports The exports by name, or a function that returns them.
	 */
	public static function register( string $name, Obj|array|\Closure $exports ): void {
		self::$modules[ $name ] = is_array( $exports ) ? Interop::toJs( $exports ) : $exports;
	}

	public static function get( string $name ): Obj {
		$module = self::$modules[ $name ] ?? self::builtin( $name ) ?? throw new JsThrow( Err::create( 'Error', "Cannot find module '$name'" ) );
		if ( $module instanceof \Closure ) {
			$module = Interop::toJs( $module() );
		}
		return self::$modules[ $name ] = $module;
	}

	private static function builtin( string $name ): ?Obj {
		$class = array(
			'react'                   => Api\React::class,
			'react-dom'               => Api\ReactDom::class,
			'react-dom/client'        => Api\ReactDomClient::class,
			'react/jsx-runtime'       => Api\JsxRuntime::class,
			'react/jsx-dev-runtime'   => Api\JsxRuntime::class,
			'wordpress'               => Api\WordPress::class,
			'@wordpress/react-server' => Api\ReactServer::class,
			Api\Interactivity::MODULE => Api\Interactivity::class,
		)[ $name ] ?? null;
		if ( ! $class ) {
			return null;
		}
		if ( Api\WordPress::class === $class ) {
			return new Api\WordPress();
		}
		$module = new Native( $class, $class::METHODS, $class::constants(), is_module: true );
		$module->define( 'default', $module, Obj::NOT_ENUMERABLE );
		return $module;
	}

	/**
	 * Makes a module with components for the browser available to server components.
	 *
	 * @param string $id   The name of the module in `client( $id, $export )`.
	 * @param string $file The compiled file, which renders its HTML.
	 * @param string $url  The module for the browser.
	 * @param string $prefix What the names of its exports in the compiled file start with.
	 */
	public static function register_client( string $id, string $file, string $url, string $prefix = '' ): void {
		self::$clients[ $id ] = array( $file, $url, $prefix );
	}

	/** Returns the URL of a module for the browser. */
	public static function client_url( string $id ): string {
		return self::$clients[ $id ][1] ?? throw new \LogicException( "The client module '$id' is not registered." );
	}

	/** Returns an export of a client module, to render its HTML. */
	public static function client( string $id, string $export ): mixed {
		if ( Api\Interactivity::MODULE === $id ) {
			return self::get( $id )->get( $export );
		}
		[ $file, , $prefix ] = self::$clients[ $id ];
		return self::load( $file )->get( $prefix . $export );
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

	/** Runs a compiled file once, and returns its exports. */
	public static function load( string $file ): Obj {
		return self::$files[ $file ] ??= require $file;
	}

	/** `import()` */
	public static function import( mixed $name ): Promise {
		return Promise::sync( static fn (): Obj => self::get( (string) $name ) );
	}
}
