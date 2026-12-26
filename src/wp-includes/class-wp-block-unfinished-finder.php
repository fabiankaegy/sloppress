<?php
/**
 * Blocks API: WP_Block_Unfinished_Finder class
 *
 * @package WordPress
 * @subpackage Blocks
 * @since 7.3.0
 */

/**
 * Finds what somebody forgot in a post: buttons without a link, links that lead to nothing, and a second main heading.
 *
 * @since 7.3.0
 *
 * @access private
 */
final class WP_Block_Unfinished_Finder {

	/**
	 * What is wrong with addresses, by address.
	 *
	 * @since 7.3.0
	 * @var array<string, string>
	 */
	private static $links = array();

	/**
	 * How many main headings there are so far.
	 *
	 * @since 7.3.0
	 * @var int
	 */
	private $headings = 0;

	/**
	 * Checks a block. The blocks of a post have to come in their order.
	 *
	 * @since 7.3.0
	 *
	 * @param string $name       Name of the block type.
	 * @param array  $attributes All attributes of the block.
	 * @param string $html       HTML of the block, without its inner blocks.
	 * @param array  $slots      Optional. Names of the slots that an instance of a synced pattern fills.
	 * @return string[] What is not finished.
	 */
	public function check( string $name, array $attributes, string $html, array $slots = array() ): array {
		$found    = array();
		$bindings = $attributes['metadata']['bindings'] ?? array();
		if ( 'core/button' === $name && empty( $attributes['url'] ) && 'button' !== ( $attributes['tagName'] ?? 'a' ) && ! isset( $bindings['url'] ) && ! isset( $bindings['__default'] ) ) {
			// The rule is the one of the editor, in `core-checks.tsx`.
			$found[] = __( 'The button has no link.' );
		}
		if ( 'core/heading' === $name && 1 === ( $attributes['level'] ?? 2 ) && ++$this->headings > 1 ) {
			$found[] = __( 'This is the second main heading (level 1).' );
		}

		$urls      = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'A' ) ) {
			$urls[] = $processor->get_attribute( 'href' );
		}
		// Links of a menu, and what an instance of a synced pattern has.
		if ( str_starts_with( $name, 'core/navigation' ) ) {
			$urls[] = $attributes['url'] ?? null;
		} elseif ( 'core/block' === $name ) {
			array_push( $found, ...self::find_sample_buttons( $attributes, $slots ) );
			array_push( $urls, ...array_values( array_map( static fn( $values ) => $values['url'] ?? null, array_filter( (array) ( $attributes['content'] ?? array() ), 'is_array' ) ) ) );
		}
		foreach ( array_unique( array_filter( $urls, 'is_string' ) ) as $url ) {
			$found[] = self::check_link( $url );
		}
		return array_values( array_filter( $found ) );
	}

	/**
	 * Finds the buttons that visitors see from a synced pattern and that have no link there. These are samples.
	 *
	 * @since 7.3.0
	 *
	 * @param array    $attributes Attributes of the instance.
	 * @param string[] $slots      Names of the slots that it fills.
	 * @return string[] What is not finished.
	 */
	private static function find_sample_buttons( array $attributes, array $slots ): array {
		$pattern = WP_Block_Pattern_Parts::get_pattern( $attributes['ref'] ?? 0 );
		if ( ! $pattern ) {
			return array();
		}
		$own   = (array) ( $attributes['content'] ?? array() );
		$found = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$found, $own, $slots ): void {
			foreach ( $blocks as $block ) {
				$slot = _wp_get_pattern_slot( $block );
				if ( $slot && in_array( $slot['name'], $slots, true ) ) {
					continue;
				}
				$label = $block['attrs']['metadata']['name'] ?? '';
				if ( 'core/button' === $block['blockName'] && empty( $own[ $label ]['url'] ) ) {
					$processor = new WP_HTML_Tag_Processor( $block['innerHTML'] );
					if ( $processor->next_tag( 'A' ) && ! $processor->get_attribute( 'href' ) ) {
						/* translators: %s: Text of a button. */
						$found[] = sprintf( __( 'The button “%s” is a sample of the pattern, and has no link.' ), trim( wp_strip_all_tags( $own[ $label ]['text'] ?? $block['innerHTML'] ) ) );
					}
				}
				$walk( $block['innerBlocks'] );
			}
		};
		// Without the blocks that an option hides.
		$walk( wp_apply_pattern_instance( parse_blocks( $pattern->post_content ), (array) ( $attributes['options'] ?? array() ), array() ) );
		return $found;
	}

	/**
	 * Checks if a link leads somewhere. Only this site can be checked without a request.
	 *
	 * @since 7.3.0
	 *
	 * @param string $url Address.
	 * @return string What is wrong, or an empty string.
	 */
	private static function check_link( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || '#' === $url ) {
			return __( 'A link has no address.' );
		}
		self::$links[ $url ] ??= self::find_problem_of_link( $url );
		return self::$links[ $url ];
	}

	/**
	 * Finds out what an address of this site is.
	 *
	 * @since 7.3.0
	 *
	 * @global WP_Rewrite $wp_rewrite WordPress rewrite component.
	 *
	 * @param string $url Address.
	 * @return string What is wrong, or an empty string. Also empty when WordPress can not know it.
	 */
	private static function find_problem_of_link( string $url ): string {
		global $wp_rewrite;

		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );
		$host  = $parts['host'] ?? null;
		if ( ! $parts || ! in_array( $parts['scheme'] ?? 'https', array( 'http', 'https' ), true ) || ( null !== $host && 0 !== strcasecmp( $host, $home['host'] ?? '' ) ) || ( null === $host && ! str_starts_with( $url, '/' ) && ! str_starts_with( $url, '?' ) ) ) {
			return '';
		}

		$post_id = url_to_postid( null === $host ? home_url( $url ) : $url );
		if ( $post_id ) {
			$post   = get_post( $post_id );
			$status = $post ? get_post_status( $post ) : '';
			if ( ! $post || 'trash' === $status ) {
				/* translators: %s: Address. */
				return sprintf( __( 'The link to %s leads to nothing, because the item is deleted or in the trash.' ), $url );
			}
			/* translators: 1: Address. 2: Title. */
			return is_post_status_viewable( $status ) || 'private' === $status ? '' : sprintf( __( 'The link to %1$s does not work yet, because “%2$s” is not published.' ), $url, $post->post_title );
		}

		$path = trim( substr( $parts['path'] ?? '', strlen( rtrim( $home['path'] ?? '', '/' ) ) ), '/' );
		if ( '' === $path || ! $wp_rewrite->using_permalinks() || preg_match( '#^(?:index\.php|wp-[a-z-]+(?:\.php)?|xmlrpc\.php)(?:/|$)|\.[a-z0-9]{2,5}$#i', $path ) ) {
			// Files, the admin, and addresses that are only a query.
			return '';
		}

		$variables = array();
		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $match => $query ) {
			if ( preg_match( "#^{$match}#", $path, $matches ) || preg_match( "#^{$match}#", urldecode( $path ), $matches ) ) {
				parse_str( addslashes( WP_MatchesMapRegex::apply( preg_replace( '!^.+\?!', '', $query ), $matches ) ), $variables );
				if ( $wp_rewrite->use_verbose_page_rules && ! empty( $variables['pagename'] ) && ! get_page_by_path( $variables['pagename'] ) ) {
					// The rule for pages comes first, and the address can be something else.
					continue;
				}
				break;
			}
		}
		$page = isset( $variables['pagename'] ) ? get_page_by_path( $variables['pagename'] ) : null;
		if ( $page && 'publish' === $page->post_status ) {
			// The page for posts has no ID here.
			return '';
		}
		$slug = $variables['name'] ?? $variables['pagename'] ?? $variables['attachment'] ?? '';
		if ( '' !== $slug ) {
			/* translators: %s: Address. */
			return self::is_old_slug( wp_basename( $slug ) ) ? '' : sprintf( __( 'The link to %s leads to nothing on this site.' ), $url );
		}
		foreach ( get_taxonomies( array( 'publicly_queryable' => true ), 'objects' ) as $taxonomy ) {
			if ( $taxonomy->query_var && ! empty( $variables[ $taxonomy->query_var ] ) && ! get_term_by( 'slug', wp_basename( $variables[ $taxonomy->query_var ] ), $taxonomy->name ) ) {
				/* translators: %s: Address. */
				return sprintf( __( 'The link to %s leads to nothing on this site.' ), $url );
			}
		}
		return '';
	}

	/**
	 * Whether WordPress leads visitors from an old address to the current one.
	 *
	 * @since 7.3.0
	 *
	 * @param string $slug Last part of the address.
	 */
	private static function is_old_slug( string $slug ): bool {
		return (bool) get_posts(
			array(
				'post_type'   => 'any',
				'meta_key'    => '_wp_old_slug',
				'meta_value'  => $slug,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
	}
}
