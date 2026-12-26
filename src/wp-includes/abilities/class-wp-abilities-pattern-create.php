<?php
/**
 * Abilities API: WP_Abilities_Pattern_Create class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the ability that turns blocks into a synced pattern, a component of the site.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Pattern_Create {

	/**
	 * Meta key of revisions, for the pattern that a change made.
	 *
	 * @since 7.3.0
	 */
	private const PATTERN_KEY = '_change_pattern';

	/**
	 * In how many posts to look for blocks that are the same.
	 *
	 * @since 7.3.0
	 */
	private const MAX_POSTS = 500;

	/**
	 * How many of them to return.
	 *
	 * @since 7.3.0
	 */
	private const MAX_SIMILAR = 20;

	/**
	 * Registers the ability.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$post_types = WP_Abilities_Content_Blocks::get_post_types();
		if ( ! post_type_exists( 'wp_block' ) || ! $post_types ) {
			return;
		}

		$ref   = array( 'type' => 'string' );
		$place = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'type', 'id', 'refs' ),
			'properties'           => array(
				'type' => array(
					'type' => 'string',
					'enum' => $post_types,
				),
				'id'   => array( 'type' => array( 'integer', 'string' ) ),
				'refs' => array(
					'type'        => 'array',
					'minItems'    => 1,
					'items'       => $ref,
					'description' => __( 'From `core/content-blocks-get`. One block, or several next to each other.' ),
				),
			),
		);

		wp_register_ability(
			'core/pattern-create',
			array(
				'label'               => __( 'Create a Component from Blocks' ),
				'description'         => __( 'Turns blocks that are on a page into a synced pattern, a component of this site, and puts it in their place. Everything looks the same after it, and keeps its texts and images. Use it for what is there several times, such as cards, so that a change of the design is one change. Send the other places in `also`: they can have other texts and images. What else is different between them must be in `options`, such as a color, or in `slots`, such as any number of items. The answer has the places that are `similar`, and would fit in `also`. `undo` with the ID of the pattern takes all of it back.' ),
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'minProperties'        => 1,
					'properties'           => array(
						'title'       => array(
							'type'        => 'string',
							'minLength'   => 1,
							'description' => __( 'What it is, such as "Course card".' ),
						),
						'description' => array( 'type' => 'string' ),
						'from'        => $place,
						'also'        => array(
							'type'  => 'array',
							'items' => $place,
						),
						'content'     => array(
							'type'        => 'array',
							'description' => __( 'Better names for texts, images, and buttons, such as "Price". Without one, they are called "Title", "Text", "Text 2", and so on.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'ref', 'name' ),
								'properties'           => array(
									'ref'  => $ref,
									'name' => array( 'type' => 'string' ),
								),
							),
						),
						'options'     => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'name', 'choices' ),
								'properties'           => array(
									'name'    => array(
										'type'    => 'string',
										'pattern' => '^[a-z][a-z0-9-]*$',
									),
									'label'   => array( 'type' => 'string' ),
									'choices' => array(
										'type'        => 'array',
										'minItems'    => 2,
										'description' => __( 'The first one is how the blocks in `from` look now, without `changes`. The others say what is different.' ),
										'items'       => array(
											'type'       => 'object',
											'additionalProperties' => false,
											'required'   => array( 'value' ),
											'properties' => array(
												'value'   => array( 'type' => 'string' ),
												'label'   => array( 'type' => 'string' ),
												'changes' => array(
													'type'  => 'array',
													'items' => array(
														'type'       => 'object',
														'additionalProperties' => false,
														'required'   => array( 'ref' ),
														'properties' => array(
															'ref'        => $ref,
															'attributes' => array(
																'type' => 'object',
																'description' => __( 'Attributes to change. Objects are merged, and null removes a value.' ),
															),
															'hidden'     => array(
																'type' => 'boolean',
																'description' => __( 'Whether the block is not there.' ),
															),
														),
													),
												),
											),
										),
									),
								),
							),
						),
						'slots'       => array(
							'type'        => 'array',
							'description' => __( 'Containers with blocks of their own in each place, such as a list of buttons.' ),
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'ref', 'name' ),
								'properties'           => array(
									'ref'     => $ref,
									'name'    => array( 'type' => 'string' ),
									'accepts' => array(
										'type'        => 'array',
										'items'       => array( 'type' => 'string' ),
										'description' => __( 'Names of the blocks and synced patterns that can be in it. Without it, any.' ),
									),
									'min'     => array(
										'type'    => 'integer',
										'minimum' => 0,
									),
									'max'     => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								),
							),
						),
						'undo'        => array(
							'type'        => 'integer',
							'description' => __( 'The ID of a pattern that this ability made. Not together with other values.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'id'       => array( 'type' => 'integer' ),
						'parts'    => array( 'type' => 'object' ),
						'places'   => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'similar'  => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'undone'   => array( 'type' => 'boolean' ),
						'repeated' => WP_Abilities_Content_Blocks::get_repeated_schema(),
					),
				),
				'execute_callback'    => static function ( $input ) {
					$input = json_decode( wp_json_encode( $input ), true );
					WP_Block_Markup::load();
					if ( isset( $input['undo'] ) ) {
						return count( $input ) > 1 ? self::get_error( 'invalid_input', __( '`undo` can not be together with other values.' ) ) : self::undo( $input['undo'] );
					}
					if ( ! isset( $input['title'], $input['from'] ) ) {
						return self::get_error( 'invalid_input', __( 'A new pattern needs `title` and `from`.' ) );
					}
					return WP_Abilities_Content_Blocks::run_once( $input, static fn() => self::create( $input ) );
				},
				'permission_callback' => static function (): bool {
					$cap = get_post_type_object( 'wp_block' )->cap;
					return current_user_can( $cap->create_posts ) && current_user_can( $cap->publish_posts );
				},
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
	 * Creates a pattern, and puts it in the place of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error if nothing was saved.
	 */
	private static function create( array $input ) {
		$places = array( 'from' => $input['from'] );
		foreach ( $input['also'] ?? array() as $index => $place ) {
			$places[ "also[{$index}]" ] = $place;
		}
		$errors = self::check_places( $places );
		if ( $errors->has_errors() ) {
			return self::add_status( $errors );
		}

		$post   = self::find( $input['from'] );
		$editor = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
		$blocks = $editor->get_siblings( $input['from']['refs'] );
		if ( is_wp_error( $blocks ) ) {
			return self::add_status( $blocks );
		}
		$maker = new WP_Block_Pattern_Maker( $blocks, $editor->read( $input['from']['refs'] ), $input );
		if ( $maker->get_errors()->has_errors() ) {
			return self::add_status( $maker->get_errors() );
		}
		$content = $maker->get_pattern();
		$parts   = WP_Block_Footnotes::split( $content, array(), 'wp_block' );
		if ( is_wp_error( $parts ) ) {
			return self::get_error( 'footnote_not_supported', __( 'These blocks have footnotes, which a pattern can not have.' ) );
		}
		$problems = array_diff( self::get_problems( $content, 'wp_block' ), self::get_problems( $post->post_content, $post->post_type ) );
		if ( $problems ) {
			return self::get_error( 'invalid_pattern', __( 'These blocks can not be a pattern of their own.' ) . ' ' . implode( ' ', $problems ) );
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => $input['title'],
					'post_excerpt' => $input['description'] ?? '',
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return self::add_status( $id );
		}

		$results = self::fill_places( $id, $maker, $places, $input['title'] );
		if ( is_wp_error( $results ) ) {
			// The places that were saved already get their blocks back, and nothing uses the pattern.
			self::restore_places( $id );
			wp_delete_post( $id, true );
			return self::add_status( $results );
		}
		$similar = self::find_similar( $id, $maker );
		return array(
			'id'     => $id,
			'parts'  => (object) ( WP_Block_Pattern_Parts::describe( $id )['parts'] ?? array() ),
			'places' => $results,
		) + ( $similar ? compact( 'similar' ) : array() );
	}

	/**
	 * Checks if the current user can change all places.
	 *
	 * @since 7.3.0
	 *
	 * @param array[] $places Places by where they are in the input.
	 * @return WP_Error Errors.
	 */
	private static function check_places( array $places ): WP_Error {
		$errors = new WP_Error();
		foreach ( $places as $path => $place ) {
			$post = self::find( $place );
			if ( ! $post || ! WP_Abilities_Design_Content::can_edit( $post ) ) {
				$errors->add( 'content_not_found', "{$path}: " . __( 'There is no such item that you can edit.' ) );
				continue;
			}
			$editor = WP_Abilities_Content_Blocks::get_editor( $post );
			if ( null !== $editor ) {
				/* translators: %s: Name of a user. */
				$errors->add( 'content_in_use', "{$path}: " . sprintf( __( '%s has this item open in the editor, and would overwrite the change with the next save.' ), $editor ) );
			}
		}
		return $errors;
	}

	/**
	 * Puts instances of a pattern in the place of blocks.
	 *
	 * @since 7.3.0
	 *
	 * @param int                    $id     ID of the pattern.
	 * @param WP_Block_Pattern_Maker $maker  Pattern.
	 * @param array[]                $places Places by where they are in the input.
	 * @param string                 $title  Title of the pattern.
	 * @return array[]|WP_Error The changed items, or an error.
	 */
	private static function fill_places( int $id, WP_Block_Pattern_Maker $maker, array $places, string $title ) {
		$items = array();
		foreach ( $places as $path => $place ) {
			$items[ "{$place['type']} {$place['id']}" ][ $path ] = $place;
		}
		$results = array();
		foreach ( $items as $places_in_item ) {
			$where  = array( 'where' => array_intersect_key( current( $places_in_item ), array_flip( array( 'type', 'id' ) ) ) );
			$result = WP_Abilities_Content_Blocks::run_alone(
				$where,
				static function () use ( $where, $places_in_item, $maker, $id, $title ) {
					$post   = WP_Abilities_Content_Blocks::get_post( $where );
					$editor = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
					$errors = new WP_Error();
					$found  = array();
					foreach ( $places_in_item as $path => $place ) {
						$blocks   = $editor->get_siblings( $place['refs'] );
						$instance = is_wp_error( $blocks ) ? $blocks : $maker->get_instance( $id, $blocks, $editor->read( $place['refs'] ) );
						if ( is_wp_error( $instance ) ) {
							$errors->add( $instance->get_error_code(), "{$path}: " . implode( ' ', $instance->get_error_messages() ) );
						}
						$found[ $path ] = $instance;
					}
					foreach ( $errors->has_errors() ? array() : $places_in_item as $path => $place ) {
						$error = $editor->replace_siblings( $place['refs'], $found[ $path ] );
						if ( $error ) {
							$errors->add( $error->get_error_code(), "{$path}: " . $error->get_error_message() );
						}
					}
					$content = $errors->has_errors() ? $errors : $editor->get_content();
					if ( is_wp_error( $content ) ) {
						return $content;
					}
					/* translators: %s: Title of a pattern. */
					$revision = WP_Abilities_Content_Blocks::save( $post, $content, sprintf( __( 'Turned blocks into the pattern “%s”.' ), $title ) );
					if ( is_wp_error( $revision ) ) {
						return $revision;
					}
					if ( $revision ) {
						update_metadata( 'post', $revision, self::PATTERN_KEY, $id );
					}
					$post = WP_Abilities_Content_Blocks::get_post( $where );
					return array_filter(
						array(
							'type'     => $post->post_type,
							'id'       => WP_Abilities_Design_Content::get_id( $post ),
							'title'    => $post->post_title,
							'revision' => $revision,
						)
					);
				}
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$results[] = $result;
		}
		return $results;
	}

	/**
	 * Takes back everything that made a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID of the pattern.
	 * @return array<string, bool>|WP_Error Output of the ability, or an error if nothing was changed.
	 */
	private static function undo( int $id ) {
		$pattern = get_post( $id );
		if ( ! $pattern || 'wp_block' !== $pattern->post_type || ! current_user_can( 'delete_post', $id ) || ! self::get_revisions( $id ) ) {
			return self::get_error( 'pattern_not_found', __( 'There is no such pattern that `core/pattern-create` made, or the revisions of its places were deleted.' ) );
		}
		$errors = self::restore_places( $id );
		if ( $errors->has_errors() ) {
			return self::add_status( $errors );
		}
		$uses = wp_get_uses( 'wp_block', $id );
		if ( ! is_wp_error( $uses ) && $uses['total'] ) {
			/* translators: %s: Where a pattern is used, such as "Used by: 2 pages." */
			return self::get_error( 'pattern_in_use', __( 'The places have their blocks again, but the pattern is still there.' ) . ' ' . $uses['message'] );
		}
		wp_trash_post( $id );
		return array( 'undone' => true );
	}

	/**
	 * Gives all places the blocks back that they had before a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID of the pattern.
	 * @return WP_Error Errors. If there are some, nothing was changed.
	 */
	private static function restore_places( int $id ): WP_Error {
		$errors  = new WP_Error();
		$changes = array();
		foreach ( self::get_revisions( $id ) as $revision ) {
			$post   = get_post( $revision->post_parent );
			$change = $post && current_user_can( 'edit_post', $post->ID ) ? WP_Abilities_Content_Blocks::get_undo( $post, $revision->ID ) : self::get_error( 'content_not_found', __( 'There is no such item that you can edit.' ) );
			if ( is_wp_error( $change ) ) {
				$errors->add( $change->get_error_code(), ( $post ? "{$post->post_title}: " : '' ) . $change->get_error_message() );
			}
			$changes[] = array( $post, $change );
		}
		foreach ( $errors->has_errors() ? array() : $changes as list( $post, $change ) ) {
			$result = WP_Abilities_Content_Blocks::save( $post, $change['content'], $change['summary'] );
			if ( is_wp_error( $result ) ) {
				$errors->merge_from( $result );
			} elseif ( $change['is_file'] ) {
				wp_trash_post( $post->ID );
			}
		}
		return $errors;
	}

	/**
	 * Returns the revisions of the changes that put a pattern into content.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID of the pattern.
	 * @return WP_Post[] Revisions.
	 */
	private static function get_revisions( int $id ): array {
		return get_posts(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'numberposts' => -1,
				'meta_key'    => self::PATTERN_KEY,
				'meta_value'  => $id,
			)
		);
	}

	/**
	 * Finds other blocks that could be instances of a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @global wpdb $wpdb WordPress database abstraction object.
	 *
	 * @param int                    $id    ID of the pattern.
	 * @param WP_Block_Pattern_Maker $maker Pattern.
	 * @return array[] Places, in the format of the input, with the `title` of the item.
	 */
	private static function find_similar( int $id, WP_Block_Pattern_Maker $maker ): array {
		global $wpdb;

		$names = array_column( parse_blocks( get_post( $id )->post_content ), 'blockName' );
		$names = array_values( array_filter( $names ) );
		$types = array_filter( WP_Abilities_Content_Blocks::get_post_types(), static fn( string $type ): bool => current_user_can( get_post_type_object( $type )->cap->edit_posts ) );
		$types = implode( ', ', array_map( static fn( string $type ): string => $wpdb->prepare( '%s', $type ), $types ) );
		$like  = '%<!-- wp:' . $wpdb->esc_like( strip_core_block_namespace( $names[0] ?? '' ) ) . ' %';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The types are prepared.
		$ids     = $names && $types ? $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( {$types} ) AND post_status NOT IN ( 'trash', 'auto-draft' ) AND ID <> %d AND post_content LIKE %s ORDER BY ID DESC LIMIT %d", $id, $like, self::MAX_POSTS ) ) : array();
		$similar = array();
		_prime_post_caches( $ids, false, false );
		foreach ( array_filter( array_map( 'get_post', $ids ) ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$post   = WP_Block_Footnotes::join_post( $post );
			$editor = new WP_Block_Markup_Editor( $post->post_content, $post->post_type );
			foreach ( $editor->find_runs( $names ) as $refs ) {
				$blocks = $editor->get_siblings( $refs );
				if ( ! is_wp_error( $blocks ) && ! is_wp_error( $maker->get_instance( $id, $blocks, $editor->read( $refs ) ) ) ) {
					$similar[] = array(
						'type'  => $post->post_type,
						'id'    => WP_Abilities_Design_Content::get_id( $post ),
						'title' => $post->post_title,
						'refs'  => $refs,
					);
				}
				if ( count( $similar ) >= self::MAX_SIMILAR ) {
					return $similar;
				}
			}
		}
		return $similar;
	}

	/**
	 * Returns the item of a place.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $place Place.
	 * @return WP_Post|null Post, or null if there is none.
	 */
	private static function find( array $place ): ?WP_Post {
		return WP_Abilities_Content_Blocks::get_post( array( 'where' => $place ) );
	}

	/**
	 * Returns the messages of all problems in content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content   Block markup.
	 * @param string $post_type Post type.
	 * @return string[] Messages.
	 */
	private static function get_problems( string $content, string $post_type ): array {
		return array_column( WP_Block_Markup::validate( $content, $post_type ), 'message' );
	}

	/**
	 * Returns an error.
	 *
	 * @since 7.3.0
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return WP_Error Error.
	 */
	private static function get_error( string $code, string $message ): WP_Error {
		return self::add_status( new WP_Error( $code, $message ) );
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
		$error->add_data( array( 'status' => 400 ) );
		return $error;
	}
}
