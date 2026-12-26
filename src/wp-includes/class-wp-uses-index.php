<?php
/**
 * WP_Uses_Index class.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Core class that remembers what each post uses, so that nobody has to search all content for it.
 *
 * Each use is a row of post meta, with the key of {@see WP_Uses_Finder} in the meta key, because only that
 * column has an index in the database. A post has one row for each thing, no matter how often it uses it.
 *
 * The rows are made from the content, and only this class writes them. Use wp_get_uses() to read them: they
 * can change at any time, and they don't know about files of the theme, the trash, or permissions.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Uses_Index {

	/**
	 * What all meta keys start with.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	public const PREFIX = '_uses:';

	/**
	 * Name of the option that says how far the content is counted.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	private const OPTION = 'uses_index';

	/**
	 * The version of the rows. A higher one counts all content again.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const VERSION = 3;

	/**
	 * How many posts are counted at once.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const STEP = 200;

	/**
	 * Custom fields that say what a post uses.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private const FIELDS = array( '_thumbnail_id', '_wp_page_template' );

	/**
	 * The posts that this request deletes, as array keys.
	 *
	 * @since 7.3.0
	 * @var array<int, true>
	 */
	private static $deleting = array();

	/**
	 * Adds the hooks that keep the index up to date.
	 *
	 * @since 7.3.0
	 */
	public static function add_hooks(): void {
		add_action( 'save_post', array( self::class, 'update_post' ) );
		add_action( 'edit_attachment', array( self::class, 'update_post' ) );
		add_action( 'add_attachment', array( self::class, 'update_post' ) );
		foreach ( array( 'added', 'updated', 'deleted' ) as $change ) {
			add_action( "{$change}_post_meta", array( self::class, 'update_after_field' ), 10, 3 );
		}
		add_action( 'before_delete_post', array( self::class, 'delete_post' ) );
		add_action( 'delete_attachment', array( self::class, 'delete_post' ) );
		// An import can add a post with the same ID again.
		add_action(
			'deleted_post',
			static function ( $post_id ): void {
				unset( self::$deleting[ (int) $post_id ] );
			}
		);

		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( 'wp_count_uses', array( self::class, 'count_in_background' ) );

		add_filter( 'add_post_metadata', array( self::class, 'refuse_foreign_rows' ), 10, 3 );
		add_filter( 'update_post_metadata', array( self::class, 'refuse_foreign_rows' ), 10, 3 );
		add_filter( 'wxr_export_skip_postmeta', array( self::class, 'skip_in_export' ), 10, 2 );
	}

	/**
	 * Updates the uses of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id The ID of the post.
	 */
	public static function update_post( $post_id ): void {
		$post = get_post( $post_id );
		if ( $post && ! isset( self::$deleting[ $post->ID ] ) && ! in_array( $post->post_type, self::get_ignored_types(), true ) ) {
			self::update( array( $post ) );
		}
	}

	/**
	 * Updates the uses of a post after its featured image or template changed.
	 *
	 * @since 7.3.0
	 *
	 * @param int|int[] $meta_id  The ID of the row, or several.
	 * @param int       $post_id  The ID of the post.
	 * @param string    $meta_key The name of the custom field.
	 */
	public static function update_after_field( $meta_id, $post_id = 0, $meta_key = '' ): void {
		if ( in_array( $meta_key, self::FIELDS, true ) ) {
			self::update_post( $post_id );
		}
	}

	/**
	 * Deletes the uses of a post that will be deleted.
	 *
	 * WordPress would delete them too, but one by one.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id The ID of the post.
	 */
	public static function delete_post( $post_id ): void {
		if ( in_array( get_post_type( $post_id ), self::get_ignored_types(), true ) ) {
			return;
		}
		// Deleting its fields must not add the uses again.
		self::$deleting[ (int) $post_id ] = true;
		self::write( array( $post_id => self::read( array( $post_id ) )[ $post_id ]['uses'] ?? array() ), array() );
	}

	/**
	 * Refuses uses that do not come from this class, such as the ones of an import or of a copy.
	 *
	 * They could have the IDs of another site. Saving the post creates the right ones.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed  $check    Whether the row may be added.
	 * @param int    $post_id  The ID of the post.
	 * @param string $meta_key The name of the custom field.
	 * @return mixed False for a use, otherwise the given value.
	 */
	public static function refuse_foreign_rows( $check, $post_id, $meta_key ) {
		return str_starts_with( (string) $meta_key, self::PREFIX ) ? false : $check;
	}

	/**
	 * Leaves the uses out of an export.
	 *
	 * @since 7.3.0
	 *
	 * @param bool   $skip     Whether to leave the row out.
	 * @param string $meta_key The name of the custom field.
	 * @return bool Whether to leave the row out.
	 */
	public static function skip_in_export( $skip, $meta_key ) {
		return $skip || str_starts_with( (string) $meta_key, self::PREFIX );
	}

	/**
	 * Tells whether all content is counted.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether the index is complete.
	 */
	public static function is_complete(): bool {
		return 'done' === self::get_position();
	}

	/**
	 * Plans to count the content that is there already, unless that is done.
	 *
	 * @since 7.3.0
	 */
	public static function schedule(): void {
		if ( ! self::is_complete() && ! wp_next_scheduled( 'wp_count_uses' ) ) {
			wp_schedule_single_event( time(), 'wp_count_uses' );
		}
	}

	/**
	 * Counts for some seconds, and plans the next part.
	 *
	 * It stops when the database has an error, for example while someone installs
	 * WordPress again. The next visit to the admin plans it again.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public static function count_in_background(): void {
		global $wpdb;

		$end = microtime( true ) + 10;
		do {
			$is_done = self::count_next();
			if ( ! $is_done && $wpdb->last_error ) {
				return;
			}
		} while ( ! $is_done && microtime( true ) < $end );

		self::schedule();
	}

	/**
	 * Forgets how far the content is counted, so that all of it is counted again.
	 *
	 * @since 7.3.0
	 */
	public static function start_again(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Counts the next posts.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return bool Whether all posts are counted now.
	 */
	public static function count_next(): bool {
		global $wpdb;

		$position = self::get_position();
		if ( 'done' === $position ) {
			return true;
		}

		// Reads every post in the order of the IDs, because skipping some by their type would be slower.
		$posts = $wpdb->get_results(
			$wpdb->prepare( "SELECT ID, post_type, IF( post_type = 'revision', '', post_content ) AS post_content FROM $wpdb->posts WHERE ID > %d ORDER BY ID LIMIT %d", $position, self::STEP )
		);
		if ( $wpdb->last_error ) {
			return false;
		}
		self::update( array_filter( $posts, static fn( $post ) => ! in_array( $post->post_type, self::get_ignored_types(), true ) ) );

		$is_done = count( $posts ) < self::STEP;
		update_option( self::OPTION, self::VERSION . ':' . ( $is_done ? 'done' : end( $posts )->ID ), true );

		return $is_done;
	}

	/**
	 * Counts the posts that use something, by their type and status.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $keys The keys of the thing.
	 * @return array<int, object{post_type: string, post_status: string, total: string}> The numbers.
	 */
	public static function count( array $keys ): array {
		global $wpdb;

		return $wpdb->get_results(
			"SELECT p.post_type, p.post_status, COUNT( DISTINCT p.ID ) AS total
			FROM $wpdb->postmeta m
			JOIN $wpdb->posts p ON p.ID = m.post_id
			WHERE m.meta_key IN ( " . self::quote( array_map( array( self::class, 'get_meta_key' ), $keys ) ) . " )
			AND p.post_status <> 'auto-draft'
			GROUP BY p.post_type, p.post_status"
		);
	}

	/**
	 * Retrieves the IDs of posts that use something, starting with the newest one.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $keys   The keys of the thing.
	 * @param string[] $types  Only posts of these types.
	 * @param bool     $trash  Only posts in the trash if true, and only others if false.
	 * @param int      $limit  How many posts to return.
	 * @param int      $offset Optional. How many posts to skip. Default 0.
	 * @return int[] The IDs.
	 */
	public static function find( array $keys, array $types, bool $trash, int $limit, int $offset = 0 ): array {
		global $wpdb;

		if ( ! $types || $limit < 1 ) {
			return array();
		}

		return array_map(
			'intval',
			$wpdb->get_col(
				"SELECT DISTINCT p.ID
				FROM $wpdb->postmeta m
				JOIN $wpdb->posts p ON p.ID = m.post_id
				WHERE m.meta_key IN ( " . self::quote( array_map( array( self::class, 'get_meta_key' ), $keys ) ) . ' )
				AND p.post_type IN ( ' . self::quote( $types ) . ' )
				AND p.post_status ' . ( $trash ? "= 'trash'" : "NOT IN ( 'trash', 'auto-draft' )" ) . '
				ORDER BY p.ID DESC ' . $wpdb->prepare( 'LIMIT %d, %d', $offset, $limit )
			)
		);
	}

	/**
	 * Returns everything of some kinds that posts use.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $kinds The kinds, such as `file`.
	 * @return array<string, true> The keys, as array keys.
	 */
	public static function get_all_keys( array $kinds ): array {
		global $wpdb;

		$keys = array();
		foreach ( $kinds as $kind ) {
			$meta_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM $wpdb->postmeta WHERE meta_key LIKE %s", $wpdb->esc_like( self::PREFIX . "$kind:" ) . '%' ) );
			foreach ( $meta_keys as $meta_key ) {
				$keys[ substr( $meta_key, strlen( self::PREFIX ) ) ] = true;
			}
		}

		return $keys;
	}

	/**
	 * Returns the meta key for a use.
	 *
	 * WP_Query can use it as `meta_key`, to list the posts that use something.
	 *
	 * For the database, upper and lower case are the same, and so are some letters, such as は and ば. Two
	 * things with names like that must not share a key, so everything but simple names is a hash.
	 *
	 * @since 7.3.0
	 *
	 * @param string $key The key of {@see WP_Uses_Finder}.
	 * @return string The meta key. It fits the column, and the part of it that has an index.
	 */
	public static function get_meta_key( string $key ): string {
		// Printable ASCII, without spaces and upper case.
		return self::PREFIX . ( preg_match( '/^[!-@[-~]{1,180}$/D', $key ) ? $key : 'hash:' . md5( $key ) );
	}

	/**
	 * Returns how far the content is counted.
	 *
	 * @since 7.3.0
	 *
	 * @return string The ID of the last post that is counted, or `done`.
	 */
	private static function get_position(): string {
		list( $version, $position ) = explode( ':', (string) get_option( self::OPTION, '' ) ) + array( '', '0' );

		return (string) self::VERSION === $version ? $position : '0';
	}

	/**
	 * Returns the post types whose content is never shown, or only a copy.
	 *
	 * @since 7.3.0
	 *
	 * @return string[] The post types.
	 */
	private static function get_ignored_types(): array {
		return array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request' );
	}

	/**
	 * Updates the uses of posts, and only writes what changed.
	 *
	 * @since 7.3.0
	 *
	 * @param object[] $posts Posts with `ID`, `post_type`, and `post_content`.
	 */
	private static function update( array $posts ): void {
		if ( ! $posts ) {
			return;
		}

		$rows   = self::read( array_map( static fn( $post ) => (int) $post->ID, $posts ) );
		$delete = array();
		$insert = array();
		foreach ( $posts as $post ) {
			$row  = $rows[ (int) $post->ID ] ?? array( 'uses' => array() );
			$keys = WP_Uses_Finder::in_post( $post->post_type, $post->post_content, $row['_thumbnail_id'] ?? '', $row['_wp_page_template'] ?? '' );
			$uses = array_map( array( self::class, 'get_meta_key' ), str_replace( 'attached:self', "attached:$post->ID", $keys ) );

			$delete[ $post->ID ] = array_diff( $row['uses'], $uses );
			$insert[ $post->ID ] = array_diff( $uses, $row['uses'] );
		}
		self::write( $delete, $insert );
	}

	/**
	 * Reads the uses of posts, and their custom fields that matter here.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int[] $post_ids The IDs of the posts.
	 * @return array<int, array> For each post its fields, and `uses` with its meta keys.
	 */
	private static function read( array $post_ids ): array {
		global $wpdb;

		$rows = array();
		foreach (
			$wpdb->get_results(
				"SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta
				WHERE post_id IN ( " . implode( ',', array_map( 'intval', $post_ids ) ) . ' )
				AND ( meta_key IN ( ' . self::quote( self::FIELDS ) . ' ) OR ' . $wpdb->prepare( 'meta_key LIKE %s', $wpdb->esc_like( self::PREFIX ) . '%' ) . ' )'
			) as $row
		) {
			$rows[ $row->post_id ]['uses'] ??= array();
			if ( str_starts_with( $row->meta_key, self::PREFIX ) ) {
				$rows[ $row->post_id ]['uses'][] = $row->meta_key;
			} else {
				$rows[ $row->post_id ][ $row->meta_key ] ??= (string) $row->meta_value;
			}
		}

		return $rows;
	}

	/**
	 * Writes changes.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array<int, string[]> $delete The meta keys to delete for each post.
	 * @param array<int, string[]> $insert The meta keys to add for each post.
	 */
	private static function write( array $delete, array $insert ): void {
		global $wpdb;

		$delete = array_filter( $delete );
		$insert = array_filter( $insert );
		if ( ! $delete && ! $insert ) {
			return;
		}

		foreach ( $delete as $post_id => $meta_keys ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE post_id = %d", $post_id ) . ' AND meta_key IN ( ' . self::quote( $meta_keys ) . ' )' );
		}
		$rows = array();
		foreach ( $insert as $post_id => $meta_keys ) {
			foreach ( $meta_keys as $meta_key ) {
				$rows[] = $wpdb->prepare( "( %d, %s, '' )", $post_id, $meta_key );
			}
		}
		foreach ( array_chunk( $rows, 1000 ) as $some_rows ) {
			$wpdb->query( "INSERT INTO $wpdb->postmeta ( post_id, meta_key, meta_value ) VALUES " . implode( ', ', $some_rows ) );
		}

		wp_cache_delete_multiple( array_keys( $delete + $insert ), 'post_meta' );
		wp_cache_set_posts_last_changed();
	}

	/**
	 * Prepares a list of strings for a query.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[] $values The strings.
	 * @return string The list, with quotes.
	 */
	private static function quote( array $values ): string {
		global $wpdb;

		return implode( ', ', array_map( static fn( $value ) => $wpdb->prepare( '%s', $value ), $values ) );
	}
}
