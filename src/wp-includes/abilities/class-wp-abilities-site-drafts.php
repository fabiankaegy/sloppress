<?php
/**
 * Abilities API: WP_Abilities_Site_Drafts class.
 *
 * @package WordPress
 * @subpackage Abilities API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Lets agents work in site drafts, and keeps them from changing the live site by accident.
 *
 * An agent creates a site draft, changes content in it with the abilities for content, and suggests it. People accept or
 * reject each change. When a suggestion comes back, the agent reads the reasons, and changes the same site draft.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Site_Drafts {

	/**
	 * The abilities that can work in a site draft, and whether they change something that exists.
	 *
	 * @since 7.3.0
	 * @var array<string, bool>
	 */
	private const ABILITIES = array(
		'core/content-query'         => false,
		'core/content-blocks-query'  => false,
		'core/content-blocks-get'    => false,
		'core/content-create'        => false,
		'core/content-update'        => true,
		'core/content-delete'        => true,
		'core/content-blocks-update' => true,
		'core/content-blocks-undo'   => true,
	);

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'ID of the site draft.' ),
		);

		$this->register_ability(
			'core/site-drafts-get',
			__( 'Get Site Drafts' ),
			__( 'Returns your site drafts that are not published, or one of them with its changes. A site draft holds changes to live pages, posts, templates, patterns, and menus, which people review and publish together. After a review, look here for the changes that are rejected, and for the `reason`. Change them in the same site draft, and suggest it again.' ),
			array( 'id' => $id ),
			array(),
			true,
			static fn( array $input ) => self::get( $input )
		);
		$this->register_ability(
			'core/site-draft-create',
			__( 'Create Site Draft' ),
			__( 'Creates a site draft, to change something that is live. Then pass its ID as `site_draft` to abilities such as `core/content-blocks-update`. Nothing is live until people publish it. Put everything that belongs together into one site draft.' ),
			array(
				'title' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 100,
					'description' => __( 'A short name that tells people what this is about, such as "Christmas opening".' ),
				),
			),
			array( 'title' ),
			false,
			static function ( array $input ) {
				$draft = WP_Site_Draft::create( sanitize_text_field( $input['title'] ) );
				return is_wp_error( $draft ) ? $draft : self::describe( $draft );
			}
		);
		$this->register_ability(
			'core/site-draft-suggest',
			__( 'Suggest Site Draft' ),
			__( 'Asks people to review a site draft. They get a notification, and accept or reject each change. Give the `review_url` to the person that you work for.' ),
			array( 'id' => $id ),
			array( 'id' ),
			false,
			static function ( array $input ) {
				$draft  = self::find( $input['id'] );
				$result = is_wp_error( $draft ) ? $draft : $draft->suggest();
				return is_wp_error( $result ) ? $result : self::describe( $draft );
			}
		);
	}

	/**
	 * Registers one ability.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $name        Name.
	 * @param string   $label       Label.
	 * @param string   $description Description.
	 * @param array    $properties  Properties of the input.
	 * @param string[] $required    Names of those that are required.
	 * @param bool     $is_readonly Whether it only reads.
	 * @param callable $execute     Gets the input, and returns the output.
	 */
	private function register_ability( string $name, string $label, string $description, array $properties, array $required, bool $is_readonly, callable $execute ): void {
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'content',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => $properties,
					'default'              => array(),
				) + ( $required ? array( 'required' => $required ) : array() ),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static fn( $input ) => $execute( rest_sanitize_object( $input ?? array() ) ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => $is_readonly,
						'destructive' => false,
						'idempotent'  => 'core/site-draft-create' !== $name,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Returns site drafts.
	 *
	 * @since 7.3.0
	 *
	 * @param array $input Input of the ability.
	 * @return array|WP_Error Output of the ability.
	 */
	private static function get( array $input ) {
		if ( isset( $input['id'] ) ) {
			$draft = self::find( $input['id'] );
			return is_wp_error( $draft ) ? $draft : self::describe( $draft, true );
		}
		$posts = get_posts(
			array(
				'post_type'   => WP_Site_Draft::POST_TYPE,
				'post_status' => WP_Site_Draft::OPEN,
				'author'      => get_current_user_id(),
				'numberposts' => 20,
				'orderby'     => 'modified',
			)
		);
		return array( 'site_drafts' => array_map( static fn( WP_Post $post ): array => self::describe( new WP_Site_Draft( $post->ID ) ), $posts ) );
	}

	/**
	 * Finds a site draft that the user can use.
	 *
	 * @since 7.3.0
	 *
	 * @param int $id ID.
	 * @return WP_Site_Draft|WP_Error Site draft.
	 */
	private static function find( int $id ) {
		$draft = new WP_Site_Draft( $id );
		if ( ! wp_can_use_site_draft( $draft, 'read' ) ) {
			return new WP_Error( 'site_draft_not_found', __( 'There is no such site draft. `core/site-drafts-get` returns the ones that you can use.' ), array( 'status' => 404 ) );
		}
		return $draft;
	}

	/**
	 * Describes a site draft.
	 *
	 * @since 7.3.0
	 *
	 * @param WP_Site_Draft $draft        Site draft.
	 * @param bool          $with_changes Whether to list the changes.
	 * @return array Site draft.
	 */
	private static function describe( WP_Site_Draft $draft, bool $with_changes = false ): array {
		$post    = get_post( $draft->id );
		$details = array(
			'id'          => $draft->id,
			'title'       => $post->post_title,
			// The name of the post status would not tell an agent much.
			'state'       => array(
				'pending' => 'suggested',
				'future'  => 'scheduled',
				'publish' => 'published',
			)[ $post->post_status ] ?? 'open',
			'review_url'  => admin_url( "index.php?page=site-drafts&draft=$draft->id" ),
			'preview_url' => in_array( $post->post_status, WP_Site_Draft::OPEN, true ) ? $draft->get_link() : null,
		);
		if ( ! $with_changes ) {
			return $details;
		}
		$details['changes'] = array();
		foreach ( wp_describe_site_draft( $draft ) as $item ) {
			$parts = array();
			foreach ( $draft->get_parts( $item['id'] ) as $part ) {
				$note    = isset( $part['note'] ) ? get_comment( $part['note'] ) : null;
				$parts[] = array_filter(
					array(
						'what'   => 'post_content' === $part['name'] ? 'block' : $part['name'],
						'kind'   => $part['kind'],
						'from'   => $part['from'],
						'to'     => $part['to'],
						'state'  => $part['state'] ?? 'open',
						'reason' => $note ? $note->comment_content : null,
					),
					static fn( $value ): bool => null !== $value
				);
			}
			$details['changes'][] = array(
				'id'    => $item['id'],
				'type'  => get_post_type( $item['id'] ),
				'title' => $item['title'],
				'parts' => $parts,
			);
		}
		return $details;
	}

	/**
	 * Adds `site_draft` and `live` to the input of the abilities for content.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $args Arguments of the ability.
	 * @param string $name Name of the ability.
	 * @return array Arguments of the ability.
	 */
	public static function extend_input( $args, $name ) {
		if ( ! isset( self::ABILITIES[ $name ], $args['input_schema']['properties'] ) ) {
			return $args;
		}
		if ( 'core/content-blocks-undo' !== $name ) {
			$args['input_schema']['properties']['site_draft'] = array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'ID of a site draft, from `core/site-draft-create`. The ability then sees the site with the changes in it, and changes only the site draft.' ),
			);
		}
		if ( self::ABILITIES[ $name ] ) {
			$args['input_schema']['properties']['live'] = array(
				'type'        => 'boolean',
				'description' => __( 'Whether to change something that is live right away, for all visitors. Only when someone asked for exactly this. Otherwise, use `site_draft`.' ),
			);
		}
		return $args;
	}

	/**
	 * Runs an ability in a site draft, or refuses to change something that is live.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed      $pre     Result so far.
	 * @param string     $name    Name of the ability.
	 * @param mixed      $input   Input.
	 * @param WP_Ability $ability Ability.
	 * @return mixed Result, or what it was so far to go on.
	 */
	public static function run_in_site_draft( $pre, $name, $input, $ability ) {
		$input = is_array( $input ) || is_object( $input ) ? (array) $input : array();
		if ( ! isset( self::ABILITIES[ $name ] ) || WP_Site_Draft_Preview::get_draft() ) {
			return $pre;
		}
		if ( isset( $input['site_draft'] ) && 'core/content-blocks-undo' !== $name ) {
			$id    = filter_var( $input['site_draft'], FILTER_VALIDATE_INT );
			$draft = self::find( (int) $id );
			if ( is_wp_error( $draft ) ) {
				return $draft;
			}
			unset( $input['site_draft'], $input['live'] );
			$result = WP_Site_Draft_Preview::run( $draft, static fn() => $ability->execute( $input ) );
			if ( is_array( $result ) ) {
				// There is no revision before it is live.
				unset( $result['revision'] );
				if ( self::ABILITIES[ $name ] || 'core/content-create' === $name ) {
					$result['site_draft'] = self::describe( $draft );
				}
			}
			return $result;
		}
		if ( ! self::ABILITIES[ $name ] || filter_var( $input['live'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return $pre;
		}

		$post = get_post( (int) ( ( (array) ( $input['where'] ?? array() ) )['id'] ?? 0 ) );
		if ( ! $post || ! WP_Site_Draft::supports( $post ) || ! WP_Site_Draft::is_live_status( $post->post_status ) ) {
			return $pre;
		}

		/**
		 * Filters whether abilities can change something that is live without saying so.
		 *
		 * By default, they need `live` or a site draft, so that an agent does not change the live site by accident.
		 *
		 * @since 7.3.0
		 *
		 * @param bool    $is_allowed Whether they can. Default false.
		 * @param string  $name       Name of the ability.
		 * @param WP_Post $post       The post to change.
		 */
		if ( apply_filters( 'wp_allow_live_changes_by_abilities', false, $name, $post ) ) {
			return $pre;
		}
		return new WP_Error(
			'content_is_live',
			__( 'This is live, so nothing was changed. Create a site draft with `core/site-draft-create`, and send this again with its ID as `site_draft`. People then review and publish it. Only if someone asked you to change the live site right away, send `"live": true` instead.' ),
			array( 'status' => 409 )
		);
	}
}
