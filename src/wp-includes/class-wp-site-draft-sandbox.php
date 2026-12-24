<?php
/**
 * Database: WP_Site_Draft_Sandbox class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Undoes everything that a request writes to the database, except for the rows that it should keep.
 *
 * Code in the request does not notice: it can read what it wrote. This works for every query that goes through `wpdb`.
 * Files, emails, and requests to other servers are not undone.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Site_Draft_Sandbox {
	/**
	 * Whether queries of the site draft itself run at the moment.
	 *
	 * @since 7.3.0
	 */
	private static bool $is_internal = false;

	/**
	 * ID of the site draft that this request can change, or 0.
	 *
	 * @since 7.3.0
	 */
	private static int $draft_id = 0;

	/**
	 * Tables that cannot undo a change, because they do not use InnoDB.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private static array $fixed_tables = array();

	/**
	 * Rows to keep, each as a table, a column, and an ID.
	 *
	 * @since 7.3.0
	 * @var array<string, array{string, string, int}>
	 */
	private static array $kept = array();

	/**
	 * Queries that change content.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private static array $queries = array();

	/**
	 * Starts to undo.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int  $draft_id   ID of the site draft to change, or 0 if this request keeps nothing.
	 * @param bool $is_request Optional. Whether this is for the rest of the request. Otherwise, call `stop()`. Default true.
	 */
	public static function start( int $draft_id, bool $is_request = true ): void {
		global $wpdb;
		self::$draft_id = $draft_id;
		self::run(
			static function () use ( $wpdb, $draft_id ): void {
				self::$fixed_tables = $wpdb->get_col( "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'" );
				$wpdb->query( 'START TRANSACTION' );
				if ( $draft_id ) {
					// Requests that change the same site draft run one after another. The lock stays until the end.
					$wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $draft_id ) );
				}
				$wpdb->query( 'SAVEPOINT wp_site_draft' );
			}
		);
		add_filter( 'query', array( self::class, 'filter' ), 2 );
		if ( ! $is_request ) {
			self::$reconnect_retries = $wpdb->reconnect_retries;
		} elseif ( $draft_id ) {
			add_filter( 'rest_post_dispatch', array( self::class, 'finish_rest' ), PHP_INT_MAX );
			add_action( 'shutdown', array( self::class, 'finish' ), 0 );
		}
		/*
		 * The database undoes the rest when the connection closes. Nothing in PHP does it before, because plugins also
		 * write when everything else is done. A new connection would not be in the transaction.
		 */
		$wpdb->reconnect_retries = 0;
	}

	/**
	 * How often `wpdb` connects again, to go back to it.
	 *
	 * @since 7.3.0
	 */
	private static int $reconnect_retries = 5;

	/**
	 * Saves the site draft, and goes back to the live site in the same request.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param bool $is_saved Whether to save the site draft. Everything else is undone in any case.
	 * @return int[] IDs of the new posts.
	 */
	public static function stop( bool $is_saved ): array {
		global $wpdb;
		if ( ! $is_saved ) {
			self::$kept = array();
		}
		$post_ids = array_column( array_filter( self::$kept, static fn( array $row ): bool => 'ID' === $row[1] ), 2 );
		self::finish();
		self::run( static fn() => $wpdb->query( 'ROLLBACK' ) );
		remove_filter( 'query', array( self::class, 'filter' ), 2 );
		$wpdb->reconnect_retries = self::$reconnect_retries;
		self::$kept              = array();
		self::$queries           = array();
		return $post_ids;
	}

	/**
	 * Returns whether this request can change the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it can.
	 */
	public static function is_writable(): bool {
		return (bool) self::$draft_id;
	}

	/**
	 * Keeps rows at the end of the request, as they are then.
	 *
	 * @since 7.3.0
	 *
	 * @param string $table  Table.
	 * @param string $column Column with the ID.
	 * @param int    $id     ID.
	 */
	public static function keep( string $table, string $column, int $id ): void {
		self::$kept[ "$table $column $id" ] = array( $table, $column, $id );
	}

	/**
	 * Keeps a post with its custom fields and terms.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function keep_post( int $post_id ): void {
		global $wpdb;
		self::keep( $wpdb->posts, 'ID', $post_id );
		self::keep( $wpdb->postmeta, 'post_id', $post_id );
		self::keep( $wpdb->term_relationships, 'object_id', $post_id );
	}

	/**
	 * Runs queries that belong to the site draft itself. They see and change the live tables.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $callback Runs the queries.
	 * @return mixed What the callback returns.
	 */
	public static function run( callable $callback ) {
		self::$is_internal = true;
		try {
			return WP_Site_Draft_Lens::live( $callback );
		} finally {
			self::$is_internal = false;
		}
	}

	/**
	 * Leaves out queries that would make changes permanent.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $query SQL query.
	 * @return string SQL query.
	 */
	public static function filter( $query ) {
		global $wpdb;
		if ( self::$is_internal || ! preg_match( '/^(?:\s|\/\*.*?\*\/|--[^\n]*\n|#[^\n]*\n)*+([a-z]+)\b\s*([a-z]*)/is', $query, $matches ) ) {
			return $query;
		}
		$command = strtoupper( $matches[1] );
		$next    = strtoupper( $matches[2] );
		if ( in_array( $command, array( 'SELECT', 'SHOW', 'WITH', 'DESCRIBE', 'DESC', 'EXPLAIN', 'SAVEPOINT', 'RELEASE', 'DO', 'USE', 'VALUES' ), true ) ) {
			return $query;
		}

		if ( in_array( $command, array( 'INSERT', 'REPLACE', 'UPDATE', 'DELETE' ), true ) ) {
			// Only the start of the query has the table that changes.
			if ( preg_match( '/^[^(=]*?\b(?:' . implode( '|', array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships ) ) . ')\b/i', $query ) ) {
				self::$queries[] = $query;
			}
			foreach ( self::$fixed_tables as $table ) {
				if ( str_contains( $query, $table ) ) {
					return 'DO 0';
				}
			}
			return $query;
		}

		$is_temporary = 'TEMPORARY' === $next;
		$is_harmless  = ( 'ROLLBACK' === $command && preg_match( '/^\s*ROLLBACK\s+(?:WORK\s+)?TO\b/i', $query ) )
			|| ( 'SET' === $command && ! preg_match( '/\b(?:autocommit|password)\b/i', $query ) );
		// All others end the transaction, also those that change tables.
		return $is_temporary || $is_harmless ? $query : 'DO 0';
	}

	/**
	 * Saves the site draft at the end of a REST request, and undoes everything else.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @return WP_HTTP_Response Response. A header has the tables where something was not saved.
	 */
	public static function finish_rest( $response ) {
		if ( $response->get_status() >= 400 ) {
			self::$kept = array();
		}
		$not_saved = self::finish();
		if ( $not_saved ) {
			$response->header( 'X-WP-Site-Draft-Not-Saved', (string) count( $not_saved ) );
		}
		return $response;
	}

	/**
	 * Saves the rows to keep, and undoes everything else.
	 *
	 * The request can go on after it, but keeps nothing more.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return string[] Queries that changed content without the functions of WordPress. They are undone.
	 */
	public static function finish(): array {
		global $wpdb;
		if ( ! self::$draft_id ) {
			return array();
		}
		self::$draft_id = 0;
		$not_saved      = array_values( array_filter( self::$queries, array( self::class, 'is_unknown' ) ) );
		$post_ids       = array_column( array_filter( self::$kept, static fn( array $row ): bool => 'ID' === $row[1] ), 2 );
		self::run(
			static function () use ( $wpdb ): void {
				$rows = array();
				foreach ( self::$kept as $key => list( $table, $column, $id ) ) {
					$rows[ $key ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d', $table, $column, $id ), ARRAY_A );
				}
				$wpdb->query( 'ROLLBACK TO SAVEPOINT wp_site_draft' );
				$is_saved = true;
				foreach ( self::$kept as $key => list( $table, $column, $id ) ) {
					$is_saved = $is_saved && false !== $wpdb->delete( $table, array( $column => $id ) );
					foreach ( $rows[ $key ] as $row ) {
						$is_saved = $is_saved && $wpdb->insert( $table, $row );
					}
				}
				if ( ! $is_saved ) {
					wp_die( esc_html__( 'The site draft could not be saved. Try again.' ), '', array( 'response' => 500 ) );
				}
				$wpdb->query( 'COMMIT' );
				$wpdb->query( 'START TRANSACTION' );
			}
		);
		if ( ! WP_Site_Draft_Preview::is_part_of_request() ) {
			self::clean_shared_cache( $post_ids );
		}
		if ( $not_saved ) {
			/**
			 * Fires when a plugin changed content with its own queries, while a site draft is open.
			 *
			 * These changes are not saved, neither on the live site nor in the site draft. Use functions such as
			 * `wp_update_post()` and `update_post_meta()` instead.
			 *
			 * @since 7.3.0
			 *
			 * @param string[] $not_saved SQL queries.
			 */
			do_action( 'wp_site_draft_not_saved', $not_saved );
		}
		return $not_saved;
	}

	/**
	 * Returns whether a query changed something that is not kept.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $query SQL query.
	 * @return bool Whether it did.
	 */
	private static function is_unknown( string $query ): bool {
		global $wpdb;
		$ids = array_flip( array_column( array_filter( self::$kept, static fn( array $row ): bool => 'ID' === $row[1] ), 2 ) );
		if ( preg_match( '/^\s*INSERT/i', $query ) && str_contains( $query, "`$wpdb->posts`" ) ) {
			return ! self::$kept;
		}
		if ( str_contains( $query, "'_edit_l" ) ) {
			return false;
		}
		return ! preg_match( "/(?:\b(?:ID|post_id|object_id)`? *= *'?|VALUES *\()(\d+)/i", $query, $matches ) || ! isset( $ids[ (int) $matches[1] ] );
	}

	/**
	 * Removes posts from an object cache that this request does not use.
	 *
	 * @since 7.3.0
	 *
	 * @param int[] $post_ids Post IDs.
	 */
	private static function clean_shared_cache( array $post_ids ): void {
		if ( ! $post_ids || ! file_exists( WP_CONTENT_DIR . '/object-cache.php' ) ) {
			return;
		}
		$ids = implode( ',', $post_ids );
		wp_remote_post(
			rest_url( 'wp/v2/site-drafts/clean-cache' ),
			array(
				'blocking'  => false,
				'timeout'   => 1,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'body'      => array(
					'ids'  => $ids,
					'hash' => wp_hash( "site-draft-cache-$ids" ),
				),
			)
		);
	}
}
