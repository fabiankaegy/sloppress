<?php
/**
 * Abilities API: WP_Abilities_Gaps class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types = 1 );

/**
 * Registers the abilities for what the site can not do yet, see `wp-includes/gaps.php`.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Abilities_Gaps {

	/**
	 * How many gaps to return.
	 *
	 * @since 7.3.0
	 */
	private const MAX_ITEMS = 30;

	/**
	 * Registers the abilities.
	 *
	 * Must run on the `wp_abilities_api_init` hook.
	 *
	 * @since 7.3.0
	 */
	public function register(): void {
		$gap = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'key'         => array( 'type' => 'string' ),
				'need'        => array( 'type' => 'string' ),
				'also_called' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'kind'        => array( 'type' => 'string' ),
				'status'      => array( 'type' => 'string' ),
				'places'      => array( 'type' => 'integer' ),
				'items'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'object' ),
				),
			),
		);

		wp_register_ability(
			'core/gaps-query',
			array(
				'label'                 => __( 'Query Gaps' ),
				'description'           => __( 'Lists what people wanted to do with this site and could not, because nothing on it can do that yet. Look here when no block, pattern, or ability fits: maybe somebody works on it, or it is not wanted.' ),
				'category'              => 'site',
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Words about the need. The ones that fit best come first.' ),
						),
						'status' => array(
							'type' => 'string',
							'enum' => array_keys( wp_get_gap_statuses() ),
						),
					),
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'items' ),
					'properties'           => array(
						'items' => array(
							'type'  => 'array',
							'items' => $gap,
						),
						'hint'  => array( 'type' => 'string' ),
					),
				),
				'execute_callback'      => static function ( $input = array() ): array {
					$input = rest_sanitize_object( $input );
					$items = self::find( $input['search'] ?? '', isset( $input['status'] ) ? array( $input['status'] ) : array_keys( wp_get_gap_statuses() ) );
					return $items ? compact( 'items' ) : array(
						'items' => array(),
						'hint'  => __( 'There are no gaps yet. If nothing on the site can do what the person wants, say that. If they want it to be recorded, use `core/gap-record`.' ),
					);
				},
				'required_capabilities' => array( 'edit_posts' ),
				'meta'                  => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);

		$kinds = array();
		foreach ( wp_get_gap_kinds() as $name => $kind ) {
			$kinds[] = "`{$name}`: {$kind['description']}";
		}
		wp_register_ability(
			'core/gap-record',
			array(
				'label'               => __( 'Record a Gap' ),
				'description'         => __( 'Records that the site can not do something yet, so that the people who take care of it know, and how many need it. Only use it when the person wants that: tell them first that it does not work. When other gaps are there already, nothing is recorded at first, and you get them: if the same new thing could do both, send its key as `same_as`, and otherwise `is_new`. Send the `block` that stands in for it, if there is one, so that it can be replaced later.' ),
				'category'            => 'site',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'need', 'kind' ),
					'properties'           => array(
						'need'    => array(
							'type'        => 'string',
							'minLength'   => 5,
							'maxLength'   => 200,
							'description' => __( 'What people want to reach, as short and as general as for a list of features. Not how it should look or work, and without anything of this one case. For example: "Sell tickets for events", and not "Sell tickets for a concert with three prices and a map of the seats".' ),
						),
						'kind'    => array(
							'type'        => 'string',
							'enum'        => array_keys( wp_get_gap_kinds() ),
							'description' => __( 'The first of these that would be enough.' ) . ' ' . implode( ' ', $kinds ),
						),
						'same_as' => array(
							'type'        => 'string',
							'description' => __( 'Key of a gap that is the same need. It is the same when one new block, style, or setting could do both, also with an option for the difference.' ),
						),
						'is_new'  => array(
							'type'        => 'boolean',
							'description' => __( 'Whether you looked at the other gaps, and somebody would have to build something else for this one.' ),
						),
						'block'   => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'type', 'id', 'ref' ),
							'properties'           => array(
								'type' => array(
									'type' => 'string',
									'enum' => WP_Abilities_Content_Blocks::get_post_types(),
								),
								'id'   => array( 'type' => array( 'integer', 'string' ) ),
								'ref'  => array( 'type' => 'string' ),
							),
						),
						'status'  => array(
							'type'        => 'string',
							'enum'        => array_keys( wp_get_gap_statuses() ),
							'description' => __( 'Only with `same_as`, and only for people who can change the design of the site.' ),
						),
					),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'recorded' ),
					'properties'           => array(
						'recorded' => array( 'type' => 'boolean' ),
						'gap'      => $gap,
						'others'   => array(
							'type'  => 'array',
							'items' => $gap,
						),
						'hint'     => array( 'type' => 'string' ),
						'revision' => array(
							'type'        => 'integer',
							'description' => __( 'The change to the item with the block, for `core/content-blocks-undo`.' ),
						),
					),
				),
				'execute_callback'    => static fn( $input ) => self::record( json_decode( wp_json_encode( $input ), true ) ),
				'permission_callback' => static function ( $input ): bool {
					return current_user_can( 'edit_posts' ) && ( ! isset( rest_sanitize_object( $input )['status'] ) || current_user_can( 'edit_theme_options' ) );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'      => true,
				),
			)
		);
	}

	/**
	 * Finds gaps.
	 *
	 * There are not many on a site, and people say the same in many ways. So this never leaves one out because of the words.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $search   Words. The ones with the most of them come first.
	 * @param string[] $statuses States.
	 * @return array[] Descriptions.
	 */
	private static function find( string $search, array $statuses ): array {
		$posts = get_posts(
			array(
				'post_type'   => 'wp_gap',
				'post_status' => 'publish',
				'numberposts' => 200,
				'meta_query'  => array(
					array(
						'key'     => '_gap_status',
						'value'   => $statuses,
						'compare' => 'IN',
					),
				),
			)
		);
		// The start of a word is enough: "prices" is also "price".
		$get_words = static fn( string $text ): array => array_unique( array_map( static fn( string $word ): string => mb_substr( $word, 0, 5 ), preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY ) ) );
		$words     = $get_words( $search );
		$scores    = array();
		foreach ( $posts as $index => $post ) {
			$scores[ $index ] = count( array_intersect( $words, $get_words( $post->post_title . ' ' . implode( ' ', get_post_meta( $post->ID, '_gap_wording' ) ) ) ) );
		}
		arsort( $scores );
		return array_map( static fn( int $index ): array => wp_describe_gap( $posts[ $index ] ), array_slice( array_keys( $scores ), 0, self::MAX_ITEMS ) );
	}

	/**
	 * Finds the gap that somebody has recorded with exactly these words.
	 *
	 * @since 7.3.0
	 *
	 * @param string $need What somebody wants.
	 * @return WP_Post|null The gap, if there is one.
	 */
	private static function find_by_words( string $need ): ?WP_Post {
		foreach ( self::find( $need, array_keys( wp_get_gap_statuses() ) ) as $gap ) {
			if ( in_array( mb_strtolower( $need ), array_map( 'mb_strtolower', array( $gap['need'], ...$gap['also_called'] ) ), true ) ) {
				return wp_get_gap( $gap['key'] );
			}
		}
		return null;
	}

	/**
	 * Records a gap, or another place where somebody has it.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>|WP_Error Output of the ability, or an error.
	 */
	private static function record( array $input ) {
		$gap = null;
		if ( isset( $input['same_as'] ) ) {
			$gap = wp_get_gap( $input['same_as'] );
			if ( ! $gap ) {
				return new WP_Error( 'gap_not_found', __( 'There is no gap with this key. `core/gaps-query` lists all of them.' ), array( 'status' => 404 ) );
			}
		} elseif ( isset( $input['status'] ) ) {
			return new WP_Error( 'invalid_input', __( '`status` needs `same_as`.' ), array( 'status' => 400 ) );
		}
		if ( isset( $input['block'] ) && ! is_wp_error( $input['block'] ) ) {
			$post = WP_Abilities_Content_Blocks::get_post( array( 'where' => $input['block'] ) );
			if ( ! $post || ! WP_Abilities_Design_Content::can_edit( $post ) ) {
				return new WP_Error( 'content_not_found', __( 'There is no such item that you can edit.' ), array( 'status' => 404 ) );
			}
		}

		$need = sanitize_text_field( $input['need'] );
		// The same words are the same need, also when a client sends a request again.
		$gap = $gap ?? self::find_by_words( $need );
		if ( ! $gap && empty( $input['is_new'] ) ) {
			$others  = self::find( $input['need'], array_keys( wp_get_gap_statuses() ) );
			$ability = wp_get_gap_kinds()[ $input['kind'] ]['ability'] ?? '';
			if ( $others || $ability ) {
				$hint = $others ? __( 'Nothing is recorded yet. If somebody builds one of these, could the same thing also do this, maybe with an option? Then it is the same need, also when it should look different: send its key as `same_as`. Otherwise send `is_new`.' ) : '';
				if ( $ability ) {
					/* translators: %s: Name of an ability. */
					$hint .= ( $hint ? ' ' : '' ) . sprintf( __( 'This may not be a gap: `%s` can do that now. If the person wants it, do it. If that does not work, send `is_new`.' ), $ability );
				}
				return array( 'recorded' => false ) + ( $others ? compact( 'others' ) : array() ) + compact( 'hint' );
			}
		}
		$gap = $gap ?? wp_create_gap( $need, $input['kind'] );
		if ( is_wp_error( $gap ) ) {
			return $gap;
		}

		// Other words for the same need, so that the next person finds it.
		if ( $need !== $gap->post_title && ! in_array( $need, get_post_meta( $gap->ID, '_gap_wording' ), true ) ) {
			add_post_meta( $gap->ID, '_gap_wording', wp_slash( $need ) );
		}
		if ( isset( $input['status'] ) ) {
			update_post_meta( $gap->ID, '_gap_status', $input['status'] );
		}

		$output = array();
		if ( isset( $input['block'] ) ) {
			$output = self::mark( $input['block'], $gap->post_name );
			if ( is_wp_error( $output ) ) {
				/* translators: %s: Error message. */
				$output = array( 'hint' => sprintf( __( 'The gap is recorded, but the block has no note: %s' ), $output->get_error_message() ) );
			}
		}
		return array(
			'recorded' => true,
			'gap'      => wp_describe_gap( $gap ),
		) + $output;
	}

	/**
	 * Notes on a block that it stands in for a gap.
	 *
	 * @since 7.3.0
	 *
	 * @param array  $block Where the block is, with `type`, `id` and `ref`.
	 * @param string $key   Key of the gap.
	 * @return array<string, int>|WP_Error The `revision`, or an error.
	 */
	private static function mark( array $block, string $key ) {
		$where = array( 'where' => array_intersect_key( $block, array_flip( array( 'type', 'id' ) ) ) );
		$read  = wp_get_ability( 'core/content-blocks-get' )->execute( $where + array( 'refs' => array( $block['ref'] ) ) );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$metadata = (array) ( $read['blocks'][0]['attributes']['metadata'] ?? array() );
		if ( ( $metadata['gap'] ?? '' ) === $key ) {
			return array();
		}
		$result = wp_get_ability( 'core/content-blocks-update' )->execute(
			$where + array(
				'edits' => array(
					array(
						'action'     => 'update',
						'ref'        => $block['ref'],
						'attributes' => array( 'metadata' => array( 'gap' => $key ) + $metadata ),
					),
				),
			)
		);
		return is_wp_error( $result ) ? $result : array_intersect_key( $result, array( 'revision' => true ) );
	}
}
