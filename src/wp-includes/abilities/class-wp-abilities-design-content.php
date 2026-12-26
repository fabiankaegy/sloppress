<?php
/**
 * Abilities API: WP_Abilities_Design_Content class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Finds the synced patterns, templates, template parts, and menus of the site, for the abilities that work with blocks.
 *
 * Many of them are only a file of the theme or a plugin. These are a post without an ID here, and
 * get one with the first change, as in the editor.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Design_Content {

	/**
	 * Types that can be a file, with their route in the REST API. Patterns do not use it.
	 *
	 * @since 7.3.0
	 */
	private const TEMPLATE_ROUTES = array(
		'wp_template'      => '/wp/v2/templates/',
		'wp_template_part' => '/wp/v2/template-parts/',
	);

	/**
	 * Post types.
	 *
	 * @since 7.3.0
	 */
	public const TYPES = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' );

	/**
	 * Finds one of them.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type One of the types.
	 * @param mixed  $id   ID of the post, or the name of a file: `theme//slug` for a template or template part, where the
	 *                     active theme can be left out, and the name of a pattern.
	 * @return WP_Post|null The post, one without an ID for a file, or null if there is none.
	 */
	public static function find( string $type, $id ): ?WP_Post {
		if ( is_string( $id ) && str_starts_with( $id, 'core/block/' ) ) {
			// What `core/patterns-query` calls a pattern that a user created.
			$id = substr( $id, strlen( 'core/block/' ) );
		}
		if ( is_numeric( $id ) ) {
			$post = get_post( (int) $id );
			return $post && $type === $post->post_type && (int) $id > 0 ? $post : null;
		}
		if ( ! is_string( $id ) || '' === $id || 'wp_navigation' === $type ) {
			return null;
		}
		if ( 'wp_block' === $type ) {
			$is_synced = ! empty( WP_Block_Patterns_Registry::get_instance()->get_registered( $id )['synced'] );
			$pattern   = $is_synced || wp_get_synced_pattern_copy( $id ) ? wp_get_synced_pattern( $id ) : null;
			return $pattern && ! $pattern->ID ? self::get_file( $type, $id, $pattern->post_title, $pattern->post_content ) : $pattern;
		}
		$template = get_block_template( str_contains( $id, '//' ) ? $id : get_stylesheet() . "//{$id}", $type );
		return $template ? self::get_template( $type, $template ) : null;
	}

	/**
	 * Returns the ones that a search in the posts does not find.
	 *
	 * These are templates and template parts, because posts can also have the ones of other themes, and
	 * synced patterns that nobody changed.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $types Post types.
	 * @return WP_Post[] Posts, without an ID for files.
	 */
	public static function get_all( array $types ): array {
		$posts = array();
		foreach ( array_intersect( array_keys( self::TEMPLATE_ROUTES ), $types ) as $type ) {
			foreach ( get_block_templates( array(), $type ) as $template ) {
				$posts[] = self::get_template( $type, $template );
			}
		}
		foreach ( in_array( 'wp_block', $types, true ) ? WP_Block_Patterns_Registry::get_instance()->get_all_registered() : array() as $pattern ) {
			$post = empty( $pattern['synced'] ) ? null : self::find( 'wp_block', $pattern['name'] );
			if ( $post && ! $post->ID ) {
				$posts[] = $post;
			}
		}
		return array_filter( $posts );
	}

	/**
	 * Returns the types that are only posts, so that a search in the posts finds all of them.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $types Post types.
	 * @return string[] Post types without the ones of templates.
	 */
	public static function without_templates( array $types ): array {
		return array_values( array_diff( $types, array_keys( self::TEMPLATE_ROUTES ) ) );
	}

	/**
	 * Returns what to call one of them, for `find()` and for `core/uses-get`.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return int|string ID, or the name of the file.
	 */
	public static function get_id( WP_Post $post ) {
		if ( ! $post->ID ) {
			return $post->post_name;
		}
		if ( isset( self::TEMPLATE_ROUTES[ $post->post_type ] ) ) {
			$theme = get_the_terms( $post, 'wp_theme' );
			return is_array( $theme ) && $theme ? "{$theme[0]->name}//{$post->post_name}" : $post->ID;
		}
		$slug = 'wp_block' === $post->post_type ? get_post_meta( $post->ID, '_wp_pattern_slug', true ) : '';
		return $slug ? $slug : $post->ID;
	}

	/**
	 * Checks if the current user can change one of them.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post, which can be without an ID.
	 * @return bool Whether the user can.
	 */
	public static function can_edit( WP_Post $post ): bool {
		if ( $post->ID ) {
			return current_user_can( 'edit_post', $post->ID );
		}
		// The same as in `WP_REST_Synced_Patterns_Controller` and `WP_REST_Templates_Controller`.
		$cap = get_post_type_object( $post->post_type )->cap;
		return current_user_can( $cap->edit_others_posts ) && current_user_can( $cap->publish_posts );
	}

	/**
	 * Creates the post for a file, with the content of the file.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $file Post without an ID.
	 * @return WP_Post|WP_Error Post, or an error.
	 */
	public static function create( WP_Post $file ) {
		if ( 'wp_block' === $file->post_type ) {
			$id = wp_save_synced_pattern_copy( $file->post_name );
		} else {
			$request = new WP_REST_Request( 'PUT', self::TEMPLATE_ROUTES[ $file->post_type ] . $file->post_name );
			$request->set_param( 'content', $file->post_content );
			$response = rest_do_request( $request );
			$id       = $response->is_error() ? $response->as_error() : (int) ( $response->get_data()['wp_id'] ?? 0 );
		}
		return is_wp_error( $id ) ? $id : get_post( $id );
	}

	/**
	 * Checks if a post has the same content as the file that it was made from.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content Content to compare.
	 * @return bool Whether it is the same. False if there is no file.
	 */
	public static function is_like_file( WP_Post $post, string $content ): bool {
		$id = self::get_id( $post );
		if ( ! is_string( $id ) ) {
			return false;
		}
		if ( 'wp_block' === $post->post_type ) {
			return ( wp_get_synced_pattern_file( $id )['content'] ?? null ) === $content;
		}
		$template = isset( self::TEMPLATE_ROUTES[ $post->post_type ] ) ? get_block_file_template( $id, $post->post_type ) : null;
		return $template && self::resolve( $template->content ) === $content;
	}

	/**
	 * Returns the post of a template, or one without an ID if it is a file.
	 *
	 * @since 7.3.0
	 *
	 * @param string            $type     Post type.
	 * @param WP_Block_Template $template Template.
	 * @return WP_Post|null Post.
	 */
	private static function get_template( string $type, WP_Block_Template $template ): ?WP_Post {
		return $template->wp_id ? get_post( $template->wp_id ) : self::get_file( $type, $template->id, $template->title, $template->content );
	}

	/**
	 * Returns a post without an ID.
	 *
	 * @since 7.3.0
	 *
	 * @param string $type    Post type.
	 * @param string $name    Name of the file.
	 * @param string $title   Title.
	 * @param string $content Block markup.
	 * @return WP_Post Post.
	 */
	private static function get_file( string $type, string $name, string $title, string $content ): WP_Post {
		return new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_name'    => $name,
				'post_title'   => $title,
				'post_content' => self::resolve( $content ),
				'filter'       => 'raw',
			)
		);
	}

	/**
	 * Replaces the patterns in the content of a file, as the editor does. Often a pattern is all that a file has.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string Block markup.
	 */
	private static function resolve( string $content ): string {
		return serialize_blocks( resolve_pattern_blocks( parse_blocks( $content ) ) );
	}
}
