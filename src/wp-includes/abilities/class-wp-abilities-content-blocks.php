<?php
/**
 * Abilities API: WP_Abilities_Content_Blocks class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Core class used to register the abilities for the blocks of one post.
 *
 * Registers `core/content-blocks-get` and `core/content-blocks-update`. With them, an agent can
 * change a part of a long page without reading and sending all of it. The post types are the ones
 * of `core/content-update`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Content_Blocks {

	/**
	 * How many seconds a change waits for another one to the same post.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_WAIT = 5;

	/**
	 * How many locks there are for all posts together. Two posts with the same lock only wait for each other.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const LOCKS = 64;

	/**
	 * Names of the locks that this request has.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private static $locks = array();

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$post_types = array_values( array_filter( get_post_types( array( 'show_in_abilities' => true ) ), static fn( $type ) => 'attachment' !== $type && post_type_supports( $type, 'editor' ) ) );
		if ( ! $post_types ) {
			return;
		}

		$where = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'type', 'id' ),
			'description'          => __( 'Selects the content item, by its type and ID.' ),
			'properties'           => array(
				'type' => array(
					'type' => 'string',
					'enum' => $post_types,
				),
				'id'   => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
		$this->register_get( $where );
		$this->register_update( $where );
	}

	/**
	 * Registers the `core/content-blocks-get` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $where Schema that selects a post.
	 */
	private function register_get( array $where ): void {
		wp_register_ability(
			'core/content-blocks-get',
			array(
				'label'               => __( 'Get the Blocks of a Content Item' ),
				'description'         => __( 'Returns an outline of the blocks in a post or page: a `ref`, name, and the start of the text for each block. Request some of them with `refs` to get all of their attributes and inner blocks, in the format of `core/block-markup-create`. This is much shorter than the raw content, and also has the problems that `core/block-markup-validate` finds. Use the `ref` of a block to change it with `core/content-blocks-update`.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where' ),
					'properties'           => array(
						'where' => $where,
						'refs'  => array(
							'type'        => 'array',
							'minItems'    => 1,
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Only return these blocks, with all details.' ),
						),
					),
				),
				'output_schema'       => self::get_output_schema( __( 'The blocks, in their order.' ) ),
				'execute_callback'    => static function ( $input ) {
					$post   = self::get_post( $input );
					$blocks = $post ? WP_Block_Markup::read( $post->post_content, $input['refs'] ?? null, $post->post_type ) : self::get_not_found_error();
					return is_wp_error( $blocks ) ? self::add_status( $blocks ) : array( 'blocks' => $blocks );
				},
				'permission_callback' => array( self::class, 'check_permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Registers the `core/content-blocks-update` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $where Schema that selects a post.
	 */
	private function register_update( array $where ): void {
		wp_register_ability(
			'core/content-blocks-update',
			array(
				'label'               => __( 'Update the Blocks of a Content Item' ),
				'description'         => __( 'Changes, adds, moves, and removes single blocks in a post or page, and saves it. Everything else stays exactly as it is. Get the `ref` of the blocks from `core/content-blocks-get` first. Send all changes in one call: either all of them are saved, or none. A `ref` stops working when its block changes, so this fails if someone else changed the block in the meantime, or if the item is open in the editor. The blocks are checked like in `core/block-markup-validate`, and new problems are refused. Returns the blocks as they are now, so there is no need to read or check the content again. To build from a pattern, insert a block with the name `core/pattern` and the name of the pattern as its `slug` attribute: this adds a copy, or a reference if the pattern is synced. To repair a block with `invalid_markup` or `outdated_markup`, update it with empty `attributes`: like in the editor, its attributes win, and HTML that does not fit them is removed. Do this before other changes to an invalid block.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where', 'edits' ),
					'properties'           => array(
						'where' => $where,
						'edits' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'description' => __( 'The changes, in their order. All refs are the ones from before the first change.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'action' ),
								'properties'           => array(
									'action'     => array(
										'type'        => 'string',
										'enum'        => array( 'update', 'insert', 'move', 'remove' ),
										'description' => __( '`update` needs `ref` and `attributes`, `insert` needs `blocks`, `move` and `remove` need `ref`.' ),
									),
									'ref'        => array(
										'type'        => 'string',
										'description' => __( 'The block to update, move, or remove.' ),
									),
									'attributes' => array(
										'type'        => 'object',
										'description' => __( 'For `update`: the attributes to change. Each one replaces the whole old value, also `style`. Null resets an attribute. The others stay. Locks can only be changed in the editor.' ),
									),
									'blocks'     => WP_Abilities_Block_Markup::get_blocks_schema(),
									'to'         => array(
										'type'        => 'string',
										'description' => __( 'For `insert` and `move`: the ref of the block that `position` is about. Leave it out for the whole content.' ),
									),
									'position'   => array(
										'type'        => 'string',
										'enum'        => array( 'before', 'after', 'start', 'end' ),
										'description' => __( 'For `insert` and `move`: `before` or `after` the block in `to`, or at the `start` or `end` inside of it. The default is `end`.' ),
									),
								),
							),
						),
					),
				),
				'output_schema'       => self::get_output_schema( __( 'All blocks at the top level, in their new order. Only the ones that are new or changed have their text, problems, and inner blocks. The others still have the same refs.' ) ),
				'execute_callback'    => static function ( $input ) {
					$result = self::run_alone( $input, static fn() => self::update( $input ) );
					return is_wp_error( $result ) ? self::add_status( $result ) : array( 'blocks' => $result );
				},
				'permission_callback' => array( self::class, 'check_permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						// Blocks can be removed, but there is a revision. The REST API would need DELETE otherwise.
						'destructive' => false,
						'idempotent'  => false,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Returns the output schema of both abilities.
	 *
	 * @since 7.3.0
	 *
	 * @param string $description Description of the blocks.
	 * @return array<string, mixed> JSON Schema.
	 */
	private static function get_output_schema( string $description ): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'blocks' ),
			'properties'           => array(
				'blocks' => array(
					'type'        => 'array',
					'description' => $description,
					'items'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'ref' ),
						'properties'           => array(
							'ref'         => array( 'type' => 'string' ),
							'name'        => array(
								'type'        => 'string',
								'description' => __( 'The block name. Left out for HTML that is not inside of a block.' ),
							),
							'label'       => array(
								'type'        => 'string',
								'description' => __( 'The name that someone gave the block, or the name of its pattern.' ),
							),
							'text'        => array(
								'type'        => 'string',
								'description' => __( 'The start of the text in the block, without its inner blocks. Not for blocks with `attributes`.' ),
							),
							'attributes'  => array(
								'type'        => 'object',
								'description' => __( 'The attributes that do not have their default value. Left out for blocks with `outdated_markup`, which need an update with empty `attributes` first.' ),
							),
							'problems'    => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'string' ),
								'description' => __( 'What is wrong with the block, like in `core/block-markup-validate`.' ),
							),
							'innerBlocks' => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'object' ),
								'description' => __( 'The blocks inside of the block, in the same format.' ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Checks if the current user can edit the post.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $input Input of the ability.
	 * @return bool|WP_Error Whether the user can edit it, or an error if there is no such post.
	 */
	public static function check_permission( $input ) {
		$post = self::get_post( rest_sanitize_object( $input ) );
		if ( $post ) {
			return current_user_can( 'edit_post', $post->ID );
		}
		// Only people who can edit posts can find out which ones exist.
		return current_user_can( 'edit_posts' ) ? self::get_not_found_error() : false;
	}

	/**
	 * Returns the post that the input selects.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return WP_Post|null Post, or null if there is none of this type.
	 */
	private static function get_post( array $input ): ?WP_Post {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array();
		$post  = get_post( WP_Abilities_Utils::parse_filter_int( $where['id'] ?? null, 1 ) ?? 0 );
		return $post && ( $where['type'] ?? null ) === $post->post_type && ! empty( get_post_type_object( $post->post_type )->show_in_abilities ) ? $post : null;
	}

	/**
	 * Returns the error for a post that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error Error, the same as the one of `core/content-update`.
	 */
	private static function get_not_found_error(): WP_Error {
		return new WP_Error( 'content_not_found', __( 'The requested content was not found.' ), array( 'status' => 404 ) );
	}

	/**
	 * Adds the HTTP status to an error.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error The same error.
	 */
	private static function add_status( WP_Error $error ): WP_Error {
		if ( ! $error->get_error_data() ) {
			$is_conflict = array_intersect( array( 'unknown_ref', 'content_in_use' ), $error->get_error_codes() );
			$error->add_data( array( 'status' => $is_conflict ? 409 : 400 ) );
		}
		return $error;
	}

	/**
	 * Runs a change to a post while no other request changes the same post.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $input  Input of the ability, with the ID of the post in `where`.
	 * @param callable $change Loads the post, changes it, and returns the output.
	 * @return mixed Output of the change, or an error if the other change takes too long.
	 */
	private static function run_alone( $input, callable $change ) {
		$post_id = WP_Abilities_Utils::parse_filter_int( $input['where']['id'] ?? null, 1 ) ?? 0;
		$lock    = 'content_blocks_' . $post_id % self::LOCKS . '.lock';
		if ( in_array( $lock, self::$locks, true ) ) {
			// A plugin changes a post while this request saves one. It would wait for itself.
			return $change();
		}
		$start = microtime( true );
		while ( ! ( $time = self::lock( $lock ) ) ) {
			if ( microtime( true ) - $start > self::MAX_WAIT ) {
				return new WP_Error( 'content_in_use', __( 'Another change to this item is not finished yet. Nothing was changed. Try again.' ) );
			}
			usleep( 50000 );
		}
		self::$locks[] = $lock;
		try {
			// The permission check already loaded the post, before the other change.
			clean_post_cache( $post_id );
			return $change();
		} finally {
			self::$locks = array_diff( self::$locks, array( $lock ) );
			self::unlock( $lock, $time );
		}
	}

	/**
	 * Takes a lock, if no other request has it.
	 *
	 * This is not `WP_Upgrader::create_lock()`, because that one deletes the row to release the lock.
	 * When several requests wait, and insert the row again at the same time, MySQL stops all but one of
	 * them with a deadlock. So these rows are never deleted. There are only a few, for all posts together.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $name Name of the lock.
	 * @return int The time that is in the lock, or 0 if another request has it.
	 */
	private static function lock( string $name ): int {
		global $wpdb;
		$now = time();
		// A request that stopped with a fatal error does not release its lock.
		if ( $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = %d WHERE option_name = %s AND option_value < %d", $now, $name, $now - MINUTE_IN_SECONDS ) ) ) {
			return $now;
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM $wpdb->options WHERE option_name = %s", $name ) ) ) {
			return 0;
		}
		return $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )", $name, $now ) ) ? $now : 0;
	}

	/**
	 * Releases a lock.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $name Name of the lock.
	 * @param int    $time What `lock()` returned. If it took too long, another request has the lock now.
	 */
	private static function unlock( string $name, int $time ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_value = 0 WHERE option_name = %s AND option_value = %d", $name, $time ) );
	}

	/**
	 * Changes the blocks of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array[]|WP_Error The blocks at the top level, or an error if nothing was saved.
	 */
	private static function update( array $input ) {
		$post = self::get_post( $input );
		if ( ! $post ) {
			return self::get_not_found_error();
		}
		$editor = self::get_editor( $post );
		if ( null !== $editor ) {
			/* translators: %s: Name of a user. */
			return new WP_Error( 'content_in_use', sprintf( __( '%s has this item open in the editor, and would overwrite the change with the next save. Nothing was changed. Try again after they close it.' ), $editor ) );
		}
		$before  = $post->post_content;
		$content = WP_Block_Markup::edit( $before, json_decode( wp_json_encode( $input['edits'] ), true ), $post->post_type );
		if ( ! is_wp_error( $content ) && $content !== $before ) {
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post->ID,
						'post_content' => $content,
					)
				),
				true
			);
		}
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( is_wp_error( $result ?? null ) ) {
			return $result;
		}

		// Read it again, because filters can change the content.
		$refs = ( new WP_Block_Markup_Editor( $before, $post->post_type ) )->get_refs();
		$keys = array_flip( array( 'ref', 'name', 'label' ) );
		return array_map(
			static fn( array $block ): array => in_array( $block['ref'], $refs, true ) ? array_intersect_key( $block, $keys ) : $block,
			WP_Block_Markup::read( get_post( $post->ID )->post_content, null, $post->post_type )
		);
	}

	/**
	 * Returns who has a post open in the editor.
	 *
	 * The editor does not notice changes, and would remove them with the next save. This is not
	 * `wp_check_post_lock()`, because the current user can also have it open.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return string|null Name of the user, or null if it is not open.
	 */
	private static function get_editor( WP_Post $post ): ?string {
		list( $time, $user_id ) = array_map( 'intval', explode( ':', (string) get_post_meta( $post->ID, '_edit_lock', true ) ) ) + array( 0, 0 );
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		if ( $time <= time() - apply_filters( 'wp_check_post_lock_window', 150 ) ) {
			return null;
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'Someone' );
	}
}
