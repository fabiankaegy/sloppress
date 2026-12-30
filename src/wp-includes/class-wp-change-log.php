<?php
/**
 * Changes: WP_Change_Log class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Notes what things were before a change, and brings them back.
 *
 * Each change is a private post. Each field that it changes is one row in its meta, with the value from before and a
 * hash of the value after. The key is the name of the field, so a field that changes several times still has one row.
 * The row is written before the field is saved. When PHP stops in between, the field is what it was, and undoing does
 * nothing.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Change_Log {

	/**
	 * Post type of the changes.
	 *
	 * @since 7.3.0
	 */
	public const POST_TYPE = 'wp_change';

	/**
	 * Start of the meta keys.
	 *
	 * @since 7.3.0
	 */
	private const PREFIX = '_was:';

	/**
	 * Meta key with the apps that made the change, from the outside to the inside.
	 *
	 * @since 7.3.0
	 */
	private const CALLERS_KEY = '_callers';

	/**
	 * Meta key with the ID of the change that took this one back.
	 *
	 * @since 7.3.0
	 */
	private const UNDONE_KEY = '_undone';

	/**
	 * Fields of a post.
	 *
	 * @since 7.3.0
	 */
	private const FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'post_author', 'post_date', 'post_date_gmt', 'post_password', 'menu_order', 'comment_status', 'ping_status' );

	/**
	 * Meta of a post that WordPress has a control for. Registered meta counts too.
	 *
	 * @since 7.3.0
	 */
	private const META = array( '_thumbnail_id', '_wp_attachment_image_alt', '_wp_page_template' );

	/**
	 * Settings that are not registered in every request, or not at all. Registered settings count too.
	 *
	 * @since 7.3.0
	 */
	private const OPTIONS = array( 'blogname', 'blogdescription', 'site_logo', 'site_icon', 'admin_email', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'start_of_week', 'WPLANG', 'default_category', 'default_post_format', 'posts_per_page', 'show_on_front', 'page_on_front', 'page_for_posts', 'blog_public', 'permalink_structure', 'default_ping_status', 'default_comment_status', 'users_can_register', 'default_role', 'site_menu', 'site_facts', 'sticky_posts', 'sidebars_widgets' );

	/**
	 * Fields of a term.
	 *
	 * @since 7.3.0
	 */
	private const TERM_FIELDS = array( 'name', 'slug', 'description', 'parent' );

	/**
	 * Post types that nobody edits.
	 *
	 * @since 7.3.0
	 */
	private const IGNORED_TYPES = array( 'revision', self::POST_TYPE, 'customize_changeset', 'oembed_cache', 'user_request' );

	/**
	 * How long a change is kept, in days.
	 *
	 * @since 7.3.0
	 */
	private const DAYS = 30;

	/**
	 * How many changes a list has.
	 *
	 * @since 7.3.0
	 */
	private const MAX_CHANGES = 20;

	/**
	 * How many names a list has.
	 *
	 * @since 7.3.0
	 */
	private const MAX_NAMES = 50;

	/**
	 * The ID of the current change.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private static $id = '';

	/**
	 * The site of a network where the current change started.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private static $site_id = 0;

	/**
	 * Whether this request is at its end, so that what plugins save now does not belong to the app.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private static $is_request_over = false;

	/**
	 * The title of the current change.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private static $title = '';

	/**
	 * The ID for what an app does in this request without one.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private static $request_id = '';

	/**
	 * The posts of the changes, by the site and the ID of the change.
	 *
	 * @since 7.3.0
	 * @var array<string, int>
	 */
	private static $records = array();

	/**
	 * Whether this class writes something itself.
	 *
	 * @since 7.3.0
	 * @var bool
	 */
	private static $is_writing = false;

	/**
	 * How many posts are being inserted right now. There can be one inside of another.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private static $is_inserting = 0;

	/**
	 * IDs of the posts that are being deleted right now, as keys.
	 *
	 * @since 7.3.0
	 * @var array<int, bool>
	 */
	private static $deleting = array();

	/**
	 * Adds the hooks.
	 *
	 * @since 7.3.0
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_post_type' ), 0 );
		add_action( 'wp_scheduled_delete', array( self::class, 'delete_old' ) );
		// Before WordPress gives the posts of the user to somebody else.
		add_action( 'delete_user', array( self::class, 'delete_of_user' ), 0 );
		add_action( 'remove_user_from_blog', array( self::class, 'delete_of_user' ), 0 );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'shutdown', array( self::class, 'leave' ), PHP_INT_MIN );

		add_action( 'pre_post_insert', static fn() => ++self::$is_inserting, 0, 0 );
		$insert = static function ( bool $is_update ): void {
			self::$is_inserting = max( 0, self::$is_inserting - ( $is_update ? 0 : 1 ) );
		};
		add_action( 'wp_insert_post', static fn( $post_id, $post = null, $is_update = true ) => $insert( (bool) $is_update ), -1, 3 );
		// WordPress ends here for a file.
		add_action( 'add_attachment', static fn() => $insert( false ), -1, 0 );
		add_action( 'add_attachment', static fn( $post_id ) => self::after_new_post( $post_id, get_post( $post_id ), false ), 0 );
		add_action( 'attachment_updated', array( self::class, 'after_post' ), 0, 2 );
		add_action( 'pre_post_update', array( self::class, 'before_post' ), PHP_INT_MAX, 2 );
		add_action( 'post_updated', array( self::class, 'after_post' ), 0, 2 );
		add_action( '_wp_put_post_revision', array( self::class, 'after_revision' ), 0 );
		add_action( 'transition_post_status', array( self::class, 'after_status' ), 0, 3 );
		add_action( 'wp_insert_post', array( self::class, 'after_new_post' ), 0, 3 );
		add_action( 'before_delete_post', array( self::class, 'before_delete' ), 0, 2 );
		add_action( 'delete_attachment', array( self::class, 'before_delete' ), 0, 2 );
		// A plugin can do these actions with fewer arguments than WordPress.
		// WordPress has cleared the cache of a post after the second one, but it only has the first one for files.
		add_action( 'deleted_post', static fn( $post_id, $post = null ) => $post instanceof WP_Post && 'attachment' === $post->post_type && self::is_on( $post ) ? self::note_post( $post, true ) : null, 0, 2 );
		add_action( 'after_delete_post', static fn( $post_id, $post = null ) => $post instanceof WP_Post && self::is_on( $post ) ? self::note_post( $post, true ) : null, 0, 2 );

		// Once before and once after: the first one is there also when PHP stops in between.
		add_action( 'created_term', array( self::class, 'after_new_term' ), 0, 3 );
		add_action( 'edit_terms', static fn( $term_id ) => self::note_term( $term_id, true ), 0 );
		add_action( 'edited_term', static fn( $term_id ) => self::note_term( $term_id, false ), 0 );
		add_action( 'pre_delete_term', array( self::class, 'before_delete_term' ), PHP_INT_MAX, 2 );
		add_action( 'delete_term', static fn( $term_id, $tt_id = 0, $taxonomy = '', $term = null ) => self::is_on() && $term instanceof WP_Term ? self::note_changed_term( $term, 'delete' ) : null, 0, 4 );
		foreach ( array( 'add_term_relationship', 'added_term_relationship', 'delete_term_relationships', 'deleted_term_relationships' ) as $hook ) {
			$is_now = in_array( $hook, array( 'add_term_relationship', 'delete_term_relationships' ), true );
			add_action( $hook, static fn( $post_id, $tt_ids = array(), $taxonomy = '' ) => self::note_terms( $post_id, $taxonomy, $is_now ), 0, 3 );
		}
		add_action( 'add_post_meta', static fn( $post_id, $key = '' ) => self::note_meta( $post_id, $key, true ), 0, 2 );
		foreach ( array( 'added_post_meta', 'update_post_meta', 'updated_post_meta', 'delete_post_meta', 'deleted_post_meta' ) as $hook ) {
			$is_now = in_array( $hook, array( 'update_post_meta', 'delete_post_meta' ), true );
			add_action( $hook, static fn( $meta_id, $post_id = 0, $key = '' ) => self::note_meta( $post_id, $key, $is_now ), 0, 3 );
		}

		add_action( 'update_option', static fn( $name, ...$values ) => 2 === count( $values ) ? self::note_option( $name, array( 'value' => $values[0] ), $values[1] ) : null, 0, 3 );
		add_action( 'add_option', static fn( $name, ...$values ) => $values ? self::note_option( $name, array(), $values[0] ) : null, 0, 2 );
		add_action( 'delete_option', static fn( $name ) => self::note_option( $name, array( 'value' => get_option( $name ) ), null ), 0 );
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $hook ) {
			add_action( $hook, static fn( $name ) => self::after_option( $name, 'deleted_option' === $hook ? 'delete' : 'update' ), 0 );
		}

		self::add_sentences();
	}

	/**
	 * Adds the hooks for what can not go back.
	 *
	 * @since 7.3.0
	 */
	private static function add_sentences(): void {
		/* translators: %s: Subject of an email. */
		add_action( 'wp_mail_succeeded', static fn( $mail ) => self::note( static fn() => sprintf( __( 'An email was sent: “%s”.' ), $mail['subject'] ) ) );
		add_action( 'user_register', static fn( $id ) => self::note( static fn() => self::get_user_sentences( get_userdata( $id )->user_login )['create'] ) );
		add_action( 'profile_update', static fn( $id ) => self::note( static fn() => self::get_user_sentences( get_userdata( $id )->user_login )['update'] ) );
		add_action( 'deleted_user', static fn( $id, $reassign = null, $user = null ) => self::note( static fn() => self::get_user_sentences( (string) ( $user->user_login ?? $id ) )['delete'] ), 10, 3 );
		/* translators: %s: Name of a person. */
		add_action( 'wp_insert_comment', static fn( $id, $comment = null ) => self::note( static fn() => sprintf( __( 'A comment by “%s” was added.' ), $comment->comment_author ?? get_comment_author( $id ) ) ), 10, 2 );
		/* translators: %s: Name of a person. */
		add_action( 'transition_comment_status', static fn( $status, $before = '', $comment = null ) => $comment ? self::note( static fn() => sprintf( __( 'The status of a comment by “%s” was changed.' ), $comment->comment_author ) ) : null, 10, 3 );
		/* translators: %s: File of a plugin. */
		add_action( 'activated_plugin', static fn( $plugin ) => self::note( static fn() => sprintf( __( 'The plugin “%s” was activated.' ), $plugin ) ) );
		/* translators: %s: File of a plugin. */
		add_action( 'deactivated_plugin', static fn( $plugin ) => self::note( static fn() => sprintf( __( 'The plugin “%s” was deactivated.' ), $plugin ) ) );
		/* translators: %s: Name of a theme. */
		add_action( 'switch_theme', static fn( $name ) => self::note( static fn() => sprintf( __( 'The theme “%s” was activated.' ), $name ) ) );
	}

	/**
	 * Registers the post type.
	 *
	 * @since 7.3.0
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'            => __( 'Changes' ),
				'public'           => false,
				'show_in_rest'     => false,
				'rewrite'          => false,
				'query_var'        => false,
				'can_export'       => false,
				'delete_with_user' => true,
				'supports'         => array( 'title', 'author' ),
			)
		);
	}

	/**
	 * Deletes changes that are too old.
	 *
	 * @since 7.3.0
	 */
	public static function delete_old(): void {
		$ids = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'numberposts' => 500,
				'fields'      => 'ids',
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'date_query'  => array(
					'column' => 'post_date_gmt',
					'before' => self::DAYS . ' days ago',
				),
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Ends the current change, also when a callback did not come back, because it called `exit`.
	 *
	 * @since 7.3.0
	 */
	public static function leave(): void {
		self::$id              = '';
		self::$title           = '';
		self::$is_writing      = false;
		self::$is_request_over = true;
	}

	/**
	 * Deletes the changes of a user on this site.
	 *
	 * @since 7.3.0
	 *
	 * @param int $user_id ID of the user.
	 * @return int How many there were.
	 */
	public static function delete_of_user( $user_id ): int {
		$ids = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'author'      => (int) $user_id,
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		return count( $ids );
	}

	/**
	 * Adds the changes to the export of personal data.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $exporters Exporters.
	 * @return array[] Exporters.
	 */
	public static function add_exporter( $exporters ) {
		$exporters['wordpress-changes'] = array(
			'exporter_friendly_name' => __( 'Changes by Apps and Agents' ),
			'callback'               => static function ( $email ): array {
				$user    = get_user_by( 'email', $email );
				$records = $user ? get_posts(
					array(
						'post_type'   => self::POST_TYPE,
						'author'      => $user->ID,
						'numberposts' => -1,
					)
				) : array();
				return array(
					'data' => array_map(
						static function ( WP_Post $record ): array {
							$changes = self::read( $record );
							$titles  = array_filter( array_map( 'get_the_title', array_keys( $changes['posts'] ) ) );
							$fields  = array(
								__( 'Request' ) => $record->post_title,
								__( 'Date' )    => $record->post_date_gmt,
								__( 'Changed' ) => implode( ', ', array_merge( $titles, array_keys( $changes['options'] ), $changes['notes'] ) ),
							);
							return array(
								'group_id'    => 'changes',
								'group_label' => __( 'Changes by Apps and Agents' ),
								'item_id'     => "change-{$record->post_name}",
								'data'        => array_map(
									static fn( string $name, string $value ): array => compact( 'name', 'value' ),
									array_keys( $fields ),
									$fields
								),
							);
						},
						$records
					),
					'done' => true,
				);
			},
		);
		return $exporters;
	}

	/**
	 * Lets the eraser of personal data delete the changes.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $erasers Erasers.
	 * @return array[] Erasers.
	 */
	public static function add_eraser( $erasers ) {
		$erasers['wordpress-changes'] = array(
			'eraser_friendly_name' => __( 'Changes by Apps and Agents' ),
			'callback'             => static function ( $email ): array {
				$user = get_user_by( 'email', $email );
				return array(
					'items_removed'  => $user ? self::delete_of_user( $user->ID ) : 0,
					'items_retained' => false,
					'messages'       => array(),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}

	/**
	 * Runs something as part of a change.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_run_as_change()
	 *
	 * @param string   $id       ID.
	 * @param callable $callback What to run.
	 * @param string   $title    What the person asked for.
	 * @param bool     $is_run   Optional. Whether this is a run. It keeps its ID also inside of another change, because
	 *                           any request can work on it. Default false.
	 * @return mixed What the callback returns, or a WP_Error.
	 */
	public static function run( string $id, callable $callback, string $title, bool $is_run = false ) {
		if ( '' !== self::$id && ! $is_run ) {
			return $callback();
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $id ) ) {
			return new WP_Error( 'change_invalid_id', __( 'The ID of a change can have up to 64 letters, numbers, hyphens, and underscores.' ), array( 'status' => 400 ) );
		}
		$id     = strtolower( $id );
		$record = self::find( $id );
		if ( $record && ! self::is_own( $record ) ) {
			return new WP_Error( 'change_forbidden', __( 'This change belongs to somebody else.' ), array( 'status' => 403 ) );
		}

		$outer = array( self::$id, self::$title, self::$site_id );
		if ( '' === self::$id ) {
			// In case the database refused a post before.
			self::$is_inserting = 0;
			self::$deleting     = array();
		}
		self::$id      = $id;
		self::$title   = $title;
		self::$site_id = get_current_blog_id();
		try {
			return $callback();
		} catch ( WP_Change_Not_Noted_Exception $exception ) {
			return $exception->report();
		} finally {
			list( self::$id, self::$title, self::$site_id ) = $outer;
		}
	}

	/**
	 * Returns the ID of the current change.
	 *
	 * @since 7.3.0
	 *
	 * @return string ID, or an empty string.
	 */
	public static function get_id(): string {
		if ( '' === self::$id && ! self::$is_request_over && self::get_callers() ) {
			if ( ! self::$request_id ) {
				self::$request_id = wp_generate_uuid4();
				// The first one is where the request started.
				self::$site_id = (int) ( $GLOBALS['_wp_switched_stack'][0] ?? get_current_blog_id() );
			}
			return self::$request_id;
		}
		return self::$id;
	}

	/**
	 * Returns the apps and models that something runs for.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] Callers. Empty for a person.
	 */
	private static function get_callers(): array {
		return function_exists( 'wp_get_ability_callers' ) ? wp_get_ability_callers() : array();
	}

	/**
	 * Whether a change belongs to whoever asks now.
	 *
	 * A person has everything that was done for them. An app only has what it did itself.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $record The change.
	 */
	private static function is_own( WP_Post $record ): bool {
		if ( ! get_current_user_id() || get_current_user_id() !== (int) $record->post_author ) {
			return false;
		}
		return ! self::get_callers() || self::get_app() === self::get_app( (array) get_post_meta( $record->ID, self::CALLERS_KEY, true ) );
	}

	/**
	 * Returns which app something is done for.
	 *
	 * @since 7.3.0
	 *
	 * @param array[]|null $callers Optional. What `wp_get_ability_callers()` returned. Default is now.
	 * @return string[] Its type and ID. Both are empty for a person.
	 */
	public static function get_app( ?array $callers = null ): array {
		$callers ??= self::get_callers();
		return array( (string) ( $callers[0]['type'] ?? '' ), (string) ( $callers[0]['id'] ?? '' ) );
	}

	/**
	 * Whether to note something now.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post|null $post Optional. The post that it is about.
	 */
	private static function is_on( ?WP_Post $post = null ): bool {
		return ! self::$is_writing && ( ! $post || ! in_array( $post->post_type, self::IGNORED_TYPES, true ) ) && '' !== self::get_id();
	}

	/**
	 * Returns a post if something about it has to be noted now.
	 *
	 * Without a change, this does not even look for the post, because these hooks run all the time.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id ID of the post.
	 */
	private static function get_noted_post( $post_id ): ?WP_Post {
		$post = self::is_on() ? get_post( $post_id ) : null;
		return $post && self::is_on( $post ) ? $post : null;
	}

	/**
	 * Finds a change.
	 *
	 * @since 7.3.0
	 *
	 * @param string $id ID.
	 * @return WP_Post|null The change, also of somebody else.
	 */
	private static function find( string $id ): ?WP_Post {
		$key    = get_current_blog_id() . ":{$id}";
		$record = isset( self::$records[ $key ] ) ? get_post( self::$records[ $key ] ) : null;
		if ( ! $record || self::POST_TYPE !== $record->post_type || $id !== $record->post_name ) {
			$posts  = get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'name'        => $id,
					'numberposts' => 1,
				)
			);
			$record = $posts[0] ?? null;
			if ( $record ) {
				self::$records[ $key ] = $record->ID;
			}
		}
		return $record;
	}

	/**
	 * Notes a value.
	 *
	 * @since 7.3.0
	 *
	 * @param string $key    What it is about, such as `post:12:post_title`.
	 * @param array  $before The value from before, as `value`. Empty if there was none.
	 * @param mixed  $after  The value after.
	 * @param bool   $is_now Optional. Whether `$before` is the value right now, before it changes. Default false.
	 */
	private static function write( string $key, array $before, $after, bool $is_now = false ): void {
		self::$is_writing = true;
		try {
			self::write_row( $key, $before, $after, $is_now );
			if ( is_multisite() && get_current_blog_id() !== self::$site_id ) {
				// Each site has its own part. The one where it started knows the others.
				$site_id = get_current_blog_id();
				switch_to_blog( self::$site_id );
				try {
					self::write_row( "site:{$site_id}", array( 'value' => $site_id ), '' );
				} finally {
					restore_current_blog();
				}
			}
		} finally {
			self::$is_writing = false;
		}
	}

	/**
	 * Writes a row on the current site.
	 *
	 * @since 7.3.0
	 *
	 * @param string $key    What it is about.
	 * @param array  $before The value from before.
	 * @param mixed  $after  The value after.
	 * @param bool   $is_now Optional. Whether `$before` is the value right now. Default false.
	 */
	private static function write_row( string $key, array $before, $after, bool $is_now = false ): void {
		$id     = self::get_id();
		$record = self::find( $id );
		if ( $record ) {
			$record_id = $record->ID;
		} else {
			$callers   = self::get_callers();
			$names     = array_filter( array_column( $callers, 'name' ) );
			$data      = wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'post_name'   => $id,
					'post_title'  => sanitize_text_field( '' === self::$title ? (string) reset( $names ) : self::$title ),
				)
			);
			$record_id = self::write_surely(
				static function () use ( $data ) {
					$post_id = wp_insert_post( $data );
					return $post_id ? $post_id : false;
				}
			);
			// Not with the post, because nobody gets to know when that is refused. An app could not find its own change then.
			$callers = array_map( static fn( array $caller ): array => array_intersect_key( $caller, array_flip( array( 'type', 'id' ) ) ), $callers );
			self::write_surely( static fn() => add_post_meta( $record_id, self::CALLERS_KEY, wp_slash( $callers ), true ) );
			self::$records[ get_current_blog_id() . ":{$id}" ] = $record_id;
		}
		if ( str_starts_with( $key, 'item:' ) ) {
			// This is what people read, and not a value that can go back.
			self::set_row( $record_id, $key, $before, is_array( self::get_row( $record_id, $key ) ) );
			return;
		}
		$row      = self::get_row( $record_id, $key );
		$is_there = is_array( $row );
		if ( $is_there ) {
			// Only the first one was there before the change. What somebody else did since must not go back with it.
			$current = $is_now ? self::get_value( $before, 'post_content' ) : null;
			$before  = null === $current || self::get_hash( $current ) === $row['after'] ? $row['before'] : self::get_value_without_change( $key, $row, $before );
		}
		$row = array(
			'before' => $before,
			'after'  => self::get_hash( $after ),
		);
		if ( str_ends_with( $key, ':post_content' ) || ( str_starts_with( $key, 'meta:' ) && str_ends_with( $key, ':' . WP_Block_Footnotes::META_KEY ) ) ) {
			// Single blocks can go back later, also when others are different by then.
			$row['left'] = array( 'value' => $after );
		}
		self::set_row( $record_id, $key, $row, $is_there );
	}

	/**
	 * Reads rows of a change.
	 *
	 * `get_post_meta()` reads all of them again after each write, with the content of each post.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int      $record_id ID of the change.
	 * @param string[] $keys      What they are about.
	 * @return array[] The rows that are there, by their key.
	 */
	private static function get_rows( int $record_id, array $keys ): array {
		global $wpdb;

		$rows    = array();
		$names   = array_map( static fn( string $key ): string => self::PREFIX . $key, $keys );
		$places  = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key IN ( $places )", $record_id, ...$names ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		foreach ( $results as $result ) {
			$rows[ substr( $result->meta_key, strlen( self::PREFIX ) ) ] = maybe_unserialize( $result->meta_value );
		}
		return array_filter( $rows, 'is_array' );
	}

	/**
	 * Reads one row of a change.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $record_id ID of the change.
	 * @param string $key       What it is about.
	 * @return array|null The row, or null if there is none.
	 */
	private static function get_row( int $record_id, string $key ): ?array {
		return self::get_rows( $record_id, array( $key ) )[ $key ] ?? null;
	}

	/**
	 * Tries a write until the database takes it.
	 *
	 * When many write at the same time, the database can end one of them. Without its row, the change that comes next could
	 * not go back, and nobody would know. So it is better when it does not happen.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param callable $write Returns false when it did not work.
	 * @return mixed What it returned.
	 *
	 * @throws WP_Change_Not_Noted_Exception When it does not work at all.
	 */
	private static function write_surely( callable $write ) {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		try {
			for ( $attempt = 0; $attempt < 10; $attempt++ ) {
				if ( $attempt ) {
					usleep( random_int( 1000, 10000 * $attempt ) );
				}
				$result = $write();
				// An update that changes nothing returns 0, and is fine.
				if ( false !== $result ) {
					return $result;
				}
			}
			throw new WP_Change_Not_Noted_Exception( $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Only for the error log.
		} finally {
			$wpdb->suppress_errors( $suppress );
		}
	}

	/**
	 * Writes one row of a change.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $record_id ID of the change.
	 * @param string $key       What it is about.
	 * @param array  $row       The row.
	 * @param bool   $is_there  Whether there is one already.
	 *
	 * @throws WP_Change_Not_Noted_Exception When the database refuses it.
	 */
	private static function set_row( int $record_id, string $key, array $row, bool $is_there ): void {
		global $wpdb;

		$where = array(
			'post_id'  => $record_id,
			'meta_key' => self::PREFIX . $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		);
		$value = array( 'meta_value' => maybe_serialize( $row ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		$write = static fn() => $is_there ? $wpdb->update( $wpdb->postmeta, $value, $where ) : $wpdb->insert( $wpdb->postmeta, $where + $value );
		self::write_surely( $write );
		wp_cache_delete( $record_id, 'post_meta' );
	}

	/**
	 * Returns a value that `keep()` has stored.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $kept  The `value`, or the ID of a `revision`.
	 * @param string $field Name of the field in the revision.
	 * @return mixed The value. Null if there was none, or if the revision was deleted.
	 */
	private static function get_value( array $kept, string $field ) {
		return $kept['value'] ?? get_post( $kept['revision'] ?? 0 )->$field ?? null;
	}

	/**
	 * Returns what a value would be now without the change, when somebody else has changed it in between.
	 *
	 * @since 7.3.0
	 *
	 * @param string $key What it is about.
	 * @param array  $row The row until now.
	 * @param array  $now The value now, as in `keep()`.
	 * @return array The value from before, as in `keep()`.
	 */
	private static function get_value_without_change( string $key, array $row, array $now ): array {
		if ( ! str_ends_with( $key, ':post_content' ) ) {
			return $now;
		}
		$result = self::take_back_content( (int) explode( ':', $key )[1], $row, (string) self::get_value( $now, 'post_content' ) );
		return $result ? array( 'value' => $result['content'] ) : $now;
	}

	/**
	 * Takes the change of some content back, block by block, or each style on its own.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $post_id ID of the post.
	 * @param array  $row     The row of the content.
	 * @param string $now     The content now.
	 * @return array|null The new `content`, and the names of what stays in `left`. Null if this is not possible.
	 */
	private static function take_back_content( int $post_id, array $row, string $now ): ?array {
		$before = self::get_value( $row['before'], 'post_content' );
		$after  = self::get_value( $row['left'] ?? array(), 'post_content' );
		if ( ! is_string( $before ) || ! is_string( $after ) ) {
			return null;
		}
		$post_type = (string) get_post_type( $post_id );
		if ( 'wp_global_styles' !== $post_type ) {
			WP_Block_Markup::load();
			return WP_Block_Markup_Undo::take_back( $before, $after, $now, $post_type );
		}
		$values = array_map( static fn( string $json ) => json_decode( $json, true ), array( $before, $after, $now ) );
		if ( count( array_filter( $values, 'is_array' ) ) < 3 ) {
			return null;
		}
		WP_Block_Markup::load();
		$result = WP_Block_Markup_Undo::take_back_value( ...$values );
		return array(
			'content' => array() === $result['left'] || $result['value'] !== $values[2] ? (string) wp_json_encode( $result['value'] ) : $now,
			'left'    => $result['left'],
		);
	}

	/**
	 * Takes the change of a text with footnotes back.
	 *
	 * The notes are in the text for this. So a note goes back with its block, and other numbers make no difference.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post The post now.
	 * @param array   $rows Rows in `post` and `meta`.
	 * @return array|null The new `content`, the new `notes` as a meta value, and the names of what stays in `left`. Null if
	 *                    this is not about footnotes.
	 */
	private static function take_back_footnotes( WP_Post $post, array $rows ): ?array {
		$content = $rows['post']['post_content'] ?? null;
		$notes   = $rows['meta'][ WP_Block_Footnotes::META_KEY ] ?? null;
		if ( ( ! $content && ! $notes ) || ! WP_Block_Footnotes::is_supported( $post->post_type ) ) {
			return null;
		}
		$now  = WP_Block_Footnotes::get_notes( $post->ID );
		$join = static function ( string $part ) use ( $post, $content, $notes, $now ): ?string {
			$text = $content ? self::get_value( $content[ $part ] ?? array(), 'post_content' ) : $post->post_content;
			// The others can be from somebody else.
			$all = ( $notes ? WP_Block_Footnotes::decode( $notes[ $part ]['value'][0] ?? '' ) : array() ) + $now;
			return is_string( $text ) ? WP_Block_Footnotes::join( $text, $all ) : null;
		};
		if ( ! $notes && ! $now ) {
			return null;
		}
		$before = $join( 'before' );
		$left   = $join( 'left' );
		if ( null === $before || null === $left ) {
			return null;
		}
		WP_Block_Markup::load();
		$result = WP_Block_Markup_Undo::take_back( $before, $left, WP_Block_Footnotes::join( $post->post_content, $now ), $post->post_type );
		$parts  = WP_Block_Footnotes::split( $result['content'], $now, $post->post_type );
		return is_wp_error( $parts ) ? null : array(
			'content' => $parts['content'],
			'notes'   => WP_Block_Footnotes::encode( $parts['notes'] ),
			'left'    => $result['left'],
		);
	}

	/**
	 * Notes the revision that has the content as a change left it, so that people can look at it.
	 *
	 * @since 7.3.0
	 *
	 * @param int $revision_id ID of the revision.
	 */
	public static function after_revision( $revision_id ): void {
		$revision = self::is_on() ? get_post( $revision_id ) : null;
		$record   = $revision && ! wp_is_post_autosave( $revision ) ? self::find( self::get_id() ) : null;
		$key      = $revision ? "post:{$revision->post_parent}:post_content" : '';
		$row      = $record ? self::get_row( $record->ID, $key ) : null;
		if ( ! $row || self::get_hash( $revision->post_content ) !== $row['after'] ) {
			return;
		}
		$row['revision'] = $revision->ID;
		if ( wp_revisions_to_keep( get_post( $revision->post_parent ) ) < 0 ) {
			// Nobody deletes it, so it does not have to be here too.
			$row['left'] = array( 'revision' => $revision->ID );
		}
		try {
			self::set_row( $record->ID, $key, $row, true );
		} catch ( WP_Change_Not_Noted_Exception $exception ) {
			// The log has the content itself, which only takes more room.
			return;
		}
	}

	/**
	 * Returns a hash of a value.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value Value.
	 */
	private static function get_hash( $value ): string {
		// The database returns numbers as text.
		return md5( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
	}

	/**
	 * Notes an item after it was changed, and tells it to whoever shows the progress.
	 *
	 * @since 7.3.0
	 *
	 * @param string $kind   What it is: `post`, `term` or `option`.
	 * @param array  $item   The item with its `type`, `id` and `title`.
	 * @param string $action `create`, `update`, `trash`, or `delete`.
	 */
	private static function note_item( string $kind, array $item, string $action ): void {
		$key    = "item:{$kind}:{$item['id']}";
		$record = self::find( self::get_id() );
		$old    = $record ? self::get_row( $record->ID, $key ) : null;
		if ( $old && ( $action === $old['action'] || ( 'update' === $action && 'create' === $old['action'] ) ) ) {
			return;
		}
		$item = array_intersect_key( $item, array_flip( array( 'type', 'id', 'title' ) ) ) + array( 'action' => $action );
		self::write( $key, $item, '' );

		/**
		 * Fires after an item was changed for an app or an agent, as part of a change that can be undone.
		 *
		 * It fires once for each item of a change, and again only when the action is another one, for example when a post
		 * is updated first and moved to the trash later.
		 *
		 * @since 7.3.0
		 *
		 * @param array  $item {
		 *     The item.
		 *
		 *     @type string     $type   Post type, taxonomy, or `option`.
		 *     @type int|string $id     ID of the post or term, or name of the setting.
		 *     @type string     $title  Its title right after the change. Nobody can look it up after it was deleted.
		 *     @type string     $action `create`, `update`, `trash`, or `delete`.
		 *     @type int        $site   ID of the site, if it is another one of a network.
		 * }
		 * @param string $change ID of the change, see wp_run_as_change().
		 */
		do_action( 'wp_change_noted', $item + self::get_site_of_item(), self::get_id() );
	}

	/**
	 * Notes a post after it was changed.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post       Post.
	 * @param bool    $is_deleted Optional. Whether it was deleted for good. Default false.
	 */
	private static function note_post( WP_Post $post, bool $is_deleted = false ): void {
		if ( ! $is_deleted && ( self::$is_inserting || isset( self::$deleting[ $post->ID ] ) ) ) {
			// Its terms and its meta come first when it is added, and go first when it is deleted.
			return;
		}
		unset( self::$deleting[ $post->ID ] );
		$record = self::find( self::get_id() );
		$has    = static fn( string $key ): bool => $record && null !== self::get_row( $record->ID, $key );
		$action = $has( "new:{$post->ID}" ) ? 'create' : 'update';
		if ( $is_deleted ) {
			$action = 'delete';
		} elseif ( 'trash' === $post->post_status && $has( "post:{$post->ID}:post_status" ) ) {
			$action = 'trash';
		}
		self::note_item(
			'post',
			array(
				'type'  => $post->post_type,
				'id'    => $post->ID,
				'title' => $post->post_title,
			),
			$action
		);
	}

	/**
	 * Returns the sentences about a user. Whoever shows the user in another way can leave them out.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name The login name.
	 * @return array<string, string> The sentences, by `create`, `update` and `delete`.
	 */
	public static function get_user_sentences( string $name ): array {
		return array(
			/* translators: %s: Name of a user. */
			'create' => sprintf( __( 'The user “%s” was added.' ), $name ),
			/* translators: %s: Name of a user. */
			'update' => sprintf( __( 'The user “%s” was changed.' ), $name ),
			/* translators: %s: Name of a user. */
			'delete' => sprintf( __( 'The user “%s” was deleted.' ), $name ),
		);
	}

	/**
	 * Notes a sentence about something that can not go back.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $get_text Returns the sentence.
	 */
	private static function note( callable $get_text ): void {
		if ( self::is_on() ) {
			$text = $get_text();
			self::write( 'note:' . md5( $text ), array( 'value' => $text ), '' );
		}
	}

	/**
	 * Notes the fields of a post before they change.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id ID of the post.
	 * @param array $data    The new fields.
	 */
	public static function before_post( $post_id, $data = array() ): void {
		$post = self::get_noted_post( $post_id );
		if ( ! $post ) {
			return;
		}
		foreach ( self::FIELDS as $field ) {
			if ( isset( $data[ $field ] ) && (string) $post->$field !== (string) $data[ $field ] ) {
				self::write( "post:{$post->ID}:{$field}", self::keep( $post, $field ), $data[ $field ], true );
			}
		}
	}

	/**
	 * Returns how to find a field again.
	 *
	 * Content can be long. When a revision has it, and none is ever deleted, its ID is enough.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $field Name of the field.
	 * @return array The `value`, or the ID of a `revision`.
	 */
	private static function keep( WP_Post $post, string $field ): array {
		if ( 'post_content' === $field && wp_revisions_to_keep( $post ) < 0 ) {
			$revisions = wp_get_post_revisions( $post, array( 'posts_per_page' => 1 ) );
			$revision  = reset( $revisions );
			if ( $revision && $revision->post_content === $post->post_content && ! wp_is_post_autosave( $revision ) ) {
				return array( 'revision' => $revision->ID );
			}
		}
		return array( 'value' => $post->$field );
	}

	/**
	 * Notes what a post is after a change, because plugins and the database can change it once more.
	 *
	 * @since 7.3.0
	 *
	 * @param int     $post_id ID of the post.
	 * @param WP_Post $post    The post after the change.
	 */
	public static function after_post( $post_id, $post = null ): void {
		$post ??= get_post( $post_id );
		if ( ! $post || ! self::is_on( $post ) ) {
			return;
		}
		$record = self::find( self::get_id() );
		if ( ! $record ) {
			return;
		}
		$get_key    = static fn( string $field ): string => "post:{$post_id}:{$field}";
		$rows       = self::get_rows( $record->ID, array( "new:{$post_id}", ...array_map( $get_key, self::FIELDS ) ) );
		$is_changed = false;
		foreach ( self::FIELDS as $field ) {
			$row        = $rows[ $get_key( $field ) ] ?? null;
			$is_changed = $is_changed || $row;
			if ( $row && self::get_hash( $post->$field ) !== $row['after'] ) {
				self::write( $get_key( $field ), $row['before'], $post->$field );
			}
		}
		if ( isset( $rows[ "new:{$post_id}" ] ) ) {
			self::write( "new:{$post_id}", array(), self::get_state( $post ) );
		}
		if ( $is_changed ) {
			self::note_post( $post );
		}
	}

	/**
	 * Notes a new status, because `wp_publish_post()` writes it into the database directly.
	 *
	 * @since 7.3.0
	 *
	 * @param string  $status New status.
	 * @param string  $before Old status.
	 * @param WP_Post $post   Post.
	 */
	public static function after_status( $status, $before = '', $post = null ): void {
		if ( $post && $status !== $before && 'new' !== $before && 'auto-draft' !== $before && self::is_on( $post ) ) {
			self::write( "post:{$post->ID}:post_status", array( 'value' => $before ), $status );
			self::note_post( $post );
		}
	}

	/**
	 * Notes a new post.
	 *
	 * @since 7.3.0
	 *
	 * @param int     $post_id   ID of the post.
	 * @param WP_Post $post      Post.
	 * @param bool    $is_update Whether it was there before.
	 */
	public static function after_new_post( $post_id, $post = null, $is_update = true ): void {
		// The one for the global styles is there as soon as somebody reads them.
		if ( $post && ! $is_update && 'auto-draft' !== $post->post_status && 'wp_global_styles' !== $post->post_type && self::is_on( $post ) ) {
			self::write( "new:{$post_id}", array(), self::get_state( $post ) );
			self::note_post( $post );
		}
	}

	/**
	 * Returns what somebody would lose with a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return string[] Values.
	 */
	private static function get_state( WP_Post $post ): array {
		return array( $post->post_title, $post->post_content, $post->post_excerpt );
	}

	/**
	 * Notes a post that is deleted for good.
	 *
	 * @since 7.3.0
	 *
	 * @param int     $post_id ID of the post.
	 * @param WP_Post $post    Post.
	 */
	public static function before_delete( $post_id, $post = null ): void {
		$post ??= get_post( $post_id );
		if ( $post && self::is_on( $post ) ) {
			self::$deleting[ $post->ID ] = true;
			/* translators: %s: Title of a post or a file. */
			self::note( static fn() => sprintf( __( '“%s” was deleted permanently.' ), $post->post_title ) );
		}
	}

	/**
	 * Notes the terms of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $post_id  ID of the post.
	 * @param string $taxonomy Taxonomy.
	 * @param bool   $is_now   Whether this is before they change.
	 */
	private static function note_terms( $post_id, $taxonomy, bool $is_now ): void {
		$post = self::get_noted_post( $post_id );
		// The objects of a taxonomy can be something else, such as users.
		if ( $post && is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			$terms = self::get_terms( $post_id, $taxonomy );
			self::write( "terms:{$post_id}:{$taxonomy}", array( 'value' => $terms ), $terms, $is_now );
			if ( ! $is_now ) {
				self::note_post( $post );
			}
		}
	}

	/**
	 * Returns the terms that a post has now.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $post_id  ID of the post.
	 * @param string $taxonomy Taxonomy.
	 * @return int[] IDs of the terms in the taxonomy.
	 */
	private static function get_terms( int $post_id, string $taxonomy ): array {
		global $wpdb;

		// Not from the cache, because WordPress clears it after the hooks.
		return self::sort( $wpdb->get_col( $wpdb->prepare( "SELECT r.term_taxonomy_id FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d AND t.taxonomy = %s", $post_id, $taxonomy ) ) );
	}


	/**
	 * Returns a term if something about it has to be noted now.
	 *
	 * @since 7.3.0
	 *
	 * @param int $term_id ID of the term.
	 */
	private static function get_noted_term( $term_id ): ?WP_Term {
		$term = self::is_on() ? get_term( (int) $term_id ) : null;
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Notes a new term.
	 *
	 * @since 7.3.0
	 *
	 * @param int $term_id ID of the term.
	 */
	public static function after_new_term( $term_id ): void {
		$term = self::get_noted_term( $term_id );
		// WordPress adds these on its own, and nobody sees them.
		if ( $term && ! in_array( $term->taxonomy, array( 'wp_theme', 'wp_template_part_area' ), true ) ) {
			self::write( "term:{$term_id}:new", array(), $term->name );
			self::note_changed_term( $term, 'create' );
		}
	}

	/**
	 * Notes the fields of a term, before and after they change.
	 *
	 * @since 7.3.0
	 *
	 * @param int  $term_id ID of the term.
	 * @param bool $is_now  Whether this is before they change.
	 */
	private static function note_term( $term_id, bool $is_now ): void {
		$term = self::get_noted_term( $term_id );
		foreach ( $term ? self::TERM_FIELDS : array() as $field ) {
			self::write( "term:{$term_id}:{$field}", array( 'value' => $term->$field ), $term->$field, $is_now );
		}
		if ( $term && ! $is_now ) {
			self::note_changed_term( $term, 'update' );
		}
	}

	/**
	 * Notes a term after it was changed.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Term $term   Term.
	 * @param string  $action See `note_item()`.
	 */
	private static function note_changed_term( WP_Term $term, string $action ): void {
		self::note_item(
			'term',
			array(
				'type'  => $term->taxonomy,
				'id'    => $term->term_id,
				'title' => $term->name,
			),
			$action
		);
	}

	/**
	 * Notes a term before it is deleted. The hooks for the terms of a post note where it was.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $term_id  ID of the term.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function before_delete_term( $term_id, $taxonomy = '' ): void {
		$term = self::get_noted_term( $term_id );
		if ( ! $term ) {
			return;
		}
		$taxonomy = $term->taxonomy;
		self::write(
			"term:{$term_id}:gone",
			array(
				'value' => array(
					'term'     => $term->to_array(),
					'meta'     => get_term_meta( $term_id ),
					'children' => is_taxonomy_hierarchical( $taxonomy ) ? get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'parent'     => (int) $term_id,
							'hide_empty' => false,
							'fields'     => 'ids',
						)
					) : array(),
				),
			),
			''
		);
	}

	/**
	 * Sorts IDs, because their order says nothing.
	 *
	 * @since 7.3.0
	 *
	 * @param array $ids IDs.
	 * @return int[] IDs.
	 */
	private static function sort( array $ids ): array {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Whether somebody can change a meta value in a form.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @param string  $key  Meta key.
	 */
	private static function has_meta( WP_Post $post, string $key ): bool {
		if ( in_array( $key, self::META, true ) ) {
			return true;
		}
		$args = get_registered_meta_keys( 'post', $post->post_type )[ $key ] ?? get_registered_meta_keys( 'post' )[ $key ] ?? array();
		return ! empty( $args['show_in_rest'] ) || ! empty( $args['label'] );
	}

	/**
	 * Notes meta.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $post_id ID of the post.
	 * @param string $key     Meta key.
	 * @param bool   $is_now  Whether this is before it changes.
	 */
	private static function note_meta( $post_id, $key, bool $is_now ): void {
		$post = $post_id && '' !== $key ? self::get_noted_post( $post_id ) : null;
		if ( $post && self::has_meta( $post, $key ) ) {
			$values = get_post_meta( $post_id, $key );
			self::write( "meta:{$post_id}:{$key}", array( 'value' => $values ), $values, $is_now );
			if ( ! $is_now ) {
				self::note_post( $post );
			}
		}
	}

	/**
	 * Notes a setting before it changes.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name   Name of the option.
	 * @param array  $before The `value` from before. Empty if there was none.
	 * @param mixed  $after  The new value, or null if it is deleted.
	 */
	private static function note_option( $name, array $before, $after ): void {
		if ( ! self::is_on() ) {
			return;
		}
		$is_setting = isset( get_registered_settings()[ $name ] ) || in_array( $name, self::OPTIONS, true ) || 'theme_mods_' . get_stylesheet() === $name || str_starts_with( $name, 'widget_' );
		if ( ! $is_setting ) {
			return;
		}
		if ( preg_match( '/key|secret|token|password/i', $name ) ) {
			// Nobody expects a copy of it here.
			/* translators: %s: Name of a setting. */
			self::note( static fn() => sprintf( __( 'The setting “%s” was changed. WordPress does not keep the old value of a secret.' ), $name ) );
			return;
		}
		self::write( "option:{$name}", $before, $after, true );
	}

	/**
	 * Notes a setting after it was changed.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name   Name of the option.
	 * @param string $action See `note_item()`.
	 */
	private static function after_option( $name, string $action ): void {
		$record = self::is_on() ? self::find( self::get_id() ) : null;
		if ( $record && self::get_row( $record->ID, "option:{$name}" ) ) {
			self::note_item( 'option', self::describe_option( $name ), $action );
		}
	}

	/**
	 * Reads the rows of a change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $record The change.
	 * @return array {
	 *     @type array    $items   What people call each item, by its kind and ID.
	 *     @type array    $posts   What changed in each post, by ID: `is_new`, and rows in `post`, `terms` and `meta`.
	 *     @type array    $options Rows by the name of the option.
	 *     @type array    $terms   Rows of each term, by ID: its fields, `new`, and `gone`.
	 *     @type string[] $notes   Sentences.
	 *     @type int[]    $sites   Other sites of the network that have a part of the change.
	 * }
	 */
	private static function read( WP_Post $record ): array {
		$changes = array(
			'items'   => array(
				'post'   => array(),
				'option' => array(),
				'term'   => array(),
			),
			'posts'   => array(),
			'options' => array(),
			'terms'   => array(),
			'notes'   => array(),
			'sites'   => array(),
		);
		foreach ( get_post_meta( $record->ID ) as $key => $values ) {
			if ( ! str_starts_with( $key, self::PREFIX ) ) {
				continue;
			}
			$row                 = maybe_unserialize( $values[0] );
			list( $kind, $rest ) = explode( ':', substr( $key, strlen( self::PREFIX ) ), 2 );
			if ( 'item' === $kind ) {
				list( $kind, $id )                = explode( ':', $rest, 2 );
				$changes['items'][ $kind ][ $id ] = $row;
			} elseif ( 'note' === $kind ) {
				$changes['notes'][] = $row['before']['value'];
			} elseif ( 'site' === $kind ) {
				$changes['sites'][] = (int) $rest;
			} elseif ( 'option' === $kind ) {
				$changes['options'][ $rest ] = $row;
			} elseif ( 'term' === $kind ) {
				list( $term_id, $name )                      = explode( ':', $rest, 2 );
				$changes['terms'][ (int) $term_id ][ $name ] = $row;
			} elseif ( 'new' === $kind ) {
				$changes['posts'][ (int) $rest ]['new'] = $row;
			} else {
				list( $post_id, $name )                               = explode( ':', $rest, 2 );
				$changes['posts'][ (int) $post_id ][ $kind ][ $name ] = $row;
			}
		}
		return $changes;
	}

	/**
	 * Returns the changes of the current user.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_get_changes()
	 *
	 * @param string $id Only this one, if it is not empty.
	 * @return array[] Changes.
	 */
	public static function get_changes( string $id ): array {
		if ( ! get_current_user_id() ) {
			return array();
		}
		$records = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'author'      => get_current_user_id(),
				'numberposts' => 200,
				'orderby'     => 'ID',
			) + ( '' === $id ? array() : array( 'name' => strtolower( $id ) ) )
		);
		return array_map( array( self::class, 'describe' ), array_slice( array_values( array_filter( $records, array( self::class, 'is_own' ) ) ), 0, self::MAX_CHANGES ) );
	}

	/**
	 * Returns the last thing that each app changed for each person, for a list of apps.
	 *
	 * It takes the same number of queries for any number of apps. It does not check who asks.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $user_id Optional. Only for this person. Default 0, for everyone.
	 * @return array<string, array{date: int, count: int, kind: string, item: array|null, note: string}> By `user:app`: when
	 *               it was, how many things there were, what the last one is (`post`, `term` or `option`), the item as in the
	 *               `wp_change_noted` action, and a sentence when it was something else, such as a new user.
	 */
	public static function get_last_of_apps( int $user_id = 0 ): array {
		global $wpdb;

		$records = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_author AS user_id, m.meta_value AS callers, MAX( p.ID ) AS id, MAX( p.post_date_gmt ) AS date FROM $wpdb->postmeta m INNER JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND ( 0 = %d OR p.post_author = %d ) GROUP BY p.post_author, m.meta_value",
				self::CALLERS_KEY,
				self::POST_TYPE,
				$user_id,
				$user_id
			)
		);
		$found   = array();
		foreach ( $records as $record ) {
			list( $type, $app ) = self::get_app( (array) maybe_unserialize( $record->callers ) );
			$key                = "{$record->user_id}:{$app}";
			// An app that used another one inside is there more than once.
			if ( 'app' === $type && '' !== $app && (int) $record->id > ( $found[ $key ]['id'] ?? 0 ) ) {
				$found[ $key ] = array(
					'id'    => (int) $record->id,
					'date'  => (int) strtotime( "{$record->date} UTC" ),
					'count' => 0,
					'kind'  => '',
					'item'  => null,
					'note'  => '',
				);
			}
		}
		if ( ! $found ) {
			return array();
		}

		$keys = array_combine( array_column( $found, 'id' ), array_keys( $found ) );
		$ids  = implode( ',', array_keys( $keys ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- They are numbers.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN ( $ids ) AND ( meta_key LIKE %s OR meta_key LIKE %s ) ORDER BY meta_id", $wpdb->esc_like( self::PREFIX . 'item:' ) . '%', $wpdb->esc_like( self::PREFIX . 'note:' ) . '%' ) );
		foreach ( $rows as $row ) {
			$value = maybe_unserialize( $row->meta_value );
			$last  = &$found[ $keys[ (int) $row->post_id ] ];
			$parts = explode( ':', substr( $row->meta_key, strlen( self::PREFIX ) ), 3 );
			if ( 'item' === $parts[0] ) {
				++$last['count'];
				$last['kind'] = $parts[1];
				$last['item'] = $value;
			} elseif ( '' === $last['note'] ) {
				// The first one, because a new user is also changed right after that.
				$last['note'] = (string) ( $value['before']['value'] ?? '' );
			}
			unset( $last );
		}
		return array_map( static fn( array $last ): array => array_diff_key( $last, array( 'id' => 1 ) ), $found );
	}

	/**
	 * Returns what one app changed for one person, the newest first. It does not check who asks.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $user_id ID of the person.
	 * @param string $app     ID of the app, as in `wp_get_ability_callers()`.
	 * @param int    $number  Optional. How many. Default 20.
	 * @param int    $offset  Optional. How many to skip. Default 0.
	 * @return array[] Changes, see `wp_get_changes()`.
	 */
	public static function get_changes_of_app( int $user_id, string $app, int $number = 20, int $offset = 0 ): array {
		global $wpdb;

		if ( '' === $app ) {
			return array();
		}
		// Each connection has only a few different values, so the database does not have to look into each of the rows.
		$callers = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.meta_value FROM $wpdb->postmeta m INNER JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_author = %d", self::CALLERS_KEY, self::POST_TYPE, $user_id ) );
		$callers = array_filter( $callers, static fn( string $value ): bool => array( 'app', $app ) === self::get_app( (array) maybe_unserialize( $value ) ) );
		if ( ! $callers ) {
			return array();
		}
		$records = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'author'      => $user_id,
				'numberposts' => $number,
				'offset'      => $offset,
				'orderby'     => 'ID',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::CALLERS_KEY,
						'value'   => array_values( $callers ),
						'compare' => 'IN',
					),
				),
			)
		);
		return array_map( array( self::class, 'describe' ), $records );
	}

	/**
	 * Describes a change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $record The change.
	 * @return array See `wp_get_changes()`.
	 */
	private static function describe( WP_Post $record ): array {
		$result = array(
			'id'          => $record->post_name,
			'title'       => $record->post_title,
			'date'        => mysql_to_rfc3339( $record->post_date_gmt ) . 'Z',
			'count'       => 0,
			'items'       => array(),
			'cannot_undo' => array(),
			'is_undone'   => (bool) get_post_meta( $record->ID, self::UNDONE_KEY, true ),
		);
		self::for_each_site(
			$record,
			static function ( array $changes ) use ( &$result ): bool {
				$items = $changes['items'];
				// One that was deleted for good is only in the items.
				$ids              = array_keys( $changes['posts'] + $items['post'] );
				$result['count'] += count( $ids ) + count( $changes['options'] ) + count( $changes['terms'] );
				$ids              = array_slice( $ids, 0, self::MAX_NAMES );
				_prime_post_caches( $ids, false, false );
				$add = static function ( array $item, string $kind ) use ( &$result, $items ): void {
					$noted = $items[ $kind ][ $item['id'] ] ?? array();
					// Somebody can also delete a post later. Then only the log knows what it was.
					if ( 'delete' === ( $noted['action'] ?? '' ) || ( $noted && '' === $item['type'] ) ) {
						$item = array( 'title' => $noted['title'] ) + array( 'type' => $noted['type'] ) + $item;
					}
					$result['items'][] = $item + array( 'action' => $noted['action'] ?? 'update' );
				};
				foreach ( $ids as $id ) {
					$add( self::describe_post( $id ), 'post' );
				}
				foreach ( array_keys( $changes['options'] ) as $name ) {
					$add( self::describe_option( $name ), 'option' );
				}
				foreach ( $changes['terms'] as $term_id => $rows ) {
					$add( self::describe_term( $term_id, $rows ), 'term' );
				}
				array_push( $result['cannot_undo'], ...$changes['notes'] );
				return true;
			}
		);
		return $result;
	}

	/**
	 * Calls something for the part that each site has of a change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post  $record   The change, on the site where it started.
	 * @param callable $callback Gets what `read()` returns, and the post of the change on the current site. Returns false
	 *                           to stop.
	 */
	private static function for_each_site( WP_Post $record, callable $callback ): void {
		$changes = self::read( $record );
		if ( ! $callback( $changes, $record ) ) {
			return;
		}
		foreach ( is_multisite() ? $changes['sites'] : array() as $site_id ) {
			if ( ! get_site( $site_id ) ) {
				continue;
			}
			switch_to_blog( $site_id );
			try {
				$part = self::find( $record->post_name );
				if ( $part && self::is_own( $part ) && ! $callback( self::read( $part ), $part ) ) {
					return;
				}
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Describes a post.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id ID of the post.
	 * @return array Its `type`, `id`, and `title`.
	 */
	private static function describe_post( int $post_id ): array {
		$post = get_post( $post_id );
		return array(
			'type'  => $post ? $post->post_type : '',
			'id'    => $post_id,
			// The rights can be others by now.
			'title' => $post && current_user_can( 'read_post', $post_id ) ? $post->post_title : '',
		) + self::get_site_of_item();
	}

	/**
	 * Describes a setting.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the option.
	 * @return array Its `type`, `id`, and `title`.
	 */
	private static function describe_option( string $name ): array {
		return array(
			'type'  => 'option',
			'id'    => $name,
			'title' => get_registered_settings()[ $name ]['label'] ?? $name,
		) + self::get_site_of_item();
	}

	/**
	 * Describes a term.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $term_id ID of the term.
	 * @param array $rows    Its rows.
	 * @return array Its `type`, `id`, and `title`.
	 */
	private static function describe_term( int $term_id, array $rows ): array {
		$term = get_term( $term_id );
		$gone = $rows['gone']['before']['value']['term'] ?? array();
		return array(
			'type'  => $term instanceof WP_Term ? $term->taxonomy : $gone['taxonomy'] ?? 'term',
			'id'    => $term_id,
			'title' => $term instanceof WP_Term ? $term->name : $gone['name'] ?? '',
		) + self::get_site_of_item();
	}

	/**
	 * Returns the site of an item, if it is another one than the current request is about.
	 *
	 * @since 7.3.0
	 *
	 * @return array The `site`, or an empty array.
	 */
	private static function get_site_of_item(): array {
		return is_multisite() && ms_is_switched() ? array( 'site' => get_current_blog_id() ) : array();
	}

	/**
	 * Takes changes back.
	 *
	 * @since 7.3.0
	 *
	 * @see wp_undo_change()
	 *
	 * @param string[] $ids     IDs.
	 * @param float    $seconds How long it can take.
	 * @return array|WP_Error Result.
	 */
	public static function undo( array $ids, float $seconds ) {
		$end     = microtime( true ) + $seconds;
		$records = self::find_all( $ids );
		if ( is_wp_error( $records ) ) {
			return $records;
		}

		if ( '' === self::get_id() ) {
			// A second call goes on with the same one.
			$undo_id = get_post_meta( array_key_first( $records ), self::UNDONE_KEY, true );
			$undo_id = $undo_id ? $undo_id : wp_generate_uuid4();
			$titles  = array_unique( array_filter( wp_list_pluck( $records, 'post_title' ) ) );
			/* translators: %s: What a person asked for. */
			$title = $titles ? sprintf( __( 'Undone: %s' ), implode( ', ', $titles ) ) : __( 'Undone' );
			return self::run( $undo_id, static fn() => self::undo( $ids, $seconds ), $title );
		}

		$result = array(
			'is_done'     => true,
			'change'      => self::get_id(),
			'items'       => array(),
			'others'      => array(),
			'cannot_undo' => array(),
			'is_partly'   => false,
		);
		foreach ( $records as $record ) {
			self::for_each_site(
				$record,
				static function ( array $changes, WP_Post $part ) use ( &$result, $end ): bool {
					// Before the work, so that a second call finds it when PHP stops.
					self::set_undone( $part, true );
					$count                 = count( $result['items'] );
					$result['is_partly']   = false;
					$result['cannot_undo'] = array_values( array_unique( array_merge( $result['cannot_undo'], $changes['notes'] ) ) );
					$result['is_done']     = $result['is_done'] && self::undo_changes( $changes, $end, $result );
					if ( $result['is_done'] && count( $result['items'] ) === $count && ! $result['is_partly'] && ( $changes['posts'] || $changes['options'] || $changes['terms'] ) && $result['others'] ) {
						self::set_undone( $part, false );
					}
					return $result['is_done'];
				}
			);
		}

		unset( $result['is_partly'] );
		// The same thing can be in several of the changes. When one of them can not go back, it is not as before.
		$result['others'] = array_values( $result['others'] );
		$result['items']  = array_values( array_diff_key( $result['items'], array_flip( array_map( array( self::class, 'get_item_key' ), $result['others'] ) ) ) );
		return $result;
	}

	/**
	 * Finds changes that the current user can take back.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $ids IDs.
	 * @return WP_Post[]|WP_Error The changes, or an error if one of them is not there.
	 */
	private static function find_all( array $ids ) {
		$records = array();
		foreach ( $ids as $id ) {
			$record = preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $id ) ? self::find( strtolower( $id ) ) : null;
			if ( ! $record || ! self::is_own( $record ) ) {
				/* translators: %s: ID of a change. */
				return new WP_Error( 'change_not_found', sprintf( __( 'Nothing was undone, because you have no change “%s”. Either nothing was saved there, or it is more than 30 days old. Leave it out to undo the others.' ), sanitize_key( $id ) ), array( 'status' => 404 ) );
			}
			if ( self::get_id() === $record->post_name ) {
				return new WP_Error( 'change_running', __( 'A change can not undo itself.' ), array( 'status' => 409 ) );
			}
			$records[ $record->ID ] = $record;
		}
		if ( ! $records ) {
			return new WP_Error( 'change_not_found', __( 'There is no change to undo.' ), array( 'status' => 400 ) );
		}
		// The newest first: an older one knows nothing about what came after it.
		krsort( $records );
		return $records;
	}

	/**
	 * Returns the posts that visitors could see again if these changes were taken back.
	 *
	 * An ability asks the person before that, because undoing "back to draft" or "to the trash" publishes a post.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $ids IDs of the changes.
	 * @return array[] The `post_title` and `post_content` that each post has now, by its site and ID.
	 */
	public static function get_posts_to_publish( array $ids ): array {
		$records = self::find_all( $ids );
		if ( is_wp_error( $records ) ) {
			return array();
		}
		$posts      = array();
		$is_visible = static fn( array $post ): bool => in_array( $post['post_status'], array( 'future', 'private' ), true ) || is_post_status_viewable( $post['post_status'] );
		foreach ( $records as $record ) {
			// The same steps as when they are taken back, without saving anything.
			self::for_each_site(
				$record,
				static function ( array $changes ) use ( &$posts ): bool {
					foreach ( $changes['posts'] as $post_id => $rows ) {
						$key  = get_current_blog_id() . ":{$post_id}";
						$post = get_post( $post_id );
						if ( ! $post || ! is_post_type_viewable( $post->post_type ) || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts ) ) {
							continue;
						}
						$now           = array_intersect_key( $post->to_array(), array_flip( array( 'post_title', 'post_content', 'post_status', 'post_password' ) ) );
						$posts[ $key ] = $posts[ $key ] ?? array(
							'now'  => $now,
							'then' => $now,
						);
						if ( isset( $rows['new'] ) ) {
							$posts[ $key ]['then']['post_status'] = 'trash';
							continue;
						}
						foreach ( array_intersect_key( $rows['post'] ?? array(), array_flip( array( 'post_status', 'post_password' ) ) ) as $field => $row ) {
							if ( self::can_restore( $row, $posts[ $key ]['then'][ $field ], $row['before']['value'] ) ) {
								$posts[ $key ]['then'][ $field ] = $row['before']['value'];
							}
						}
					}
					return true;
				}
			);
		}
		$posts = array_filter(
			$posts,
			static fn( array $post ): bool => $is_visible( $post['then'] )
				&& ( ! $is_visible( $post['now'] ) || ( '' === $post['then']['post_password'] && '' !== $post['now']['post_password'] ) )
		);
		return array_map( static fn( array $post ): array => array_intersect_key( $post['now'], array_flip( array( 'post_title', 'post_content' ) ) ), $posts );
	}

	/**
	 * Notes whether somebody took a change back.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $record    The change.
	 * @param bool    $is_undone Whether it is taken back.
	 */
	private static function set_undone( WP_Post $record, bool $is_undone ): void {
		self::$is_writing = true;
		if ( $is_undone ) {
			update_post_meta( $record->ID, self::UNDONE_KEY, self::get_id() );
		} else {
			delete_post_meta( $record->ID, self::UNDONE_KEY );
		}
		self::$is_writing = false;
	}

	/**
	 * Returns a key for a post or a setting.
	 *
	 * @since 7.3.0
	 *
	 * @param array $item Item with a `type` and `id`.
	 */
	private static function get_item_key( array $item ): string {
		$kind = 'option' === $item['type'] ? 'option' : ( taxonomy_exists( $item['type'] ) || 'term' === $item['type'] ? 'term' : 'post' );
		return ( $item['site'] ?? '' ) . ":{$kind}:{$item['id']}";
	}

	/**
	 * Takes the rows of one change back.
	 *
	 * @since 7.3.0
	 *
	 * @param array $changes What `read()` returns.
	 * @param float $end     When to stop.
	 * @param array $result  Result. Gets the `items` and the `others`, by their key.
	 * @return bool Whether there was time for all of it.
	 */
	private static function undo_changes( array $changes, float $end, array &$result ): bool {
		$add = static function ( array $item, $reason ) use ( &$result ): void {
			$more = is_array( $reason ) ? $reason : array_filter( compact( 'reason' ) );
			$list = $more ? 'others' : 'items';

			$result['is_partly'] = $result['is_partly'] || ! empty( $more['is_partly'] );
			unset( $more['is_partly'] );
			$result[ $list ][ self::get_item_key( $item ) ] = $item + $more;
		};

		// Terms that are gone come first, because posts had them.
		foreach ( $changes['terms'] as $term_id => $rows ) {
			if ( isset( $rows['gone'] ) && ! isset( $rows['new'] ) ) {
				$reason = self::restore_deleted_term( $rows['gone']['before']['value'] );
				if ( '' !== $reason ) {
					$add( self::describe_term( $term_id, $rows ), $reason );
					unset( $changes['terms'][ $term_id ] );
				}
			}
		}

		// What is new comes last, because the others can use it.
		$new_last = static fn( array $a, array $b ): int => isset( $a['new'] ) <=> isset( $b['new'] );
		uasort( $changes['posts'], $new_last );
		uasort( $changes['terms'], $new_last );
		foreach ( $changes['posts'] as $post_id => $rows ) {
			if ( microtime( true ) > $end ) {
				return false;
			}
			$item   = self::describe_post( $post_id );
			$reason = WP_Abilities_Content_Blocks::run_alone(
				array( 'where' => array( 'id' => $post_id ) ),
				static fn() => isset( $rows['new'] ) ? self::remove_post( $post_id, $rows ) : self::restore_post( $post_id, $rows )
			);
			$reason = is_wp_error( $reason ) ? $reason->get_error_message() : $reason;
			$add( '' === $reason ? self::describe_post( $post_id ) : $item, $reason );
		}
		foreach ( $changes['options'] as $name => $row ) {
			$add( self::describe_option( $name ), self::restore_option( $name, $row ) );
		}
		foreach ( $changes['terms'] as $term_id => $rows ) {
			$item   = self::describe_term( $term_id, $rows );
			$reason = isset( $rows['new'] ) ? self::remove_term( $term_id, $rows['new'] ) : self::restore_term( $term_id, $rows );
			$add( '' === $reason && ! isset( $rows['new'] ) ? self::describe_term( $term_id, $rows ) : $item, $reason );
		}
		return true;
	}

	/**
	 * Says why a value can not go back.
	 *
	 * @since 7.3.0
	 *
	 * @param array $row     Row.
	 * @param mixed $current The value now.
	 * @param mixed $before  The value from before.
	 * @return bool|null True if it can go back, false if somebody changed it, and null if it is back already.
	 */
	private static function can_restore( array $row, $current, $before ): ?bool {
		if ( self::get_hash( $current ) === self::get_hash( $before ) ) {
			return null;
		}
		return self::get_hash( $current ) === $row['after'];
	}

	/**
	 * Brings the values of a post back.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id ID of the post.
	 * @param array $rows    Rows in `post`, `terms` and `meta`.
	 * @return string|array Why it stays as it is. Empty if all of it is back. If this is only about a part, an array with
	 *                      the `reason`, whether something is back in `is_partly`, and maybe the names of `blocks` and the
	 *                      `url` of a revision.
	 */
	private static function restore_post( int $post_id, array $rows ) {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		if ( ! $post ) {
			return __( 'It was deleted permanently.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return __( 'You are not allowed to edit it.' );
		}

		$changed   = array();
		$blocks    = array();
		$fields    = array();
		$content   = $rows['post']['post_content'] ?? null;
		$footnotes = self::take_back_footnotes( $post, $rows );
		if ( $footnotes ) {
			$blocks = $footnotes['left'];
			if ( $footnotes['content'] !== $post->post_content ) {
				$fields['post_content'] = $footnotes['content'];
			}
			if ( WP_Block_Footnotes::decode( $footnotes['notes'] ) !== WP_Block_Footnotes::get_notes( $post_id ) ) {
				$fields['meta_input'] = array( WP_Block_Footnotes::META_KEY => $footnotes['notes'] );
			}
			unset( $rows['post']['post_content'], $rows['meta'][ WP_Block_Footnotes::META_KEY ] );
		}
		foreach ( $rows['post'] ?? array() as $field => $row ) {
			$before = self::get_value( $row['before'], $field );
			if ( null === $before ) {
				return __( 'The revision with its old content was deleted.' );
			}
			$can = self::can_restore( $row, $post->$field, $before );
			if ( $can ) {
				$fields[ $field ] = $before;
				continue;
			}
			$result = false === $can && 'post_content' === $field ? self::take_back_content( $post_id, $row, $post->post_content ) : null;
			if ( $result ) {
				$blocks = $result['left'];
				if ( $result['content'] !== $post->post_content ) {
					$fields[ $field ] = $result['content'];
				}
			} elseif ( false === $can ) {
				$changed[] = $field;
			}
		}
		$is_partly = (bool) $fields;
		if ( $fields ) {
			$editor = WP_Abilities_Content_Blocks::get_editor( $post );
			if ( null !== $editor ) {
				/* translators: %s: Name of a user. */
				return sprintf( __( '%s has it open in the editor, and would overwrite this with the next save.' ), $editor );
			}
			$reason = self::save_post( $post, $fields );
			if ( '' !== $reason ) {
				return $reason;
			}
		}

		foreach ( $rows['terms'] ?? array() as $taxonomy => $row ) {
			$can = self::can_restore( $row, self::get_terms( $post_id, $taxonomy ), $row['before']['value'] );
			if ( $can && taxonomy_exists( $taxonomy ) && current_user_can( get_taxonomy( $taxonomy )->cap->assign_terms ) ) {
				$ids = array_map( static fn( $tt_id ) => get_term_by( 'term_taxonomy_id', $tt_id )->term_id ?? 0, $row['before']['value'] );
				wp_set_object_terms( $post_id, array_filter( $ids ), $taxonomy );
				$is_partly = true;
			} elseif ( null !== $can ) {
				$changed[] = $taxonomy;
			}
		}
		foreach ( $rows['meta'] ?? array() as $key => $row ) {
			$can = self::can_restore( $row, get_post_meta( $post_id, $key ), $row['before']['value'] );
			// WordPress has no right of its own for the ones that it has a control for.
			if ( $can && ( in_array( $key, self::META, true ) || current_user_can( 'edit_post_meta', $post_id, $key ) ) ) {
				delete_post_meta( $post_id, $key );
				foreach ( $row['before']['value'] as $value ) {
					add_post_meta( $post_id, $key, wp_slash( $value ) );
				}
				$is_partly = true;
			} elseif ( null !== $can ) {
				$changed[] = $key;
			}
		}
		if ( ! $changed && ! $blocks ) {
			return '';
		}
		$reasons = array();
		if ( $blocks ) {
			$reasons[] = sprintf(
				/* translators: %s: Names of blocks or styles, such as "Heading “Prices”". */
				'wp_global_styles' === $post->post_type ? __( 'These styles stay, because they were changed again since: %s.' ) : __( 'These blocks stay, because they were changed again since: %s.' ),
				implode( ', ', $blocks )
			);
		}
		if ( $changed ) {
			/* translators: %s: Names of fields, such as "post_title". */
			$reasons[] = sprintf( __( 'Somebody changed this since: %s.' ), implode( ', ', $changed ) );
		}
		if ( $is_partly ) {
			$reasons[] = __( 'The rest of the change is taken back.' );
		}
		$revision = 'wp_global_styles' === $post->post_type ? null : get_post( $content['revision'] ?? 0 );
		return array(
			'reason'    => implode( ' ', $reasons ),
			'is_partly' => $is_partly,
		) + array_filter(
			array(
				'blocks' => $blocks,
				// It shows what the change did.
				'url'    => $blocks && $revision ? admin_url( "revision.php?revision={$revision->ID}" ) : '',
			)
		);
	}

	/**
	 * Saves the old fields of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post   Post.
	 * @param array   $fields Fields.
	 * @return string Why it did not work, or an empty string.
	 */
	private static function save_post( WP_Post $post, array $fields ): string {
		$type   = get_post_type_object( $post->post_type );
		$status = $fields['post_status'] ?? $post->post_status;
		if ( $status !== $post->post_status && in_array( $status, array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
			return __( 'You are not allowed to publish it.' );
		}
		foreach ( array_intersect_key( $fields, array_flip( array( 'post_title', 'post_content', 'post_excerpt' ) ) ) as $field => $value ) {
			if ( wp_unslash( sanitize_post_field( $field, wp_slash( $value ), $post->ID, 'db' ) ) !== $value ) {
				return __( 'It had code that you are not allowed to save.' );
			}
		}
		if ( 'trash' === $status && 'trash' !== $post->post_status ) {
			if ( ! current_user_can( 'delete_post', $post->ID ) || ! wp_trash_post( $post->ID ) ) {
				return __( 'It can not go back to the trash.' );
			}
			return '';
		}
		if ( 'trash' === $post->post_status && 'trash' !== $status && ! wp_untrash_post( $post->ID ) ) {
			return __( 'It can not be restored from the trash.' );
		}

		$revision_id     = 0;
		$set_revision_id = static function ( $id ) use ( &$revision_id ): void {
			$revision_id = (int) $id;
		};
		add_action( '_wp_put_post_revision', $set_revision_id );
		// Without `edit_date`, WordPress does not take the date of a draft.
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'            => $post->ID,
					'edit_date'     => true,
					// It is not about the template, and WordPress stops when the theme does not have it anymore.
					'page_template' => '',
				) + $fields
			),
			true
		);
		remove_action( '_wp_put_post_revision', $set_revision_id );
		if ( $revision_id ) {
			update_metadata( 'post', $revision_id, WP_Abilities_Content_Blocks::SUMMARY_KEY, wp_slash( self::$title ? self::$title : __( 'Undone' ) ) );
		}
		if ( 'wp_global_styles' === $post->post_type ) {
			wp_clean_theme_json_cache();
		}
		return is_wp_error( $result ) ? $result->get_error_message() : '';
	}

	/**
	 * Moves a post that the change created to the trash.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id ID of the post.
	 * @param array $rows    Rows, with `new`.
	 * @return string|array Why it stays, or an empty string. See `restore_post()`.
	 */
	private static function remove_post( int $post_id, array $rows ) {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return '';
		}
		if ( 'attachment' === $post->post_type ) {
			return __( 'The file stays in the media library.' );
		}
		if ( self::get_hash( self::get_state( $post ) ) !== $rows['new']['after'] ) {
			$content = $rows['post']['post_content'] ?? null;
			if ( $content && WP_Abilities_Design_Content::is_like_file( $post, (string) self::get_value( $content['before'], 'post_content' ) ) ) {
				// It was a file before, and the changes of others need the post.
				return self::restore_post( $post_id, array( 'post' => array( 'post_content' => $content ) ) );
			}
			return __( 'It is new, and somebody changed it since.' );
		}
		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			return __( 'You are not allowed to delete it.' );
		}
		$uses = in_array( $post->post_type, WP_Abilities_Design_Content::TYPES, true ) ? wp_get_uses( $post->post_type, $post_id ) : array();
		if ( ! is_wp_error( $uses ) && ! empty( $uses['total'] ) ) {
			return __( 'It is new, and something else uses it by now.' );
		}
		return wp_trash_post( $post_id ) ? '' : __( 'It can not be moved to the trash.' );
	}

	/**
	 * Brings a deleted term back, with the ID that menus and blocks know.
	 *
	 * WordPress has no function for this. The posts that had it get it with their own rows.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array $gone The `term`, its `meta`, and the IDs of its `children`.
	 * @return string Why it stays deleted, or an empty string.
	 */
	private static function restore_deleted_term( array $gone ): string {
		global $wpdb;

		$term     = $gone['term'];
		$taxonomy = get_taxonomy( $term['taxonomy'] );
		if ( get_term( $term['term_id'], $term['taxonomy'] ) instanceof WP_Term ) {
			return '';
		}
		if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->manage_terms ) ) {
			return __( 'You are not allowed to add it again.' );
		}
		if ( get_term_by( 'slug', $term['slug'], $term['taxonomy'] ) || $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE term_taxonomy_id = %d", $term['term_taxonomy_id'] ) ) ) {
			return __( 'Somebody added another one with the same address since.' );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->terms WHERE term_id = %d", $term['term_id'] ) ) ) {
			$wpdb->insert( $wpdb->terms, array_intersect_key( $term, array_flip( array( 'term_id', 'name', 'slug', 'term_group' ) ) ) );
		}
		$wpdb->insert( $wpdb->term_taxonomy, array_intersect_key( $term, array_flip( array( 'term_taxonomy_id', 'term_id', 'taxonomy', 'description', 'parent' ) ) ) );
		if ( $wpdb->last_error ) {
			return __( 'The database could not save it.' );
		}
		clean_term_cache( $term['term_id'], $term['taxonomy'] );
		foreach ( $gone['meta'] ? $gone['meta'] : array() as $key => $values ) {
			foreach ( $values as $value ) {
				add_term_meta( $term['term_id'], $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		foreach ( $gone['children'] as $child_id ) {
			$child = get_term( $child_id, $term['taxonomy'] );
			// WordPress had moved them up.
			if ( $child instanceof WP_Term && $child->parent === (int) $term['parent'] ) {
				wp_update_term( $child_id, $term['taxonomy'], array( 'parent' => $term['term_id'] ) );
			}
		}
		/** This action is documented in wp-includes/taxonomy.php */
		do_action( 'created_term', $term['term_id'], $term['term_taxonomy_id'], $term['taxonomy'], array() );
		return '';
	}

	/**
	 * Brings the fields of a term back.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $term_id ID of the term.
	 * @param array $rows    Rows by field.
	 * @return string Why it stays as it is, also if this is only about a part. Empty if all of it is back.
	 */
	private static function restore_term( int $term_id, array $rows ): string {
		$term = get_term( $term_id );
		if ( ! $term instanceof WP_Term ) {
			return __( 'It was deleted.' );
		}
		$fields  = array();
		$changed = array();
		foreach ( array_intersect_key( $rows, array_flip( self::TERM_FIELDS ) ) as $field => $row ) {
			$can = self::can_restore( $row, $term->$field, $row['before']['value'] );
			if ( $can ) {
				$fields[ $field ] = $row['before']['value'];
			} elseif ( false === $can ) {
				$changed[] = $field;
			}
		}
		if ( $fields ) {
			if ( ! current_user_can( 'edit_term', $term_id ) ) {
				return __( 'You are not allowed to edit it.' );
			}
			$result = wp_update_term( $term_id, $term->taxonomy, wp_slash( $fields ) );
			if ( is_wp_error( $result ) ) {
				return $result->get_error_message();
			}
		}
		/* translators: %s: Names of fields, such as "post_title". */
		return $changed ? sprintf( __( 'Somebody changed this since: %s.' ), implode( ', ', $changed ) ) : '';
	}

	/**
	 * Deletes a term that the change created.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $term_id ID of the term.
	 * @param array $row     Row.
	 * @return string Why it stays, or an empty string.
	 */
	private static function remove_term( int $term_id, array $row ): string {
		$term = get_term( $term_id );
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		if ( self::get_hash( $term->name ) !== $row['after'] ) {
			return __( 'It is new, and somebody changed it since.' );
		}
		if ( get_objects_in_term( $term_id, $term->taxonomy ) || get_term_children( $term_id, $term->taxonomy ) ) {
			return __( 'It is new, and something else uses it by now.' );
		}
		if ( ! current_user_can( 'delete_term', $term_id ) ) {
			return __( 'You are not allowed to delete it.' );
		}
		return true === wp_delete_term( $term_id, $term->taxonomy ) ? '' : __( 'It can not be deleted.' );
	}

	/**
	 * Brings a setting back.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Name of the option.
	 * @param array  $row  Row.
	 * @return string Why it stays as it is, or an empty string.
	 */
	private static function restore_option( string $name, array $row ): string {
		$is_new = ! array_key_exists( 'value', $row['before'] );
		$can    = self::can_restore( $row, get_option( $name, null ), $row['before']['value'] ?? null );
		if ( null === $can ) {
			return '';
		}
		if ( ! $can ) {
			return __( 'Somebody changed it since.' );
		}
		if ( ! current_user_can( str_starts_with( $name, 'widget_' ) || str_starts_with( $name, 'theme_mods_' ) || in_array( $name, array( 'sidebars_widgets', 'site_menu' ), true ) ? 'edit_theme_options' : 'manage_options' ) ) {
			return __( 'You are not allowed to change it.' );
		}
		if ( $is_new ) {
			delete_option( $name );
		} else {
			update_option( $name, $row['before']['value'] );
		}
		return '';
	}
}
