<?php
/**
 * Gaps: what people want to do with their site, and what it can not do yet.
 *
 * Without this, an agent writes raw HTML when nothing fits, or says no, and nobody learns about it. A gap is one
 * record for one thing that somebody would have to build, however many people need it. What stands in for it on a page has the key of the gap in the
 * `metadata` of the block, so the places are found like all other uses, see `wp-includes/uses.php`.
 *
 * The key is random and not an ID, because content moves: to another site, or back from an export. An ID would then
 * mean another gap. A key that this site does not have means nothing.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Gets what can close a gap, from the simplest to the one that needs the most work.
 *
 * @since 7.3.0
 *
 * @return array<string, array> {
 *     The kinds, by name.
 *
 *     @type array ...$0 {
 *         @type string $label       What it is.
 *         @type string $description When it is enough.
 *         @type string $ability     The ability that can do it right away. Not for all of them.
 *     }
 * }
 */
function wp_get_gap_kinds(): array {
	return array(
		'token'       => array(
			'label'       => __( 'Design token' ),
			'description' => __( 'Another color, size, or font for the whole site.' ),
			'ability'     => 'core/styles-update',
		),
		'style'       => array(
			'label'       => __( 'Style' ),
			'description' => __( 'All blocks or elements of a kind should look different, also only at a screen size or in a state.' ),
			'ability'     => 'core/styles-update',
		),
		'component'   => array(
			'label'       => __( 'Component' ),
			'description' => __( 'Blocks that exist, arranged in a way that is needed again, with texts, options, and slots.' ),
			'ability'     => 'core/pattern-create',
		),
		'visibility'  => array(
			'label'       => __( 'Condition' ),
			'description' => __( 'Something should only show to some people, or at some time.' ),
		),
		'text-format' => array(
			'label'       => __( 'Part of a text' ),
			'description' => __( 'Something inside of a sentence, such as a value or an explanation.' ),
		),
		'block'       => array(
			'label'       => __( 'Block' ),
			'description' => __( 'Something that no arrangement of blocks can do, because it calculates, loads, or reacts.' ),
		),
		'ability'     => array(
			'label'       => __( 'Ability' ),
			'description' => __( 'People can do it on the site, but an agent has no ability for it.' ),
		),
	);
}

/**
 * Gets the states of a gap.
 *
 * @since 7.3.0
 *
 * @return array<string, string> Labels by name.
 */
function wp_get_gap_statuses(): array {
	return array(
		'open'     => __( 'Open' ),
		'started'  => __( 'In work' ),
		'closed'   => __( 'There now' ),
		'declined' => __( 'Not wanted' ),
	);
}

/**
 * Registers the post type of gaps.
 *
 * The title is the need. The content is for the prototype.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_gap_post_type(): void {
	register_post_type(
		'wp_gap',
		array(
			'labels'           => array(
				'name'          => _x( 'Gaps', 'what a site can not do yet' ),
				'singular_name' => _x( 'Gap', 'what a site can not do yet' ),
			),
			'public'           => false,
			'show_ui'          => false,
			'show_in_rest'     => false,
			'rewrite'          => false,
			'query_var'        => false,
			'can_export'       => true,
			'delete_with_user' => false,
			'supports'         => array( 'title', 'editor', 'author', 'revisions' ),
		)
	);
}

/**
 * Finds a gap.
 *
 * @since 7.3.0
 *
 * @param mixed $key Key of the gap.
 * @return WP_Post|null The gap, or null if this site has none with this key.
 */
function wp_get_gap( $key ): ?WP_Post {
	if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9]{7}$/D', $key ) ) {
		return null;
	}
	$posts = get_posts(
		array(
			'post_type'   => 'wp_gap',
			'post_status' => 'publish',
			'name'        => $key,
			'numberposts' => 1,
		)
	);
	return $posts[0] ?? null;
}

/**
 * Creates a gap.
 *
 * The caller has to check what the user can do.
 *
 * @since 7.3.0
 *
 * @param string $need What somebody wants, and not how.
 * @param string $kind One of `wp_get_gap_kinds()`.
 * @return WP_Post|WP_Error The gap, or an error.
 */
function wp_create_gap( string $need, string $kind ) {
	do {
		// Starts with a letter, so that nothing reads it as a number.
		$key = chr( wp_rand( ord( 'a' ), ord( 'z' ) ) ) . strtolower( wp_generate_password( 7, false ) );
	} while ( wp_get_gap( $key ) );
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'   => 'wp_gap',
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $need ),
				'post_name'   => $key,
				'meta_input'  => array(
					'_gap_kind'   => $kind,
					'_gap_status' => 'open',
				),
			)
		),
		true
	);
	return is_wp_error( $id ) ? $id : get_post( $id );
}

/**
 * Describes a gap.
 *
 * @since 7.3.0
 *
 * @param WP_Post $gap The gap.
 * @return array {
 *     @type string   $key         Its key.
 *     @type string   $need        What somebody wants.
 *     @type string[] $also_called The same need in other words.
 *     @type string   $kind        What can close it.
 *     @type string   $status      Its state.
 *     @type int      $places      How many items on the site have something that stands in for it.
 *     @type array[]  $items       The first of them, each with `type`, `id`, and `title`. Only the ones that the current user
 *                                 can read.
 * }
 */
function wp_describe_gap( WP_Post $gap ): array {
	$keys  = _wp_get_use_keys( 'gap', $gap->post_name );
	$total = array_sum( _wp_count_uses( 'gap', $gap->post_name, $keys )['counts'] );
	// Without a use, this would look for signs of others, which a gap can not have.
	$items = $total ? wp_get_uses( 'gap', $gap->post_name, array( 'per_page' => 5 ) )['items'] : array();
	return array(
		'key'         => $gap->post_name,
		'need'        => $gap->post_title,
		'also_called' => array_values( get_post_meta( $gap->ID, '_gap_wording' ) ),
		'kind'        => (string) get_post_meta( $gap->ID, '_gap_kind', true ),
		'status'      => (string) get_post_meta( $gap->ID, '_gap_status', true ),
		'places'      => $total,
		'items'       => array_map( static fn( array $item ): array => array_intersect_key( $item, array_flip( array( 'type', 'id', 'title' ) ) ), $items ),
	);
}
