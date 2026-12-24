<?php
/**
 * Site drafts: WP_Site_Draft_Preview class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Opens a site draft for one request.
 *
 * There is one rule: a request that shows a site draft saves nothing, except to the site draft. Everything else that it
 * writes to the database is undone at its end, no matter who writes it and how. So nothing in it can change the live
 * site, or store a text that is not published where visitors get it.
 *
 * The site draft is in the address, as `site-draft=<ID>`, so it belongs to one tab of the browser. The key that
 * allows it is in a cookie. Only pages of the site and the REST routes that edit content show a site draft. All
 * others, such as the screens of plugins, orders, settings, and cron, always work with the live site.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Site_Draft_Preview {
	/**
	 * Name of the parameter in the address.
	 *
	 * @since 7.3.0
	 */
	const PARAMETER = 'site-draft';

	/**
	 * Start of the name of the cookies, before the ID of the site draft.
	 *
	 * Page caches in front of WordPress leave out requests with this prefix, because it is the one for
	 * posts with a password.
	 *
	 * @since 7.3.0
	 */
	const COOKIE = 'wp-postpass_site-draft-';

	/**
	 * Custom fields that say something about the work on a post, not about its content.
	 *
	 * @since 7.3.0
	 */
	private const LIVE_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_encloseme', '_pingme', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );

	/**
	 * The site draft that is open.
	 *
	 * @since 7.3.0
	 */
	private static ?WP_Site_Draft $draft = null;

	/**
	 * ID of the site draft that the request asks for, also if it is not open anymore.
	 *
	 * @since 7.3.0
	 */
	private static int $requested = 0;

	/**
	 * Posts whose changes went to the site draft in this request, as keys.
	 *
	 * @since 7.3.0
	 * @var array<int, true>
	 */
	private static array $collected = array();

	/**
	 * Posts that were created in this request, as keys. What changes in them is saved as always.
	 *
	 * @since 7.3.0
	 * @var array<int, true>
	 */
	private static array $created = array();

	/**
	 * Status that a new post gets when the site draft is published.
	 *
	 * @since 7.3.0
	 */
	private static ?string $new_status = null;

	/**
	 * Returns the site draft that is open in this request.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Site_Draft|null Site draft.
	 */
	public static function get_draft(): ?WP_Site_Draft {
		return self::$draft;
	}

	/**
	 * Returns the ID of the site draft that the request asks for.
	 *
	 * @since 7.3.0
	 *
	 * @return int ID, or 0 if it asks for none. The site draft may be published or deleted.
	 */
	public static function get_requested_id(): int {
		return self::$requested;
	}

	/**
	 * Opens the site draft that the request asks for, if its key is right.
	 *
	 * This runs before the object cache starts, because a cache that visitors share must not get any changes.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public static function start(): void {
		global $wpdb;
		$requested = $_GET[ self::PARAMETER ] ?? $_SERVER['HTTP_X_WP_SITE_DRAFT'] ?? '';
		if ( ! is_string( $requested ) || ! preg_match( '/^(\d+)(?:-(\w{32}))?$/', $requested, $matches ) || wp_installing() ) {
			return;
		}
		self::$requested = (int) $matches[1];
		add_action( 'init', array( self::class, 'clean_address' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'refuse_live_write' ), 1, 3 );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_status, post_password, post_excerpt FROM $wpdb->posts WHERE ID = %d AND post_type = %s", self::$requested, WP_Site_Draft::POST_TYPE ) );
		$key = $matches[2] ?? $_COOKIE[ self::COOKIE . self::$requested ] ?? '';
		if ( ! $row || ! is_string( $key ) || ! in_array( $row->post_status, WP_Site_Draft::OPEN, true ) || ! hash_equals( $row->post_password, $key ) ) {
			return;
		}
		$is_write = ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true );
		if ( ! self::is_covered( $is_write, explode( ' ', $row->post_excerpt ) ) ) {
			return;
		}

		self::$draft = new WP_Site_Draft( self::$requested );
		WP_Site_Draft_Sandbox::start( $is_write ? self::$requested : 0 );
		if ( isset( $_GET['site-draft-review'] ) && ! $is_write ) {
			require_once ABSPATH . WPINC . '/class-wp-site-draft-review.php';
			WP_Site_Draft_Review::start( self::$draft, (string) $_GET['site-draft-review'] );
		}
		if ( ! str_starts_with( (string) ( $_GET['site-draft-review'] ?? '' ), 'before:' ) ) {
			self::show();
		}

		// Pages with changes must not be stored for visitors, neither here nor in a page cache.
		add_filter( 'enable_loading_object_cache_dropin', '__return_false' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_action( 'send_headers', array( self::class, 'send_headers' ) );
		add_filter( 'rest_send_nocache_headers', '__return_true' );

		self::toggle_hooks( 'add_filter' );
	}

	/**
	 * Starts or stops to collect what the request changes.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $toggle `add_filter` or `remove_filter`.
	 */
	private static function toggle_hooks( callable $toggle ): void {
		$toggle( 'pre_trash_post', array( self::class, 'trash' ), 10, 2 );
		$toggle( 'pre_delete_post', array( self::class, 'keep_post' ), 10, 2 );
		$toggle( 'created_term', array( self::class, 'keep_term' ), 10, 2 );
		$toggle( 'pre_set_object_terms', array( self::class, 'set_terms' ), 10, 5 );
		foreach ( array( 'add', 'update', 'delete' ) as $action ) {
			$toggle( "{$action}_post_metadata", array( self::class, "{$action}_meta" ), 10, 5 );
		}
	}

	/**
	 * Returns whether only a part of the request works with the site draft, see `run()`.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it is.
	 */
	public static function is_part_of_request(): bool {
		return $GLOBALS['wp_object_cache'] instanceof WP_Site_Draft_Cache;
	}

	/**
	 * Runs a function in a site draft, in the middle of a request that works with the live site.
	 *
	 * The same rule counts as for a whole request: nothing is saved, except to the site draft. When the function returns an
	 * error, the site draft does not change either.
	 *
	 * @since 7.3.0
	 *
	 * @global WP_Object_Cache $wp_object_cache Object cache.
	 *
	 * @param WP_Site_Draft $draft    Site draft.
	 * @param callable      $callback The function.
	 * @return mixed What the function returns, or an error if this is not possible.
	 */
	public static function run( WP_Site_Draft $draft, callable $callback ) {
		if ( self::$draft ) {
			return $draft->id === self::$draft->id ? $callback() : new WP_Error( 'site_draft_other_open', __( 'Another site draft is open already.' ), array( 'status' => 409 ) );
		}
		if ( ! in_array( get_post_status( $draft->id ), WP_Site_Draft::OPEN, true ) ) {
			return new WP_Error( 'site_draft_not_open', __( 'This site draft is published or deleted.' ), array( 'status' => 409 ) );
		}

		require_once ABSPATH . WPINC . '/class-wp-site-draft-cache.php';
		$live_cache                 = $GLOBALS['wp_object_cache'];
		$cache                      = new WP_Site_Draft_Cache();
		$GLOBALS['wp_object_cache'] = $cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- It comes back below.
		if ( ! $cache->is_used() ) {
			$GLOBALS['wp_object_cache'] = $live_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			return new WP_Error( 'site_draft_cache', __( 'The object cache of this site does not work with this. Use the REST API with the parameter `site-draft` instead.' ), array( 'status' => 500 ) );
		}

		self::$draft = $draft;
		$post_ids    = array();
		$result      = new WP_Error( 'site_draft_failed', __( 'That did not work.' ) );
		try {
			WP_Site_Draft_Sandbox::start( $draft->id, false );
			self::toggle_hooks( 'add_filter' );
			self::show();
			$result = $callback();
		} finally {
			$post_ids = WP_Site_Draft_Sandbox::stop( ! is_wp_error( $result ) );
			self::toggle_hooks( 'remove_filter' );
			WP_Site_Draft_Lens::show( array() );
			self::$draft      = null;
			self::$collected  = array();
			self::$created    = array();
			self::$new_status = null;

			$GLOBALS['wp_object_cache'] = $live_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			array_map( 'clean_post_cache', $post_ids );
		}
		return $result;
	}

	/**
	 * Returns whether this request shows and changes the site draft, or always the live site.
	 *
	 * @since 7.3.0
	 *
	 * @param bool     $is_write   Whether the request is for changing something.
	 * @param string[] $rest_bases The REST routes of the post types that site drafts support.
	 * @return bool Whether it does.
	 */
	private static function is_covered( bool $is_write, array $rest_bases ): bool {
		if ( isset( $_GET['meta-box-loader'] ) ) {
			// The editor saves the meta boxes of plugins with a request to the old screen.
			return is_admin();
		}
		if ( is_admin() || wp_doing_cron() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || str_ends_with( $_SERVER['SCRIPT_NAME'] ?? '', '/wp-login.php' ) ) {
			return false;
		}
		$path  = explode( '?', $_SERVER['REQUEST_URI'] ?? '' )[0];
		$route = is_string( $_GET['rest_route'] ?? null ) ? $_GET['rest_route'] : null;
		// The function for the prefix has a filter of plugins, which are not loaded yet.
		if ( null === $route && preg_match( '#/wp-json(/.*)$#', rawurldecode( $path ), $matches ) ) {
			$route = $matches[1];
		}
		if ( null === $route ) {
			return ! $is_write;
		}
		if ( ! preg_match( '#^/(?:wp/v2|wp-block-editor/v1)/([\w-]+)#', $route, $matches ) || 'site-drafts' === $matches[1] ) {
			return false;
		}
		return ! $is_write || in_array( $matches[1], $rest_bases, true ) || str_starts_with( $route, '/wp/v2/block-renderer/' );
	}

	/**
	 * Refuses to save content on the live site, when someone asked to save it in a site draft.
	 *
	 * This is for a tab that is still open after somebody else published the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed           $response Result so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed An error, or the result so far.
	 */
	public static function refuse_live_write( $response, $handler, $request ) {
		$is_content = in_array( explode( '/', $request->get_route() )[3] ?? '', WP_Site_Draft::get_rest_bases(), true );
		if ( self::$draft || ! $is_content || in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) || is_wp_error( $response ) ) {
			return $response;
		}
		return new WP_Error( 'site_draft_not_open', __( 'This site draft is published or deleted. Nothing was saved. Copy your changes, and open the page again to change the live site.' ), array( 'status' => 409 ) );
	}

	/**
	 * Shows the current changes to all queries.
	 *
	 * @since 7.3.0
	 */
	private static function show(): void {
		WP_Site_Draft_Lens::show( WP_Site_Draft::get_new_values( self::$draft->get_changes() ) );
	}

	/**
	 * Remembers the key of a link in a cookie, and goes to the same page with only the ID in its address.
	 *
	 * When the site draft is not open anymore, it goes to the live page.
	 *
	 * @since 7.3.0
	 */
	public static function clean_address(): void {
		$value = $_GET[ self::PARAMETER ] ?? '';
		if ( '' === $value || wp_doing_ajax() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || isset( $_GET['rest_route'] ) || str_contains( $_SERVER['REQUEST_URI'], '/' . rest_get_url_prefix() . '/' ) ) {
			return;
		}
		$draft = new WP_Site_Draft( self::$requested );
		if ( ! self::$draft && in_array( get_post_status( $draft->id ), WP_Site_Draft::OPEN, true ) && ( self::has_key( $draft ) || wp_can_use_site_draft( $draft, 'read' ) ) ) {
			if ( self::has_key( $draft ) ) {
				// A screen of the admin that shows the live site.
				return;
			}
			$value = $draft->id . '-' . $draft->get_key();
		} elseif ( ! self::$draft ) {
			self::set_cookie( self::$requested, '' );
			nocache_headers();
			wp_safe_redirect( remove_query_arg( self::PARAMETER ) );
			exit;
		}
		if ( str_contains( $value, '-' ) ) {
			self::set_cookie( self::$requested, explode( '-', $value )[1] );
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			wp_safe_redirect( add_query_arg( self::PARAMETER, self::$requested ) );
			exit;
		}
	}

	/**
	 * Returns whether the browser has the key of a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft Site draft.
	 * @return bool Whether it has.
	 */
	private static function has_key( WP_Site_Draft $draft ): bool {
		$key = $_COOKIE[ self::COOKIE . $draft->id ] ?? '';
		return is_string( $key ) && hash_equals( $draft->get_key(), $key );
	}

	/**
	 * Returns the site drafts that this browser has the keys of and that are still open.
	 *
	 * @since 7.3.0
	 *
	 * @return int[] IDs of site drafts.
	 */
	public static function get_known_ids(): array {
		$ids = array();
		foreach ( array_keys( $_COOKIE ) as $name ) {
			$id = str_starts_with( $name, self::COOKIE ) ? (int) substr( $name, strlen( self::COOKIE ) ) : 0;
			if ( $id && WP_Site_Draft::POST_TYPE === get_post_type( $id ) && in_array( get_post_status( $id ), WP_Site_Draft::OPEN, true ) && self::has_key( new WP_Site_Draft( $id ) ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Stores the key of a site draft in the browser, or removes it.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $id  ID of the site draft.
	 * @param string $key Key, or an empty string to remove it.
	 */
	private static function set_cookie( int $id, string $key ): void {
		setcookie(
			self::COOKIE . $id,
			$key,
			array(
				'expires'  => '' === $key ? 1 : 0,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Tells caches and search engines that the page is not for everyone.
	 *
	 * @since 7.3.0
	 */
	public static function send_headers(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	/**
	 * Returns whether what changes in a post belongs to the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether it does. Revisions and other types that people do not edit are saved as always.
	 */
	private static function is_supported( int $post_id ): bool {
		$post = isset( self::$created[ $post_id ] ) ? null : get_post( $post_id );
		return $post && WP_Site_Draft::supports( $post );
	}

	/**
	 * Adds new values to the site draft.
	 *
	 * Looking at a page never changes the site draft, also when a plugin counts views in a custom field.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $values  New values, see `WP_Site_Draft::add()`.
	 */
	private static function add( int $post_id, array $values ): void {
		global $wpdb;
		if ( ! isset( self::$created[ $post_id ] ) ) {
			self::$collected[ $post_id ] = true;
		}
		if ( ! WP_Site_Draft_Sandbox::is_writable() || ! is_user_logged_in() ) {
			return;
		}
		WP_Site_Draft_Sandbox::keep( $wpdb->posts, 'post_parent', self::$draft->id );
		WP_Site_Draft_Sandbox::run( static fn() => self::$draft->add( $post_id, $values ) );
		self::show();
		clean_post_cache( $post_id );
	}

	/**
	 * Returns whether a change of this post went to the site draft in this request, so that the live post is the same.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether it did.
	 */
	public static function has_collected( int $post_id ): bool {
		return isset( self::$collected[ $post_id ] );
	}

	/**
	 * Takes over what `wp_insert_post()` is about to save.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id Post ID, or 0 for a new post.
	 * @param array $data    Columns of the post. A new post must not be live yet, so this changes its status.
	 * @return bool Whether nothing is left to save.
	 */
	public static function collect( int $post_id, array &$data ): bool {
		if ( ! self::$draft || ! WP_Site_Draft::supports( (object) $data ) ) {
			return false;
		}
		if ( ! $post_id ) {
			if ( WP_Site_Draft::is_live_status( $data['post_status'] ) ) {
				self::$new_status    = $data['post_status'];
				$data['post_status'] = str_starts_with( $data['post_type'], 'wp_template' ) ? 'site-draft' : 'draft';
			}
			return false;
		}
		$shown  = get_post( $post_id, ARRAY_A );
		$fields = array_diff_key( $data, array_flip( array( 'post_modified', 'post_modified_gmt', 'to_ping', 'pinged', 'post_content_filtered', 'guid' ) ) );
		$fields = array_filter( array_map( 'strval', $fields ), static fn( string $value, string $name ): bool => (string) $shown[ $name ] !== $value, ARRAY_FILTER_USE_BOTH );
		self::add( $post_id, array( 'fields' => $fields ) );
		if ( isset( $_GET['meta-box-loader'] ) ) {
			// Meta boxes of plugins save on these hooks. What they put into custom fields goes to the site draft.
			$post = get_post( $post_id );
			/** This action is documented in wp-includes/post.php */
			do_action( "save_post_{$post->post_type}", $post_id, $post, true );
			/** This action is documented in wp-includes/post.php */
			do_action( 'save_post', $post_id, $post, true );
			/** This action is documented in wp-includes/post.php */
			do_action( 'wp_insert_post', $post_id, $post, true );
		}
		return true;
	}

	/**
	 * Keeps a new post, and adds it to the site draft if it would be live now.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id Post ID.
	 */
	public static function add_new( int $post_id ): void {
		if ( ! self::$draft ) {
			return;
		}
		self::$created[ $post_id ] = true;
		$post                      = get_post( $post_id );
		if ( 'revision' === $post->post_type && ! str_contains( $post->post_name, 'autosave' ) ) {
			// The live post has not changed. It gets its revision when the site draft is published.
			return;
		}
		WP_Site_Draft_Sandbox::keep_post( $post_id );
		if ( null === self::$new_status ) {
			return;
		}
		$status           = self::$new_status;
		self::$new_status = null;
		$fields           = array( 'post_status' => $status );
		if ( '' === $post->post_name ) {
			$fields['post_name'] = wp_unique_post_slug( sanitize_title( $post->post_title, $post_id ), $post_id, $status, $post->post_type, $post->post_parent );
		}
		self::add( $post_id, array( 'fields' => $fields ) );
	}

	/**
	 * Moves a post to the trash in the site draft only.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed   $check Null, unless a plugin decided already.
	 * @param WP_Post $post  Post.
	 * @return mixed The post if the site draft can change it.
	 */
	public static function trash( $check, $post ) {
		if ( null !== $check || ! self::is_supported( $post->ID ) ) {
			return $check;
		}
		self::add( $post->ID, array( 'fields' => array( 'post_status' => 'trash' ) ) );
		return get_post( $post->ID );
	}

	/**
	 * Does not delete posts, because that cannot be undone.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed   $check Null, unless a plugin decided already.
	 * @param WP_Post $post  Post.
	 * @return mixed False if the site draft could change the post.
	 */
	public static function keep_post( $check, $post ) {
		return self::is_supported( $post->ID ) ? false : $check;
	}

	/**
	 * Adds a new value of a custom field to the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $check   Null, unless a plugin decided already.
	 * @param int    $post_id Post ID.
	 * @param string $key     Name of the custom field.
	 * @param mixed  $value   Value.
	 * @param bool   $unique  Whether it can only have one value.
	 * @return mixed Whether it was added, or `$check`.
	 */
	public static function add_meta( $check, $post_id, $key, $value, $unique ) {
		return self::change_meta(
			$check,
			$post_id,
			$key,
			static fn( array $values ): array => $unique && $values ? $values : array( ...$values, (string) maybe_serialize( $value ) )
		);
	}

	/**
	 * Changes a custom field in the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $check    Null, unless a plugin decided already.
	 * @param int    $post_id  Post ID.
	 * @param string $key      Name of the custom field.
	 * @param mixed  $value    Value.
	 * @param mixed  $previous Value to replace, or an empty one for all.
	 * @return mixed Whether it was changed, or `$check`.
	 */
	public static function update_meta( $check, $post_id, $key, $value, $previous ) {
		$new = (string) maybe_serialize( $value );
		$old = '' === $previous || null === $previous ? null : (string) maybe_serialize( $previous );
		return self::change_meta(
			$check,
			$post_id,
			$key,
			static fn( array $values ): array => array_map( static fn( string $item ): string => null === $old || $item === $old ? $new : $item, $values ? $values : array( $new ) )
		);
	}

	/**
	 * Removes a custom field in the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $check   Null, unless a plugin decided already.
	 * @param int    $post_id Post ID.
	 * @param string $key     Name of the custom field.
	 * @param mixed  $value   Value to remove, or an empty one for all.
	 * @param bool   $all     Whether to remove it from all posts.
	 * @return mixed Whether it was removed, or `$check`.
	 */
	public static function delete_meta( $check, $post_id, $key, $value, $all ) {
		if ( $all ) {
			return $check;
		}
		$old = '' === $value || null === $value || false === $value ? null : (string) maybe_serialize( $value );
		return self::change_meta(
			$check,
			$post_id,
			$key,
			static fn( array $values ): array => null === $old ? array() : array_values( array_diff( $values, array( $old ) ) )
		);
	}

	/**
	 * Adds the new values of a custom field to the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $check   Null, unless a plugin decided already.
	 * @param int      $post_id Post ID.
	 * @param string   $key     Name of the custom field.
	 * @param callable $change  Gets all values as they are in the database, and returns the new ones.
	 * @return mixed True if something changed, false if not, or `$check` if this is not for the site draft.
	 */
	private static function change_meta( $check, $post_id, $key, callable $change ) {
		if ( null !== $check || in_array( $key, self::LIVE_META, true ) || str_starts_with( $key, '_uses:' ) || ! self::is_supported( (int) $post_id ) ) {
			return $check;
		}
		update_meta_cache( 'post', array( $post_id ) );
		$old = array_map( 'strval', wp_cache_get( $post_id, 'post_meta' )[ $key ] ?? array() );
		$new = $change( $old );
		if ( $new === $old ) {
			return false;
		}
		self::add( (int) $post_id, array( 'meta' => array( $key => $new ) ) );
		return true;
	}

	/**
	 * Changes the terms of a post in the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param array|WP_Error|null $check    Null, unless a plugin decided already.
	 * @param int                 $post_id  Object ID.
	 * @param array               $terms    IDs, slugs or names of terms.
	 * @param string              $taxonomy Taxonomy.
	 * @param string              $mode     What to do with the terms: `set`, `append`, or `remove`.
	 * @return array|WP_Error|null The term taxonomy IDs, an error, or `$check` if this is not for the site draft.
	 */
	public static function set_terms( $check, $post_id, $terms, $taxonomy, $mode ) {
		if ( null !== $check || ! self::is_supported( (int) $post_id ) ) {
			return $check;
		}
		$ids = array();
		foreach ( $terms as $term ) {
			if ( '' === trim( $term ) ) {
				continue;
			}
			$found = term_exists( $term, $taxonomy );
			if ( ! $found && ! is_int( $term ) && 'remove' !== $mode ) {
				$found = wp_insert_term( $term, $taxonomy );
			}
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( $found ) {
				$ids[] = (int) $found['term_taxonomy_id'];
			}
		}
		$old = array_map( 'intval', wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'tt_ids' ) ) );
		$new = array(
			'set'    => $ids,
			'append' => array( ...$old, ...$ids ),
			'remove' => array_diff( $old, $ids ),
		)[ $mode ];
		$new = array_values( array_unique( $new ) );
		sort( $new );
		sort( $old );
		if ( $new !== $old ) {
			self::add( (int) $post_id, array( 'terms' => array( $taxonomy => $new ) ) );
		}
		return $ids;
	}

	/**
	 * Keeps a new term. It is live right away, but nothing uses it yet.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $term_id Term ID.
	 * @param int $tt_id   Term taxonomy ID.
	 */
	public static function keep_term( $term_id, $tt_id ): void {
		global $wpdb;
		WP_Site_Draft_Sandbox::keep( $wpdb->terms, 'term_id', $term_id );
		WP_Site_Draft_Sandbox::keep( $wpdb->term_taxonomy, 'term_taxonomy_id', $tt_id );
	}
}
