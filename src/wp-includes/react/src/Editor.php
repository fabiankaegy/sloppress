<?php

declare( strict_types = 1 );

namespace WordPress\React;

use WordPress\React\Flight\{ClientReference, Request as FlightRequest};
use WordPress\React\JS\{Interop, Loop, Obj};

/**
 * Renders components with PHP functions for the editor, where the rest of their block runs in the browser.
 *
 * `php.jsx` asks for them. It gets rows, so that they become a part of the React tree of the editor.
 */
final class Editor {
	/** The module in `runtime.js` that shows the elements that stay in the browser. */
	private const SLOT = 'wp-react/slot';

	private const TIMEOUT = 30;

	/** @var array<string, array{0: string, 1: string}> The app and the export by the id of the component. */
	private static array $components = array();

	/**
	 * @param string                $app        The app that exports the components.
	 * @param array<string, string> $components The names of the exports by the id of the component.
	 */
	public static function register( string $app, array $components ): void {
		foreach ( $components as $id => $export ) {
			self::$components[ $id ] = array( $app, $export );
		}
		Modules::register_client( self::SLOT, '', self::SLOT );
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
	}

	public static function register_route(): void {
		register_rest_route(
			'wp-react/v1',
			'/render',
			array(
				'methods'             => 'POST',
				'callback'            => self::render( ... ),
				'permission_callback' => self::can_render( ... ),
				'args'                => array(
					'post' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}

	/** The same as for blocks that PHP renders in the editor. */
	private static function can_render( \WP_REST_Request $request ): bool {
		return $request['post'] > 0 ? current_user_can( 'edit_post', $request['post'] ) : current_user_can( 'edit_posts' );
	}

	/** Returns the rows of a component. */
	private static function render( \WP_REST_Request $request ): array|\WP_Error {
		// `WP_REST_Request` does not keep empty objects.
		$body      = json_decode( $request->get_body() );
		$component = self::$components[ is_string( $body->component ?? null ) ? $body->component : '' ] ?? null;
		if ( ! $component || ! ( $body->props ?? null ) instanceof \stdClass || ! ( $body->nodes ?? null ) instanceof \stdClass ) {
			return new \WP_Error( 'react_invalid_component', __( 'This component does not exist.' ), array( 'status' => 400 ) );
		}
		if ( $request['post'] > 0 ) {
			$GLOBALS['post'] = get_post( $request['post'] );
			setup_postdata( $GLOBALS['post'] );
		}

		$error   = null;
		$rows    = '';
		$props   = array_map( Interop::toJs( ... ), array( ...(array) $body->props, ...array_map( self::node( ... ), (array) $body->nodes ) ) );
		$flight  = new FlightRequest(
			new Obj( array( 'tree' => new Element( Page::component( ...$component ), $props ) ) ),
			array(
				'onError' => static function ( \Throwable $reason ) use ( &$error ): string {
					$error ??= $reason;
					return '';
				},
			)
		);
		$flight->start();
		$flight->flow(
			static function ( string $part ) use ( &$rows ): void {
				$rows .= $part;
			}
		);
		if ( ! Loop::run( $flight->is_closed( ... ), microtime( true ) + self::TIMEOUT ) ) {
			$error ??= new \RuntimeException( 'The component waits for something that takes too long.' );
		}
		if ( $error ) {
			error_log( (string) $error );
			$message = WP_DEBUG && WP_DEBUG_DISPLAY ? $error->getMessage() : __( 'PHP could not render this part of the block. The reason is in the error log.' );
			return new \WP_Error( 'react_render_failed', $message, array( 'status' => 500 ) );
		}
		return array( 'rows' => $rows );
	}

	/** Puts slots in the place of elements, which stay in the browser. */
	private static function node( mixed $node ): mixed {
		if ( is_array( $node ) ) {
			return array_map( self::node( ... ), $node );
		}
		return $node instanceof \stdClass ? new Element( new ClientReference( self::SLOT, 'Slot' ), array( 'id' => (string) ( $node->slot ?? '' ) ), isset( $node->key ) ? (string) $node->key : null ) : $node;
	}
}
