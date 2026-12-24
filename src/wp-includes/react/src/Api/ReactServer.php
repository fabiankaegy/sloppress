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
		'getPages'      => 2,
		'getPosts'      => 1,
		'icon'          => 1,
		'reference'     => 1,
		'refresh'       => 0,
		'server'        => 3,
		'useNavigation' => 0,
	);

	private const PER_PAGE = 5;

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
		return Interop::toJs( self::query( Interop::toPhp( $query ) )->posts );
	}

	/**
	 * Calls a function for each post of a query, with the post and the inner blocks for it.
	 *
	 * The posts are the same as in `primitives/query.jsx`.
	 */
	public static function forPosts( mixed $self, mixed $query = null, mixed $render = null ): Arr {
		$attributes = self::attributes();
		$query      = (array) Interop::toPhp( $query );
		$items      = array();
		$loop       = self::query( $query, self::page( self::page_key( $query ) ) );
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

	/**
	 * Returns the pages of a query, for `Pagination`: how many there are, and the links to them.
	 *
	 * The page is in the URL, so that links work without JavaScript.
	 *
	 * @param mixed $client_navigation Whether the links get the directives of the query loop, for `Blocks::add_region()`.
	 */
	public static function getPages( mixed $self, mixed $query = null, mixed $client_navigation = false ): Obj {
		$query   = (array) Interop::toPhp( $query );
		$key     = self::page_key( $query );
		$current = self::page( $key );
		$found   = self::query(
			$query,
			1,
			array(
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'offset'         => 0,
				'posts_per_page' => 1,
			)
		)->found_posts;
		$total   = (int) ceil( max( 0, $found - absint( $query['offset'] ?? 0 ) ) / max( 1, absint( $query['perPage'] ?? self::PER_PAGE ) ) );
		// Links only have the query of the URL. The first page does not need a number in it.
		$base       = add_query_arg( $key, false, '?' . ( explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[1] ?? '' ) ) ?: '?';
		$navigate   = true === $client_navigation ? array( 'data-wp-on--click' => 'core/query::actions.navigate' ) : array();
		$prefetch   = $navigate ? array(
			'data-wp-on--mouseenter' => 'core/query::actions.prefetch',
			'data-wp-watch'          => 'core/query::callbacks.prefetch',
		) : array();
		$link       = static fn ( int $page, string $name ): array => array( 'href' => 1 === $page ? $base : add_query_arg( $key, $page, $base ) ) + $navigate + $prefetch + ( $navigate ? array( 'data-wp-key' => $name ) : array() );
		$numbers    = static function ( int|float $mid_size ) use ( $base, $key, $current, $total, $navigate ): string {
			$html = (string) paginate_links(
				array(
					'base'      => "$base%_%",
					'format'    => ( '?' === $base ? '' : '&' ) . "$key=%#%",
					'current'   => $current,
					'total'     => $total,
					'mid_size'  => (int) $mid_size,
					'prev_next' => false,
				)
			);
			if ( ! $navigate ) {
				return $html;
			}
			$tags = new \WP_HTML_Tag_Processor( $html );
			for ( $index = 0; $tags->next_tag( array( 'class_name' => 'page-numbers' ) ); $index++ ) {
				$tags->set_attribute( 'data-wp-key', "index-$index" );
				if ( 'A' === $tags->get_tag() ) {
					$tags->set_attribute( 'data-wp-on--click', $navigate['data-wp-on--click'] );
				}
			}
			return $tags->get_updated_html();
		};
		return Interop::toJs(
			(object) array(
				'total'    => $total,
				'label'    => __( 'Pagination' ),
				'region'   => $navigate ? Blocks::REGION . $key : null,
				'previous' => array(
					'link' => $current > 1 ? $link( min( $current - 1, $total ), 'previous' ) : null,
					'text' => __( 'Previous Page' ),
				),
				'next'     => array(
					'link' => $current < $total ? $link( $current + 1, 'next' ) : null,
					'text' => __( 'Next Page' ),
				),
				'numbers'  => $numbers,
			)
		);
	}

	/** Returns the name of the page in the URL. It is the same for a query and its pagination, and each time. */
	private static function page_key( array $query ): string {
		return 'query-' . substr( md5( Blocks::name( self::attributes() ) . wp_json_encode( $query ) ), 0, 4 ) . '-page';
	}

	private static function page( string $key ): int {
		return max( 1, (int) ( $_GET[ $key ] ?? 1 ) );
	}

	/** Everyone who can edit posts can ask for any query in the editor, so it only finds what they may see. */
	private static function query( mixed $query, int $page = 1, array $vars = array() ): \WP_Query {
		$query = (array) $query + array(
			'perPage' => self::PER_PAGE,
			'sticky'  => 'ignore',
		);
		return new \WP_Query(
			$vars + array(
				'no_found_rows' => true,
				'post_status'   => 'publish',
			) + build_query_vars_from_query_block( (object) array( 'context' => array( 'query' => $query ) ), $page )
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
