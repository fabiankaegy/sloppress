<?php

declare( strict_types = 1 );

namespace WordPress\React\Api;

use WordPress\React\Flight\{ClientReference, Hooks, ServerReference};
use WordPress\React\{Blocks, Element, Page};
use WordPress\React\JS\{Arr, Func, Interop, Obj, Rt};

/** The exports of `@wordpress/react-server`. The build adds `client()`, `reference()` and `server()`, for `"use client"` and `"use server"`. */
final class ReactServer {
	public const METHODS = array(
		'Blocks'        => 1,
		'attributes'    => 1,
		'client'        => 2,
		'formatDate'    => 2,
		'forPosts'      => 2,
		'getPosts'      => 1,
		'icon'          => 1,
		'reference'     => 1,
		'refresh'       => 0,
		'server'        => 3,
		'useNavigation' => 0,
	);

	public static function constants(): array {
		return array();
	}

	/** A component that renders the content of a `post`, or other `content`. The components of its blocks become a part of the tree. */
	public static function Blocks( mixed $self, mixed $props = null ): Element { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name in JavaScript.
		$content = Rt::get( $props, 'content' );
		return Blocks::content( null === $content ? null : Rt::str( $content ), (int) Rt::get( $props, 'post' ) );
	}

	/**
	 * Returns the attributes of the block that a server component is in, for `@wordpress/block-primitives`.
	 *
	 * @param mixed $next Attributes for everything in the current component, instead of those of the block.
	 */
	public static function attributes( mixed $self = null, mixed $next = null ): Obj {
		if ( $next instanceof Obj && React::$dispatcher instanceof Hooks ) {
			React::$dispatcher->attributes = $next;
		}
		$attributes = React::$dispatcher instanceof Hooks ? React::$dispatcher->attributes : null;
		return $attributes ?? Rt::fail( 'Error', 'This primitive does not know its block, so it needs a `value`. In the editor, that is always the case in components that use PHP functions. Pass it to them as `children`, so that people can edit it.' );
	}

	/** Creates what a server component gets instead of an export of a client module. */
	public static function client( mixed $self, mixed $module = null, mixed $export = null ): ClientReference {
		return new ClientReference( Rt::str( $module ), Rt::str( $export ) );
	}

	/** Returns a date in the language of the site. The format is one of PHP, by default that of the site. */
	public static function formatDate( mixed $self, mixed $value = null, mixed $format = null ): string {
		$date = is_string( $value ) ? date_create( $value, wp_timezone() ) : false;
		return $date ? (string) wp_date( is_string( $format ) ? $format : get_option( 'date_format' ), $date->getTimestamp() ) : '';
	}

	/** Returns the posts for an attribute with the control `query`, which is like that of the query loop. */
	public static function getPosts( mixed $self, mixed $query = null ): Arr {
		return Interop::toJs( self::query( $query )->posts );
	}

	/**
	 * Calls a function for each post of a query, with the post and the inner blocks for it.
	 *
	 * The posts are the same as in `primitives/query.jsx`.
	 */
	public static function forPosts( mixed $self, mixed $query = null, mixed $render = null ): Arr {
		$attributes = self::attributes();
		$items      = array();
		$loop       = self::query( $query );
		while ( $loop->have_posts() ) {
			$loop->the_post();
			$post    = get_post();
			$context = array(
				'postId'   => $post->ID,
				'postType' => $post->post_type,
			);
			$items[] = ( $render->call )(
				null,
				new Obj(
					array(
						'id'    => $post->ID,
						'type'  => $post->post_type,
						'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
						'url'   => (string) get_permalink( $post ),
						'date'  => (string) $post->post_date,
					)
				),
				Blocks::inner_blocks( $attributes, $context )
			);
		}
		wp_reset_postdata();
		return new Arr( $items );
	}

	/** Everyone who can edit posts can ask for any query in the editor, so it only finds what they may see. */
	private static function query( mixed $query ): \WP_Query {
		$query = (array) Interop::toPhp( $query ) + array(
			'perPage' => 5,
			'sticky'  => 'ignore',
		);
		$vars  = build_query_vars_from_query_block( (object) array( 'context' => array( 'query' => $query ) ), 1 );
		return new \WP_Query(
			array(
				'no_found_rows' => true,
				'post_status'   => 'publish',
			) + $vars
		);
	}

	/** Returns the SVG of an icon. */
	public static function icon( mixed $self, mixed $name = null ): string {
		return is_string( $name ) ? Blocks::icon( $name ) : '';
	}

	/** Creates what a client component gets instead of a server function. */
	public static function reference( mixed $self, mixed $id = null ): ServerReference {
		return ServerReference::remote( Rt::str( $id ) );
	}

	/** Renders the app again after the current server function, so that the browser shows what it changed. */
	public static function refresh(): void {
		Page::refresh();
	}

	/** Client components can only navigate in the browser. */
	public static function useNavigation(): Obj { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- This is the name in JavaScript.
		$browser_only = static fn (): never => Rt::fail( 'Error', 'Pages can only change in the browser, for example in an event handler or an effect.' );
		return Interop::toJs(
			array(
				'url'       => Page::url(),
				'isPending' => false,
				'navigate'  => $browser_only,
				'prefetch'  => $browser_only,
			)
		);
	}

	/** Lets the browser call an export of a module with server functions. */
	public static function server( mixed $self, mixed $function = null, mixed $module = null, mixed $export = null ): ServerReference {
		if ( ! $function instanceof Func ) {
			Rt::fail( 'TypeError', 'A module with "use server" can only export async functions.' );
		}
		return ServerReference::register( Rt::str( $module ) . '#' . Rt::str( $export ), $function );
	}
}
