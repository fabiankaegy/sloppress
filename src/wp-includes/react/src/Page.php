<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\{Reply, Request as FlightRequest, ServerReference};
use WordPress\React\JS\{DateObj, File, FormData, Interop, Intl, Loop, Obj, Promise, Rt};

/**
 * Connects apps to WordPress: their files, scripts and URLs, and the requests that the browser sends.
 *
 * The functions in `react.php` are the public interface.
 */
final class Page {
	private const SCRIPT = 'wp-react-server';

	/** What `runtime.js` sends. */
	private const FUNCTION_HEADER = 'HTTP_X_WP_REACT_FUNCTION';
	private const APP_HEADER      = 'HTTP_X_WP_REACT_APP';

	/** @var array<string, array> What is in the `index.php` of each app, and its `path`. */
	private static array $apps = array();

	/** @var ?array{0: mixed, 1: string, 2: string, 3: int} The result of a form that was sent without JavaScript. */
	private static ?array $form_state = null;

	/** Whether the browser sent a form without JavaScript, so that nothing can replace what comes first. */
	private static bool $has_no_scripts = false;

	/** Whether a server function wants its app to render again. */
	private static bool $refresh = false;

	/** @var ?array{0: ?Promise, 1: array} The result of a server function, and the app to render again. */
	private static ?array $response = null;

	/** Sets what does not depend on an app. */
	public static function init(): void {
		static $is_ready = false;
		if ( ! $is_ready ) {
			$is_ready = true;
			DateObj::setTimezone( wp_timezone() );
			Intl::setLocale( str_replace( '_', '-', determine_locale() ) );
			Modules::register( '@wordpress/i18n', Api\I18n::exports( ... ) );
		}
	}

	/**
	 * @param string $path The directory that `tools/slopfork/react/build.js` created.
	 * @return string The name of the app.
	 */
	public static function register( string $path ): string {
		$path = wp_normalize_path( (string) realpath( $path ) );
		$app  = require "$path/index.php";
		$name = $app['name'];
		$url  = dirname( (string) get_block_asset_url( "$path/index.php" ) );
		foreach ( $app['clients'] as $id => [ $prefix, $asset ] ) {
			Modules::register_client( $id, "$path/client.php", "$url/$asset", $prefix );
		}
		foreach ( $app['actions'] as $id ) {
			Modules::register_server( $id, "$path/server.php" );
		}
		if ( $app['style'] ) {
			$app['style_handle'] = 'react-' . str_replace( '/', '-', $name );
			wp_register_style( $app['style_handle'], "$url/{$app['style']}", array(), null );
			wp_style_add_data( $app['style_handle'], 'path', "$path/{$app['style']}" );
		}
		self::$apps[ $name ] = array( 'path' => $path ) + $app;
		return $name;
	}

	/** Creates the element for an app. */
	private static function element( string $name, array $props ): Element {
		self::init();
		$app = self::$apps[ $name ] ?? throw new \OutOfBoundsException( "The React app '$name' is not registered." );
		return new Element( Modules::load( "{$app['path']}/server.php" )->get( 'default' ), Interop::toJs( (object) $props )->props );
	}

	private static function options( string $prefix ): array {
		return array(
			'identifierPrefix' => $prefix,
			'formState'        => self::$form_state,
		);
	}

	private static function enqueue( string $name, bool $has_clients ): void {
		$app = self::$apps[ $name ];
		if ( isset( $app['style_handle'] ) ) {
			wp_enqueue_style( $app['style_handle'] );
		}
		if ( $has_clients ) {
			array_map( wp_enqueue_script( ... ), array( ...$app['scripts'], self::SCRIPT ) );
			if ( ! isset( $app['has_texts'] ) ) {
				self::$apps[ $name ]['has_texts'] = true;
				wp_add_inline_script( self::SCRIPT, Api\I18n::script( $app['texts'] ), 'before' );
			}
		}
	}

	/** Returns the HTML of an app, which can be anywhere in a page. */
	public static function render( string $name, array $props ): string {
		if ( self::$response ) {
			self::respond();
		}
		$prefix = wp_unique_id( 'r' ) . '-';
		$app    = App::render( self::element( $name, $props ), self::options( $prefix ) );
		self::enqueue( $name, null !== $app['rows'] );
		$html = self::protect( $app['html'] );
		if ( null === $app['rows'] ) {
			return $html;
		}
		return sprintf(
			'<div data-wp-react="%s">%s</div><script type="application/json">%s</script>',
			esc_attr( self::data( $name, $props, $prefix ) ),
			$html,
			// Shortcodes and `capital_P_dangit()` also change scripts.
			strtr(
				App::literal( $app['rows'] ),
				array(
					'['     => '\u005b',
					'Wordp' => 'Word\u0070',
				)
			)
		);
	}

	/** Sends an app that renders the whole document. */
	public static function stream( string $name, array $props ): void {
		if ( self::$response ) {
			self::respond();
		}
		$prefix = wp_unique_id( 'r' ) . '-';
		$node   = self::element( $name, $props );
		$data   = self::data( $name, $props, $prefix );
		self::enqueue( $name, true );
		remove_action( 'wp_footer', 'the_block_template_skip_link' ); // This is not a block template.
		$capture = static function ( \Closure $callback ): string {
			ob_start();
			$callback();
			return (string) ob_get_clean();
		};
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
			// Otherwise nginx waits for the end.
			header( 'X-Accel-Buffering: no' );
		}
		App::stream(
			$node,
			static function ( string $html ): void {
				echo $html;
				flush();
			},
			array(
				'wait'    => self::$has_no_scripts,
				'head'    => static fn (): string => $capture( wp_head( ... ) ),
				'scripts' => static function () use ( $name, $data, $capture ): string {
					// The browser runs these before the rest of the page arrives, and not after all of it.
					wp_scripts()->add_data( self::SCRIPT, 'strategy', false );
					return wp_get_inline_script_tag( 'window.__wpReactApp=' . $data ) . $capture( static fn (): array => wp_scripts()->do_items( array( ...self::$apps[ $name ]['scripts'], self::SCRIPT ) ) );
				},
				'footer'  => static fn (): string => $capture( wp_footer( ... ) ),
			) + self::options( $prefix )
		);
	}

	/**
	 * Returns what the browser needs to know about an app, as JSON.
	 *
	 * The token lets the browser ask for the same app again. It is signed, but everyone can read it.
	 */
	private static function data( string $name, array $props, string $prefix ): string {
		$data = array( 'prefix' => $prefix );
		$app  = wp_json_encode( array( $name, $props, $prefix, (int) get_the_ID() ), JSON_PRESERVE_ZERO_FRACTION );
		if ( $app && json_decode( $app, true )[1] === $props ) {
			$app           = base64_encode( $app );
			$data['token'] = $app . '.' . wp_hash( $app, 'react', 'sha256' );
		}
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );
	}

	/** @return array{0: string, 1: array, 2: string, 3: int} The name, the props, the prefix and the post. */
	private static function app_from_token( string $token ): array {
		[ $app, $hash ] = explode( '.', $token, 2 ) + array( '', '' );
		if ( ! hash_equals( wp_hash( $app, 'react', 'sha256' ), $hash ) ) {
			throw new \InvalidArgumentException( 'The app is not valid. The page might be from an older version of the site.' );
		}
		return json_decode( (string) base64_decode( $app, true ), true );
	}

	/**
	 * Keeps the text as it is when WordPress filters the content around the app.
	 *
	 * The browser compares the text with what the components render there. But `wptexturize()`,
	 * `convert_smilies()`, shortcodes and `capital_P_dangit()` would change it. They do not
	 * recognize characters that are written as numbers.
	 */
	public static function protect( string $html ): string {
		$raw    = '<(script|style)\b.*?</\1>(*SKIP)(*FAIL)';
		$tag    = '<[^>]*>(*SKIP)(*FAIL)';
		$number = static fn ( array $character ): string => '&#' . ord( $character[0] ) . ';';
		$html   = preg_replace( "~$raw|\\[~s", '&#91;', $html ) ?? $html;
		$html   = preg_replace_callback( "~$raw|$tag|\\.(?=\\.\\.)|-(?!\\w)|(?<!\\w)-|(?<=\\d)x(?=\\d)|\\((?=tm\\))|`|(?<=Word)p(?=ress)~s", $number, $html ) ?? $html;

		$smilies = $GLOBALS['wp_smiliessearch'] ?? null;
		if ( $smilies && get_option( 'use_smilies' ) ) {
			$protect = static fn ( array $text ): string => preg_replace_callback( $smilies, static fn ( array $smiley ): string => '&#' . ord( $smiley[0][0] ) . ';' . substr( $smiley[0], 1 ), $text[0] );
			$html    = preg_replace_callback( "~$raw|$tag|[^<]+~s", $protect, $html ) ?? $html;
		}
		return $html;
	}

	/** Asks for the app to render again after the current server function. */
	public static function refresh(): void {
		self::$refresh = true;
	}

	/**
	 * Runs the server function that a request is for.
	 *
	 * This is before WordPress queries the posts of the page, so that the page has what the function changed.
	 */
	public static function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$function = $_SERVER[ self::FUNCTION_HEADER ] ?? null;
		$token    = $_SERVER[ self::APP_HEADER ] ?? null;
		$is_form  = null === $function && null === $token;
		if ( $is_form && ! preg_grep( '/^\$ACTION_(ID|REF)_/', array_keys( $_POST ) ) ) {
			return;
		}
		$fail = static function ( string $message, int $status ) use ( $is_form ): never {
			if ( $is_form ) {
				wp_die( esc_html( $message ), '', array( 'response' => $status ) );
			}
			status_header( $status );
			header( 'Content-Type: text/plain; charset=utf-8' );
			exit( $message );
		};

		// Browsers do not let other sites change this. A nonce would not work in pages from a cache.
		if ( ! self::is_same_origin( $_SERVER['HTTP_ORIGIN'] ?? '' ) ) {
			$fail( 'Server functions can only be called from the same site.', 403 );
		}
		self::init();
		nocache_headers();
		try {
			if ( $is_form ) {
				$body   = new FormData( array( ...self::fields( wp_unslash( $_POST ) ), ...self::files() ) );
				$action = Reply::action( $body );
			} else {
				$app    = $token ? self::app_from_token( wp_unslash( $token ) ) : null;
				$action = $function ? Modules::server( wp_unslash( $function ) )->bind( Reply::decode( self::body() )->list ) : null;
			}
		} catch ( \OutOfBoundsException | \InvalidArgumentException $error ) {
			$fail( $error->getMessage(), 400 );
		}

		if ( $is_form ) {
			self::$has_no_scripts = true;
			self::$form_state     = Reply::form_state( self::wait( self::call( $action ) ), $body );
			if ( preg_grep( '/^location:/i', headers_list() ) ) {
				exit;
			}
			// The names of the fields could be query variables, such as `name`.
			$_REQUEST = array_diff_key( $_REQUEST, $_POST );
			$_POST    = array();
			return;
		}

		// `fetch()` would follow a redirect, and the page would stay.
		$redirect = static function ( string $location ): bool {
			header( 'X-WP-React-Redirect: ' . wp_sanitize_redirect( $location ) );
			return false;
		};
		add_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
		$result = $action ? self::call( $action ) : null;
		if ( $result ) {
			Loop::run( static fn (): bool => Promise::PENDING !== $result->state );
		}
		if ( $app && ( ! $action || self::$refresh ) ) {
			self::$response = array( $result, $app );
			if ( ! is_admin() ) {
				// Components can need what the page is about, and plugins can decide who sees it.
				add_action( 'template_redirect', self::respond( ... ), PHP_INT_MAX );
				return;
			}
		} else {
			self::$response = array( $result, null );
		}
		self::respond();
	}

	/** Sends the result of a server function, and what its app renders now. */
	private static function respond(): never {
		[ $result, $app ] = self::$response;
		self::$response   = null;
		$props            = array(
			'result'  => $result,
			'hasTree' => (bool) $app,
		);
		if ( $app ) {
			[ $name, $props_of_app, $prefix, $post ] = $app;
			if ( $post ) {
				$GLOBALS['post'] = get_post( $post );
				setup_postdata( $GLOBALS['post'] );
			}
			$props['tree'] = self::element( $name, $props_of_app );
		}
		status_header( 200 );
		header( 'Content-Type: text/x-component; charset=utf-8' );
		header( 'X-Accel-Buffering: no' );
		$request = new FlightRequest( new Obj( $props ), array( 'identifierPrefix' => $prefix ?? '' ) );
		$request->start();
		$request->flow(
			static function ( string $rows ): void {
				echo $rows;
				flush();
			}
		);
		Loop::run( $request->is_closed( ... ) );
		exit;
	}

	private static function call( ServerReference $action ): Promise {
		return Promise::async( static fn (): mixed => Promise::await( ( $action->call )( null ) ) );
	}

	private static function wait( Promise $promise ): mixed {
		if ( ! Loop::run( static fn (): bool => Promise::PENDING !== $promise->state ) ) {
			throw new \LogicException( 'The server function waits for a promise that can never settle.' );
		}
		return Promise::FULFILLED === $promise->state ? $promise->value : throw Rt::throwable( $promise->value );
	}

	private static function is_same_origin( string $origin ): bool {
		$host = static function ( string $url ): string {
			$parts = wp_parse_url( $url );
			return ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ":{$parts['port']}" : '' );
		};
		return '' !== $host( $origin ) && in_array( $host( $origin ), array( $_SERVER['HTTP_HOST'] ?? '', $host( home_url() ), $host( site_url() ) ), true );
	}

	/** Returns the arguments as `encodeReply()` made them. `pack()` in `runtime.js` is the opposite. */
	private static function body(): string|FormData {
		if ( ! str_starts_with( $_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data' ) ) {
			return (string) file_get_contents( 'php://input' );
		}
		$names = $_POST['names'] ?? null;
		$names = is_string( $names ) ? json_decode( wp_unslash( $names ) ) : null;
		if ( ! is_array( $names ) || array_filter( $names, is_string( ... ) ) !== $names ) {
			throw new \InvalidArgumentException( 'The arguments of the server function are larger than the server allows.' );
		}
		$values  = array_column( array( ...self::fields( wp_unslash( $_POST ) ), ...self::files() ), 1, 0 );
		$entries = array();
		foreach ( $names as $index => $name ) {
			if ( isset( $values[ "f$index" ] ) ) {
				$entries[] = array( $name, $values[ "f$index" ] );
			}
		}
		return new FormData( $entries );
	}

	/** @return list<array{0: string, 1: string}> */
	private static function fields( array $values, ?string $parent = null ): array {
		$fields = array();
		foreach ( $values as $key => $value ) {
			$name     = null === $parent ? (string) $key : $parent . ( array_is_list( $values ) ? '[]' : "[$key]" );
			$fields[] = is_array( $value ) ? self::fields( $value, $name ) : array( array( $name, $value ) );
		}
		return array_merge( ...$fields );
	}

	/** @return list<array{0: string, 1: File}> */
	private static function files(): array {
		$files = array();
		foreach ( $_FILES as $name => $file ) {
			$is_list = is_array( $file['error'] );
			foreach ( (array) $file['error'] as $index => $error ) {
				if ( UPLOAD_ERR_NO_FILE === $error ) {
					continue;
				}
				if ( UPLOAD_ERR_OK !== $error ) {
					throw new \InvalidArgumentException( 'The upload failed. The file might be larger than the server allows.' );
				}
				$value   = static fn ( string $key ): string => $is_list ? $file[ $key ][ $index ] : $file[ $key ];
				$files[] = array( $name . ( $is_list ? '[]' : '' ), new File( $value( 'tmp_name' ), $value( 'type' ), $value( 'name' ) ) );
			}
		}
		return $files;
	}
}
