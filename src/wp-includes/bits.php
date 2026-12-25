<?php
/**
 * Bits: live values inside a sentence.
 *
 * A bit shows the value of a block bindings source in the middle of rich text:
 * "Written by Ana on March 3". It needs no support from the block that holds it.
 * Every registered source works as a bit, so a value is registered once, with
 * {@see register_block_bindings_source()}.
 *
 * A bit is saved as a `data` element with the name of the source, its arguments,
 * and a readable fallback:
 *
 *     <data class="wp-bit" value="core/post-data" data-field="date" data-format="F j">March 3</data>
 *
 * Rendering replaces the whole element with the current value. The fallback is
 * plain text. It shows when the source is not registered or has no answer, and
 * everywhere the content is read without rendering its blocks.
 *
 * The address of a link can be a bit too. It is in the fragment of the URL:
 *
 *     <a href="https://example.com/tickets#wp-bit=core/post-meta&amp;key=ticket_url">
 *
 * Everything before it is the fallback, so the link always works.
 *
 * A value can keep changing in the browser. For this, a source returns HTML with
 * directives of the Interactivity API, and enqueues its script module:
 *
 *     wp_enqueue_script_module( 'my-plugin/stock' );
 *     return '<span data-wp-interactive="my-plugin" data-wp-text="state.stock">12</span>';
 *
 * Bits render before the page prints its scripts, so the module only loads where
 * the bit is used, also in template parts and patterns.
 *
 * @package WordPress
 * @subpackage Bits
 * @since 7.3.0
 */

/**
 * Replaces the bits of a block with their current values.
 *
 * Also works for a piece of HTML, such as one attribute of a block whose text does
 * not pass the `render_block` filter.
 *
 * Runs on the block that holds them, with its context. No marker is left after
 * that, also not for bits that keep their fallback. The filter runs again for
 * every ancestor of the block, and an ancestor could have the context of another
 * post.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $block_content The rendered block.
 * @param array    $parsed_block  The parsed block.
 * @param WP_Block $block         The block instance.
 * @return string The rendered block without bits.
 */
function _wp_render_block_bits( $block_content, $parsed_block, $block ) {
	if ( ! str_contains( $block_content, 'wp-bit' ) ) {
		return $block_content;
	}

	$block_content = _wp_render_link_bits( $block_content, $block );

	$processor = new WP_Bits_Processor( $block_content );
	$output    = '';
	$at        = 0;

	while ( $bit = $processor->next_bit() ) {
		$output .= substr( $block_content, $at, $bit['start'] - $at );
		$output .= _wp_render_bit( $bit, $block );
		$at      = $bit['end'];
	}

	return $output . substr( $block_content, $at );
}

/**
 * Replaces the bits in the addresses of links with their current values.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $html  The rendered block.
 * @param WP_Block $block The block instance.
 * @return string The rendered block, with links that work.
 */
function _wp_render_link_bits( string $html, WP_Block $block ): string {
	if ( ! str_contains( $html, '#wp-bit=' ) ) {
		return $html;
	}

	$links = new WP_HTML_Tag_Processor( $html );
	while ( $links->next_tag( 'A' ) ) {
		$href = $links->get_attribute( 'href' );
		if ( ! is_string( $href ) || ! str_contains( $href, '#wp-bit=' ) ) {
			continue;
		}

		$url = _wp_render_url_bit( $href, $block );

		// A link without an address is plain text. An empty address would link to the current page.
		if ( '' === $url ) {
			$links->remove_attribute( 'href' );
		} else {
			$links->set_attribute( 'href', $url );
		}
	}

	return $links->get_updated_html();
}

/**
 * Replaces an address that is a bit with its current value.
 *
 * Also for a URL that is not in the HTML of a link, such as one in an attribute
 * of a block.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $url   The saved URL, which has the bit in its fragment.
 * @param WP_Block $block The block that holds the URL.
 * @return string A URL that is not escaped: the current one, or the part before
 *                the bit when there is none. Empty when the value is empty.
 */
function _wp_render_url_bit( string $url, WP_Block $block ): string {
	if ( ! str_contains( $url, '#wp-bit=' ) ) {
		return $url;
	}

	list( $fallback, $query ) = explode( '#wp-bit=', $url, 2 );
	wp_parse_str( "wp-bit=$query", $attributes );
	$attributes = array_filter( $attributes, 'is_string' );

	return _wp_get_bit_url(
		array(
			'name'       => $attributes['wp-bit'] ?? '',
			'attributes' => array_diff_key( $attributes, array( 'wp-bit' => '' ) ),
		),
		$block
	) ?? $fallback;
}

/**
 * Gets the current value of a bit as a URL.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $bit   The `name` of the block bindings source, and its saved `attributes`.
 * @param WP_Block $block The block that holds the bit.
 * @return string|null A URL that is not escaped, or null when the value is not a URL.
 */
function _wp_get_bit_url( array $bit, WP_Block $block ): ?string {
	$source = get_block_bindings_source( $bit['name'] );
	$parsed = $source ? _wp_parse_bit( $source, $bit['attributes'], $block ) : null;

	// A source without fields has no types.
	if ( ! $parsed || ( 'url' !== $parsed['type'] && $source->has_fields() ) ) {
		return null;
	}

	$value = $block->get_block_bindings_source_value( $source, $parsed['args'] );
	if ( ! is_string( $value ) ) {
		return null;
	}

	// The value is HTML, as for a bit in a sentence.
	$url = sanitize_url( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	return '' === $url && '' !== $value ? null : $url;
}

/**
 * Renders one bit.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $bit   The bit, see {@see WP_Bits_Processor::next_bit()}.
 * @param WP_Block $block The block that holds the bit.
 * @return string Safe HTML.
 */
function _wp_render_bit( array $bit, WP_Block $block ): string {
	$html = _wp_get_bit_html( $bit, $block ) ?? esc_html( $bit['fallback'] );

	/**
	 * Filters the HTML of a bit, a live value inside a sentence.
	 *
	 * The value itself can be changed with the {@see 'block_bindings_source_value'} filter.
	 *
	 * @since 7.3.0
	 *
	 * @param string   $html  The escaped HTML that replaces the bit.
	 * @param array    $bit   The bit: the `name` of the block bindings source, and its saved `attributes`.
	 * @param WP_Block $block The block that holds the bit.
	 */
	return apply_filters( 'render_bit', $html, $bit, $block );
}

/**
 * Gets the current value of a bit as HTML.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array    $bit   The bit, see {@see WP_Bits_Processor::next_bit()}.
 * @param WP_Block $block The block that holds the bit.
 * @return string|null Safe HTML, or null when there is no value to show.
 */
function _wp_get_bit_html( array $bit, WP_Block $block ): ?string {
	$source = get_block_bindings_source( $bit['name'] );
	$parsed = $source ? _wp_parse_bit( $source, $bit['attributes'], $block ) : null;

	if ( ! $parsed ) {
		return null;
	}

	$value = $block->get_block_bindings_source_value( $source, $parsed['args'] );
	return _wp_get_bit_value_html( $value, $parsed['type'], $parsed['args'], $bit['is_linked'] );
}

/**
 * Finds the field that a saved bit refers to, and reads its arguments.
 *
 * Anyone who can write a post can write any attribute by hand. When the source
 * declares its fields, only those exist: a setting that the field does not
 * declare is dropped, and one with an invalid value gets its default. A source
 * without fields gets all the attributes as strings.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Block_Bindings_Source $source     The source.
 * @param string[]                 $attributes Saved arguments, keyed by attribute name without `data-`.
 * @param WP_Block|null            $block      Optional. The block that holds the bit. Default null.
 * @return array|null The `type` of the field and the `args` for the source. Null for an unknown field.
 */
function _wp_parse_bit( WP_Block_Bindings_Source $source, array $attributes, ?WP_Block $block = null ): ?array {
	$fields = $block ? $block->get_block_bindings_source_fields( $source ) : $source->get_fields();

	if ( null === $fields ) {
		$args = array();
		foreach ( $attributes as $attribute => $value ) {
			// `start-year` is `startYear`, as in `dataset` in JavaScript.
			$name          = preg_replace_callback( '/-([a-z])/', static fn( $matches ) => strtoupper( $matches[1] ), $attribute );
			$args[ $name ] = $value;
		}
		return array(
			'type' => 'string',
			'args' => $args,
		);
	}

	foreach ( $fields as $field ) {
		foreach ( $field['args'] as $name => $value ) {
			if ( ( $attributes[ _wp_get_bit_attribute_name( $name ) ] ?? null ) !== (string) $value ) {
				continue 2;
			}
		}

		$args = $field['args'];
		foreach ( $field['settings'] as $name => $setting ) {
			$args[ $name ] = $setting['default'] ?? null;
			$value         = $attributes[ _wp_get_bit_attribute_name( $name ) ] ?? null;

			if ( null === $value ) {
				continue;
			}

			$schema = array( 'type' => $setting['type'] ?? 'string' );
			if ( isset( $setting['elements'] ) ) {
				$schema['enum'] = array_column( $setting['elements'], 'value' );
			}
			if ( true === rest_validate_value_from_schema( $value, $schema, $name ) ) {
				$args[ $name ] = rest_sanitize_value_from_schema( $value, $schema, $name );
			}
		}

		return array(
			'type' => $field['type'],
			'args' => $args,
		);
	}

	return null;
}

/**
 * Gets the attribute that saves an argument, without the `data-` prefix.
 *
 * `startYear` is `start-year`, as in `dataset` in JavaScript.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name Name of the argument.
 * @return string Name of the attribute.
 */
function _wp_get_bit_attribute_name( string $name ): string {
	return strtolower( preg_replace( '/[A-Z]/', '-$0', $name ) );
}

/**
 * Gets the HTML for the value of a bit.
 *
 * The value is HTML, as for a bound block. Only elements that are part of a
 * sentence remain, whatever the source returns, so a source does not have to
 * escape its value.
 *
 * @since 7.3.0
 * @access private
 *
 * @param mixed  $value     The value from the source.
 * @param string $type      The type of the field.
 * @param array  $args      The arguments of the source.
 * @param bool   $is_linked Whether the bit is inside a link.
 * @return string|null Safe HTML, or null when the value cannot be shown in a sentence.
 */
function _wp_get_bit_value_html( $value, string $type, array $args, bool $is_linked ): ?string {
	if ( is_array( $value ) && array_filter( $value, 'is_scalar' ) === $value ) {
		$value = wp_sprintf( '%l', $value );
	}

	if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
		return null;
	}

	$value = (string) $value;

	if ( 'date' === $type && '' !== $value ) {
		return _wp_get_bit_date_html( $value, $args['format'] ?? '' );
	}

	$allowed_html = array_intersect_key(
		wp_kses_allowed_html( 'post' ),
		array_flip( array( 'a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'code', 'em', 'i', 'kbd', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u' ) )
	);
	if ( $is_linked ) {
		unset( $allowed_html['a'] );
	}

	// Balanced, so that an open element does not format the rest of the sentence.
	return force_balance_tags( wp_kses( $value, $allowed_html ) );
}

/**
 * Formats a date for a sentence.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $value  A date, with or without time. Without an offset, it is in the timezone of the site.
 * @param string $format A PHP date format, `human-diff` for a relative date, or empty for the format of the site.
 * @return string|null A `time` element, or null when the value is not a date.
 */
function _wp_get_bit_date_html( string $value, string $format ): ?string {
	$date = date_create_immutable( $value, wp_timezone() );
	if ( ! $date ) {
		return null;
	}

	$attributes = '';
	$has_time   = 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value );
	$datetime   = $has_time ? $date->format( 'c' ) : $value;
	$timestamp  = $date->getTimestamp();

	if ( 'human-diff' !== $format ) {
		$text = wp_date( '' === $format ? get_option( 'date_format' ) : $format, $timestamp );
	} else {
		// A date without a time is compared with the current day, not with the current time.
		$now = $has_time ? time() : current_datetime()->setTime( 0, 0 )->getTimestamp();

		if ( $now === $timestamp && ! $has_time ) {
			$text = __( 'today' );
		} elseif ( $timestamp > $now ) {
			/* translators: %s: Human-readable time difference. */
			$text = sprintf( __( '%s from now' ), human_time_diff( $now, $timestamp ) );
		} else {
			/* translators: %s: Human-readable time difference. */
			$text = sprintf( __( '%s ago' ), human_time_diff( $timestamp, $now ) );
		}

		// Keeps counting in the browser.
		wp_enqueue_script_module( '@wordpress/block-library/bits/view' );
		$attributes = sprintf(
			' data-wp-interactive="core/bits" %s data-wp-watch="callbacks.updateRelativeDate"',
			wp_interactivity_data_wp_context(
				array(
					'date'   => $datetime,
					'now'    => time(),
					'offset' => current_datetime()->getOffset(),
				)
			)
		);
	}

	return sprintf(
		'<time datetime="%1$s"%2$s>%3$s</time>',
		esc_attr( $datetime ),
		$attributes,
		esc_html( $text )
	);
}
