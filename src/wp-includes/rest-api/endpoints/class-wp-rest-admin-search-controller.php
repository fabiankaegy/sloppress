<?php
/**
 * REST API: WP_REST_Admin_Search_Controller class
 *
 * @package WordPress
 * @subpackage REST_API
 * @since 7.3.0
 */

/**
 * Controller which finds the content of the site by its title, for the command palette.
 *
 * One request finds posts of all types, files, templates, terms and users. In the admin of a network,
 * it finds the sites and all users. The result only has what the current user can edit, with the
 * address where they do that.
 *
 * @since 7.3.0
 *
 * @see WP_REST_Controller
 */
class WP_REST_Admin_Search_Controller extends WP_REST_Controller {

	/** How many results there are of each kind. */
	const PER_KIND = 5;

	/** How many posts there are, of all types together. */
	const POSTS = 10;

	/**
	 * Constructs the controller.
	 *
	 * @since 7.3.0
	 */
	public function __construct() {
		$this->namespace = 'wp-block-editor/v1';
		$this->rest_base = 'admin-search';
	}

	/**
	 * Registers the route.
	 *
	 * @since 7.3.0
	 *
	 * @see register_rest_route()
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array(
						'search' => array(
							'description' => __( 'The words in the title, or the ID or address of a post.' ),
							'type'        => 'string',
							'required'    => true,
							'minLength'   => 1,
							'maxLength'   => 500,
						),
						'scope'  => array(
							'description' => __( 'Whether to search the site, or the sites and users of the network.' ),
							'type'        => 'string',
							'enum'        => array( 'site', 'network' ),
							'default'     => 'site',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks if a given request has access to search the content.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return true|WP_Error True if the request has access, WP_Error object otherwise.
	 */
	public function get_items_permissions_check( $request ) {
		$can_search = 'network' === $request['scope']
			? is_multisite() && ( current_user_can( 'manage_sites' ) || current_user_can( 'manage_network_users' ) )
			: current_user_can( 'edit_posts' ) || current_user_can( 'upload_files' ) || current_user_can( 'list_users' );
		if ( ! $can_search ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to search the content of this site.' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/**
	 * Finds the content.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response Response object on success.
	 */
	public function get_items( $request ) {
		$search = trim( $request['search'] );
		if ( '' === $search ) {
			return rest_ensure_response( array() );
		}
		if ( 'network' === $request['scope'] ) {
			return rest_ensure_response( array( ...$this->find_sites( $search ), ...$this->find_users( $search, true ) ) );
		}
		return rest_ensure_response(
			array(
				...$this->find_posts( $search ),
				...$this->find_templates( $search ),
				...$this->find_terms( $search ),
				...$this->find_files( $search ),
				...$this->find_users( $search ),
				...$this->find_requests( $search ),
			)
		);
	}

	/**
	 * Finds posts of all types that have a screen, apart from files.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_posts( $search ) {
		$all = array();
		$own = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			// The posts of the others belong to the theme, and are found as templates.
			if ( in_array( $type->name, array( 'attachment', 'wp_template', 'wp_template_part', 'wp_global_styles' ), true ) || ! current_user_can( $type->cap->edit_posts ) ) {
				continue;
			}
			if ( current_user_can( $type->cap->edit_others_posts ) ) {
				$all[] = $type->name;
			} else {
				$own[] = $type->name;
			}
		}

		$posts = array();
		$id    = ctype_digit( $search ) ? (int) $search : 0;
		if ( str_starts_with( $search, 'http' ) ) {
			// Someone copied the address of a page on the site.
			$id = url_to_postid( $search );
		}
		if ( $id ) {
			$post = get_post( $id );
			if ( $post && in_array( $post->post_type, array( ...$all, ...$own ), true ) && ! in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
				$posts[] = $post;
			}
		}
		if ( $all ) {
			array_push( $posts, ...$this->query_posts( $search, array( 'post_type' => $all ) ) );
		}
		if ( $own ) {
			array_push(
				$posts,
				...$this->query_posts(
					$search,
					array(
						'post_type' => $own,
						'author'    => get_current_user_id(),
					)
				)
			);
		}

		$items = array();
		foreach ( $posts as $post ) {
			$items[ $post->ID ] = self::prepare_post( $post );
		}
		return array_values( array_filter( $items ) );
	}

	/**
	 * Runs a query for posts by their title.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @param array  $args   The arguments that are different.
	 * @return WP_Post[] The posts.
	 */
	private function query_posts( $search, $args ) {
		$query = new WP_Query(
			array_merge(
				array(
					's'                      => $search,
					'search_columns'         => array( 'post_title' ),
					'post_status'            => 'any',
					'posts_per_page'         => self::POSTS,
					'orderby'                => 'relevance',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				),
				$args
			)
		);
		return $query->posts;
	}

	/**
	 * Finds files of the media library.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_files( $search ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return array();
		}
		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => array( 'inherit', 'private' ),
			'posts_per_page'         => self::PER_KIND,
			'update_post_meta_cache' => true,
		);
		if ( ! current_user_can( get_post_type_object( 'attachment' )->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}

		return array_values( array_filter( array_map( array( self::class, 'prepare_post' ), $this->query_posts( $search, $args ) ) ) );
	}

	/**
	 * Finds templates and template parts, also the ones that are only in the files of the theme.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_templates( $search ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return array();
		}
		$types = array();
		if ( wp_is_block_theme() ) {
			$types['wp_template'] = __( 'Template' );
		}
		if ( $types || current_theme_supports( 'block-template-parts' ) ) {
			$types['wp_template_part'] = __( 'Template Part' );
		}

		$items = array();
		foreach ( $types as $type => $kind ) {
			foreach ( $this->find_template_titles( $search, $type ) as $slug => $title ) {
				$id      = get_stylesheet() . "//$slug";
				$url     = add_query_arg(
					array(
						'post_type' => $type,
						'template'  => rawurlencode( $id ),
						'action'    => 'edit',
					),
					admin_url( 'post.php' )
				);
				$items[] = self::prepare_item( $type, $id, $kind, $title, $url );
			}
		}
		return $items;
	}

	/**
	 * Finds the titles of templates by their title or slug.
	 *
	 * It does not use get_block_templates(), because that parses the content of all templates.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @param string $type   Either `wp_template` or `wp_template_part`.
	 * @return string[] The titles, keyed by slug.
	 */
	private function find_template_titles( $search, $type ) {
		$titles = array();
		if ( 'wp_template' === $type ) {
			foreach ( WP_Block_Templates_Registry::get_instance()->get_all_registered() as $template ) {
				$titles[ $template->slug ] = $template->title;
			}
			$types = get_default_block_template_types();
		}
		foreach ( _get_block_templates_files( $type ) as $file ) {
			$titles[ $file['slug'] ] = $file['title'] ?? $types[ $file['slug'] ]['title'] ?? '';
		}
		// The ones that people changed or added.
		$args = array(
			'post_type'   => $type,
			'post_status' => 'publish',
			'tax_query'   => array(
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => get_stylesheet(),
				),
			),
		);
		foreach ( $this->query_posts( $search, $args ) as $post ) {
			$titles[ $post->post_name ] = $post->post_title;
		}

		$found = array();
		foreach ( $titles as $slug => $title ) {
			if ( false !== mb_stripos( "$title $slug", $search ) ) {
				$found[ $slug ] = '' === $title ? (string) $slug : $title;
			}
		}
		return array_slice( $found, 0, self::PER_KIND, true );
	}

	/**
	 * Finds terms of all taxonomies that have a screen, and menus.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_terms( $search ) {
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			if ( current_user_can( $taxonomy->cap->edit_terms ) ) {
				$taxonomies[] = $taxonomy->name;
			}
		}
		if ( current_user_can( 'edit_theme_options' ) && ( current_theme_supports( 'menus' ) || current_theme_supports( 'widgets' ) ) ) {
			$taxonomies[] = 'nav_menu';
		}
		if ( ! $taxonomies ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'               => $taxonomies,
				'name__like'             => $search,
				'hide_empty'             => false,
				'number'                 => self::PER_KIND,
				'update_term_meta_cache' => false,
			)
		);
		return is_wp_error( $terms ) ? array() : array_values( array_filter( array_map( array( self::class, 'prepare_term' ), $terms ) ) );
	}

	/**
	 * Finds users by their name, username or email.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search     The words.
	 * @param bool   $is_network Optional. Whether to find the users of all sites. Default false.
	 * @return array[] The items.
	 */
	private function find_users( $search, $is_network = false ) {
		if ( ! current_user_can( $is_network ? 'manage_network_users' : 'list_users' ) ) {
			return array();
		}
		$users = get_users(
			array(
				'search'         => "*$search*",
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => self::PER_KIND,
				'count_total'    => false,
				'blog_id'        => $is_network ? 0 : get_current_blog_id(),
			)
		);
		$items = array_values( array_filter( array_map( array( self::class, 'prepare_user' ), $users ) ) );
		foreach ( $is_network ? $items : array() as $index => $item ) {
			// The REST API is always the one of a site.
			$items[ $index ]['url'] = str_replace( admin_url(), network_admin_url(), $item['url'] );
		}
		return $items;
	}

	/**
	 * Finds what the current user has asked an agent for.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_requests( $search ) {
		return array_map(
			static fn( $run ) => self::prepare_item( 'request', $run->id, __( 'Request' ), $run->title, wp_get_request_url( $run->id ) ),
			WP_Run_Store::find_requests( get_current_user_id(), '', $search, self::PER_KIND )
		);
	}

	/**
	 * Finds sites of the network by their address, like the list of sites.
	 *
	 * @since 7.3.0
	 *
	 * @param string $search The words.
	 * @return array[] The items.
	 */
	private function find_sites( $search ) {
		if ( ! current_user_can( 'manage_sites' ) ) {
			return array();
		}
		$args = array(
			'number'     => self::PER_KIND,
			'network_id' => get_current_network_id(),
		);
		$args[ ctype_digit( $search ) ? 'ID' : 'search' ] = $search;
		return array_values( array_filter( array_map( array( self::class, 'prepare_site' ), get_sites( $args ) ) ) );
	}

	/**
	 * Returns the data of a post or a file.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post The post.
	 * @return array|null The item, or null when the user can not edit it. See get_item_schema().
	 */
	public static function prepare_post( $post ) {
		$url = current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post, 'raw' ) : null;
		if ( ! $url ) {
			return null;
		}
		if ( 'attachment' === $post->post_type ) {
			$image = wp_attachment_is_image( $post ) ? (string) wp_get_attachment_image_url( $post->ID, 'thumbnail' ) : '';
			return self::prepare_item( 'attachment', $post->ID, $image ? __( 'Image' ) : __( 'File' ), $post->post_title, $url, array( 'image' => $image ) );
		}
		$kind   = get_post_type_object( $post->post_type )->labels->singular_name;
		$status = get_post_status_object( get_post_status( $post ) );
		if ( $status && 'publish' !== $status->name ) {
			/* translators: What a search result is. 1: Name of a post type, such as "Page". 2: Status, such as "Draft". */
			$kind = sprintf( _x( '%1$s, %2$s', 'search result' ), $kind, $status->label );
		}
		return self::prepare_item( $post->post_type, $post->ID, $kind, $post->post_title, $url );
	}

	/**
	 * Returns the data of a term or a menu.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Term $term The term.
	 * @return array|null The item, or null when the user can not edit it. See get_item_schema().
	 */
	public static function prepare_term( $term ) {
		if ( 'nav_menu' === $term->taxonomy ) {
			$kind = __( 'Menu' );
			$url  = admin_url( "nav-menus.php?action=edit&menu=$term->term_id" );
		} else {
			$kind = get_taxonomy( $term->taxonomy )->labels->singular_name;
			$url  = html_entity_decode( (string) get_edit_term_link( $term ), ENT_QUOTES, 'UTF-8' );
		}
		return $url ? self::prepare_item( $term->taxonomy, $term->term_id, $kind, $term->name, $url ) : null;
	}

	/**
	 * Returns the data of a user.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_User $user The user.
	 * @return array|null The item, or null when the user can not edit it. See get_item_schema().
	 */
	public static function prepare_user( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return null;
		}
		$url = remove_query_arg( 'wp_http_referer', html_entity_decode( get_edit_user_link( $user->ID ), ENT_QUOTES, 'UTF-8' ) );
		return self::prepare_item( 'user', $user->ID, __( 'User' ), $user->display_name, $url, array( 'path' => $user->user_email ) );
	}

	/**
	 * Returns the data of a site in the network.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site $site The site.
	 * @return array|null The item, or null when the user can not edit it. See get_item_schema().
	 */
	public static function prepare_site( $site ) {
		if ( ! current_user_can( 'manage_sites' ) ) {
			return null;
		}
		$address = untrailingslashit( $site->domain . $site->path );
		$url     = network_admin_url( "site-info.php?id=$site->blog_id" );
		return self::prepare_item( 'site', $site->blog_id, __( 'Site' ), $site->blogname ? $site->blogname : $address, $url, array( 'path' => $address ) );
	}

	/**
	 * Returns the data of an item.
	 *
	 * @since 7.3.0
	 *
	 * @param string     $type  The post type, the taxonomy, `user` or `site`.
	 * @param int|string $id    The ID.
	 * @param string     $kind  The name of the type.
	 * @param string     $title The title.
	 * @param string     $url   The address where the user edits it.
	 * @param array      $more  Optional. The properties that only some have.
	 * @return array The item. See get_item_schema().
	 */
	private static function prepare_item( $type, $id, $kind, $title, $url, $more = array() ) {
		$title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
		return array(
			'name'  => "$type-$id",
			'type'  => $type,
			'kind'  => $kind,
			'label' => '' === $title ? __( '(no title)' ) : $title,
			'url'   => $url,
		) + array_filter( $more );
	}

	/**
	 * Retrieves the schema of an item.
	 *
	 * @since 7.3.0
	 *
	 * @return array Item schema data.
	 */
	public function get_item_schema() {
		$properties = array(
			'name'  => __( 'A name that is only used once.' ),
			'type'  => __( 'The post type, the taxonomy, `user`, `request` or `site`.' ),
			'kind'  => __( 'What it is, such as "Page", with the status of a post that is not published.' ),
			'label' => __( 'The title.' ),
			'url'   => __( 'The address where the user edits it.' ),
			'path'  => __( 'The email address of a user, or the address of a site.' ),
			'image' => __( 'The address of a small version of an image.' ),
		);
		$schema     = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'admin-search-result',
			'type'       => 'object',
			'properties' => array(),
		);
		foreach ( $properties as $name => $description ) {
			$schema['properties'][ $name ] = array(
				'description' => $description,
				'type'        => 'string',
				'context'     => array( 'view' ),
				'readonly'    => true,
			);
		}
		return $this->add_additional_fields_schema( $schema );
	}
}
