<?php
/**
 * States of a post that its blocks can have their own design for, such as an event that is over.
 *
 * A state is one question about a post. Its answer is yes, no, or a period of time:
 *
 *     wp_register_content_state(
 *         'events/sold-out',
 *         array(
 *             'label'      => __( 'Sold out', 'events' ),
 *             'post_type'  => 'event',
 *             'meta_key'   => 'tickets_left',
 *             'meta_value' => 0,
 *         )
 *     );
 *
 *     wp_register_content_state(
 *         'events/over',
 *         array(
 *             'label'              => __( 'Over', 'events' ),
 *             'post_type'          => 'event',
 *             'get_value_callback' => static fn( WP_Post $post ) => array(
 *                 'from' => strtotime( get_post_meta( $post->ID, 'ends', true ) ),
 *             ),
 *         )
 *     );
 *
 * Every block that shows something of the post can then have styles for the state, in its `style`
 * attribute, and can be left out in it, or only be there in it:
 *
 *     "style": { "-events-over": { "color": { "background": "#eee" } } }
 *     "metadata": { "blockVisibility": { "states": { "post": { "-events-over": false } } } }
 *
 * ## States that nobody has to register
 *
 * - `-empty-<meta key>`: a field of the post is empty. Every meta that blocks can show has it. A block
 *   around several fields can react to each of them, and two at once add up: `-empty-number` and
 *   `-empty-intro` are three more looks. The answer is about the post and not about the blocks inside,
 *   so it is known before anything renders.
 * - `-<taxonomy>-<slug>`: the post has a term, such as `-category-news`. With several slugs, such as
 *   `-category-news--opinion`, one of them is enough. `id-12` is the term 12, for slugs that have other
 *   characters than ASCII letters, numbers and single dashes.
 * - `-first`: the first post of a list, on its first page. A second page has none, because the first
 *   post is special as the newest one, and not because of its place on the screen.
 *
 * Two more are about the blocks in a group, a column or a row of columns, and not about its post. Their
 * `block.json` declares them, and `WP_Block` counts while it renders:
 *
 * - `-empty`: all fields that the blocks inside show are empty. It counts more than `-empty-<meta key>`.
 * - `-no-results`: all lists of posts inside have no posts.
 *
 * When several states of a post have the same style, the last one in this order counts: a group of
 * terms, a single term, an empty field, the registered ones, and the first of a list. Between two
 * equal ones, it is the one that comes first in the alphabet, as in the list of the categories of a
 * post, or the one that was registered last.
 *
 * ## Caches of pages
 *
 * The answer is in the HTML, so it has to be the same for everybody. That is why the callback only
 * gets the post. A state can say that an article is for members, but not that this visitor is one.
 *
 * What changes with time needs a period. The HTML then has the times, and a page from a cache
 * changes in the browser when the time comes. Everything else is as old as the page, like its
 * text. Something that changes without saving the post, such as the last ticket, needs a call of
 * `clean_post_cache()`, which plugins for caches listen to.
 *
 * ## Not a protection
 *
 * A state is only design. What some people must not read must not be in the post for them at all,
 * no matter if its block shows.
 *
 * The editor does the same in `packages/block-editor/src/hooks/content-states.ts`.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Registers a state of posts. Call it on the `init` hook.
 *
 * When a post is in several states with the same style, the one that was registered last counts.
 *
 * @since 7.3.0
 *
 * @param string $name Name with a prefix, such as `events/over`.
 * @param array  $args {
 *     What the state is. It needs a `get_value_callback` or a `meta_key`.
 *
 *     @type string          $label              Name for people, such as "Over".
 *     @type string|string[] $post_type          Optional. Post types that can be in the state. Default all.
 *     @type string          $supports           Optional. Only for post types that support this, such as `thumbnail`.
 *     @type callable        $get_value_callback Gets the `WP_Post`, and returns whether it is in the state. For what
 *                                               changes with time, it returns `array( 'from' => …, 'until' => … )`
 *                                               with one or two timestamps. It must not depend on the visitor.
 *     @type string          $meta_key           Instead of a callback: the meta of the post to compare.
 *     @type mixed           $meta_value         Value of the meta in this state. Default true.
 *     @type bool            $needs_text         Optional. Whether people have to know about the state. The editor then
 *                                               reminds of a text when only the look is different. Default true.
 * }
 * @return bool Whether the state is registered.
 */
function wp_register_content_state( string $name, array $args ): bool {
	if ( ! preg_match( '#^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$#', $name ) ) {
		/* translators: %s: Name of a state. */
		_doing_it_wrong( __FUNCTION__, sprintf( __( 'The name "%s" needs a prefix, such as "my-plugin/over".' ), esc_html( $name ) ), '7.3.0' );
		return false;
	}

	$key = _wp_get_content_state_key( $name );
	if ( isset( WP_Content_States_Registry::$states[ $key ] ) ) {
		/* translators: %s: Name of a state. */
		_doing_it_wrong( __FUNCTION__, sprintf( __( 'The state "%s" is already registered.' ), esc_html( $name ) ), '7.3.0' );
		return false;
	}

	if ( empty( $args['label'] ) || ( ! is_callable( $args['get_value_callback'] ?? null ) && empty( $args['meta_key'] ) ) ) {
		/* translators: %s: Name of a state. */
		_doing_it_wrong( __FUNCTION__, sprintf( __( 'The state "%s" needs a "label", and a "get_value_callback" or a "meta_key".' ), esc_html( $name ) ), '7.3.0' );
		return false;
	}

	WP_Content_States_Registry::$states[ $key ] = array(
		'name'               => $name,
		'label'              => (string) $args['label'],
		'post_types'         => isset( $args['post_type'] ) ? (array) $args['post_type'] : null,
		'supports'           => $args['supports'] ?? null,
		'get_value_callback' => $args['get_value_callback'] ?? null,
		'meta_key'           => $args['meta_key'] ?? null,
		'meta_value'         => $args['meta_value'] ?? true,
		'needs_text'         => (bool) ( $args['needs_text'] ?? true ),
	);

	return true;
}

/**
 * Removes a state of posts.
 *
 * @since 7.3.0
 *
 * @param string $name Name of the state, such as `events/over`.
 * @return bool Whether it was registered.
 */
function wp_unregister_content_state( string $name ): bool {
	$key   = _wp_get_content_state_key( $name );
	$found = isset( WP_Content_States_Registry::$states[ $key ] );
	unset( WP_Content_States_Registry::$states[ $key ] );

	return $found;
}

/**
 * Gets the key of a state in the attributes of blocks. As in the class names of blocks, the prefix
 * of core is left out.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name Name of the state, such as `events/over`.
 * @return string The key, such as `-events-over`.
 */
function _wp_get_content_state_key( string $name ): string {
	return '-' . str_replace( '/', '-', preg_replace( '#^core/#', '', $name ) );
}

/**
 * Gets the states that posts can be in, in the order of their styles.
 *
 * The ones for terms are not in the list, because a site can have thousands of them.
 *
 * @since 7.3.0
 *
 * @param string|null $post_type Optional. Only the states of this post type.
 * @return array[] The states, by their key in the attributes of blocks.
 */
function wp_get_content_states( ?string $post_type = null ): array {
	$states = array();
	foreach ( array_keys( _wp_get_fields_with_empty_state() ) as $key ) {
		$states[ $key ] = _wp_get_content_state( $key );
	}
	$states += WP_Content_States_Registry::$states;
	$states += array( '-first' => _wp_get_content_state( '-first' ) );
	uasort( $states, '_wp_compare_content_states' );

	return null === $post_type ? $states : array_filter( $states, static fn( $state ) => _wp_can_be_in_content_state( $state, $post_type ) );
}

/**
 * Checks if posts of a type can be in a state.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array  $state     The state.
 * @param string $post_type The post type.
 * @return bool Whether they can be.
 */
function _wp_can_be_in_content_state( array $state, string $post_type ): bool {
	return ( ! $state['post_types'] || in_array( $post_type, $state['post_types'], true ) ) &&
		( ! $state['supports'] || post_type_supports( $post_type, $state['supports'] ) );
}

/**
 * Gets the fields of posts that blocks can show, by the state in which they are empty.
 *
 * A field that is only on or off is never empty.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] {
 *     The fields by the key of the state, such as `-empty-opening-hours`.
 *
 *     @type string        $meta_key   The meta key, such as `opening_hours`.
 *     @type string        $label      Name for people.
 *     @type string[]|null $post_types Post types with the field. Null for all of them.
 * }
 */
function _wp_get_fields_with_empty_state(): array {
	$fields = array();
	foreach ( array_merge( array( '' ), array_values( get_post_types() ) ) as $post_type ) {
		foreach ( get_registered_meta_keys( 'post', $post_type ) as $name => $meta ) {
			if ( empty( $meta['show_in_rest'] ) || 'boolean' === $meta['type'] || 'footnotes' === $name || is_protected_meta( $name, 'post' ) ) {
				continue;
			}
			$key   = '-empty-' . trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
			$field = $fields[ $key ] ?? array(
				'meta_key'   => $name,
				'label'      => empty( $meta['label'] ) ? $name : $meta['label'],
				'post_types' => array(),
			);
			if ( $field['meta_key'] === $name && null !== $field['post_types'] ) {
				$field['post_types'] = '' === $post_type ? null : array_merge( $field['post_types'], array( $post_type ) );
				$fields[ $key ]      = $field;
			}
		}
	}

	return $fields;
}

/**
 * Checks if a field has nothing to show. A group is empty when all of its parts are.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $value The value.
 * @return bool Whether it is empty.
 */
function _wp_is_empty_field( $value ): bool {
	return is_array( $value )
		? array_all( $value, '_wp_is_empty_field' )
		: null === $value || false === $value || '' === trim( (string) ( is_scalar( $value ) ? $value : 'object' ) );
}

/**
 * Gets one state of posts by its key, also when nobody registered it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $key Key of the state, such as `-no-image` or `-category-news`.
 * @return array|null The state, or null when there is none with this key.
 */
function _wp_get_content_state( string $key ): ?array {
	if ( isset( WP_Content_States_Registry::$states[ $key ] ) ) {
		return WP_Content_States_Registry::$states[ $key ];
	}

	$state = array(
		'name'       => $key,
		'label'      => '',
		'post_types' => null,
		'supports'   => null,
		'needs_text' => false,
	);

	if ( '-first' === $key ) {
		return array(
			'label' => __( 'First in the list' ),
			'type'  => 'first',
		) + $state;
	}

	if ( str_starts_with( $key, '-empty-' ) ) {
		$field = _wp_get_fields_with_empty_state()[ $key ] ?? null;

		return $field ? array(
			'type'  => 'empty',
			/* translators: %s: Name of a field, such as "Number". */
			'label' => sprintf( __( '%s is empty' ), $field['label'] ),
		) + $field + $state : null;
	}

	// Of the taxonomies `genre` and `genre-group`, the longer name counts.
	$found = '';
	foreach ( _wp_get_taxonomies_with_content_states() as $taxonomy ) {
		$prefix = '-' . str_replace( '_', '-', $taxonomy ) . '-';
		if ( str_starts_with( $key, $prefix ) && strlen( $taxonomy ) > strlen( $found ) ) {
			$found = $taxonomy;
			$terms = explode( '--', substr( $key, strlen( $prefix ) ) );
		}
	}

	return '' === $found || in_array( '', $terms, true ) ? null : array(
		'type'       => 'terms',
		'label'      => get_taxonomy( $found )->labels->singular_name . ': ' . implode( ', ', $terms ),
		'taxonomy'   => $found,
		'terms'      => $terms,
		'post_types' => get_taxonomy( $found )->object_type,
	) + $state;
}

/**
 * Gets the taxonomies whose terms are states of posts.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string[] Their names.
 */
function _wp_get_taxonomies_with_content_states(): array {
	return array_values(
		get_taxonomies(
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		)
	);
}

/**
 * Gets the part of a key that stands for a term.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Term $term The term.
 * @return string Its slug, or `id-` and its ID when the slug can not be in the name of a state.
 */
function _wp_get_term_in_content_state( WP_Term $term ): string {
	return preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $term->slug ) ? $term->slug : "id-$term->term_id";
}

/**
 * Checks if the terms of a state exist, so that someone hears about a wrong slug.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $key Key of the state.
 * @return bool False when one of its terms does not exist. True for all other states.
 */
function _wp_has_terms_of_content_state( string $key ): bool {
	$state = _wp_get_content_state( $key );

	return array_all(
		$state['terms'] ?? array(),
		static fn( $term ) => get_term_by( 'slug', $term, $state['taxonomy'] ) || ( preg_match( '/^id-(\d+)$/', $term, $matches ) && get_term( (int) $matches[1], $state['taxonomy'] ) instanceof WP_Term )
	);
}

/**
 * Compares two states by the order of their styles. The one that counts comes last.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $a A state.
 * @param array $b Another one.
 * @return int As in `usort()`.
 */
function _wp_compare_content_states( array $a, array $b ): int {
	$get_rank = static fn( $state ) => array(
		array_search( $state['type'] ?? '', array( 'terms', 'empty', '', 'first' ), true ),
		-count( $state['terms'] ?? array() ),
	);

	$get_place = static fn( $state ) => array_search( _wp_get_content_state_key( $state['name'] ), array_keys( WP_Content_States_Registry::$states ), true );

	// The second name is first, so that the first one in the alphabet is the last one.
	return array( $get_rank( $a ), $get_place( $a ), $b['name'] ) <=> array( $get_rank( $b ), $get_place( $b ), $a['name'] );
}

/**
 * Asks whether a post is in a state.
 *
 * @since 7.3.0
 *
 * @param string       $key      Key of the state, such as `-events-over`.
 * @param WP_Post|null $post     The post.
 * @param bool         $is_first Optional. Whether it is the first one of a list. Default false.
 * @return bool|array {
 *     The answer when it is final, or the times when it changes.
 *
 *     @type int|null $from  Timestamp of when the state starts. Null when it has started.
 *     @type int|null $until Timestamp of when it ends. Null when it does not end.
 * }
 */
function wp_get_content_state_value( string $key, ?WP_Post $post, bool $is_first = false ) {
	$state = $post ? _wp_get_content_state( $key ) : null;
	if ( ! $state || ! _wp_can_be_in_content_state( $state, $post->post_type ) ) {
		return false;
	}

	switch ( $state['type'] ?? '' ) {
		case 'first':
			return $is_first;
		case 'empty':
			return _wp_is_empty_field( get_post_meta( $post->ID, $state['meta_key'], true ) );
		case 'terms':
			// `WP_Query` has loaded the terms of all posts of a list at once.
			$terms = get_the_terms( $post, $state['taxonomy'] );
			return is_array( $terms ) && array() !== array_intersect( $state['terms'], array_map( '_wp_get_term_in_content_state', $terms ) );
	}

	if ( $state['get_value_callback'] ) {
		try {
			$value = call_user_func( $state['get_value_callback'], $post );
		} catch ( Throwable $error ) {
			// One plugin does not break the page.
			wp_trigger_error( __FUNCTION__, $state['name'] . ': ' . $error->getMessage() );
			return false;
		}
	} else {
		$stored = get_post_meta( $post->ID, $state['meta_key'], true );
		$value  = is_bool( $state['meta_value'] )
			? (bool) $stored === $state['meta_value']
			: is_scalar( $stored ) && (string) $stored === (string) $state['meta_value'];
	}

	if ( ! is_array( $value ) ) {
		return (bool) $value;
	}

	$from  = $value['from'] ?? null;
	$until = $value['until'] ?? null;
	// A date that nobody entered is `false` from `strtotime()`, and nothing is over then.
	if ( ( null === $from && null === $until ) || ( null !== $from && ! is_numeric( $from ) ) || ( null !== $until && ! is_numeric( $until ) ) ) {
		return false;
	}

	$now  = time();
	$from = null === $from || $from <= $now ? null : (int) $from;
	if ( null === $until ) {
		return null === $from ? true : array(
			'from'  => $from,
			'until' => null,
		);
	}

	return $until <= $now || ( null !== $from && $until <= $from ) ? false : array(
		'from'  => $from,
		'until' => (int) $until,
	);
}

/**
 * Checks if a state applies now.
 *
 * @since 7.3.0
 * @access private
 *
 * @param bool|array $value The answer of `wp_get_content_state_value()`.
 * @return bool Whether the post is in the state.
 */
function _wp_is_in_content_state( $value ): bool {
	return is_array( $value ) ? null === $value['from'] : $value;
}

/**
 * Gets all states that a single block can have styles for: the ones that its type declares, and
 * the ones of the post around it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Block_Type|null $block_type The block type.
 * @param mixed              $style      Styles of the block. Only the states of the post in it are returned.
 * @return array[] The states, as `wp_get_block_custom_states()` returns them.
 */
function _wp_get_states_of_single_block( $block_type, $style ): array {
	$states = wp_get_block_custom_states( $block_type );
	foreach ( _wp_get_used_content_states( $style ) as $key => $state ) {
		// When both have the same name, the one of the block counts.
		$states += array(
			$key => array(
				'selector' => _wp_get_content_state_selector( $key ),
				'is_inner' => false,
				'label'    => $state['label'],
			),
		);
	}

	// When all fields are empty, each single one is too. The design for all of them counts then.
	$empty = array_intersect_key( $states, array( '-empty' => true ) );

	return array_diff_key( $states, $empty ) + $empty;
}

/**
 * Finds the states of posts in the styles of a block, also in those for a screen size.
 *
 * Most blocks have none, and then this is only a look at a few keys.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $style   The styles.
 * @param array $visible Optional. The states that decide whether the block shows, by their key.
 * @return array[] The states, by their key and in the order of their styles.
 */
function _wp_get_used_content_states( $style, array $visible = array() ): array {
	$used  = $visible;
	$style = is_array( $style ) ? $style : array();
	foreach ( $style as $key => $part ) {
		if ( is_array( $part ) ) {
			$used += str_starts_with( (string) $key, '@' ) ? $part : array( $key => true );
		}
	}

	$states = array();
	foreach ( array_keys( $used ) as $key ) {
		$state = str_starts_with( (string) $key, '-' ) ? _wp_get_content_state( $key ) : null;
		if ( $state ) {
			$states[ $key ] = $state;
		}
	}
	if ( count( $states ) > 1 ) {
		uasort( $states, '_wp_compare_content_states' );
	}

	return $states;
}

/**
 * Gets the selector of a block whose post is in a state.
 *
 * It is the block itself, and not something around it: in a query inside of a card, a post would
 * otherwise get the state of the card.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $key Key of the state.
 * @return string The selector.
 */
function _wp_get_content_state_selector( string $key ): string {
	return sprintf( '[data-wp-state~="%s"]', substr( $key, 1 ) );
}

/**
 * Gets which states of its post decide whether a block shows.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed         $config The part `post` of `blockVisibility.states`. False hides the block in a state, and true
 *                              shows it only there.
 * @param WP_Block|null $block  The block.
 * @return array {
 *     What is known now, and what the browser finds out later.
 *
 *     @type bool     $is_hidden  Whether the block is hidden for good.
 *     @type bool     $is_shown   Whether the block is in a state that it only shows in, for good.
 *     @type string[] $hidden_in  Selectors of states that hide the block, and that can still change.
 *     @type string[] $shown_in   Selectors of states that it only shows in, and that can still change.
 *     @type bool     $is_limited Whether it only shows in some states.
 * }
 */
function _wp_get_visibility_in_content_states( $config, ?WP_Block $block ): array {
	$visibility = array(
		'is_hidden'  => false,
		'is_shown'   => false,
		'hidden_in'  => array(),
		'shown_in'   => array(),
		'is_limited' => false,
	);
	$post       = $block ? $block->get_post() : null;
	$is_first   = $block && $block->is_first_in_list();
	foreach ( is_array( $config ) ? $config : array() as $key => $shows ) {
		if ( ! is_bool( $shows ) ) {
			continue;
		}
		$value                    = wp_get_content_state_value( (string) $key, $post, $is_first );
		$visibility['is_limited'] = $visibility['is_limited'] || $shows;
		if ( is_array( $value ) ) {
			$visibility[ $shows ? 'shown_in' : 'hidden_in' ][] = _wp_get_content_state_selector( $key );
		} elseif ( $value ) {
			$visibility[ $shows ? 'is_shown' : 'is_hidden' ] = true;
		}
	}

	return $visibility;
}

/**
 * Says in the HTML of a block which states its post is in. Only blocks with a design for a state
 * have this.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string        $block_content HTML of the block.
 * @param array         $block         The parsed block.
 * @param WP_Block|null $instance      The block.
 * @return string The HTML.
 */
function _wp_render_content_states( $block_content, $block, $instance = null ) {
	$visible = $block['attrs']['metadata']['blockVisibility']['states']['post'] ?? null;
	$used    = _wp_get_used_content_states( $block['attrs']['style'] ?? null, is_array( $visible ) ? $visible : array() );
	// States of the block and not of the post, see the `block.json` of the Group block.
	$own = array();
	if ( $instance && ( $instance->has_only_empty_queries || $instance->has_only_empty_fields ) ) {
		$declared = wp_get_block_custom_states( $instance->block_type );
		foreach ( array(
			'no-results' => $instance->has_only_empty_queries,
			'empty'      => $instance->has_only_empty_fields,
		) as $name => $is_in ) {
			if ( $is_in && str_contains( $declared[ "-$name" ]['selector'] ?? '', '[data-wp-state' ) ) {
				$own[] = $name;
			}
		}
	}
	if ( ( ! $used && ! $own ) || ! $block_content || ! $instance ) {
		return $block_content;
	}

	$post   = $instance->get_post();
	$states = $own;
	$times  = array();
	foreach ( array_keys( $used ) as $key ) {
		$value = wp_get_content_state_value( $key, $post, $instance->is_first_in_list() );
		$name  = substr( $key, 1 );
		if ( _wp_is_in_content_state( $value ) ) {
			$states[] = $name;
		}
		if ( is_array( $value ) ) {
			$times[ $name ] = array( $value['from'], $value['until'] );
		}
	}

	$processor = new WP_HTML_Tag_Processor( $block_content );
	if ( ( ! $states && ! $times ) || ! $processor->next_tag() ) {
		return $block_content;
	}
	$processor->set_attribute( 'data-wp-state', implode( ' ', $states ) );
	if ( $times ) {
		$processor->set_attribute( 'data-wp-state-times', wp_json_encode( $times ) );
		// Only a page that will change has the script.
		if ( ! has_action( 'wp_footer', '_wp_print_content_states_script' ) ) {
			add_action( 'wp_footer', '_wp_print_content_states_script' );
		}
	}

	return $processor->get_updated_html();
}
add_filter( 'render_block', '_wp_render_content_states', 10, 3 );

/**
 * Gets the class for an item of a list whose card has another size in a state, such as two columns for
 * the first one.
 *
 * The card has this in its styles, `"-first": { "layout": { "columnSpan": 2 } }`, but the item around it
 * is what is in the grid.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array   $parsed_block The parsed block with the template of the items.
 * @param WP_Post $post         The post of the item.
 * @param bool    $is_first     Whether it is the first one of the list.
 * @return string The class, or an empty string.
 */
function _wp_get_class_of_list_item( array $parsed_block, WP_Post $post, bool $is_first ): string {
	$grid = $parsed_block['attrs']['layout'] ?? array();
	if ( 'grid' !== ( $grid['type'] ?? '' ) ) {
		return '';
	}

	$layout = array();
	foreach ( $parsed_block['innerBlocks'] as $card ) {
		$style = $card['attrs']['style'] ?? null;
		foreach ( array_keys( _wp_get_used_content_states( $style ) ) as $key ) {
			$spans = array_intersect_key( wp_get_layout_child_values( $style[ $key ]['layout'] ?? null ), array_flip( array( 'columnSpan', 'rowSpan' ) ) );
			if ( $spans && _wp_is_in_content_state( wp_get_content_state_value( $key, $post, $is_first ) ) ) {
				$layout = array_merge( $layout, $spans );
			}
		}
	}
	if ( ! $layout ) {
		return '';
	}

	$columns       = (int) ( $grid['columnCount'] ?? 0 );
	$is_responsive = ! $columns || ! empty( $grid['minimumColumnWidth'] );
	if ( $columns && isset( $layout['columnSpan'] ) ) {
		$layout['columnSpan'] = min( (int) $layout['columnSpan'], $columns );
	}
	$class = wp_unique_id_from_values( array( $layout, $grid ), 'wp-container-content-' );
	$rules = wp_get_child_layout_style_rules( ".$class", $layout, $grid );
	if ( ! $is_responsive ) {
		// A list with a fixed number of columns has only one on a phone, see the styles of the Post Template block.
		$rules = array_map( static fn( $rule ) => array( 'rules_group' => '@media not all and (max-width: 600px)' ) + $rule, $rules );
	}
	wp_style_engine_get_stylesheet_from_css_rules(
		$rules,
		array(
			'context'  => 'block-supports',
			'prettify' => false,
		)
	);

	return $class;
}

/**
 * Tells the block editor which states there are.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $settings Settings of the editor.
 * @return array The settings.
 */
function _wp_add_content_states_to_editor( $settings ) {
	$post_types                = array_values( get_post_types( array( 'show_in_rest' => true ) ) );
	$settings['contentStates'] = array();
	foreach ( wp_get_content_states() as $key => $state ) {
		$settings['contentStates'][] = array(
			'name'      => $key,
			'label'     => $state['label'],
			'postTypes' => array_values( array_filter( $post_types, static fn( $post_type ) => _wp_can_be_in_content_state( $state, $post_type ) ) ),
			'needsText' => $state['needs_text'],
		) + ( isset( $state['type'] ) && 'empty' === $state['type'] ? array( 'metaKey' => $state['meta_key'] ) : array() );
	}

	// The states of the terms, without the terms.
	$settings['contentStateTaxonomies'] = array();
	foreach ( _wp_get_taxonomies_with_content_states() as $name ) {
		$taxonomy                             = get_taxonomy( $name );
		$settings['contentStateTaxonomies'][] = array(
			'name'      => $name,
			'label'     => $taxonomy->labels->singular_name,
			'postTypes' => array_values( array_intersect( $taxonomy->object_type, $post_types ) ),
		);
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', '_wp_add_content_states_to_editor' );

/**
 * Prints the script that changes the states of a page when the time comes.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_content_states_script(): void {
	$script = (string) file_get_contents( ABSPATH . WPINC . '/js/content-states' . ( SCRIPT_DEBUG ? '' : '.min' ) . '.js' );
	wp_print_inline_script_tag( trim( $script ), array( 'id' => 'wp-content-states-js' ) );
}

/**
 * Registers the states that posts of every site can be in.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_core_content_states(): void {
	wp_register_content_state(
		'core/no-image',
		array(
			'label'              => __( 'No image' ),
			'supports'           => 'thumbnail',
			'needs_text'         => false,
			'get_value_callback' => static fn( WP_Post $post ) => ! has_post_thumbnail( $post ),
		)
	);
	wp_register_content_state(
		'core/no-excerpt',
		array(
			'label'              => __( 'No excerpt' ),
			'supports'           => 'excerpt',
			'needs_text'         => false,
			'get_value_callback' => static fn( WP_Post $post ) => '' === trim( $post->post_excerpt ),
		)
	);
	wp_register_content_state(
		'core/sticky',
		array(
			'label'              => __( 'Sticky' ),
			'post_type'          => 'post',
			'get_value_callback' => static fn( WP_Post $post ) => is_sticky( $post->ID ),
		)
	);
	wp_register_content_state(
		'core/updated',
		array(
			'label'              => __( 'Updated' ),
			// Someone who corrects a typo on the first day did not update the post.
			'get_value_callback' => static fn( WP_Post $post ) => (int) get_post_timestamp( $post, 'modified' ) - (int) get_post_timestamp( $post ) > DAY_IN_SECONDS,
		)
	);
	wp_register_content_state(
		'core/protected',
		array(
			'label'              => __( 'Password protected' ),
			// The same for everyone, also for someone who has entered the password.
			'get_value_callback' => static fn( WP_Post $post ) => '' !== $post->post_password,
		)
	);
}
add_action( 'init', '_wp_register_core_content_states', 5 );
