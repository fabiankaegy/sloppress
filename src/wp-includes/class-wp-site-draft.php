<?php
/**
 * Site drafts: WP_Site_Draft class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Changes to several live things that are published together.
 *
 * A site draft is a post of the type `wp_site_draft`. Each thing that it changes is one more post below it, of the
 * type `wp_site_change`. That has only what changed, each with the value `from` which it was changed and the value
 * `to` which it changes. So two people can work on different things at the same time, a change on the live site is
 * noticed, and undoing is the same change in the other direction.
 *
 * @since 7.3.0
 */
final class WP_Site_Draft {
	/**
	 * Post type of a site draft.
	 *
	 * @since 7.3.0
	 */
	const POST_TYPE = 'wp_site_draft';

	/**
	 * Post type of one change.
	 *
	 * @since 7.3.0
	 */
	const CHANGE_TYPE = 'wp_site_change';

	/**
	 * Statuses of site drafts that are not published yet. Pending ones are suggestions.
	 *
	 * @since 7.3.0
	 */
	const OPEN = array( 'draft', 'pending', 'future' );

	/**
	 * ID of the site draft.
	 *
	 * @since 7.3.0
	 */
	public readonly int $id;

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID of a site draft.
	 */
	public function __construct( int $id ) {
		$this->id = $id;
	}

	/**
	 * Creates a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param string $title  Name for people.
	 * @param int    $undoes Optional. ID of the site draft that this one undoes. Default 0.
	 * @return self|WP_Error Site draft.
	 */
	public static function create( string $title, int $undoes = 0 ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_parent'   => $undoes,
					'post_type'     => self::POST_TYPE,
					'post_title'    => $title,
					'post_password' => wp_generate_password( 32, false ),
					// Requests need these before any post type exists.
					'post_excerpt'  => implode( ' ', self::get_rest_bases() ),
				)
			),
			true
		);
		return is_wp_error( $id ) ? $id : new self( $id );
	}

	/**
	 * Returns whether a site draft can change a post.
	 *
	 * These are the types that people edit in the block editor. Other types often have data in tables of a plugin,
	 * such as the price of a product, which has to be the same everywhere.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post|stdClass $post Post.
	 * @return bool Whether it can.
	 */
	public static function supports( $post ): bool {
		$types = array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation', 'wp_global_styles' );
		return in_array( $post->post_type, $types, true ) || ( is_post_type_viewable( $post->post_type ) && use_block_editor_for_post_type( $post->post_type ) );
	}

	/**
	 * Returns the REST routes of the post types that a site draft can change.
	 *
	 * @since 7.3.0
	 *
	 * @return string[] The part after `/wp/v2/`.
	 */
	public static function get_rest_bases(): array {
		$bases = array();
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			if ( self::supports( (object) array( 'post_type' => $type->name ) ) ) {
				$bases[] = $type->rest_base ? $type->rest_base : $type->name;
			}
		}
		return $bases;
	}

	/**
	 * Returns whether other people than its authors can see a status, now or later without anybody doing something.
	 *
	 * @since 7.3.0
	 *
	 * @param string $status Post status.
	 * @return bool Whether it is live.
	 */
	public static function is_live_status( string $status ): bool {
		$details = get_post_status_object( $status );
		return $details && ( $details->public || $details->private || 'future' === $status );
	}

	/**
	 * Returns the key that opens the preview.
	 *
	 * @since 7.3.0
	 *
	 * @return string A secret, which stops working once the site draft is published.
	 */
	public function get_key(): string {
		return get_post( $this->id )->post_password;
	}

	/**
	 * Returns a link that shows the site draft to everyone who has it.
	 *
	 * @since 7.3.0
	 *
	 * @return string URL.
	 */
	public function get_link(): string {
		return add_query_arg( WP_Site_Draft_Preview::PARAMETER, $this->id . '-' . $this->get_key(), home_url( '/' ) );
	}

	/**
	 * Returns all changes.
	 *
	 * This does not use the object cache, because its content is different while a site draft is open.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return array<int, array> For each post ID, the lists `fields`, `meta`, and `terms`. Each has `from` and `to`
	 *                           by name.
	 */
	public function get_changes(): array {
		global $wpdb;
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT menu_order, post_content FROM $wpdb->posts WHERE post_parent = %d AND post_type = %s ORDER BY ID", $this->id, self::CHANGE_TYPE ) );
		$changes = array();
		foreach ( $rows as $row ) {
			$changes[ (int) $row->menu_order ] = json_decode( $row->post_content, true );
		}
		return $changes;
	}

	/**
	 * Returns the new values only.
	 *
	 * @since 7.3.0
	 *
	 * @param array<int, array> $changes What `get_changes()` returns.
	 * @return array<int, array> The same without `from`, for `WP_Site_Draft_Lens::show()`.
	 */
	public static function get_new_values( array $changes ): array {
		return array_map(
			static fn( array $change ): array => array_map( static fn( array $values ): array => array_map( static fn( array $value ) => $value['to'], $values ), $change ),
			$changes
		);
	}

	/**
	 * Adds new values for one post.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id Post ID.
	 * @param array $values  Lists of new values by name: `fields` has columns of the post, `meta` has all values of a
	 *                       custom field, and `terms` has the term taxonomy IDs for a taxonomy.
	 */
	public function add( int $post_id, array $values ): void {
		$change = $this->get_changes()[ $post_id ] ?? array();
		$live   = self::read_live( $post_id, $values );
		foreach ( $values as $group => $list ) {
			foreach ( $list as $name => $value ) {
				$from = $change[ $group ][ $name ]['from'] ?? $live[ $group ][ $name ];
				if ( $from === $value ) {
					unset( $change[ $group ][ $name ] );
				} else {
					$change[ $group ][ $name ] = array(
						'from' => $from,
						'to'   => $value,
					);
				}
			}
		}
		$this->save_change( $post_id, array_filter( $change ) );
	}

	/**
	 * Saves the change of one post.
	 *
	 * These rows only have meaning here, so no hooks run for them. They would also change HTML, depending on who is
	 * logged in when a site draft is published.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $change  Change. An empty one is removed.
	 */
	private function save_change( int $post_id, array $change ): void {
		global $wpdb;
		$where = array(
			'post_parent' => $this->id,
			'post_name'   => "change-$post_id",
			'post_type'   => self::CHANGE_TYPE,
		);
		if ( ! $change ) {
			$wpdb->delete( $wpdb->posts, $where );
			return;
		}
		$row = array(
			'post_content'      => wp_json_encode( $change ),
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
		);
		$id  = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent = %d AND post_name = %s AND post_type = %s", array_values( $where ) ) );
		if ( $id ) {
			$wpdb->update( $wpdb->posts, $row, array( 'ID' => $id ) );
			return;
		}
		$row += $where + array(
			'menu_order'            => $post_id,
			'post_status'           => 'draft',
			'post_author'           => get_current_user_id(),
			'post_date'             => $row['post_modified'],
			'post_date_gmt'         => $row['post_modified_gmt'],
			'post_title'            => '',
			'post_excerpt'          => '',
			'to_ping'               => '',
			'pinged'                => '',
			'post_content_filtered' => '',
		);
		$wpdb->insert( $wpdb->posts, $row );
	}

	/**
	 * Reads what the live site has now.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $names   Lists with the names of the values as keys.
	 * @return array The same lists, with the live values. They are empty if the post does not exist.
	 */
	private static function read_live( int $post_id, array $names ): array {
		global $wpdb;
		return WP_Site_Draft_Lens::live(
			static function () use ( $wpdb, $post_id, $names ): array {
				$row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $wpdb->posts WHERE ID = %d", $post_id ), ARRAY_A ) ?? array();
				$live = array();
				foreach ( $names['fields'] ?? array() as $name => $value ) {
					$live['fields'][ $name ] = $row[ $name ] ?? '';
				}
				foreach ( $names['meta'] ?? array() as $name => $value ) {
					$live['meta'][ $name ] = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $post_id, $name ) );
				}
				foreach ( $names['terms'] ?? array() as $name => $value ) {
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT r.term_taxonomy_id FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d AND t.taxonomy = %s ORDER BY r.term_taxonomy_id", $post_id, $name ) );

					$live['terms'][ $name ] = array_map( 'intval', $ids );
				}
				return $live;
			}
		);
	}

	/**
	 * Finds the live post for the same template as a new one that waits in a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id ID of the new post.
	 * @return WP_Post|null The live post.
	 */
	private static function find_live_template( int $post_id ): ?WP_Post {
		$post  = get_post( $post_id );
		$theme = get_the_terms( $post_id, 'wp_theme' );
		if ( ! $theme || is_wp_error( $theme ) ) {
			return null;
		}
		$found = get_posts(
			array(
				'post_type'   => $post->post_type,
				'name'        => $post->post_name,
				'numberposts' => 1,
				'tax_query'   => array(
					array(
						'taxonomy' => 'wp_theme',
						'terms'    => $theme[0]->term_id,
					),
				),
			)
		);
		return $found[0] ?? null;
	}

	/**
	 * Takes over what changed on the live site in the meantime.
	 *
	 * Different blocks can change here and there. When both changed the same thing, nothing is taken over.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id Post ID.
	 * @param array $change  Change of this post.
	 * @return array[] The conflicts, each with an `id`, the `post`, the `name` of what both changed, and the values `base`, `ours`,
	 *                 and `live`.
	 */
	private function update_from_live( int $post_id, array $change ): array {
		$live      = self::read_live( $post_id, $change );
		$choices   = $this->get_choices( $post_id );
		$conflicts = array();
		$before    = $change;
		if ( 'site-draft' === ( $live['fields']['post_status'] ?? '' ) ) {
			// Someone else can have created a post for the same template of the theme.
			$template = WP_Site_Draft_Lens::live( static fn() => self::find_live_template( $post_id ) );
			if ( $template ) {
				$conflicts[] = array(
					'post' => $post_id,
					'name' => 'post_content',
					'base' => '',
					'ours' => get_post_field( 'post_content', $post_id, 'raw' ),
					'live' => $template->post_content,
					'id'   => '',
				);
			}
		}
		foreach ( $change as $group => $list ) {
			foreach ( $list as $name => $value ) {
				$now = $live[ $group ][ $name ];
				if ( $now === $value['from'] ) {
					continue;
				}
				if ( $now === $value['to'] ) {
					unset( $change[ $group ][ $name ] );
					continue;
				}
				$id = WP_Block_Merge::get_conflict_id( array_map( 'serialize', array( $value['from'], $value['to'], $now ) ) );
				if ( isset( $choices[ $id ] ) && 'post_content' !== $name ) {
					if ( 'live' === $choices[ $id ] ) {
						unset( $change[ $group ][ $name ] );
						continue;
					}
					$change[ $group ][ $name ]['from'] = $now;
					if ( str_starts_with( $choices[ $id ], 'new:' ) && 'fields' === $group ) {
						$change[ $group ][ $name ]['to'] = substr( $choices[ $id ], 4 );
					}
					continue;
				}
				$found = array(
					array(
						'id'   => $id,
						'base' => $value['from'],
						'ours' => $value['to'],
						'live' => $now,
					),
				);
				if ( 'post_content' === $name ) {
					$merged = WP_Block_Merge::merge( $value['from'], $value['to'], $now, $choices );
					$found  = $merged['conflicts'];
					if ( ! $found ) {
						$change[ $group ][ $name ] = array(
							'from' => $now,
							'to'   => $merged['content'],
						);
					}
				}
				foreach ( $found as $conflict ) {
					$conflicts[] = array(
						'post' => $post_id,
						'name' => $name,
					) + $conflict;
				}
			}
		}
		if ( $change !== $before ) {
			$this->save_change( $post_id, array_filter( $change ) );
		}
		return $conflicts;
	}

	/**
	 * Returns what someone chose for the conflicts of a post.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string> `ours` or `live`, by the ID of the conflict.
	 */
	private function get_choices( int $post_id ): array {
		global $wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( "SELECT post_excerpt FROM $wpdb->posts WHERE post_parent = %d AND post_name = %s AND post_type = %s", $this->id, "change-$post_id", self::CHANGE_TYPE ) );
		return $json ? json_decode( $json, true ) : array();
	}

	/**
	 * Chooses one of the two versions of a conflict.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $post_id     Post ID.
	 * @param string $conflict_id ID of the conflict.
	 * @param string $version     `ours` for the site draft, `live`, or `new:` and another version.
	 */
	public function resolve( int $post_id, string $conflict_id, string $version ): void {
		global $wpdb;
		$choices = array( $conflict_id => $version ) + $this->get_choices( $post_id );
		$wpdb->update(
			$wpdb->posts,
			array( 'post_excerpt' => wp_json_encode( $choices ) ),
			array(
				'post_parent' => $this->id,
				'post_name'   => "change-$post_id",
				'post_type'   => self::CHANGE_TYPE,
			)
		);
		$change = $this->get_changes()[ $post_id ] ?? null;
		if ( $change ) {
			$this->update_from_live( $post_id, $change );
		}
	}

	/**
	 * Takes a post out of the site draft. The live one stays as it is.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id Post ID.
	 */
	public function remove( int $post_id ): void {
		$this->save_change( $post_id, array() );
		if ( 'site-draft' === get_post_status( $post_id ) ) {
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Returns what changed on the live site in a way that does not fit to this site draft.
	 *
	 * @since 7.3.0
	 *
	 * @return array[] Conflicts, see `update_from_live()`.
	 */
	public function get_conflicts(): array {
		$conflicts = array();
		foreach ( $this->get_changes() as $post_id => $change ) {
			array_push( $conflicts, ...$this->update_from_live( $post_id, $change ) );
		}
		return $conflicts;
	}

	/**
	 * Takes over a change on the live site into all open site drafts, right after someone saved it.
	 *
	 * So a preview always shows what publishing will do.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $post_id ID of the post that changed.
	 */
	public static function follow_live_change( $post_id ): void {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT c.post_parent FROM $wpdb->posts c JOIN $wpdb->posts d ON d.ID = c.post_parent
				WHERE c.post_name = %s AND c.post_type = %s AND d.post_status IN ('draft', 'pending', 'future')",
				"change-$post_id",
				self::CHANGE_TYPE
			)
		);
		foreach ( $ids as $id ) {
			$draft  = new self( (int) $id );
			$change = $draft->get_changes()[ $post_id ] ?? array();
			$draft->update_from_live( (int) $post_id, $change );
		}
	}

	/**
	 * Publishes the site draft later.
	 *
	 * @since 7.3.0
	 *
	 * @param int $time Unix timestamp.
	 * @return true|WP_Error Whether it worked.
	 */
	public function schedule( int $time ) {
		if ( $time <= time() ) {
			return new WP_Error( 'site_draft_past_date', __( 'Choose a time in the future.' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( get_post_status( $this->id ), self::OPEN, true ) ) {
			return new WP_Error( 'site_draft_not_open', __( 'This site draft is already published.' ), array( 'status' => 409 ) );
		}
		$result = wp_update_post(
			array(
				'ID'            => $this->id,
				'post_status'   => 'future',
				'post_date'     => wp_date( 'Y-m-d H:i:s', $time ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
				'edit_date'     => true,
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		wp_clear_scheduled_hook( 'wp_publish_site_draft', array( $this->id ) );
		return wp_schedule_single_event( $time, 'wp_publish_site_draft', array( $this->id ), true );
	}

	/**
	 * Publishes all changes, or none of them.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return true|WP_Error Whether it worked. The error `site_draft_conflict` has the conflicts as data.
	 */
	public function publish() {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		// The first request to get here locks the row, so that nothing is published twice.
		$claimed  = $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_status = 'publish' WHERE ID = %d AND post_type = %s AND post_status IN ('draft', 'pending', 'future')", $this->id, self::POST_TYPE ) );
		$error    = $claimed ? null : new WP_Error( 'site_draft_not_open', __( 'This site draft is already published.' ), array( 'status' => 409 ) );
		$post_ids = array();

		// What the filters for HTML allow was decided when a change was added. Nobody may be logged in now.
		$has_kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $has_kses ) {
			kses_remove_filters();
		}
		try {
			if ( ! $error ) {
				$post_ids = array_keys( $this->get_changes() );
				if ( $post_ids ) {
					// Someone who saves one of these waits until this is done.
					$found = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE ID IN (" . implode( ',', $post_ids ) . ') ORDER BY ID FOR UPDATE' );
					if ( count( $found ) < count( $post_ids ) ) {
						$error = new WP_Error( 'site_draft_missing_post', __( 'Something that this site draft changes was deleted. Nothing was published.' ), array( 'status' => 409 ) );
					}
				}
				$conflicts = $error ? array() : $this->get_conflicts();
				if ( $conflicts ) {
					$error = new WP_Error(
						'site_draft_conflict',
						__( 'Something else changed on the site in the meantime. Nothing was published.' ),
						array(
							'status'    => 409,
							'conflicts' => $conflicts,
						)
					);
				}
			}
			foreach ( $error ? array() : $this->get_changes() as $post_id => $change ) {
				$error = $this->publish_change( $post_id, $change );
				if ( $error ) {
					break;
				}
			}
			$wpdb->query( $error ? 'ROLLBACK' : 'COMMIT' );
		} catch ( Throwable $exception ) {
			$wpdb->query( 'ROLLBACK' );
			throw $exception;
		} finally {
			if ( $has_kses ) {
				kses_init_filters();
			}
			// A visitor can have stored the old content again before the end of the transaction.
			foreach ( array( ...$post_ids, $this->id ) as $post_id ) {
				clean_post_cache( $post_id );
			}
		}
		if ( $error ) {
			return $error;
		}

		/**
		 * Fires after all changes of a site draft are live.
		 *
		 * @since 7.3.0
		 *
		 * @param WP_Site_Draft $draft    Site draft.
		 * @param int[]         $post_ids IDs of the posts that changed.
		 */
		do_action( 'wp_site_draft_published', $this, $post_ids );
		return true;
	}

	/**
	 * Makes one change live.
	 *
	 * @since 7.3.0
	 *
	 * @param int   $post_id Post ID.
	 * @param array $change  Change of this post.
	 * @return WP_Error|null An error if it did not work.
	 */
	private function publish_change( int $post_id, array $change ): ?WP_Error {
		clean_post_cache( $post_id );
		foreach ( $change['meta'] ?? array() as $key => $value ) {
			delete_post_meta( $post_id, wp_slash( $key ) );
			foreach ( $value['to'] as $item ) {
				add_post_meta( $post_id, wp_slash( $key ), wp_slash( maybe_unserialize( $item ) ) );
			}
		}
		foreach ( $change['terms'] ?? array() as $taxonomy => $value ) {
			$terms = array_filter( array_map( static fn( int $id ) => get_term_by( 'term_taxonomy_id', $id ), $value['to'] ) );
			wp_set_object_terms( $post_id, wp_list_pluck( $terms, 'term_id' ), $taxonomy );
		}
		$fields = array_map( static fn( array $value ) => $value['to'], $change['fields'] ?? array() );
		$result = wp_update_post( wp_slash( array( 'ID' => $post_id ) + $fields ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Filters can change values, and undoing has to start from what is really there.
		$live = self::read_live( $post_id, $change );
		foreach ( $change as $group => $list ) {
			foreach ( $list as $name => $value ) {
				$change[ $group ][ $name ]['to'] = $live[ $group ][ $name ];
			}
		}
		$this->save_change( $post_id, $change );
		return null;
	}

	/**
	 * Undoes a published site draft, by publishing one with the opposite changes.
	 *
	 * What changed after it stays. If that is the same block, it is a conflict.
	 *
	 * @since 7.3.0
	 *
	 * @return self|WP_Error The new site draft, or the error of `publish()`.
	 */
	public function undo() {
		if ( $this->is_undone() ) {
			return new WP_Error( 'site_draft_undone', __( 'This site draft is already undone.' ), array( 'status' => 409 ) );
		}
		/* translators: %s: Name of a site draft. */
		$draft = self::create( sprintf( __( 'Undo: %s' ), get_post( $this->id )->post_title ), $this->id );
		if ( is_wp_error( $draft ) ) {
			return $draft;
		}
		foreach ( $this->get_changes() as $post_id => $change ) {
			$swap = static fn( array $value ): array => array(
				'from' => $value['to'],
				'to'   => $value['from'],
			);
			$draft->save_change( $post_id, array_map( static fn( array $values ): array => array_map( $swap, $values ), $change ) );
		}
		$result = $draft->publish();
		if ( is_wp_error( $result ) ) {
			$draft->delete();
			return $result;
		}
		return $draft;
	}

	/**
	 * Returns whether the site draft was published and undone.
	 *
	 * @since 7.3.0
	 *
	 * @return bool Whether it was.
	 */
	public function is_undone(): bool {
		return (bool) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_parent' => $this->id,
				'post_status' => 'publish',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Deletes the site draft and its changes. The live site stays as it is.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public function delete(): void {
		global $wpdb;
		$wpdb->delete(
			$wpdb->posts,
			array(
				'post_parent' => $this->id,
				'post_type'   => self::CHANGE_TYPE,
			)
		);
		wp_delete_post( $this->id, true );
	}
}
