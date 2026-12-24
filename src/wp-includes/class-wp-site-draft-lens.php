<?php
/**
 * Database: WP_Site_Draft_Lens class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Lets one request read the database as if the changes of a site draft were live.
 *
 * It replaces the tables in SELECT queries with a subquery that has the changed values. So everything that reads
 * a post gets the same answer: templates, queries, menus, REST, and plugins with their own SQL. Nothing in the
 * database changes, and requests without a site draft never load it.
 *
 * MySQL and MariaDB merge the subquery for posts into the query around it, so its indexes still work, apart from
 * those of columns that the site draft changes.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Site_Draft_Lens {
	/**
	 * Words that can follow a table and are not its alias.
	 *
	 * @since 7.3.0
	 */
	private const KEYWORDS = 'WHERE|ON|USING|LEFT|RIGHT|INNER|OUTER|CROSS|NATURAL|JOIN|STRAIGHT_JOIN|ORDER|GROUP|HAVING|LIMIT|UNION|EXCEPT|INTERSECT|WINDOW|FOR|LOCK|PARTITION|USE|FORCE|IGNORE|SET|INTO|PROCEDURE';

	/**
	 * The subqueries, or a function that makes one for a query, for each table.
	 *
	 * @since 7.3.0
	 * @var array<string, callable>
	 */
	private static array $tables = array();

	/**
	 * Whether queries see the live site at the moment.
	 *
	 * @since 7.3.0
	 */
	private static bool $is_paused = false;

	/**
	 * Shows changes to all queries from now on. Replaces the changes of an earlier call.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array<int, array> $changes For each post ID, the new `fields`, `meta`, and `terms`.
	 */
	public static function show( array $changes ): void {
		global $wpdb;
		$columns = array();
		$meta    = array();
		$terms   = array();
		foreach ( $changes as $post_id => $change ) {
			foreach ( $change['fields'] ?? array() as $column => $value ) {
				$columns[ $column ][ $post_id ] = $value;
			}
			foreach ( $change['meta'] ?? array() as $key => $values ) {
				$meta[] = array( $post_id, $key, $values );
			}
			foreach ( $change['terms'] ?? array() as $taxonomy => $ids ) {
				$terms[] = array( $post_id, $taxonomy, $ids );
			}
		}

		self::$tables = array();
		if ( $columns ) {
			$names                        = self::live( static fn() => $wpdb->get_col( "SHOW COLUMNS FROM $wpdb->posts" ) );
			self::$tables[ $wpdb->posts ] = static fn( string $query ): string => self::get_posts( $names, $columns, $query );
		}
		if ( $meta ) {
			$sql                             = self::get_meta( $meta );
			self::$tables[ $wpdb->postmeta ] = static fn(): string => $sql;
		}
		if ( $terms ) {
			$sql                                       = self::get_terms( $terms );
			self::$tables[ $wpdb->term_relationships ] = static fn(): string => $sql;
		}
		// After the filter that removes the placeholders for "%", which must not see these values twice.
		add_filter( 'query', array( self::class, 'filter' ), 1 );
	}

	/**
	 * Reads the live site, also while changes are shown.
	 *
	 * The object cache still has what was read before.
	 *
	 * @since 7.3.0
	 *
	 * @param callable $callback Runs the queries.
	 * @return mixed What the callback returns.
	 */
	public static function live( callable $callback ) {
		$was_paused      = self::$is_paused;
		self::$is_paused = true;
		try {
			return $callback();
		} finally {
			self::$is_paused = $was_paused;
		}
	}

	/**
	 * Replaces the tables in a query.
	 *
	 * @since 7.3.0
	 *
	 * @param string $query SQL query.
	 * @return string SQL query.
	 */
	public static function filter( $query ) {
		if ( self::$is_paused || ! self::$tables || ! preg_match( '/^[\s(]*(?:SELECT|WITH)\b/i', $query ) ) {
			return $query;
		}
		foreach ( self::$tables as $table => $get_subquery ) {
			if ( ! str_contains( $query, $table ) ) {
				continue;
			}
			$name = preg_quote( $table, '/' );
			// Strings and comments come first, because they can have the name of the table too.
			$pattern  = <<<REGEX
				/
				(?<skip>
					'[^'\\\\]*+(?:(?:\\\\.|'')[^'\\\\]*+)*+'
					| "[^"\\\\]*+(?:(?:\\\\.|"")[^"\\\\]*+)*+"
					| \/\*.*?\*\/
				)
				| (?<![\w\$`.]) (?: `$name` | $name ) (?![\w\$`]) (?!\s*\.)
				(?<alias> \s+ (?:AS\s+)? (?!(?:%KEYWORDS%)\b) (?: `[^`]+` | [a-z_]\w* ) )?
				(?: \s+ (?:USE|FORCE|IGNORE)\s+(?:INDEX|KEY) [^()]* \( [^)]* \) )*
				/isx
				REGEX;
			$pattern  = str_replace( '%KEYWORDS%', self::KEYWORDS, $pattern );
			$subquery = null;
			$result   = preg_replace_callback(
				$pattern,
				static function ( array $matches ) use ( $table, $get_subquery, $query, &$subquery ): string {
					if ( ! empty( $matches['skip'] ) ) {
						return $matches[0];
					}
					$subquery ??= $get_subquery( $query );
					return "($subquery)" . ( empty( $matches['alias'] ) ? " AS `$table`" : $matches['alias'] );
				},
				$query
			);
			$query    = $result ?? $query;
		}
		return $query;
	}

	/**
	 * Returns the subquery for the table of posts.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string[]                          $names   Names of all columns.
	 * @param array<string, array<int, string>> $columns For each changed column, the values by post ID.
	 * @param string                            $query   The query that it is for. Values that it does not use are left out,
	 *                                                   because content can be long.
	 * @return string SQL query.
	 */
	private static function get_posts( array $names, array $columns, string $query ): string {
		global $wpdb;
		$needs_all = (bool) preg_match( '/(?<!\()\*/', $query );
		$select    = array();
		foreach ( $names as $name ) {
			if ( ! isset( $columns[ $name ] ) || ( ! $needs_all && false === stripos( $query, $name ) ) ) {
				$select[] = "`$name`";
				continue;
			}
			$cases = '';
			foreach ( $columns[ $name ] as $post_id => $value ) {
				$cases .= ' WHEN ' . (int) $post_id . ' THEN ' . self::quote( $value );
			}
			$select[] = "CASE `ID`$cases ELSE `$name` END AS `$name`";
		}
		return 'SELECT ' . implode( ', ', $select ) . " FROM `$wpdb->posts`";
	}

	/**
	 * Returns the subquery for the table of custom fields.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array[] $meta Lists of a post ID, a key, and all of its values.
	 * @return string SQL query.
	 */
	private static function get_meta( array $meta ): string {
		global $wpdb;
		$hidden = array();
		$added  = '';
		foreach ( $meta as list( $post_id, $key, $values ) ) {
			$hidden[] = '(`post_id` = ' . (int) $post_id . ' AND `meta_key` = ' . self::quote( $key ) . ')';
			foreach ( $values as $value ) {
				$added .= ' UNION ALL SELECT ' . self::id( 0 ) . ', ' . self::id( $post_id ) . ', ' . self::quote( $key ) . ', ' . self::quote( $value );
			}
		}
		return "SELECT `meta_id`, `post_id`, `meta_key`, `meta_value` FROM `$wpdb->postmeta` WHERE NOT (" . implode( ' OR ', $hidden ) . ")$added";
	}

	/**
	 * Returns the subquery for the table that connects posts and terms.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param array[] $terms Lists of a post ID, a taxonomy, and the IDs of its terms in this taxonomy.
	 * @return string SQL query.
	 */
	private static function get_terms( array $terms ): string {
		global $wpdb;
		$hidden = array();
		$added  = '';
		foreach ( $terms as list( $post_id, $taxonomy, $ids ) ) {
			$old      = self::live( static fn() => $wpdb->get_col( $wpdb->prepare( "SELECT r.term_taxonomy_id FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d AND t.taxonomy = %s", $post_id, $taxonomy ) ) );
			$hidden[] = '(`object_id` = ' . (int) $post_id . ' AND `term_taxonomy_id` IN (' . implode( ',', array_map( 'intval', array( 0, ...$old ) ) ) . '))';
			foreach ( $ids as $index => $id ) {
				$added .= ' UNION ALL SELECT ' . self::id( $post_id ) . ', ' . self::id( $id ) . ', ' . (int) $index;
			}
		}
		return "SELECT `object_id`, `term_taxonomy_id`, `term_order` FROM `$wpdb->term_relationships` WHERE NOT (" . implode( ' OR ', $hidden ) . ")$added";
	}

	/**
	 * Writes an ID for SQL, with the type of the columns for IDs.
	 *
	 * With another type, MySQL does not use the index of the column, and reads the whole table for each query.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID.
	 * @return string SQL expression.
	 */
	private static function id( int $id ): string {
		return "CAST($id AS UNSIGNED)";
	}

	/**
	 * Writes a value for SQL.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string|int $value Value.
	 * @return string The value with quotes.
	 */
	private static function quote( $value ): string {
		global $wpdb;
		return "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( (string) $value ) ) . "'";
	}
}
