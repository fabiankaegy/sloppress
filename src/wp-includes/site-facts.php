<?php
/**
 * Site facts: values that a site repeats in many places.
 *
 * A fact is something like a phone number, the price of a ticket or a date. It is
 * kept once, and every text can use it as a bit, so a change in one place changes
 * all of them.
 *
 * The facts of a site are in the `site_facts` option. The Site Facts screen and
 * the block editor change them. A plugin can add facts that it knows, with
 * {@see wp_register_site_fact()}.
 *
 * @package WordPress
 * @subpackage Site_Facts
 * @since 7.3.0
 */

/**
 * Registers a fact that a plugin knows.
 *
 * People can use it in every text. On the Site Facts screen it is read-only. A
 * fact that is registered again replaces the one before.
 *
 *     wp_register_site_fact(
 *         'my-plugin/members',
 *         array(
 *             'label'              => __( 'Members', 'my-plugin' ),
 *             'get_value_callback' => 'my_plugin_count_members',
 *         )
 *     );
 *
 * @since 7.3.0
 *
 * @global array[] $wp_registered_site_facts The facts of plugins, by key.
 *
 * @param string $key  Identifies the fact in the content. It needs a prefix, such as `my-plugin/members`.
 * @param array  $args {
 *     The fact.
 *
 *     @type string   $label              The name of the fact.
 *     @type string   $type               Optional. `string`, `date` or `url`. Default 'string'.
 *     @type callable $get_value_callback Returns the value as plain text. A date is written as YYYY-MM-DD.
 * }
 * @return bool Whether the fact was registered.
 */
function wp_register_site_fact( string $key, array $args ): bool {
	global $wp_registered_site_facts;

	if ( ! preg_match( '~^[a-z0-9-]+/[a-z0-9-]+$~', $key ) || ! is_string( $args['label'] ?? null ) || ! is_callable( $args['get_value_callback'] ?? null ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			__( 'A site fact needs a key with a prefix, such as "my-plugin/members", a label, and a function that returns its value.' ),
			'7.3.0'
		);
		return false;
	}

	$wp_registered_site_facts[ $key ] = array(
		'key'                => $key,
		'label'              => $args['label'],
		'type'               => $args['type'] ?? 'string',
		'get_value_callback' => $args['get_value_callback'],
	);
	return true;
}

/**
 * Removes a fact that a plugin registered.
 *
 * @since 7.3.0
 *
 * @global array[] $wp_registered_site_facts The facts of plugins, by key.
 *
 * @param string $key The key of the fact.
 * @return bool Whether there was such a fact.
 */
function wp_unregister_site_fact( string $key ): bool {
	global $wp_registered_site_facts;

	$is_registered = isset( $wp_registered_site_facts[ $key ] );
	unset( $wp_registered_site_facts[ $key ] );
	return $is_registered;
}

/**
 * Gets all facts: the ones of the site, and after them the ones of plugins.
 *
 * A fact that was removed stays for as long as something uses it, so that these
 * texts do not change. Nobody can choose it anymore.
 *
 * @since 7.3.0
 *
 * @global array[] $wp_registered_site_facts The facts of plugins, by key.
 *
 * @param bool $with_removed Optional. Whether to include facts that were removed, which
 *                           have `removed` set to true. Default false.
 * @return array[] The facts by key, each with a `key`, a `label` and a `type`. A fact
 *                 of the site has a `value`, and one of a plugin a `get_value_callback`.
 */
function wp_get_site_facts( bool $with_removed = false ): array {
	global $wp_registered_site_facts;

	$facts = array_column( get_option( 'site_facts', array() ), null, 'key' );
	if ( ! $with_removed ) {
		$facts = array_filter( $facts, static fn( $fact ) => empty( $fact['removed'] ) );
	}
	return $facts + (array) $wp_registered_site_facts;
}

/**
 * Gets the value of a fact, also of one that was removed.
 *
 * @since 7.3.0
 *
 * @param string $key The key of the fact.
 * @return string|null The value as plain text, or null when there is no such fact.
 */
function wp_get_site_fact_value( string $key ): ?string {
	$fact = wp_get_site_facts( true )[ $key ] ?? null;
	if ( ! $fact ) {
		return null;
	}

	$value = isset( $fact['get_value_callback'] ) ? call_user_func( $fact['get_value_callback'] ) : $fact['value'];
	return is_scalar( $value ) ? (string) $value : null;
}

/**
 * Registers the setting with the facts of the site.
 *
 * It is not in the group of a settings page, because that would empty it when
 * someone saves the page.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_site_facts_setting() {
	register_setting(
		'site_facts',
		'site_facts',
		array(
			'type'              => 'array',
			'label'             => __( 'Site facts' ),
			'description'       => __( 'Values that every text of the site can use, such as a phone number.' ),
			'default'           => array(),
			'sanitize_callback' => '_wp_sanitize_site_facts',
			'show_in_rest'      => array(
				'schema' => array(
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'key'     => array(
								'description' => __( 'Identifies the fact in the content. It is made from the label when it is missing.' ),
								'type'        => 'string',
							),
							'label'   => array(
								'type' => 'string',
							),
							'type'    => array(
								'type'    => 'string',
								'enum'    => array( 'string', 'date', 'url' ),
								'default' => 'string',
							),
							'value'   => array(
								'description' => __( 'The value. A date is written as YYYY-MM-DD.' ),
								'type'        => 'string',
							),
							'removed' => array(
								'description' => __( 'Whether the fact was removed, and only stays for the texts that use it.' ),
								'type'        => 'boolean',
							),
						),
						'additionalProperties' => false,
					),
				),
			),
		)
	);
}

/**
 * Sanitizes the facts of the site.
 *
 * A fact keeps its key when its label changes, because the content refers to it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed $facts The facts.
 * @return array[] A list of facts, each with a `key`, `label`, `type`, and `value`,
 *                 and with `removed` when it was removed.
 */
function _wp_sanitize_site_facts( $facts ): array {
	$facts  = is_array( $facts ) ? $facts : array();
	$result = array();
	$keys   = array_filter( array_column( $facts, 'key' ) );

	foreach ( $facts as $fact ) {
		$fact = array_map( 'sanitize_text_field', array_filter( (array) $fact, 'is_scalar' ) );
		// It encodes a single `<`, but this is plain text.
		$fact  = str_replace( '&lt;', '<', $fact );
		$type  = $fact['type'] ?? '';
		$value = $fact['value'] ?? '';
		$label = $fact['label'] ?? '';
		$label = '' === $label ? $value : $label;

		if ( '' === $label ) {
			continue;
		}

		if ( 'url' === $type ) {
			$value = sanitize_url( $value );
		} elseif ( 'date' === $type ) {
			$date  = '' === $value ? false : date_create_immutable( $value );
			$value = $date ? $date->format( 'Y-m-d' ) : '';
		} else {
			$type = 'string';
		}

		$key = $fact['key'] ?? '';
		if ( '' === $key || isset( $result[ $key ] ) ) {
			// Readable in every script, as `phone` or `電話`.
			$base = urldecode( sanitize_title( $label, 'fact' ) );
			$key  = $base;
			for ( $number = 2; isset( $result[ $key ] ) || in_array( $key, $keys, true ); $number++ ) {
				$key = "$base-$number";
			}
		}

		$result[ $key ] = compact( 'key', 'label', 'type', 'value' );
		if ( rest_sanitize_boolean( $fact['removed'] ?? false ) ) {
			$result[ $key ]['removed'] = true;
		}
	}

	return array_values( $result );
}

/**
 * Finds the facts that a piece of content uses.
 *
 * A fact can be in a text, in the address of a link, and in the bindings of a
 * block. All of them can also be in an attribute of a block.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The content of a post.
 * @return string[] The keys of the facts.
 */
function _wp_find_site_facts( string $content ): array {
	if ( ! str_contains( $content, 'core/site-facts' ) ) {
		return array();
	}

	$keys = array();
	$read = static function ( $value ) use ( &$read, &$keys ) {
		if ( is_array( $value ) ) {
			if ( 'core/site-facts' === ( $value['source'] ?? null ) ) {
				$keys[] = $value['args']['key'] ?? null;
			}
			array_map( $read, $value );
			return;
		}
		if ( ! is_string( $value ) || ! str_contains( $value, 'core/site-facts' ) ) {
			return;
		}

		$processor = new WP_Bits_Processor( $value );
		while ( $bit = $processor->next_bit() ) {
			if ( 'core/site-facts' === $bit['name'] ) {
				$keys[] = $bit['attributes']['key'] ?? null;
			}
		}
		if ( preg_match_all( '~#wp-bit=(core/site-facts&[^\s"\'<>]*)~', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $matches ) ) {
			foreach ( $matches[1] as $query ) {
				wp_parse_str( $query, $attributes );
				$keys[] = $attributes['key'] ?? null;
			}
		}
	};
	$read( parse_blocks( $content ) );

	return array_values( array_unique( array_filter( $keys, 'is_string' ) ) );
}

/**
 * Remembers which facts a post uses.
 *
 * There is a row in the post meta for each fact. So the Site Facts screen can count
 * the posts with the index of that table, and does not have to search the content
 * of all posts. Posts without facts have no rows.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int     $post_id The ID of the post.
 * @param WP_Post $post    The post.
 */
function _wp_update_site_facts_of_post( $post_id, $post ) {
	if ( 'revision' === $post->post_type ) {
		return;
	}

	$old = get_post_meta( $post_id, '_wp_site_fact' );
	$new = _wp_find_site_facts( $post->post_content );
	foreach ( array_diff( $old, $new ) as $key ) {
		delete_post_meta( $post_id, '_wp_site_fact', wp_slash( $key ) );
	}
	foreach ( array_diff( $new, $old ) as $key ) {
		add_post_meta( $post_id, '_wp_site_fact', wp_slash( $key ) );
	}
}

/**
 * Finds the block widgets that use facts.
 *
 * They are all in one option, so there is no need to remember them.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array[] For each widget with facts, its `content` and the `keys` of the facts.
 */
function _wp_get_widgets_with_site_facts(): array {
	$widgets = array();
	foreach ( (array) get_option( 'widget_block', array() ) as $widget ) {
		$content = is_array( $widget ) && is_string( $widget['content'] ?? null ) ? $widget['content'] : '';
		$keys    = _wp_find_site_facts( $content );
		if ( $keys ) {
			$widgets[] = compact( 'content', 'keys' );
		}
	}
	return $widgets;
}

/**
 * Counts the places that use each fact: posts of all types, and block widgets.
 *
 * A template, a synced pattern or a menu counts as one, no matter how often it shows.
 *
 * @since 7.3.0
 * @access private
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @param bool $with_trash Optional. Whether to count what is in the trash. Default false.
 * @return int[] The number of places, by the key of the fact. Facts that nothing uses are not in it.
 */
function _wp_count_site_facts_usage( bool $with_trash = false ): array {
	global $wpdb;

	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.meta_value AS fact, COUNT(*) AS places
			FROM $wpdb->postmeta AS m
			INNER JOIN $wpdb->posts AS p ON p.ID = m.post_id
			WHERE m.meta_key = '_wp_site_fact' AND p.post_status NOT IN ( 'auto-draft', %s )
			GROUP BY m.meta_value",
			$with_trash ? 'auto-draft' : 'trash'
		)
	);
	$usage = array_map( 'intval', wp_list_pluck( $rows, 'places', 'fact' ) );
	foreach ( _wp_get_widgets_with_site_facts() as $widget ) {
		foreach ( $widget['keys'] as $key ) {
			$usage[ $key ] = ( $usage[ $key ] ?? 0 ) + 1;
		}
	}
	return $usage;
}
