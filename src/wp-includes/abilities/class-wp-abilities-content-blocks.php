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
 * Core class used to register the abilities for the blocks of posts.
 *
 * Registers `core/content-blocks-query`, `core/content-blocks-get`, `core/content-blocks-update`, and
 * `core/content-blocks-undo`. With them, an agent can find and change a part of a long page without
 * reading and sending all of it. The post types are the ones of `core/content-update`.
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
	 * How many blocks a search returns by default.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const DEFAULT_PER_PAGE = 20;

	/**
	 * How many blocks a search can return.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_PER_PAGE = 100;

	/**
	 * How many posts a search looks into, so that it stays fast on large sites.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_POSTS = 100;

	/**
	 * How many lines in a row an update returns, if all of them are new or gone.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const MAX_DIFF_LINES = 10;

	/**
	 * For how many seconds the same request does nothing again.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private const REPEAT_TIME = 600;

	/**
	 * Meta key of revisions, for a sentence that says what changed.
	 *
	 * @since 7.3.0
	 * @var string
	 */
	public const SUMMARY_KEY = '_change_summary';

	/**
	 * Names of the locks that this request has.
	 *
	 * @since 7.3.0
	 * @var string[]
	 */
	private static $locks = array();

	/**
	 * How many problems of raw content an answer has.
	 *
	 * @since 7.3.0
	 */
	private const MAX_PROBLEMS = 20;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$post_types = self::get_post_types();
		if ( ! $post_types ) {
			return;
		}

		$where = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'type', 'id' ),
			'properties'           => array(
				'type' => array(
					'type' => 'string',
					'enum' => $post_types,
				),
				'id'   => array(
					'type'        => array( 'integer', 'string' ),
					'description' => __( 'Templates, template parts, and patterns from a file have a name, such as `footer`.' ),
				),
			),
		);
		$this->register_query( $post_types );
		$this->register_get( $where );
		$this->register_update( $where );
		$this->register_undo( $where );
	}

	/**
	 * Adds what changed to the revisions in the REST API, for the editor.
	 *
	 * @since 7.3.0
	 */
	public static function register_revision_summary(): void {
		foreach ( self::get_post_types() as $post_type ) {
			register_rest_field(
				"{$post_type}-revision",
				'summary',
				array(
					'get_callback' => static fn( array $revision ): string => (string) get_metadata( 'post', $revision['id'], self::SUMMARY_KEY, true ),
					'schema'       => array(
						'description' => __( 'What changed in this revision, if an ability made it.' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
						'readonly'    => true,
					),
				)
			);
		}
	}

	/**
	 * Registers the `core/content-blocks-query` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $post_types Post types.
	 */
	private function register_query( array $post_types ): void {
		wp_register_ability(
			'core/content-blocks-query',
			array(
				'label'               => __( 'Search the Blocks of Content Items' ),
				'description'         => __( 'Finds text in the titles and blocks of everything that you can edit: posts and pages, also drafts, synced patterns (`wp_block`), templates, template parts such as the footer, and menus (`wp_navigation`). Use this instead of reading whole pages. Returns the `ref` of each matching block for `core/content-blocks-get` and `core/content-blocks-update`. With a `type` and without `search`, lists all items of this type. With `only`, finds what somebody should repair.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where' ),
					'properties'           => array(
						'where'      => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'minProperties'        => 1,
							'properties'           => array(
								'search' => array(
									'type'        => 'string',
									'pattern'     => '\\S',
									'description' => __( 'Words that are all in the same block or title, in any order.' ),
								),
								'only'   => array(
									'type'        => 'string',
									'enum'        => array( 'problems', 'unfinished', 'no_alt_text', 'no_featured_image' ),
									'description' => __( '`problems` are blocks that the editor can not open or that do not fit the site, `unfinished` are buttons without a link, links to nothing, and a second main heading.' ),
								),
								'type'   => array(
									'type' => 'string',
									'enum' => $post_types,
								),
								'ids'    => array(
									'type'     => 'array',
									'minItems' => 1,
									'maxItems' => self::MAX_POSTS,
									'items'    => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								),
							),
						),
						'pagination' => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'per_page' => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => self::MAX_PER_PAGE,
									'default' => self::DEFAULT_PER_PAGE,
								),
								'after'    => array(
									'type'        => 'string',
									'pattern'     => '^\\d+:\\d+$',
									'description' => __( 'The `after` of the last page, to get the next one.' ),
								),
							),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'items' ),
					'properties'           => array(
						'items' => array(
							'type'        => 'array',
							'description' => __( 'The items with a matching title or block, the newest first. Without `blocks` if only the title matches.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'type', 'id' ),
								'properties'           => array(
									'type'   => array( 'type' => 'string' ),
									'id'     => array( 'type' => array( 'integer', 'string' ) ),
									'title'  => array( 'type' => 'string' ),
									'blocks' => array(
										'type'  => 'array',
										'items' => array(
											'type'       => 'object',
											'additionalProperties' => false,
											'required'   => array( 'ref', 'path', 'text' ),
											'properties' => array(
												'ref'      => array( 'type' => 'string' ),
												'path'     => array(
													'type' => 'string',
													'description' => __( 'The position and name of the block, and of the blocks around it.' ),
												),
												'text'     => array(
													'type' => 'string',
													'description' => __( 'The part of the text with the first match, or the file name of an image.' ),
												),
												'problems' => array(
													'type' => 'array',
													'items' => array( 'type' => 'string' ),
												),
											),
										),
									),
								),
							),
						),
						'hint'  => array(
							'type'        => 'string',
							'description' => __( 'What to do when nothing was found.' ),
						),
						'after' => array(
							'type'        => 'string',
							'description' => __( 'Only if there can be more results, even when `items` is empty. Send it as `pagination.after` to get them.' ),
						),
					),
				),
				'execute_callback'    => static fn( $input ): array => self::search( rest_sanitize_object( $input ) ),
				'permission_callback' => static fn( $input ): bool => array() !== self::get_searchable_types( rest_sanitize_object( $input ) ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
					'essential'   => true,
				),
			)
		);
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
				'description'         => __( 'Returns an outline of an item, which is much shorter than its raw content: the `ref`, name, start of the text, and problems of each block. Ask for some blocks with `refs` to get all of their attributes and inner blocks, in the format of `core/block-markup-create`.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where' ),
					'properties'           => array(
						'where' => $where,
						'refs'  => array(
							'type'     => 'array',
							'minItems' => 1,
							'items'    => array( 'type' => 'string' ),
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
					'essential'   => true,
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
				'description'         => __( 'Updates, inserts, moves, and removes single blocks of a post, page, synced pattern, template, template part, or menu, and saves it. Everything else stays exactly as it is. What belongs on every page or every post goes into a template or template part. The look of the whole site, such as the color of all headings, is not for this ability but for `core/styles-update`. A `ref` is only valid until its block changes. Send all changes to one item in one call: either all of them are saved, or none. Returns what is different, so there is no need to check it again. To use a pattern, insert the block `core/pattern` with its name as `slug`. To repair a block with `invalid_markup` or `outdated_markup`, first update it with empty `attributes`. If a text does not fit into it, the error names it.' ),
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
							'description' => __( 'All refs are the ones from before the first change.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'action' ),
								'properties'           => array(
									'action'     => array(
										'type'        => 'string',
										'enum'        => array( 'update', 'replace', 'insert', 'move', 'remove' ),
										'description' => __( '`update` needs `ref` and `attributes`, `replace` needs `find` and `replace`, `insert` needs `blocks`, `move` and `remove` need `ref`.' ),
									),
									'ref'        => array(
										'type' => 'string',
									),
									'attributes' => array(
										'type'        => 'object',
										'description' => __( 'Only the ones to change. Each one replaces the whole old value, also `style`. Null resets an attribute.' ),
									),
									'can_lose_content' => array(
										'type'        => 'boolean',
										'description' => __( 'For a repair: what the error named can go.' ),
									),
									'find'       => array(
										'type'        => 'string',
										'minLength'   => 1,
										'description' => __( 'An exact part of a text. Shorter and safer than `update` for a few words. Without `ref`, it is replaced in the whole item.' ),
									),
									'replace'    => array(
										'type' => 'string',
									),
									'count'      => array(
										'type'        => 'integer',
										'minimum'     => 1,
										'default'     => 1,
										'description' => __( 'How often `find` is there. Nothing changes if that is not right.' ),
									),
									'blocks'     => WP_Abilities_Block_Markup::get_blocks_schema(),
									'to'         => array(
										'type'        => 'string',
										'description' => __( 'The ref of the block that `position` is about. Without it, this is the whole content.' ),
									),
									'position'   => array(
										'type'        => 'string',
										'enum'        => array( 'before', 'after', 'start', 'end' ),
										'description' => __( '`before` or `after` the block in `to`, or at the `start` or `end` inside of it. The default is `end`.' ),
									),
								),
							),
						),
					),
				),
				'output_schema'       => self::get_change_schema(),
				'execute_callback'    => static function ( $input ) {
					$edits = json_decode( wp_json_encode( $input['edits'] ), true );
					$edit  = static function ( WP_Post $post ) use ( $edits ) {
						$content = WP_Block_Markup::edit( $post->post_content, $edits, $post->post_type );
						return is_wp_error( $content ) ? $content : array(
							'content' => $content,
							'summary' => ( new WP_Block_Markup_Editor( $post->post_content, $post->post_type ) )->summarize( $edits ),
						);
					};
					return self::run_alone( $input, static fn() => self::run_once( $input, static fn() => self::change( $input, $edit ) ) );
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
					'essential'   => true,
				),
			)
		);
	}

	/**
	 * Registers the `core/content-blocks-undo` ability.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $where Schema that selects a post.
	 */
	private function register_undo( array $where ): void {
		wp_register_ability(
			'core/content-blocks-undo',
			array(
				'label'               => __( 'Undo a Change to the Blocks of a Content Item' ),
				'description'         => __( 'Takes a change by `core/content-blocks-update` back. This fails if the content changed again after it: undo the later changes first.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'where', 'revision' ),
					'properties'           => array(
						'where'    => $where,
						'revision' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'The `revision` that the change returned.' ),
						),
					),
				),
				'output_schema'       => self::get_change_schema(),
				'execute_callback'    => static function ( $input ) {
					$undo = static fn( WP_Post $post ) => self::get_undo( $post, (int) $input['revision'] );
					return self::run_alone( $input, static fn() => self::change( $input, $undo ) );
				},
				'permission_callback' => array( self::class, 'check_permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Returns the output schema of the abilities that change blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, mixed> JSON Schema.
	 */
	private static function get_change_schema(): array {
		$schema                = self::get_output_schema( __( 'All blocks at the top level, in their new order. Only the ones that are new or changed have their text, problems, and inner blocks. The others still have the same refs.' ) );
		$schema['properties'] += array(
			'uses'     => array(
				'type'        => 'string',
				'description' => __( 'Where the change shows up, for everything that is not a post or page.' ),
			),
			'repeated' => self::get_repeated_schema(),
			'diff'     => array(
				'type'        => 'string',
				'description' => __( 'The lines of the saved content that are gone, with a `-`, and the new ones, with a `+`. All other lines are the same as before. For many lines in a row, only the first ones, and how many more there are.' ),
			),
			'revision' => array(
				'type'        => 'integer',
				'description' => __( 'The change, for `core/content-blocks-undo`. Left out if nothing changed, or if the site does not keep revisions.' ),
			),
		);
		return $schema;
	}

	/**
	 * Returns the schema of what `run_once()` adds.
	 *
	 * @since 7.3.0
	 *
	 * @return array<string, string> JSON Schema.
	 */
	public static function get_repeated_schema(): array {
		return array(
			'type'        => 'string',
			'description' => __( 'Only if the same request came a moment ago, and nothing was changed again.' ),
		);
	}

	/**
	 * Returns the output schema of all abilities that return blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param string $description Description of the blocks.
	 * @return array<string, mixed> JSON Schema.
	 */
	public static function get_output_schema( string $description ): array {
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
							'ref'          => array( 'type' => 'string' ),
							'name'         => array(
								'type'        => 'string',
								'description' => __( 'The block name. Left out for HTML that is not inside of a block.' ),
							),
							'label'        => array(
								'type'        => 'string',
								'description' => __( 'The name that someone gave the block, or the name of its pattern.' ),
							),
							'text'         => array(
								'type'        => 'string',
								'description' => __( 'The start of the text in the block, without its inner blocks. Not for blocks with `attributes`.' ),
							),
							'from_pattern' => array(
								'type'        => 'object',
								'description' => __( 'Texts of a synced pattern that the instance did not replace, by the name of the content or slot. Visitors see them, and they are often only samples.' ),
							),
							'attributes'   => array(
								'type'        => 'object',
								'description' => __( 'The attributes that do not have their default value. Left out for blocks with `outdated_markup`, which need an update with empty `attributes` first.' ),
							),
							'problems'     => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'string' ),
								'description' => __( 'What is wrong with the block, like in `core/block-markup-validate`.' ),
							),
							'innerBlocks'  => array(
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
	 * @return bool Whether the user can edit it. Also true if there is no such post, for someone who can edit posts.
	 */
	public static function check_permission( $input ) {
		$post = self::get_post( rest_sanitize_object( $input ) );
		if ( $post ) {
			return WP_Abilities_Design_Content::can_edit( $post );
		}
		// Only people who can edit posts can find out which ones exist. The ability then says that there is none. An error
		// from here would only say that the permission is missing, and an agent would look for a mistake in the wrong place.
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Returns the post that the input selects, with the footnotes in its text. `save()` takes them out again.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return WP_Post|null Post, or null if there is none of this type.
	 */
	public static function get_post( array $input ): ?WP_Post {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array();
		if ( in_array( $where['type'] ?? null, WP_Abilities_Design_Content::TYPES, true ) ) {
			return WP_Abilities_Design_Content::find( $where['type'], $where['id'] ?? 0 );
		}
		$post = get_post( WP_Abilities_Utils::parse_filter_int( $where['id'] ?? null, 1 ) ?? 0 );
		return $post && ( $where['type'] ?? null ) === $post->post_type && ! empty( get_post_type_object( $post->post_type )->show_in_abilities ) ? WP_Block_Footnotes::join_post( $post ) : null;
	}

	/**
	 * Returns the error for a post that does not exist.
	 *
	 * @since 7.3.0
	 *
	 * @return WP_Error Error. Like the one of `core/content-update`, it does not say if there is an item of another type.
	 */
	private static function get_not_found_error(): WP_Error {
		return new WP_Error( 'content_not_found', __( 'The requested content was not found. Check `type` and `id`: the ID has to be the one of an item of this type.' ), array( 'status' => 404 ) );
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
			$is_conflict = array_intersect( array( 'unknown_ref', 'content_in_use', 'content_changed' ), $error->get_error_codes() );
			$error->add_data( array( 'status' => $is_conflict ? 409 : 400 ) );
		}
		return $error;
	}

	/**
	 * Adds to the answer of an ability what is wrong with raw content that it saved.
	 *
	 * Only what is new, because an agent should not repair what it did not do.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed>|WP_Error $result Output of the ability, or an error.
	 * @param string                        $before Content before the change.
	 * @return array<string, mixed>|WP_Error The output with `problems`, if there are any.
	 */
	public static function add_problems( $result, string $before ) {
		$post = is_wp_error( $result ) ? null : get_post( $result['id'] );
		// A post without any block is for the classic editor.
		if ( ! $post || ! has_blocks( $post->post_content ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $result;
		}
		$known    = array_count_values( array_column( WP_Block_Markup::validate( $before, $post->post_type ), 'message' ) );
		$problems = array();
		foreach ( WP_Block_Markup::validate( $post->post_content, $post->post_type ) as $problem ) {
			// Nobody can do anything about these, or the editor does it.
			if ( in_array( $problem['code'], array( 'not_checked', 'outdated_markup' ), true ) ) {
				continue;
			}
			if ( empty( $known[ $problem['message'] ] ) ) {
				$problems[] = array_intersect_key( $problem, array_flip( array( 'path', 'code', 'message' ) ) );
			} else {
				--$known[ $problem['message'] ];
			}
		}
		return $problems ? $result + array( 'problems' => array_slice( $problems, 0, self::MAX_PROBLEMS ) ) : $result;
	}

	/**
	 * Returns the post types that have blocks.
	 *
	 * @since 7.3.0
	 *
	 * @return string[] Names.
	 */
	public static function get_post_types(): array {
		$types = array_filter( get_post_types( array( 'show_in_abilities' => true ) ), static fn( $type ) => 'attachment' !== $type && post_type_supports( $type, 'editor' ) );
		// Only the abilities for blocks know that these can be a file.
		return array_values( array_unique( array_merge( $types, array_filter( WP_Abilities_Design_Content::TYPES, 'post_type_exists' ) ) ) );
	}

	/**
	 * Returns the post types to search in.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return string[] Names of the types where the current user can edit posts.
	 */
	private static function get_searchable_types( array $input ): array {
		$where = WP_Abilities_Utils::get_input_object( $input, 'where' ) ?? array();
		$types = isset( $where['type'] ) ? array_intersect( self::get_post_types(), array( $where['type'] ) ) : self::get_post_types();
		return array_filter( $types, static fn( $type ) => current_user_can( get_post_type_object( $type )->cap->edit_posts ) );
	}

	/**
	 * Searches for blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed> Output of the ability.
	 */
	private static function search( array $input ): array {
		$where      = WP_Abilities_Utils::get_input_object( $input, 'where' );
		$pagination = WP_Abilities_Utils::get_input_object( $input, 'pagination' ) ?? array();
		$search     = $where['search'] ?? '';
		$only       = $where['only'] ?? '';
		$types      = self::get_searchable_types( $input );
		if ( 'no_featured_image' === $only ) {
			$types = array_filter( $types, static fn( string $type ): bool => post_type_supports( $type, 'thumbnail' ) );
		} elseif ( in_array( $only, array( 'no_alt_text', 'unfinished' ), true ) ) {
			// Patterns have empty images and buttons on purpose, so that people fill them.
			$types = array_diff( $types, array( 'wp_block' ) );
		}
		$per_page = (int) ( $pagination['per_page'] ?? self::DEFAULT_PER_PAGE );
		// The ID of the post to continue with, and how many of its blocks were already returned.
		list( $last_id, $skip ) = array_map( 'intval', explode( ':', $pagination['after'] ?? '0:0' ) );

		$query  = new WP_Query();
		$filter = static function ( string $where, WP_Query $current ) use ( $query, $search, $last_id ): string {
			return $current === $query ? $where . self::get_search_sql( $search, $last_id ) : $where;
		};
		add_filter( 'posts_where', $filter, 10, 2 );
		$posts = ! WP_Abilities_Design_Content::without_templates( $types ) ? array() : $query->query(
			array(
				'post_type'              => WP_Abilities_Design_Content::without_templates( $types ),
				// Not the trash.
				'post_status'            => 'any',
				'post__in'               => $where['ids'] ?? array(),
				'posts_per_page'         => self::MAX_POSTS + 1,
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => 'no_featured_image' === $only ? array(
					array(
						'key'     => '_thumbnail_id',
						'compare' => 'NOT EXISTS',
					),
				) : array(),
			)
		);
		remove_filter( 'posts_where', $filter );

		// Returns the blocks to show for a post, or null if it does not match.
		$find = static function ( WP_Post $post ) use ( $search, $only ): ?array {
			$found = WP_Block_Markup::search( $post->post_content, $search );
			if ( ! $found && '' !== $search && null === WP_Block_Markup_Editor::find_words( $post->post_title, $search ) ) {
				return null;
			}
			if ( ! in_array( $only, array( 'problems', 'unfinished', 'no_alt_text' ), true ) ) {
				return $found;
			}
			$found = ( new WP_Block_Markup_Editor( $post->post_content, $post->post_type ) )->check_blocks( $only );
			return $found ? $found : null;
		};

		$items = array();
		if ( ! $last_id && empty( $where['ids'] ) ) {
			// There are only a few dozen of these, and many are not in the database. So the first page has all of them.
			foreach ( WP_Abilities_Design_Content::get_all( $types ) as $post ) {
				// What is wrong in a file of the theme is not up to the site.
				$found = WP_Abilities_Design_Content::can_edit( $post ) && ( $post->ID || ! $only ) ? $find( $post ) : null;
				if ( null !== $found ) {
					$items[] = self::get_result( $post, $found );
				}
			}
		}
		foreach ( $posts as $index => $post ) {
			if ( self::MAX_POSTS === $index ) {
				return array(
					'items' => $items,
					'after' => "{$post->ID}:0",
				);
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$offset = $post->ID === $last_id ? $skip : 0;
			$found  = $find( WP_Block_Footnotes::join_post( $post ) );
			if ( null === $found || ( $offset && count( $found ) <= $offset ) ) {
				continue;
			}
			$found = array_slice( $found, $offset );
			if ( $per_page < 1 ) {
				return array(
					'items' => $items,
					'after' => "{$post->ID}:{$offset}",
				);
			}
			$items[] = self::get_result( $post, array_slice( $found, 0, $per_page ) );
			if ( count( $found ) > $per_page ) {
				return array(
					'items' => $items,
					'after' => $post->ID . ':' . ( $offset + $per_page ),
				);
			}
			$per_page -= max( 1, count( $found ) );
		}
		if ( $items ) {
			return array( 'items' => $items );
		}
		return array(
			'items' => array(),
			'hint'  => $only ? __( 'There is nothing like that.' ) : __( 'No block and no title has all of these words. Try fewer or other words. Without `search`, a `type` lists all of its items.' ),
		);
	}

	/**
	 * Returns an item of the search.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post   Post.
	 * @param array[] $blocks Blocks with a match.
	 * @return array<string, mixed> Item.
	 */
	private static function get_result( WP_Post $post, array $blocks ): array {
		return array_filter(
			array(
				'type'   => $post->post_type,
				'id'     => WP_Abilities_Design_Content::get_id( $post ),
				'title'  => $post->post_title,
				'blocks' => $blocks,
			)
		);
	}

	/**
	 * Returns the SQL that leaves out most posts without a match.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param string $search  Words to look for.
	 * @param int    $last_id Highest ID to return, or 0 for all.
	 * @return string SQL for the end of a WHERE clause.
	 */
	private static function get_search_sql( string $search, int $last_id ): string {
		global $wpdb;

		// Other characters can be escaped in the content.
		preg_match_all( '/[\p{L}\p{N}]+/u', $search, $matches );
		// The text of a synced pattern is its title, which is not in the content.
		$sql = " AND ( {$wpdb->posts}.post_content LIKE '%<!-- wp:block %'";
		// Footnotes are part of the text, but they are not in the content either. Most sites have only a few.
		$sql .= " OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} notes WHERE notes.post_id = {$wpdb->posts}.ID AND notes.meta_key = 'footnotes' AND notes.meta_value LIKE '[{%' )";
		foreach ( array( 'post_title', 'post_content' ) as $column ) {
			$conditions = array( '1=1' );
			foreach ( $matches[0] as $word ) {
				$conditions[] = $wpdb->prepare( '%i.%i LIKE %s', $wpdb->posts, $column, '%' . $wpdb->esc_like( $word ) . '%' );
			}
			$sql .= ' OR ( ' . implode( ' AND ', $conditions ) . ' )';
		}
		$sql .= ' )';
		return $last_id ? $sql . $wpdb->prepare( " AND {$wpdb->posts}.ID <= %d", $last_id ) : $sql;
	}

	/**
	 * Says how to change blocks, when someone sends them to `core/content-update`.
	 *
	 * @since 7.3.0
	 *
	 * @param true|WP_Error $is_valid Whether the input is valid.
	 * @param mixed         $input    Input of the ability.
	 * @param string        $name     Name of the ability.
	 * @return true|WP_Error Whether the input is valid.
	 */
	public static function explain_blocks_in_update( $is_valid, $input, string $name ) {
		if ( 'core/content-update' !== $name || ! is_wp_error( $is_valid ) || ! isset( rest_sanitize_object( $input )['data'] ) ) {
			return $is_valid;
		}
		return isset( rest_sanitize_object( rest_sanitize_object( $input )['data'] )['blocks'] )
			? new WP_Error( $is_valid->get_error_code(), __( 'This ability does not take `blocks`. Use `core/content-blocks-update` to change, add, or remove blocks of an existing item.' ) )
			: $is_valid;
	}

	/**
	 * Runs a change to a post while no other ability changes the same post.
	 *
	 * Each save writes all fields of the post, also the ones that did not change. So without this, two
	 * changes at the same time could remove each other, even if one is only about the title.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $input  Input of the ability, with the ID of the post in `where`.
	 * @param callable $change Loads the post, changes it, and returns the output of the ability.
	 * @return mixed Output of the ability, or an error if the other change takes too long.
	 */
	public static function run_alone( $input, callable $change ) {
		$id      = $input['where']['id'] ?? 0;
		$post_id = WP_Abilities_Utils::parse_filter_int( $id, 1 ) ?? 0;
		// Templates and patterns from files can have a name instead of an ID.
		$lock = 'content_blocks_' . ( $post_id ? $post_id : crc32( is_string( $id ) ? $id : '' ) ) % self::LOCKS . '.lock';
		if ( in_array( $lock, self::$locks, true ) ) {
			// A plugin changes a post while this request saves one. It would wait for itself.
			return $change();
		}
		$start = microtime( true );
		while ( ! ( $time = self::lock( $lock ) ) ) {
			if ( microtime( true ) - $start > self::MAX_WAIT ) {
				return self::add_status( new WP_Error( 'content_in_use', __( 'Another change to this item is not finished yet. Nothing was changed. Try again.' ) ) );
			}
			usleep( 50000 );
		}
		self::$locks[] = $lock;
		try {
			// The permission check already loaded the post, before the other change.
			if ( $post_id ) {
				clean_post_cache( $post_id );
			}
			return $change();
		} finally {
			self::$locks = array_diff( self::$locks, array( $lock ) );
			self::unlock( $lock, $time );
		}
	}

	/**
	 * Runs a change only once, when a client sends the same request again.
	 *
	 * Clients do that on their own when an answer takes too long. Without this, new blocks and items would be there twice.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed    $input  Input of the ability, which selects a post, or creates one.
	 * @param callable $change Changes the post, and returns the output of the ability.
	 * @return mixed Output of the ability, or an error.
	 */
	public static function run_once( $input, callable $change ) {
		$key       = 'content_blocks_' . md5( wp_json_encode( array( get_current_user_id(), $input ) ) );
		$last      = get_transient( $key );
		$get_state = static function ( array $output ) use ( $input ): string {
			$post = isset( $input['where'] ) ? self::get_post( $input ) : get_post( $output['id'] ?? 0 );
			return $post && ( ! $post->ID || current_user_can( 'edit_post', $post->ID ) ) ? md5( "{$post->post_status} {$post->post_title} {$post->post_content}" ) : '';
		};
		// Any other change in the meantime means that someone wants it again.
		if ( is_array( $last ) && $last['state'] === $get_state( $last['output'] ) ) {
			return $last['output'] + array( 'repeated' => __( 'This is the answer to the same request from a moment ago. Nothing was changed again. To do something twice, send it twice in one request.' ) );
		}

		$output = $change();
		$state  = is_array( $output ) && ( isset( $output['revision'] ) || ! isset( $input['where'] ) ) ? $get_state( $output ) : '';
		if ( $state ) {
			set_transient( $key, compact( 'state', 'output' ), self::REPEAT_TIME );
		}
		return $output;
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
	 * Changes the content of a post.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input      Input of the ability.
	 * @param callable             $get_change Gets the post, and returns the new `content` and a `summary` of the
	 *                                         change, or an error. With `is_file`, the content is the one of the file again.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error if nothing was saved.
	 */
	private static function change( array $input, callable $get_change ) {
		$post   = self::get_post( $input );
		$before = $post ? $post->post_content : '';
		$change = $post ? $get_change( $post ) : self::get_not_found_error();
		if ( is_wp_error( $change ) ) {
			return self::add_status( $change );
		}

		// This took a moment, and people who save in the editor do not wait.
		if ( $post->ID ) {
			clean_post_cache( $post->ID );
		}
		$post = self::get_post( $input );
		if ( ! $post || $post->post_content !== $before ) {
			return self::add_status( new WP_Error( 'content_in_use', __( 'Someone saved this item at the same time. Nothing was changed. Try again.' ) ) );
		}
		$editor = self::get_editor( $post );
		if ( null !== $editor ) {
			/* translators: %s: Name of a user. */
			return self::add_status( new WP_Error( 'content_in_use', sprintf( __( '%s has this item open in the editor, and would overwrite the change with the next save. Nothing was changed. Try again after they close it.' ), $editor ) ) );
		}
		$revision = $change['content'] === $before ? 0 : self::save( $post, $change['content'], $change['summary'] );
		if ( is_wp_error( $revision ) ) {
			return self::add_status( $revision );
		}
		if ( ! empty( $change['is_file'] ) ) {
			// The file counts again, also when an update of the theme changes it.
			wp_trash_post( $post->ID );
			$revision = 0;
		}
		if ( $change['content'] !== $before ) {
			self::report_change(
				'update',
				$post,
				$revision ? array(
					'revision' => $revision,
					'undo'     => array(
						'ability' => 'core/content-blocks-undo',
						'input'   => array(
							'where'    => $input['where'],
							'revision' => $revision,
						),
					),
				) : array()
			);
		}

		WP_Block_Markup::load();
		$refs   = ( new WP_Block_Markup_Editor( $before, $post->post_type ) )->get_refs();
		$keys   = array_flip( array( 'ref', 'name', 'label' ) );
		$post   = self::get_post( $input );
		$after  = $post->post_content; // Filters can change it.
		$output = array(
			'blocks' => array_map(
				static fn( array $block ): array => in_array( $block['ref'], $refs, true ) ? array_intersect_key( $block, $keys ) : $block,
				WP_Block_Markup::read( $after, null, $post->post_type )
			),
			'diff'   => self::get_diff( $before, $after ),
		);
		if ( in_array( $post->post_type, WP_Abilities_Design_Content::TYPES, true ) ) {
			$uses = wp_get_uses( $post->post_type, WP_Abilities_Design_Content::get_id( $post ) );

			$output['uses'] = is_wp_error( $uses ) ? '' : $uses['message'];
		}
		return $revision ? $output + array( 'revision' => $revision ) : $output;
	}

	/**
	 * Says that an ability has changed a post.
	 *
	 * @since 7.3.0
	 *
	 * @param string               $action 'create', 'update', 'trash' or 'delete'.
	 * @param WP_Post              $post   The post.
	 * @param array<string, mixed> $more   Optional. The `revision`, and how to `undo` it.
	 */
	public static function report_change( string $action, WP_Post $post, array $more = array() ): void {
		$change = array(
			'action' => $action,
			'object' => array(
				'type'  => $post->post_type,
				'id'    => $post->ID,
				'title' => $post->post_title,
			),
		) + $more;

		/**
		 * Fires when an ability has changed something on the site. Whoever runs an agent can list its changes with this.
		 *
		 * An ability of a plugin should do this action, too, right after the change.
		 *
		 * @since 7.3.0
		 *
		 * @param array $change {
		 *     The change.
		 *
		 *     @type string $action   'create', 'update', 'trash' or 'delete'.
		 *     @type array  $object   What it is about, with `type`, `id` and `title`.
		 *     @type int    $revision Optional. ID of the revision.
		 *     @type array  $undo     Optional. The `ability` that takes it back, and its `input`.
		 * }
		 */
		do_action( 'wp_ability_changed', $change );
	}

	/**
	 * Finds HTML that WordPress would remove from a field when the current user saves it.
	 *
	 * Only the filters of core count, because a plugin can change every text on purpose.
	 *
	 * @since 7.3.0
	 *
	 * @param string $field Name of the field, such as `post_content`.
	 * @param string $value Its value, without slashes.
	 * @return string[] Names of what would be gone, such as `<iframe>`.
	 */
	private static function get_removed_html( string $field, string $value ): array {
		$hook  = substr( $field, strlen( 'post_' ) ) . '_save_pre';
		$after = wp_slash( $value );
		foreach ( array( 'wp_strip_custom_css_from_blocks', 'wp_filter_global_styles_post', 'wp_filter_post_kses', 'wp_filter_kses' ) as $filter ) {
			if ( false !== has_filter( $hook, $filter ) ) {
				$after = $filter( $after );
			}
		}
		return WP_Removed_Html::find( $value, wp_unslash( $after ) ) ?? array( __( 'markup that WordPress can not compare' ) );
	}

	/**
	 * Refuses a change when WordPress would remove HTML from the item.
	 *
	 * WordPress filters all fields of a post with each save. So when an administrator of the network has put a map into a
	 * page, a new title by an administrator of the site would remove it without a word.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, string> $fields What is going to be saved, without slashes.
	 * @param WP_Post|null          $post   Optional. With a post, only what it has already counts.
	 * @return WP_Error|null Error, or null when nothing would be gone.
	 */
	public static function check_html( array $fields, ?WP_Post $post = null ): ?WP_Error {
		if ( _wp_is_proposing() ) {
			// Nothing is saved, and a proposal keeps what the post has already. It checks the rest itself.
			return null;
		}
		$guard = WP_Access_Token_Guard::get_current();
		if ( $guard && $guard->is_html_filtered_because_of_scope() ) {
			// It keeps what does not change, refuses the rest, and says which scope is missing.
			return null;
		}
		$removed = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
			$names = self::get_removed_html( $field, $fields[ $field ] ?? $post->$field ?? '' );
			if ( $names && $post && isset( $fields[ $field ] ) ) {
				$names = array_intersect( $names, self::get_removed_html( $field, $post->$field ) );
			}
			array_push( $removed, ...$names );
		}
		if ( ! $removed ) {
			return null;
		}
		return new WP_Error(
			'html_not_allowed',
			sprintf(
				/* translators: %s: A list of HTML, such as "<iframe>, onclick (<button>)". */
				__( 'Nothing was saved, because this user is not allowed to save this HTML, and WordPress would remove it: %s. If it is part of your change, leave it out. If it was there before, only someone who can save all HTML can change this item: an administrator, or in a network a super admin.' ),
				implode( ', ', array_slice( array_unique( $removed ), 0, 5 ) )
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * Saves new content, with a revision that says what changed.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content New content, with the footnotes in its text.
	 * @param string  $summary What changed.
	 * @return int|WP_Error ID of the revision, 0 if there are no revisions, or an error if nothing was saved.
	 */
	public static function save( WP_Post $post, string $content, string $summary ) {
		$parts = WP_Block_Footnotes::split( $content, WP_Block_Footnotes::get_notes( $post->ID ), $post->post_type );
		if ( is_wp_error( $parts ) ) {
			return $parts;
		}
		$error = self::check_html(
			array(
				'post_title'   => $post->post_title,
				'post_content' => $parts['content'],
				'post_excerpt' => $post->post_excerpt,
			)
		);
		if ( $error ) {
			return $error;
		}
		$is_new = ! $post->ID;
		if ( $is_new ) {
			// Until now, it was only a file. This makes it the first revision, so that the change can be undone.
			$post = WP_Abilities_Design_Content::create( $post );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
		}
		$revision_id     = 0;
		$set_revision_id = static function ( $id, $post_id ) use ( $post, &$revision_id ): void {
			if ( (int) $post_id === $post->ID ) {
				$revision_id = (int) $id;
			}
		};
		// By default, a change of spaces in a code block is not worth a revision.
		$has_changed = static fn( $has_changed, $latest, $current ): bool => $has_changed || $latest->post_content !== $current->post_content;
		add_action( '_wp_put_post_revision', $set_revision_id, 10, 2 );
		add_filter( 'wp_save_post_revision_post_has_changed', $has_changed, PHP_INT_MAX, 3 );

		// The revision of a change has the content after it. This is the one before, if there is none yet.
		wp_save_post_revision( $post->ID );
		$revision_id = 0;

		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $parts['content'],
				) + ( $parts['notes'] || WP_Block_Footnotes::get_notes( $post->ID ) ? array(
					'meta_input' => array( WP_Block_Footnotes::META_KEY => WP_Block_Footnotes::encode( $parts['notes'] ) ),
				) : array() )
			),
			true
		);

		remove_action( '_wp_put_post_revision', $set_revision_id );
		remove_filter( 'wp_save_post_revision_post_has_changed', $has_changed, PHP_INT_MAX );
		if ( is_wp_error( $result ) ) {
			if ( $is_new ) {
				wp_delete_post( $post->ID, true );
			}
			return $result;
		}
		if ( $revision_id ) {
			// Not `update_post_meta()`, which would add it to the post.
			update_metadata( 'post', $revision_id, self::SUMMARY_KEY, wp_slash( $summary ) );
		}
		return $revision_id;
	}

	/**
	 * Returns the content from before a change.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Post $post        Post.
	 * @param int     $revision_id Revision that the change made.
	 * @return array<string, string|bool>|WP_Error The change for `change()`, or an error if the change cannot be undone.
	 */
	public static function get_undo( WP_Post $post, int $revision_id ) {
		// The newest one first.
		$revisions = array_filter( wp_get_post_revisions( $post->ID, array( 'orderby' => 'ID' ) ), static fn( $revision ) => $revision->ID <= $revision_id && ! wp_is_post_autosave( $revision ) );
		$summary   = isset( $revisions[ $revision_id ] ) ? get_metadata( 'post', $revision_id, self::SUMMARY_KEY, true ) : '';
		if ( ! $summary || count( $revisions ) < 2 ) {
			return new WP_Error( 'revision_not_found', __( 'There is no such change to this item, or its revisions were deleted. Only changes by `core/content-blocks-update` and `core/content-blocks-undo` can be undone.' ), array( 'status' => 404 ) );
		}
		list( $revision, $previous ) = array_map( array( WP_Block_Footnotes::class, 'join_post' ), array_values( $revisions ) );
		if ( $revision->post_content !== $post->post_content ) {
			return new WP_Error( 'content_changed', __( 'The content changed again after this change, and undoing it would remove that too. Nothing was changed. Undo the later changes first, or change single blocks with `core/content-blocks-update`.' ) );
		}
		return array(
			'content' => $previous->post_content,
			/* translators: %s: What the change was, for example "Removed Heading." */
			'summary' => sprintf( __( 'Undone: %s' ), $summary ),
			'is_file' => WP_Abilities_Design_Content::is_like_file( $post, $previous->post_content ),
		);
	}

	/**
	 * Returns the lines that are different.
	 *
	 * @since 7.3.0
	 *
	 * @param string $before Old content.
	 * @param string $after  New content.
	 * @return string Lines that start with `-` or `+`.
	 */
	private static function get_diff( string $before, string $after ): string {
		if ( ! class_exists( 'Text_Diff', false ) ) {
			require ABSPATH . WPINC . '/wp-diff.php';
		}

		$lines = array();
		$diff  = new Text_Diff( 'auto', array( explode( "\n", $before ), explode( "\n", $after ) ) );
		foreach ( $diff->getDiff() as $part ) {
			if ( ! $part instanceof Text_Diff_Op_copy ) {
				foreach ( array_filter(
					array(
						'-' => $part->orig,
						'+' => $part->final,
					)
				) as $sign => $changed ) {
					foreach ( array_slice( $changed, 0, self::MAX_DIFF_LINES ) as $line ) {
						$lines[] = $sign . $line;
					}
					$more = count( $changed ) - self::MAX_DIFF_LINES;
					if ( $more > 0 ) {
						/* translators: %s: Number of lines. */
						$lines[] = $sign . sprintf( _n( '… %s more line', '… %s more lines', $more ), number_format_i18n( $more ) );
					}
				}
			}
		}
		return implode( "\n", $lines );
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
	public static function get_editor( WP_Post $post ): ?string {
		list( $time, $user_id ) = array_map( 'intval', explode( ':', (string) get_post_meta( $post->ID, '_edit_lock', true ) ) ) + array( 0, 0 );
		/** This filter is documented in wp-admin/includes/ajax-actions.php */
		$seconds_left = $time + (int) apply_filters( 'wp_check_post_lock_window', 150 ) - time();
		// An editor that closes leaves a lock of five seconds, for a reload. The same person does something else now.
		if ( $seconds_left <= ( get_current_user_id() === $user_id ? 5 : 0 ) ) {
			return null;
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'Someone' );
	}
}
