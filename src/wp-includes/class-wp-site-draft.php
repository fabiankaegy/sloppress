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
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$uuid = rest_get_authenticated_app_password();
		$app  = $uuid ? WP_Application_Passwords::get_user_application_password( get_current_user_id(), $uuid ) : null;
		if ( $app ) {
			// Such as an agent, which works in the name of a person.
			add_post_meta( $id, '_wp_site_draft_client', wp_slash( $app['name'] ), true );
		}
		return new self( $id );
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
	 * Splits what a post changes into parts that can be accepted one by one.
	 *
	 * That is each block, and each other value, such as the title. A new post, or one that goes to the trash, is one part.
	 *
	 * @since 7.3.0
	 *
	 * @param int $post_id Post ID.
	 * @return array[] For each part, an `id`, the `kind` (`added`, `changed`, or `removed`), the `group` and `name` of the
	 *                 value, and the values `from` and `to`. If someone decided, also the `state` (`accepted` or
	 *                 `rejected`), and the ID of the `note` with the reason.
	 */
	public function get_parts( int $post_id ): array {
		$change    = $this->get_changes()[ $post_id ] ?? array();
		$decisions = $this->get_decisions( $post_id );
		$parts     = array();
		$status    = $change['fields']['post_status'] ?? null;
		if ( $status ) {
			$parts[] = array(
				'id'    => md5( 'post_status' . $status['to'] ),
				'kind'  => self::is_live_status( $status['from'] ) ? 'removed' : 'added',
				'group' => 'fields',
				'name'  => 'post_status',
			) + $status;
			$change  = array();
		}
		if ( isset( $change['fields'] ) ) {
			// Like on the page: the title, then the content, then everything else.
			$change['fields'] = array_merge( array_intersect_key( array_flip( array( 'post_title', 'post_content' ) ), $change['fields'] ), $change['fields'] );
		}
		foreach ( $change as $group => $list ) {
			foreach ( $list as $name => $value ) {
				if ( str_ends_with( $name, '_gmt' ) ) {
					continue;
				}
				$details = array(
					'group' => $group,
					'name'  => $name,
				);
				if ( 'post_content' === $name ) {
					$parts = array_merge( $parts, array_map( static fn( array $found ): array => $found + $details, WP_Block_Merge::get_changes( $value['from'], $value['to'] ) ) );
					continue;
				}
				$parts[] = array(
					'id'   => md5( serialize( array( $group, $name, $value ) ) ),
					'kind' => 'changed',
				) + $details + $value;
			}
		}
		return array_map( static fn( array $part ): array => $part + ( $decisions[ $part['id'] ] ?? array() ), $parts );
	}

	/**
	 * Returns what someone decided about the parts of a change.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, array> The `state` and `note`, by the ID of the part.
	 */
	private function get_decisions( int $post_id ): array {
		global $wpdb;
		$json = $wpdb->get_var( $wpdb->prepare( "SELECT post_content_filtered FROM $wpdb->posts WHERE post_parent = %d AND post_name = %s AND post_type = %s", $this->id, "change-$post_id", self::CHANGE_TYPE ) );
		return $json ? json_decode( $json, true ) : array();
	}

	/**
	 * Accepts or rejects one part of a change.
	 *
	 * The reason is a note, like the ones that people write in the editor. If the part is a block, the note is at this
	 * block in the site draft.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $part_id ID of the part, from `get_parts()`.
	 * @param string $state   `accepted`, `rejected`, or an empty string to decide later.
	 * @param string $reason  Optional. Why it is rejected. Default empty string.
	 * @return true|WP_Error Whether it worked.
	 */
	public function decide( int $post_id, string $part_id, string $state, string $reason = '' ) {
		return $this->run_alone( $post_id, fn() => $this->save_decision( $post_id, $part_id, $state, $reason ) );
	}

	/**
	 * Runs a function that changes what is stored for a post, while no other request does the same.
	 *
	 * Someone who works with the keys decides faster than the requests are done, and two people can review together.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int      $post_id  Post ID.
	 * @param callable $callback The function.
	 * @return mixed What the function returns.
	 */
	private function run_alone( int $post_id, callable $callback ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		try {
			$wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent = %d AND post_name = %s AND post_type = %s FOR UPDATE", $this->id, "change-$post_id", self::CHANGE_TYPE ) );
			$result = $callback();
			$wpdb->query( 'COMMIT' );
			return $result;
		} catch ( Throwable $exception ) {
			$wpdb->query( 'ROLLBACK' );
			throw $exception;
		}
	}

	/**
	 * Stores a decision about one part of a change.
	 *
	 * @since 7.3.0
	 *
	 * @param int    $post_id Post ID.
	 * @param string $part_id ID of the part.
	 * @param string $state   `accepted`, `rejected`, or an empty string.
	 * @param string $reason  Why it is rejected.
	 * @return true|WP_Error Whether it worked.
	 */
	private function save_decision( int $post_id, string $part_id, string $state, string $reason ) {
		$parts = $this->get_parts( $post_id );
		$part  = current( wp_list_filter( $parts, array( 'id' => $part_id ) ) );
		if ( ! $part ) {
			return new WP_Error( 'site_draft_missing_part', __( 'This changed in the meantime. Look at it again.' ), array( 'status' => 409 ) );
		}
		$decisions = $this->get_decisions( $post_id );
		if ( isset( $decisions[ $part_id ]['note'] ) ) {
			wp_delete_comment( $decisions[ $part_id ]['note'], true );
		}
		unset( $decisions[ $part_id ] );
		if ( '' !== $state ) {
			$decisions[ $part_id ] = array( 'state' => $state );
		}
		if ( 'rejected' === $state && '' !== $reason ) {
			$user = wp_get_current_user();
			$note = wp_insert_comment(
				wp_slash(
					array(
						'comment_post_ID'      => $post_id,
						'comment_type'         => 'note',
						'comment_content'      => $reason,
						'comment_approved'     => '0',
						'user_id'              => $user->ID,
						'comment_author'       => $user->display_name,
						'comment_author_email' => $user->user_email,
						// The live page does not have it.
						'comment_meta'         => array( '_wp_site_draft' => $this->id ),
					)
				)
			);

			$decisions[ $part_id ]['note'] = $note;
			$change                        = $this->get_changes()[ $post_id ];
			if ( 'post_content' === $part['name'] && '' !== $part['to'] ) {
				$content = $change['fields']['post_content']['to'];
				$place   = -1;
				// The same block can be new in several places.
				foreach ( wp_list_filter( $parts, array( 'to' => $part['to'] ) ) as $same ) {
					$place = strpos( $content, $part['to'], $place + 1 );
					if ( false === $place || $same['id'] === $part_id ) {
						break;
					}
				}
				if ( false !== $place ) {
					$change['fields']['post_content']['to'] = substr_replace( $content, WP_Block_Merge::add_note( $part['to'], $note ), $place, strlen( $part['to'] ) );
					$this->save_change( $post_id, $change );
				}
			}
		}
		$this->save_decisions( $post_id, $decisions );
		return true;
	}

	/**
	 * Stores all decisions about a change.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int                  $post_id   Post ID.
	 * @param array<string, array> $decisions The `state` and `note`, by the ID of the part.
	 */
	private function save_decisions( int $post_id, array $decisions ): void {
		global $wpdb;
		$wpdb->update(
			$wpdb->posts,
			array( 'post_content_filtered' => $decisions ? wp_json_encode( $decisions ) : '' ),
			array(
				'post_parent' => $this->id,
				'post_name'   => "change-$post_id",
				'post_type'   => self::CHANGE_TYPE,
			)
		);
	}

	/**
	 * Publishes the parts that are accepted. The others stay in this site draft.
	 *
	 * The accepted parts are a site draft of their own, so they can be undone. This one notices that they are live now,
	 * like with any other change of the live site.
	 *
	 * @since 7.3.0
	 *
	 * @return self|WP_Error The site draft that is published. It is this one, if everything is accepted.
	 */
	public function publish_accepted() {
		$accepted = array();
		$waiting  = array();
		$is_all   = true;
		foreach ( $this->get_changes() as $post_id => $change ) {
			$parts = $this->get_parts( $post_id );
			$ids   = array_column( wp_list_filter( $parts, array( 'state' => 'accepted' ) ), 'id' );
			if ( count( $ids ) === count( $parts ) ) {
				$accepted[ $post_id ] = $change;
				continue;
			}
			$is_all              = false;
			$waiting[ $post_id ] = array_values( array_filter( $parts, static fn( array $part ): bool => 'accepted' !== ( $part['state'] ?? '' ) ) );
			$picked              = array();
			foreach ( $parts as $part ) {
				if ( ! in_array( $part['id'], $ids, true ) || 'post_content' === $part['name'] ) {
					continue;
				}
				foreach ( array( $part['name'], "$part[name]_gmt" ) as $name ) {
					if ( isset( $change[ $part['group'] ][ $name ] ) ) {
						$picked[ $part['group'] ][ $name ] = $change[ $part['group'] ][ $name ];
					}
				}
			}
			$content = $change['fields']['post_content'] ?? null;
			$new     = $content ? WP_Block_Merge::pick( $content['from'], $content['to'], $ids ) : null;
			if ( $content && $new !== $content['from'] ) {
				$picked['fields']['post_content'] = array(
					'from' => $content['from'],
					'to'   => $new,
				);
			}
			if ( $picked ) {
				$accepted[ $post_id ] = $picked;
			}
		}
		if ( ! $accepted ) {
			return new WP_Error( 'site_draft_nothing_accepted', __( 'Nothing is accepted yet.' ), array( 'status' => 409 ) );
		}
		if ( $is_all ) {
			$result = $this->publish();
			return is_wp_error( $result ) ? $result : $this;
		}

		$draft = self::create( get_post( $this->id )->post_title );
		if ( is_wp_error( $draft ) ) {
			return $draft;
		}
		foreach ( $accepted as $post_id => $change ) {
			$draft->save_change( $post_id, $change );
		}
		$result = $draft->publish();
		if ( is_wp_error( $result ) ) {
			$draft->delete();
			return $result;
		}
		foreach ( $waiting as $post_id => $old_parts ) {
			$decisions = array();
			$new_parts = $this->get_parts( $post_id );
			if ( count( $new_parts ) !== count( $old_parts ) ) {
				// Something else changed at the same moment, so people decide again.
				$old_parts = array();
			}
			foreach ( $new_parts as $index => $part ) {
				// The same change several times has IDs by its order, which is different now.
				$old = $old_parts[ $index ] ?? null;
				if ( isset( $old['state'] ) ) {
					$decisions[ $part['id'] ] = array_intersect_key(
						$old,
						array(
							'state' => true,
							'note'  => true,
						)
					);
				}
			}
			$this->save_decisions( $post_id, $decisions );
		}
		return $draft;
	}

	/**
	 * Suggests the site draft to the people who can publish it.
	 *
	 * @since 7.3.0
	 *
	 * @return true|WP_Error Whether it worked.
	 */
	public function suggest() {
		if ( ! $this->get_changes() ) {
			return new WP_Error( 'site_draft_empty', __( 'There is nothing in this site draft yet.' ), array( 'status' => 400 ) );
		}
		return $this->set_open_status( 'pending' );
	}

	/**
	 * Gives a suggestion back to its author, with the reasons for what is rejected.
	 *
	 * @since 7.3.0
	 *
	 * @return true|WP_Error Whether it worked.
	 */
	public function send_back() {
		return $this->set_open_status( 'draft' );
	}

	/**
	 * Changes the status between those that are not published.
	 *
	 * @since 7.3.0
	 *
	 * @param string $status Post status.
	 * @return true|WP_Error Whether it worked.
	 */
	private function set_open_status( string $status ) {
		if ( ! in_array( get_post_status( $this->id ), self::OPEN, true ) ) {
			return new WP_Error( 'site_draft_not_open', __( 'This site draft is already published.' ), array( 'status' => 409 ) );
		}
		wp_clear_scheduled_hook( 'wp_publish_site_draft', array( $this->id ) );
		$result = wp_update_post(
			array(
				'ID'          => $this->id,
				'post_status' => $status,
			),
			true
		);
		return is_wp_error( $result ) ? $result : true;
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
