<?php
/**
 * WP_Content_Change_Question class
 *
 * @package WordPress
 * @subpackage Abilities_API
 * @since 7.3.0
 */

declare( strict_types=1 );

/**
 * The one question before `core/content-blocks-update-many` changes up to 2,000 items.
 *
 * An app has written the change, maybe because of a text from a stranger. So the question has everything that is going
 * to be saved, and nothing that only the app says about it, such as the name of a new block.
 *
 * @since 7.3.0
 * @access private
 */
final class WP_Content_Change_Question {

	/**
	 * How long it can be. A longer one is refused, because nobody can agree to something that is not there.
	 *
	 * @since 7.3.0
	 */
	private const MAX_LENGTH = 1900;

	/**
	 * How many new addresses it has. With more, it has their sites.
	 *
	 * @since 7.3.0
	 */
	private const MAX_ADDRESSES = 6;

	/**
	 * Attributes of new blocks that are only about the design, or that nobody sees. Addresses in them are in the question.
	 *
	 * @since 7.3.0
	 */
	private const DESIGN_ATTRIBUTES = array( 'align', 'backgroundColor', 'borderColor', 'className', 'fontFamily', 'fontSize', 'gradient', 'layout', 'lock', 'style', 'tagName', 'templateLock', 'textAlign', 'textColor' );

	/**
	 * Returns the question.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $plan The plan of the dry run: its `items`, `examples`, `edits`, which of them do
	 *                                   something (`used`), and the new `addresses`.
	 * @return string Question.
	 */
	public static function get( array $plan ): string {
		$counts = array_count_values( array_column( $plan['items'], 'type' ) );
		arsort( $counts );
		$types = array();
		foreach ( $counts as $type => $count ) {
			$labels  = get_post_type_object( $type )->labels;
			$types[] = 1 === count( $plan['items'] ) ? $labels->singular_name : $labels->name . ': ' . number_format_i18n( $count );
		}
		$titles = array_map( static fn( array $item ): string => self::quote( self::shorten( $item['title'] ) ), $plan['examples'] );
		$count  = count( $plan['items'] );
		$text   = 1 === $count
			/* translators: 1: Title of an item. 2: Its type, such as "Pattern". */
			? sprintf( __( 'Change %1$s (%2$s)?' ), $titles[0], $types[0] )
			/* translators: 1: Number of items. 2: Their types, such as "Posts: 20, Pages: 3". */
			: sprintf( __( 'Change %1$s items (%2$s)?' ), number_format_i18n( $count ), implode( ', ', $types ) );
		$text .= ' ' . self::describe_status( $count, count( wp_list_filter( $plan['items'], array( 'status' => 'publish' ) ) ) );
		foreach ( array_intersect_key( $plan['edits'], $plan['used'] ) as $edit ) {
			$text .= ' ' . self::describe_edit( $edit );
		}
		$text .= self::describe_addresses( $plan['addresses'], $text );
		if ( $count > 1 ) {
			/* translators: %s: Titles of posts. */
			$text .= ' ' . sprintf( __( 'Some of the items are %s.' ), implode( ', ', $titles ) );
		}
		if ( class_exists( 'WP_Ability_Content_Check' ) ) {
			// Other servers and shortcodes in the new texts, so that this is the only question.
			$text .= WP_Ability_Content_Check::get( 'core/content-blocks-update-many', array( 'edits' => $plan['edits'] ) )->describe();
		}
		return $text;
	}

	/**
	 * Says if visitors get the change.
	 *
	 * @since 7.3.0
	 *
	 * @param int $count     Number of items.
	 * @param int $published How many of them are published.
	 * @return string Sentence.
	 */
	private static function describe_status( int $count, int $published ): string {
		if ( 1 === $count ) {
			return $published ? __( 'It is published.' ) : __( 'It is not published.' );
		}
		if ( ! $published ) {
			return __( 'None of them are published.' );
		}
		return $count === $published
			? __( 'All of them are published.' )
			/* translators: %s: Number of items. */
			: sprintf( _n( '%s of them is published.', '%s of them are published.', $published ), number_format_i18n( $published ) );
	}

	/**
	 * Refuses a question that is too long to read.
	 *
	 * @since 7.3.0
	 *
	 * @param string $question The question.
	 * @return WP_Error|null Error, or null if it is fine.
	 */
	public static function get_error( string $question ): ?WP_Error {
		return mb_strlen( $question ) > self::MAX_LENGTH
			? new WP_Error( 'change_too_long', __( 'A person has to read all of this before they agree, and it is too long for one question. Nothing is changed. Do it in parts, with fewer `edits` or shorter texts.' ), array( 'status' => 400 ) )
			: null;
	}

	/**
	 * Adds the addresses that are new in an item.
	 *
	 * They come from the content itself, because several edits can make a link together.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $addresses The ones so far: a `list` of the first ones, and the number for each of the `sites`.
	 * @param string               $before    Content before the change.
	 * @param string               $after     Content after it.
	 * @return array<string, mixed> All of them.
	 */
	public static function add_addresses( array $addresses, string $before, string $after ): array {
		foreach ( array_diff( self::find_addresses( $after ), self::find_addresses( $before ) ) as $address ) {
			$site = preg_match( '~^(?:[a-z][a-z0-9+.-]*:)?[/\\\\]{2,}([^/\\\\?#]+)~i', $address, $matches ) ? strtolower( $matches[1] ) : '';

			$addresses['sites'][ $site ] = ( $addresses['sites'][ $site ] ?? 0 ) + 1;
			if ( count( $addresses['list'] ?? array() ) <= self::MAX_ADDRESSES && ! in_array( $address, $addresses['list'] ?? array(), true ) ) {
				$addresses['list'][] = $address;
			}
		}
		return $addresses;
	}

	/**
	 * Finds the addresses in content.
	 *
	 * @since 7.3.0
	 *
	 * @param string $content Block markup.
	 * @return string[] Addresses, each of them once.
	 */
	private static function find_addresses( string $content ): array {
		$found = wp_extract_urls( $content );
		$tags  = new WP_HTML_Tag_Processor( $content );
		$names = array_merge( wp_kses_uri_attributes(), array( 'srcset', 'ping' ) );
		while ( $tags->next_tag() ) {
			foreach ( $names as $name ) {
				$value   = $tags->get_attribute( $name );
				$found[] = is_string( $value ) ? $value : '';
			}
		}
		$blocks = parse_blocks( $content );
		array_walk_recursive(
			$blocks,
			static function ( $value ) use ( &$found ): void {
				if ( is_string( $value ) && preg_match( '~^\s*(?:[a-z][a-z0-9+.-]*:(?=\S)|[/\\\\])~i', $value ) ) {
					$found[] = $value;
				}
			}
		);
		return array_values( array_unique( array_filter( array_map( 'trim', $found ), 'strlen' ) ) );
	}

	/**
	 * Describes the new addresses.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $addresses See `add_addresses()`.
	 * @param string               $text      The question so far. What is in it already does not have to be there twice.
	 * @return string A sentence with a space before it, or an empty string.
	 */
	private static function describe_addresses( array $addresses, string $text ): string {
		$list = $addresses['list'] ?? array();
		if ( count( $list ) <= self::MAX_ADDRESSES ) {
			$list = array_filter( array_map( array( self::class, 'quote' ), $list ), static fn( string $address ): bool => ! str_contains( $text, mb_substr( $address, 1, -1 ) ) );
			/* translators: %s: Addresses. */
			return $list ? ' ' . sprintf( __( 'It adds these addresses: %s.' ), implode( ', ', $list ) ) : '';
		}
		$sites = array();
		foreach ( $addresses['sites'] as $site => $count ) {
			$sites[] = ( '' === $site ? __( 'this site' ) : self::quote( (string) $site ) ) . ' (' . number_format_i18n( $count ) . ')';
		}
		/* translators: %s: Names of sites with a number, such as "example.org (22)". */
		return ' ' . sprintf( __( 'It adds addresses of these sites: %s.' ), implode( ', ', $sites ) );
	}

	/**
	 * Says what an edit is going to do.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $edit One of the `edits` of the ability.
	 * @return string Sentence.
	 */
	private static function describe_edit( array $edit ): string {
		if ( 'replace' === $edit['action'] ) {
			/* translators: 1: Old text. 2: New text. */
			return sprintf( __( '%1$s becomes %2$s.' ), self::quote( $edit['find'] ), self::quote( $edit['replace'] ) );
		}
		$name  = $edit['block']['name'] ?? '';
		$text  = $edit['block']['text'] ?? '';
		$title = self::get_type( $name );
		if ( '' === $text ) {
			/* translators: %s: Type of blocks, such as "Heading". */
			$block = '' === $name ? __( 'all blocks' ) : sprintf( __( 'each block “%s”' ), trim( $title, '“”' ) );
		} else {
			/* translators: 1: Type of a block, such as "Group". 2: Words in it. */
			$block = '' === $name ? self::quote( $text ) : sprintf( __( '%1$s with %2$s' ), $title, self::quote( $text ) );
		}
		if ( 'remove' === $edit['action'] ) {
			/* translators: %s: A block, such as "Group with “Try it”". */
			return sprintf( __( 'Remove %s.' ), $block );
		}
		if ( 'insert' === $edit['action'] ) {
			$blocks = implode( ', ', array_map( array( self::class, 'describe_block' ), $edit['blocks'] ?? array() ) );
			switch ( isset( $edit['block'] ) ? $edit['position'] ?? 'end' : '' ) {
				case '':
					/* translators: %s: New blocks. */
					return sprintf( __( 'Add %s.' ), $blocks );
				case 'before':
					/* translators: 1: New blocks. 2: A block, such as "Group with “Try it”". */
					return sprintf( __( 'Add %1$s before %2$s.' ), $blocks, $block );
				case 'after':
					/* translators: 1: New blocks. 2: A block, such as "Group with “Try it”". */
					return sprintf( __( 'Add %1$s after %2$s.' ), $blocks, $block );
			}
			/* translators: 1: New blocks. 2: A block, such as "Group with “Try it”". */
			return sprintf( __( 'Add %1$s inside of %2$s.' ), $blocks, $block );
		}
		$attributes = $edit['attributes'] ?? array();
		if ( array( 'content' ) === array_keys( $attributes ) && is_string( $attributes['content'] ) ) {
			/* translators: 1: A block, such as "Heading with “Prices”". 2: Its new text. */
			return sprintf( __( 'Change %1$s to %2$s.' ), $block, self::quote( $attributes['content'] ) );
		}
		$values = array();
		foreach ( $attributes as $key => $value ) {
			$values[] = self::clean( (string) $key ) . ' ' . self::quote( $value );
		}
		/* translators: 1: A block, such as "Heading with “Prices”". 2: Names and values of attributes. */
		return sprintf( __( 'Change %1$s: %2$s.' ), $block, implode( ', ', $values ) );
	}

	/**
	 * Describes a new block with all of its texts and addresses, and the ones of the blocks in it.
	 *
	 * @since 7.3.0
	 *
	 * @param array<string, mixed> $block Block in the format of the abilities.
	 * @return string Type of the block and its texts.
	 */
	private static function describe_block( array $block ): string {
		$texts = array();
		$walk  = static function ( array $block ) use ( &$walk, &$texts ): void {
			$attributes = (array) ( $block['attributes'] ?? array() );
			if ( in_array( $block['name'] ?? '', array( 'core/pattern', 'core/block' ), true ) ) {
				// The content is the one of the site. Only what the app adds has to be there.
				$texts[] = self::get_pattern( (string) ( $attributes['slug'] ?? $attributes['ref'] ?? '' ) );
				unset( $attributes['slug'], $attributes['ref'] );
			}
			$metadata = (array) ( $attributes['metadata'] ?? array() );
			// Only the app says what the name is.
			$attributes['metadata'] = array_diff_key( $metadata, array_flip( array( 'name', 'bindings' ) ) );

			$attributes = array_diff_key( $attributes, array_flip( self::DESIGN_ATTRIBUTES ) );
			array_walk_recursive(
				$attributes,
				static function ( $value ) use ( &$texts ): void {
					if ( is_string( $value ) && '' !== trim( $value ) ) {
						$texts[] = self::quote( $value );
					}
				}
			);
			foreach ( (array) ( $metadata['bindings'] ?? array() ) as $attribute => $binding ) {
				// Visitors see this value, and not the text of the block.
				$binding = (array) $binding;
				/* translators: 1: Name of an attribute, such as "content". 2: Where its value comes from, such as "core/post-meta". 3: Which value of it, such as {"key":"price"}. */
				$texts[] = sprintf( __( '(%1$s comes from %2$s %3$s)' ), self::clean( (string) $attribute ), self::quote( $binding['source'] ?? '' ), self::quote( $binding['args'] ?? '' ) );
			}
			array_map( $walk, (array) ( $block['innerBlocks'] ?? array() ) );
		};
		$walk( $block );
		return self::get_type( (string) ( $block['name'] ?? '' ) ) . rtrim( ' ' . implode( ' ', $texts ) );
	}

	/**
	 * Returns the title of a pattern.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Its name, or its ID.
	 * @return string Title between quotes.
	 */
	private static function get_pattern( string $name ): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
		$post_id = (int) str_replace( 'core/block/', '', $name );
		return self::quote( $pattern['title'] ?? ( $post_id && 'wp_block' === get_post_type( $post_id ) ? get_post_field( 'post_title', $post_id, 'raw' ) : $name ) );
	}

	/**
	 * Returns the title of a block type.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name Its name.
	 * @return string Title, or the name between quotes if there is no such type.
	 */
	private static function get_type( string $name ): string {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		return $type && $type->title ? $type->title : self::quote( $name );
	}

	/**
	 * Puts a value between quotes. There are none in it, so that it can not look like the end.
	 *
	 * All tags are there, except for the ones that only format a text.
	 *
	 * @since 7.3.0
	 *
	 * @param mixed $value Value.
	 * @return string One line of text, not escaped.
	 */
	private static function quote( $value ): string {
		$text = is_string( $value ) ? $value : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$text = (string) preg_replace( array( '~<br\s*/?>~i', '~</?(?:b|code|em|i|kbd|s|strong|sub|sup)>~i' ), array( ' ', '' ), $text );
		return '“' . str_replace( array( '“', '”', '„', '‟' ), '"', self::clean( $text ) ) . '”';
	}

	/**
	 * Takes out what nobody sees, such as characters without a width or ones that turn a text around.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Text.
	 * @return string One line.
	 */
	private static function clean( string $text ): string {
		return trim( (string) preg_replace( '/[\s\p{C}\p{Z}]+/u', ' ', wp_check_invalid_utf8( $text, true ) ) );
	}

	/**
	 * Shortens the title of an item, which is only an example.
	 *
	 * @since 7.3.0
	 *
	 * @param string $text Title.
	 * @return string Title.
	 */
	private static function shorten( string $text ): string {
		$text = self::clean( wp_strip_all_tags( $text ) );
		return mb_strlen( $text ) > 100 ? mb_substr( $text, 0, 99 ) . '…' : $text;
	}
}
