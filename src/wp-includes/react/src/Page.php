<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\{Reply, Request as FlightRequest, ServerReference};
use WordPress\React\JS\{DateObj, File, FormData, Interop, Intl, Loop, Obj, Promise, Realm, Rt};
use WordPress\React\Server\Hooks;

use function array_slice, count, implode, in_array, is_array, is_string, ord, preg_replace, sprintf, str_replace, str_starts_with, strlen, strtr, substr, trim;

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

	/** An admin screen that already shows the page sends this, because it only needs the data of the next one. */
	private const ROWS_HEADER = 'HTTP_X_WP_REACT_ROWS';

	/** The version of what `tools/slopfork/react/build.js` writes. Change it there, too. */
	private const FORMAT = 2;

	/** @var array<string, array> What is in the `index.php` of each app, and its `path`. */
	private static array $apps = array();

	/** @var ?array{0: mixed, 1: string, 2: string, 3: int} The result of a form that was sent without JavaScript. */
	private static ?array $form_state = null;

	/** Whether the browser sent a form without JavaScript, so that nothing can replace what comes first. */
	private static bool $has_no_scripts = false;

	/** @var array<string, int> How many trees there are, by the name of the app or block. */
	private static array $counts = array();

	/** Whether a server function wants its app to render again. */
	private static bool $refresh = false;

	/** @var ?array{0: ?Promise, 1: ?array} The result of a server function, and what to render again. */
	private static ?array $response = null;

	/** Whether an app renders the whole document. */
	private static bool $is_document = false;

	private static bool $has_events_script = false;

	/** Whether this is the response to a server function, which has no scripts. */
	private static bool $is_response = false;

	/** @var array<string, array{rows: string|array{0: string}, token?: string}> What the browser needs to start apps, by their prefix. */
	private static array $islands = array();

	/** @var array<string, string> What the browser shows if one of them fails, by their names. */
	private static array $notes = array();

	/** @var array<string, true> The scripts that the components on the page need. */
	private static array $scripts = array( self::SCRIPT => true );

	/** @var array<string, true> The client modules whose texts are on the page. */
	private static array $translated = array();

	/** @var array<string, bool> Tags for `<head>`, and whether they still have to be printed. */
	private static array $head = array();

	/** Sets the time zone and the language, which can change during a request, for example with `switch_to_locale()`. */
	public static function init(): void {
		DateObj::setTimezone( wp_timezone() );
		// The build makes components in the browser use the same one, see `page-language.js`.
		Intl::setLocale( get_bloginfo( 'language' ) );
	}

	/**
	 * @param string $path The directory that `tools/slopfork/react/build.js` created.
	 * @return string|false The name of the app, or false if it has to be built again.
	 */
	public static function register( string $path ): string|false {
		$path = wp_normalize_path( (string) realpath( $path ) );
		$app  = require "$path/index.php";
		if ( isset( $app['watch'] ) ) {
			$app = self::watch( $path, $app );
		}
		if ( self::FORMAT !== ( $app['format'] ?? null ) ) {
			/* translators: %s: Path of a directory. */
			_doing_it_wrong( 'wp_register_react_app', sprintf( __( 'Another version of WordPress built the React app in %s. Build it again.' ), '<code>' . esc_html( $path ) . '</code>' ), '7.3.0' );
			return false;
		}
		$name = $app['name'];
		$url  = dirname( (string) get_block_asset_url( "$path/index.php" ) );
		foreach ( $app['clients'] as $id => $client ) {
			Modules::register_client( $id, "$path/{$client['file']}", array_map( static fn ( string $asset ): string => "$url/$asset", $client['assets'] ) );
		}
		foreach ( $app['actions'] as $id ) {
			Modules::register_server( $id, "$path/server.php" );
		}
		if ( $app['style'] ) {
			$app['style_handle'] = 'react-' . str_replace( '/', '-', $name );
			wp_register_style( $app['style_handle'], "$url/{$app['style']}", array(), null );
			wp_style_add_data( $app['style_handle'], 'rtl', 'replace' );
			if ( ! empty( $app['hashes'] ) ) {
				wp_style_add_data( $app['style_handle'], 'hash', implode( ' ', $app['hashes'] ) );
			}
			wp_style_add_data( $app['style_handle'], 'path', "$path/" . ( is_rtl() ? str_replace( '.css', '-rtl.css', $app['style'] ) : $app['style'] ) );
		}
		self::$apps[ $name ] = array( 'path' => $path ) + $app;
		add_action( 'wp_head', array( self::class, 'print_events_script' ), 0 );
		add_action( 'admin_head', array( self::class, 'print_events_script' ), 0 );
		add_action( 'wp_head', array( self::class, 'print_head' ), 3 );
		add_action( 'wp_footer', array( self::class, 'print_footer' ) );
		if ( $app['blocks'] || $app['filters'] ) {
			Blocks::register( $name, $app['blocks'], $app['filters'], self::register_editor( $name, $url ) );
		}
		foreach ( $app['types'] ?? array() as $type ) {
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( substr( $type, strlen( 'types/' ) ) ) ) {
				register_block_type( "$path/$type" );
			}
		}
		return $name;
	}

	/**
	 * Lets `watch.js` tell the browser about changes, while someone works on an app.
	 *
	 * Only people who can activate plugins get its script, because it is on their computer.
	 */
	private static function watch( string $path, array $app ): array {
		// Otherwise, PHP looks for changes only every few seconds.
		if ( function_exists( 'opcache_invalidate' ) && ! ini_get( 'opcache.restrict_api' ) ) {
			array_map( opcache_invalidate( ... ), array( "$path/index.php", "$path/server.php", ...glob( "$path/client/*.php" ) ) );
			$app = require "$path/index.php";
		}
		if ( isset( $app['watch'] ) && current_user_can( 'activate_plugins' ) ) {
			$print = static fn () => wp_print_script_tag(
				array(
					'type' => 'module',
					'src'  => $app['watch'],
				)
			);
			add_action( 'wp_footer', $print );
			add_action( 'admin_footer', $print );
		}
		return $app;
	}

	/** Whether someone works on an app right now, and should see its errors. */
	public static function shows_errors(): bool {
		return ( WP_DEBUG && WP_DEBUG_DISPLAY ) || ( array_filter( self::$apps, static fn ( array $app ): bool => isset( $app['watch'] ) ) && current_user_can( 'activate_plugins' ) );
	}

	/**
	 * Registers the script that has the components for the editor.
	 *
	 * @return array<string, array{0: string, 1: ?string, 2: bool, 3: bool}> See `Blocks::$editors`.
	 */
	private static function register_editor( string $name, string $url ): array {
		$editor = self::$apps[ $name ]['editor'] ?? null;
		if ( ! $editor ) {
			return array();
		}
		$handle = 'react-' . str_replace( '/', '-', $name ) . '-editor';
		$texts  = array( $editor['texts'] );
		if ( $editor['parts'] ) {
			Editor::register( $name, $editor['parts'] );
			// What PHP renders can have client components.
			$texts[] = self::$apps[ $name ]['texts'];
		}
		wp_register_script( $handle, "$url/{$editor['script']}", $editor['scripts'], null, true );
		add_action(
			'enqueue_block_editor_assets',
			static fn () => wp_add_inline_script( $handle, implode( '', array_map( Api\I18n::script( ... ), $texts ) ), 'before' )
		);
		$blocks = array();
		foreach ( $editor['blocks'] as $block ) {
			$blocks[ $block ] = array( $handle, self::$apps[ $name ]['style_handle'] ?? null, ! in_array( $block, $editor['replaces'] ?? array(), true ), ! in_array( $block, $editor['leaves'] ?? array(), true ) );
		}
		return $blocks;
	}

	/** Returns a component that an app exports. */
	public static function component( string $name, string $export = 'default' ): mixed {
		self::init();
		$app = self::$apps[ $name ] ?? throw new \OutOfBoundsException( "The React app '$name' is not registered." );
		Api\I18n::load( $name, "{$app['path']}/index.php", $app['texts'] );
		return Modules::load( "{$app['path']}/server.php" )->get( $export );
	}

	/** Creates the element for an app. */
	private static function element( string $name, array $props ): Element {
		return new Element( self::component( $name ), Interop::toJs( (object) $props )->props );
	}

	private static function options( string $prefix ): array {
		return array(
			'identifierPrefix' => $prefix,
			'formState'        => self::$form_state,
		);
	}

	/**
	 * Enqueues what an app needs on this page.
	 *
	 * @param string            $name
	 * @param list<string>|null $clients  The modules with client components that are on the page, or `null` for all of the app.
	 * @param bool              $is_alive Whether the browser continues with the app.
	 */
	private static function enqueue( string $name, ?array $clients, bool $is_alive ): void {
		$app = self::$apps[ $name ];
		$clients = null === $clients ? $app['clients'] : array_intersect_key( $app['clients'], array_flip( $clients ) );
		// Packages of WordPress, such as `wp-components`.
		array_map( wp_enqueue_style( ... ), array_filter( array_merge( $app['styles'], ...array_column( $clients, 'styles' ) ), static fn ( string $handle ): bool => wp_style_is( $handle, 'registered' ) ) );
		if ( isset( $app['style_handle'] ) ) {
			wp_enqueue_style( $app['style_handle'] );
		}
		self::enqueue_component_styles();
		if ( $is_alive ) {
			self::$scripts += array_fill_keys( array_merge( ...array_column( $clients, 'scripts' ) ), true );
			array_map( wp_enqueue_script( ... ), array_keys( self::$scripts ) );
			$texts             = array_merge( ...array_column( array_diff_key( $clients, self::$translated ), 'texts' ) );
			self::$translated += array_fill_keys( array_keys( $clients ), true );
			wp_add_inline_script( self::SCRIPT, Api\I18n::script( array_values( array_intersect_key( $app['texts'], array_flip( $texts ) ) ) ), 'before' );
		}
	}

	/**
	 * Returns the tags of what a client component needs that is not on every page with React.
	 *
	 * A server function can return a component that was not on the page. The browser adds the tags that it does not have.
	 */
	private static function tags( string $module ): string {
		$app = array_find( self::$apps, static fn ( array $app ): bool => isset( $app['clients'][ $module ] ) );
		if ( ! $app ) {
			return '';
		}
		$client  = $app['clients'][ $module ];
		$scripts = wp_scripts();
		if ( ! $scripts->query( self::SCRIPT, 'done' ) ) {
			$scripts->all_deps( self::SCRIPT );
			$scripts->done  = $scripts->to_do;
			$scripts->to_do = array();
		}
		ob_start();
		wp_styles()->do_items( array( ...$client['styles'], ...(array) ( $app['style_handle'] ?? array() ) ) );
		$scripts->do_items( $client['scripts'] );
		$texts = Api\I18n::script( array_values( array_intersect_key( $app['texts'], array_flip( $client['texts'] ) ) ) );
		return trim( ob_get_clean() . ( '' === $texts ? '' : wp_get_inline_script_tag( $texts ) ) );
	}

	/**
	 * Enqueues the styles that packages such as `@wordpress/ui` have in their JavaScript.
	 *
	 * They add them to `@wordpress/style-runtime` when their code runs. The browser would only do that after the
	 * first paint. It does not add those that the page has already, which it recognizes by their hash. A big app has
	 * them in its own file.
	 */
	private static function enqueue_component_styles(): void {
		static $count = 0;
		$runtime      = Realm::global( 'globalThis' )->get( '__wpStyleRuntime' );
		$styles       = $runtime ? $runtime->get( 'styles' )->entries : array();
		$apps         = array_filter( self::$apps, static fn ( array $app ): bool => ! empty( $app['hashes'] ) && wp_style_is( $app['style_handle'] ) );
		$in_files     = array_flip( array_merge( ...array_values( array_column( $apps, 'hashes' ) ) ) );
		foreach ( array_slice( $styles, $count ) as [ $hash, $css ] ) {
			if ( isset( $in_files[ $hash ] ) ) {
				continue;
			}
			wp_register_style( "react-css-$hash", false, array(), null );
			wp_add_inline_style( "react-css-$hash", $css );
			wp_style_add_data( "react-css-$hash", 'hash', $hash );
			wp_enqueue_style( "react-css-$hash" );
		}
		$count = count( $styles );
	}

	/** Returns the HTML of an app, which can be anywhere in a page. */
	public static function render( string $name, array $props ): string {
		if ( self::$response ) {
			self::respond();
		}
		$element = self::element( $name, $props );
		if ( Blocks::is_inside() ) {
			return Blocks::app( $name, $element );
		}
		if ( is_admin() ) {
			self::expect_large_app();
		}
		$prefix = self::prefix( $name );
		self::prepare_note( $prefix, $name );
		Blocks::start_tree( $prefix );
		try {
			return self::island( $element, $prefix, array( 'app', $name, $props ), $name );
		} finally {
			Blocks::end_tree();
		}
	}

	/** Returns only the HTML of an app, for something that the browser does not continue with. */
	public static function html( string $name, array $props ): string {
		return App::render( self::element( $name, $props ) )['html'];
	}

	/**
	 * Renders a tree of its own, which starts in the browser independently of the rest of the page.
	 *
	 * There is no element around it, because themes style blocks as the children of their container.
	 * Instead, comments tell the browser where it starts and ends.
	 *
	 * @param mixed       $node     If it is a string, it is HTML that does not need React.
	 * @param string      $prefix
	 * @param array       $source   How to render it again. See `tree()`.
	 * @param string|null $name     The app, if it is one. The tree can also need those of blocks in it.
	 * @param bool        $has_html Whether to render the HTML. Without it, the browser does that.
	 */
	public static function island( mixed $node, string $prefix, array $source, ?string $name = null, bool $has_html = true ): string {
		$options    = array(
			'separateHead'  => true,
			// WordPress adds `srcset` and `loading` later, so the browser might want another file, or none yet.
			'preloadImages' => false,
		);
		$app        = match ( true ) {
			is_string( $node ) => array( 'html' => $node ),
			// Pages of the site can be in a cache that does not know the header.
			! $has_html, is_admin() && isset( $_SERVER[ self::ROWS_HEADER ] ) => self::rows( $node, $prefix ),
			default => App::render( $node, $options + self::options( $prefix ) ),
		};
		$is_page    = ! self::$is_response && ! is_feed() && ! doing_filter( 'get_the_excerpt' ) && ! wp_is_serving_rest_request();
		$has_client = $is_page && isset( $app['rows'] );
		$html_ids   = array();
		// On the site, filters can still change the HTML.
		if ( is_admin() && $has_client && '' !== $app['html'] && is_string( App::portable( $app['rows'] ) ) ) {
			list( $app['html'], $app['rows'], $html_ids ) = self::share_html( $app['html'], $app['rows'], $prefix );
		}
		$html       = self::protect( $app['html'] );
		$names      = array_unique( array( ...(array) $name, ...Blocks::take_apps() ) );
		foreach ( $names as $name ) {
			self::enqueue( $name, $app['clients'] ?? array(), $has_client );
		}
		if ( $is_page ) {
			self::$head += array_fill_keys( preg_split( '/(?<=>)(?=<(?:link|meta|script|style|title)\b)/', $app['head'] ?? '', -1, PREG_SPLIT_NO_EMPTY ), true );
		}
		if ( ! $has_client ) {
			return $html;
		}
		self::$islands[ $prefix ] = array( 'rows' => App::portable( $app['rows'] ) ) + ( $html_ids ? array( 'html' => $html_ids ) : array() ) + self::token( $names, $source, $prefix );
		$script = did_action( is_admin() ? 'admin_head' : 'wp_head' ) ? self::take_events_script() : '';
		if ( $html_ids ) {
			// Other scripts can change the elements before the app starts.
			$script .= trim( wp_get_inline_script_tag( "for(const e of document.querySelectorAll('[data-wp-react-html]'))(window.wpReactHtml??={})[e.dataset.wpReactHtml]??=e.innerHTML" ) );
		}
		return "<!--wp-react:$prefix-->$html<!--/&-->$script<!--/wp-react:$prefix-->";
	}

	/**
	 * Takes long HTML out of the rows that is in the page already, as the content of an element. The browser
	 * reads it from there, so that the page does not have it twice.
	 *
	 * @return array{0: string, 1: string, 2: list<string>} The HTML, the rows, and the ids of the rows without their text.
	 */
	private static function share_html( string $html, string $rows, string $prefix ): array {
		$ids = array();
		for ( $at = 0; preg_match( '/\G([0-9a-f]*):(?:T([0-9a-f]+),)?/', $rows, $matches, 0, $at ); ) {
			$start = $at;
			$from  = $at + strlen( $matches[0] );
			if ( ! isset( $matches[2] ) ) {
				$end = strpos( $rows, "\n", $from );
				$at  = false === $end ? strlen( $rows ) : $end + 1;
				continue;
			}
			// A row with a text has its length instead of an end.
			$length = hexdec( $matches[2] );
			$at     = $from + $length;
			$text   = substr( $rows, $from, $length );
			$place  = $length < 2000 || ! str_contains( $text, '<' ) ? false : strpos( $html, ">$text</" );
			// Something else that is the same could come from another component.
			if ( false === $place || false !== strpos( $html, $text, $place + $length ) ) {
				continue;
			}
			$id    = $matches[1];
			$ids[] = $id;
			$html  = substr_replace( $html, " data-wp-react-html=\"$prefix$id\"", $place, 0 );
			$rows  = substr_replace( $rows, '', $start, $at - $start );
			$at    = $start;
		}
		return array( $html, $rows, $ids );
	}

	/** Whether the browser already has the page, and called a server function. */
	public static function is_response(): bool {
		return self::$is_response;
	}

	/** Returns a tree without its HTML. */
	private static function rows( mixed $node, string $prefix ): array {
		$app = App::rows( $node, self::options( $prefix ) );
		// The code of packages adds their styles when it runs, and the router turns off those that the page does not have.
		foreach ( $app['clients'] as $module ) {
			try {
				Modules::client( $module, 'default' );
			} catch ( \Throwable ) {
				continue; // The browser can still run it.
			}
		}
		return $app;
	}

	/** Returns what identifies a tree. It is the same on the next page, so that the tree can stay when the browser goes there. */
	public static function prefix( string $name ): string {
		self::$counts[ $name ] = ( self::$counts[ $name ] ?? 0 ) + 1;
		return strtr( $name, '/', '-' ) . '-' . self::$counts[ $name ] . '-';
	}

	/** The address of the page, as the browser has it. */
	public static function url(): string {
		return set_url_scheme( 'http://' . wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) . wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
	}

	/**
	 * Returns a note about a component that failed, for people who can edit the page. Visitors get nothing.
	 *
	 * @param string      $name  The name of the block or app.
	 * @param string|null $error The message, if there is one already. Otherwise, the browser adds it.
	 */
	public static function note( string $name, ?string $error = null ): string {
		$post = is_admin() ? 0 : (int) get_the_ID();
		if ( ! ( $post ? current_user_can( 'edit_post', $post ) : current_user_can( 'edit_theme_options' ) ) ) {
			return '';
		}
		$title = \WP_Block_Type_Registry::get_instance()->get_registered( $name )->title ?? '';
		/* translators: %s: The title of a block, or the name of an app. */
		$html = '<strong>' . esc_html( sprintf( __( '%s does not work.' ), $title ? $title : $name ) ) . '</strong> ' . esc_html__( 'Only people who can edit this page see this note.' );
		$link = $post ? get_edit_post_link( $post ) : null;
		if ( $link ) {
			$html .= sprintf( ' <a href="%s">%s</a>', esc_url( $link ), esc_html__( 'Edit' ) );
		}
		// The message can have details that are only for developers.
		if ( current_user_can( 'activate_plugins' ) ) {
			$html .= '<br><code>' . esc_html( $name . ( null === $error ? '' : ": $error" ) ) . '</code>';
		}
		return "<p role=\"note\" style=\"box-sizing:border-box;border:1px dashed;padding:1em;font-size:14px\">$html</p>";
	}

	/** Prepares the note for a component that fails in the browser. */
	public static function prepare_note( string $id, string $name ): void {
		$note = self::$is_response || ! is_user_logged_in() ? '' : self::note( $name );
		if ( $note ) {
			self::$notes[ $id ] = $note;
		}
	}

	/** Prints the script for early events in `<head>` if the page has components for sure. Otherwise, the first one brings it. */
	public static function print_events_script(): void {
		if ( self::$islands || self::$is_document ) {
			echo self::take_events_script();
		}
	}

	/** Returns the script that keeps what people do before React is ready, but only once. */
	private static function take_events_script(): string {
		$file = ABSPATH . WPINC . '/js/dist/react-server-events' . wp_scripts_get_suffix() . '.js';
		if ( self::$has_events_script || ! is_readable( $file ) ) {
			return '';
		}
		self::$has_events_script = true;
		// React would find a line break after it.
		return trim( wp_get_inline_script_tag( (string) file_get_contents( $file ) ) );
	}

	/** Block themes render blocks before `<head>`. Otherwise, the rest is in the footer. */
	public static function print_head(): void {
		echo implode( '', array_keys( self::$head, true, true ) );
		self::$head = array_fill_keys( array_keys( self::$head ), false );
	}

	public static function print_footer(): void {
		self::print_head();
		if ( self::$islands ) {
			$scripts = array_keys( self::$scripts );
			for ( $index = 0; $index < count( $scripts ); $index++ ) {
				$scripts = array_values( array_unique( array( ...$scripts, ...( wp_scripts()->registered[ $scripts[ $index ] ]->deps ?? array() ) ) ) );
			}
			$data = array(
				'url'     => self::url(),
				'scripts' => $scripts, // The browser can come here from a page without React.
				'islands' => self::$islands,
			) + array_filter( array( 'notes' => self::$notes ) );
			wp_print_inline_script_tag(
				wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				array(
					'type' => 'application/json',
					'id'   => 'wp-react-data',
				) + ( extension_loaded( 'intl' ) ? array() : array( 'data-language' => 'en-US' ) ) // PHP only knows English then.
			);
			self::$islands = array();
			self::$notes   = array();
		}
	}

	/** Prepares for an app that is most of the page. Processes that do more than one page keep PHP's settings. */
	private static function expect_large_app(): void {
		if ( 'cli' !== PHP_SAPI ) {
			Hooks::pause_garbage_collector();
		}
	}

	/** Sends an app that renders the whole document. */
	public static function stream( string $name, array $props ): void {
		if ( self::$response ) {
			self::respond();
		}
		self::expect_large_app();
		$prefix = self::prefix( $name );
		Blocks::start_tree( $prefix );
		$node   = self::element( $name, $props );
		$data   = wp_json_encode( (object) ( array( 'prefix' => $prefix, 'url' => self::url() ) + self::token( array( $name ), array( 'app', $name, $props ), $prefix ) ), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES );
		self::enqueue( $name, null, true );
		self::$is_document = true;
		// The browser cannot replace a document with parts of another one.
		wp_interactivity_config( 'core/router', array( 'clientNavigationDisabled' => true ) );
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
				self::send( $html );
			},
			array(
				'wait'    => self::$has_no_scripts,
				'head'    => static function () use ( $capture ): string {
					self::enqueue_component_styles();
					return $capture( wp_head( ... ) );
				},
				'scripts' => static function () use ( $data, $capture ): string {
					// The browser runs these before the rest of the page arrives, and not after all of it.
					wp_scripts()->add_data( self::SCRIPT, 'strategy', false );
					// This one starts the components, which need the others. `wp_head()` left them in another order.
					wp_scripts()->to_do = array();
					$scripts            = array( ...array_keys( array_diff_key( self::$scripts, array( self::SCRIPT => true ) ) ), self::SCRIPT );
					return wp_get_inline_script_tag( 'window.__wpReactApp=' . $data ) . $capture( static fn (): array => wp_scripts()->do_items( $scripts ) );
				},
				'footer'  => static function () use ( $capture, $prefix ): string {
					foreach ( Blocks::take_apps() as $name ) {
						self::enqueue( $name, null, true );
					}
					return "<!--/wp-react:$prefix-->" . $capture( wp_footer( ... ) );
				},
			) + self::options( $prefix )
		);
	}

	/**
	 * Returns the token that lets the browser ask for the same tree again, if an app does that.
	 *
	 * It is encrypted, because blocks can have attributes that are not public.
	 *
	 * @return array{token?: string}
	 */
	private static function token( array $names, array $source, string $prefix ): array {
		if ( ! array_filter( $names, static fn ( string $name ): bool => self::$apps[ $name ]['refresh'] ) ) {
			return array();
		}
		$data = array( $prefix, (int) get_the_ID(), $source );
		$json = wp_json_encode( $data, JSON_PRESERVE_ZERO_FRACTION );
		if ( ! $json || json_decode( $json, true ) !== $data ) {
			return array();
		}
		$json = (string) gzdeflate( $json );
		$key  = self::key();
		// The same page always has the same token.
		$nonce = substr( hash_hmac( 'sha256', $json, $key, true ), 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return array( 'token' => base64_encode( $nonce . sodium_crypto_secretbox( $json, $nonce, $key ) ) );
	}

	private static function key(): string {
		return hash_hmac( 'sha256', 'react', wp_salt(), true );
	}

	/** @return array{0: string, 1: int, 2: array} The prefix, the post and how to render the tree. */
	private static function open_token( string $token ): array {
		$token = (string) base64_decode( $token, true );
		$nonce = substr( $token, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$json  = strlen( $token ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? sodium_crypto_secretbox_open( substr( $token, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() ) : false;
		if ( false === $json ) {
			throw new \InvalidArgumentException( 'The app is not valid. The page might be from an older version of the site.' );
		}
		return json_decode( (string) gzinflate( $json ), true );
	}

	/** Renders what `island()` or `stream()` rendered before. */
	private static function tree( array $source ): mixed {
		return 'blocks' === array_shift( $source ) ? Blocks::tree( ...$source ) : self::element( ...$source );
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
				$app    = $token ? self::open_token( wp_unslash( $token ) ) : null;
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
		[ $result, $app ]  = self::$response;
		self::$response    = null;
		self::$is_response = true;
		$props             = array(
			'result'  => $result,
			'hasTree' => (bool) $app,
		);
		if ( $app ) {
			[ $prefix, $post, $source ] = $app;
			if ( $post ) {
				$GLOBALS['post'] = get_post( $post );
				setup_postdata( $GLOBALS['post'] );
			}
			Blocks::start_tree( $prefix );
			$props['tree'] = self::tree( $source );
		}
		status_header( 200 );
		header( 'Content-Type: text/x-component; charset=utf-8' );
		header( 'X-Accel-Buffering: no' );
		$request = new FlightRequest(
			new Obj( $props ),
			array(
				'identifierPrefix' => $prefix ?? '',
				'tags'             => self::tags( ... ),
			)
		);
		$request->start();
		$request->flow(
			static function ( string $rows ): void {
				self::send( $rows );
			}
		);
		Loop::run( $request->is_closed( ... ) );
		exit;
	}

	/** Sends a part of the response now. */
	private static function send( string $part ): void {
		echo $part;
		// The setting `output_buffering` collects small parts. Other buffers are for the complete page, and stay.
		if ( ( ob_get_status()['chunk_size'] ?? 0 ) > 1 ) {
			ob_flush();
		}
		flush();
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
