<?php
/**
 * Administration API: WP_Editor_Canvas_Blocks class
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Renders the blocks that the editor shows in another way than the site, for the canvas from the server.
 *
 * Each method follows the `edit` of its block in `gutenberg/packages/block-library/src/`.
 *
 * @since 7.3.0
 * @access private
 *
 * @see wp_get_editor_canvas()
 */
final class WP_Editor_Canvas_Blocks {
	/**
	 * The posts of the queries, as the REST API returns them.
	 *
	 * @var array[]
	 */
	private array $posts = array();

	/**
	 * Whether the blocks are in a preview: all posts of a query but the first one.
	 *
	 * An empty text is a line break there, and not a placeholder.
	 *
	 * @var bool
	 */
	public bool $is_preview = false;

	/**
	 * Returns the functions that render blocks like the editor.
	 *
	 * They get the same arguments as the `render_callback` of a block type.
	 *
	 * @return callable[] The functions, keyed by the name of the block type.
	 */
	public function get_renderers(): array {
		return array(
			'core/post-template'             => $this->render_post_template( ... ),
			'core/post-title'                => $this->render_post_title( ... ),
			'core/post-featured-image'       => $this->render_post_featured_image( ... ),
			'core/post-excerpt'              => $this->render_post_excerpt( ... ),
			'core/post-terms'                => $this->render_post_terms( ... ),
			'core/shortcode'                 => $this->render_shortcode( ... ),
			'core/social-link'               => $this->render_social_link( ... ),
			'core/read-more'                 => fn( $attributes ) =>
				'<a ' . get_block_wrapper_attributes( array( 'class' => 'rich-text' ) ) . '>' . $this->get_rich_text( $attributes['content'] ?? '', __( 'Read more' ) ) . '</a>',
			// The editor also shows this when there are posts.
			'core/query-no-results'          => static fn( $attributes, $content ) =>
				'<div ' . get_block_wrapper_attributes() . ">$content</div>",
			// These are examples in the editor. It does not know how many pages there are.
			'core/query-pagination-previous' => fn( $attributes, $content, $block ) =>
				self::render_pagination_link( 'previous', $this->get_rich_text( $attributes['label'] ?? '', __( 'Previous Page' ) ), $block ),
			'core/query-pagination-next'     => fn( $attributes, $content, $block ) =>
				self::render_pagination_link( 'next', $this->get_rich_text( $attributes['label'] ?? '', __( 'Next Page' ) ), $block ),
			'core/query-pagination-numbers'  => static function ( $attributes ) {
				$size  = (int) ( $attributes['midSize'] ?? 2 );
				$items = '';
				foreach ( array( ...range( 1, 2 * $size + 1 ), '...', 2 * $size + 3 ) as $item ) {
					$items .= match ( $item ) {
						$size + 1 => "<span class=\"page-numbers current\">$item</span>",
						'...'     => '<span class="page-numbers dots">...</span>',
						default   => "<a class=\"page-numbers\">$item</a>",
					};
				}
				return '<div ' . get_block_wrapper_attributes() . ">$items</div>";
			},
		);
	}

	/**
	 * Returns a text of a block, or its placeholder when it is empty.
	 *
	 * @param string $text        The HTML of the text.
	 * @param string $placeholder The placeholder.
	 * @return string The HTML.
	 */
	public function get_rich_text( string $text, string $placeholder ): string {
		if ( '' !== $text ) {
			return wp_kses_post( $text );
		}
		return $this->is_preview ? '<br>' : "\u{FEFF}<span data-rich-text-placeholder=\"" . esc_attr( $placeholder ) . '"></span>';
	}

	/**
	 * Asks the REST API for data that the editor has, without a request.
	 *
	 * @param string $post_type The post type.
	 * @param array  $query     The arguments.
	 * @return array[]|null The posts. Null when the editor gets an error, too.
	 */
	private static function get_posts( string $post_type, array $query ): ?array {
		$request = new WP_REST_Request( 'GET', rest_get_route_for_post_type_items( $post_type ) );
		$request->set_query_params( $query );

		// Requests of the editor are not in the admin. There, a query ignores that posts are sticky.
		$screen                    = $GLOBALS['current_screen'];
		$GLOBALS['current_screen'] = WP_Screen::get( 'front' );
		$response                  = rest_do_request( $request );
		$GLOBALS['current_screen'] = $screen;
		return $response->is_error() ? null : rest_get_server()->response_to_data( $response, false );
	}

	/**
	 * Returns the arguments for the posts of a query, as the editor asks for them.
	 *
	 * @param array $query   The `query` of the block.
	 * @param int   $post_id The ID of the post that has the block.
	 * @return array The arguments for the REST API.
	 */
	private static function get_query( array $query, int $post_id ): array {
		$sticky    = $query['sticky'] ?? null;
		$tax_query = empty( $query['inherit'] ) ? $query['taxQuery'] ?? array() : array();
		$exclude   = $query['exclude'] ?? array();
		if ( ! empty( $query['excludeCurrent'] ) ) {
			$exclude[] = $post_id;
		}
		$known = array( 'perPage', 'offset', 'postType', 'order', 'orderBy', 'author', 'search', 'exclude', 'sticky', 'inherit', 'taxQuery', 'parents', 'pages', 'format', 'excludeCurrent' );
		$args  = array(
			'offset'   => $query['offset'] ?? 0,
			'order'    => $query['order'] ?? null,
			'orderby'  => $query['orderBy'] ?? null,
			'per_page' => empty( $query['inherit'] ) && ! empty( $query['perPage'] ) ? $query['perPage'] : (int) get_option( 'posts_per_page' ),
			'author'   => $query['author'] ?? null,
			'search'   => $query['search'] ?? null,
			'exclude'  => $exclude,
			'parent'   => $query['parents'] ?? null,
			'format'   => $query['format'] ?? null,
		);
		foreach ( array(
			'include' => '',
			'exclude' => '_exclude',
		) as $key => $suffix ) {
			foreach ( $tax_query[ $key ] ?? array() as $name => $term_ids ) {
				$taxonomy = get_taxonomy( $name );
				if ( $taxonomy && $taxonomy->show_in_rest && $term_ids ) {
					$args[ ( $taxonomy->rest_base ? $taxonomy->rest_base : $name ) . $suffix ] = $term_ids;
				}
			}
		}
		$args = array_filter( $args, static fn( $value ) => null !== $value && '' !== $value && array() !== $value );
		if ( in_array( $sticky, array( 'exclude', 'only' ), true ) ) {
			$args['sticky'] = 'only' === $sticky;
		} elseif ( null !== $sticky ) {
			$args['ignore_sticky'] = 'ignore' === $sticky;
		}
		return $args + array_diff_key( $query, array_flip( $known ) );
	}

	/**
	 * Renders the posts of a query.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    Not used.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_post_template( array $attributes, string $content, WP_Block $block ): string {
		$query  = $block->context['query'] ?? array();
		$layout = $attributes['layout'] ?? array();
		$class  = '';
		if ( 'grid' === ( $layout['type'] ?? '' ) ) {
			$columns = $layout['columnCount'] ?? 3;
			$class   = $columns ? "columns-$columns" . ( empty( $layout['minimumColumnWidth'] ) ? '' : ' has-native-responsive-grid' ) : '';
		}
		$wrapper = get_block_wrapper_attributes( array( 'class' => $class ) );
		$markup  = serialize_blocks( $block->parsed_block['innerBlocks'] );
		$fields  = 'id,type,title,link,featured_media,class_list' . ( str_contains( $markup, '<!-- wp:post-excerpt' ) ? ',excerpt' : '' );
		$args    = self::get_query( $query, $block->context['postId'] ?? 0 );
		$type    = $query['postType'] ?? 'post';
		$posts   = self::get_posts(
			$type,
			$args + array(
				'context' => 'edit',
				'_fields' => $fields,
			)
		);
		if ( ! $posts ) {
			return "<p $wrapper> " . esc_html__( 'No results found.' ) . '</p>';
		}
		_prime_post_caches( array_column( $posts, 'id' ) );

		$items = '';
		foreach ( $posts as $index => $post ) {
			$this->posts[ $post['id'] ] = $post;
			$this->is_preview           = $index > 0;

			$add_context = static fn( array $context ) => array(
				'postId'   => $post['id'],
				'postType' => $post['type'],
			) + $context;
			add_filter( 'render_block_context', $add_context, 1 );
			// Another name, so that this has no wrapper of its own.
			$html = ( new WP_Block( array( 'blockName' => 'core/null' ) + $block->parsed_block ) )->render( array( 'dynamic' => false ) );
			remove_filter( 'render_block_context', $add_context, 1 );

			$item_class = esc_attr( implode( ' ', array( 'wp-block-post', ...array_values( $post['class_list'] ) ) ) );
			// These are in front of the blocks in a preview, so that none of them is the first child.
			$styles = $index > 0 ? '<style></style><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 0 0" width="0" height="0" style="visibility:hidden;position:absolute;left:-9999px;overflow:hidden"></svg>' : '';
			$items .= "<li class=\"$item_class\">$styles$html</li>";
			if ( 0 === $index ) {
				// The editor keeps a hidden preview of the first post, which selectors for siblings count.
				$items .= "<li class=\"$item_class\" style=\"display:none\"></li>";
			}
		}
		$this->is_preview = false;
		return "<ul $wrapper>$items</ul>";
	}

	/**
	 * Renders the title of a post in a query.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    Not used.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_post_title( array $attributes, string $content, WP_Block $block ): string {
		$post  = $this->posts[ $block->context['postId'] ];
		$tag   = empty( $attributes['level'] ) && isset( $attributes['level'] ) ? 'p' : 'h' . (int) ( $attributes['level'] ?? 2 );
		$title = $post['title']['rendered'] ?? '';
		$title = '' !== $title ? $title : __( '(no title)' );
		if ( ! empty( $attributes['isLink'] ) ) {
			$title = '<a href="' . esc_url( $post['link'] ) . "\">$title</a>";
		}
		return "<$tag " . get_block_wrapper_attributes() . ">$title</$tag>";
	}

	/**
	 * Renders the featured image of a post in a query.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    Not used.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_post_featured_image( array $attributes, string $content, WP_Block $block ): string {
		$post           = $this->posts[ $block->context['postId'] ];
		$aspect_ratio   = $attributes['aspectRatio'] ?? '';
		$height         = $attributes['height'] ?? '';
		$width          = $attributes['width'] ?? '';
		$border         = get_block_core_post_featured_image_border_attributes( $attributes );
		$style          = array(
			'aspect-ratio' => 'auto' === $aspect_ratio ? '' : $aspect_ratio,
			'height'       => $height ? $height : ( $width ? 'auto' : '' ),
			'width'        => $width ? $width : ( $aspect_ratio ? '100%' : '' ),
		);
		$get_attributes = static function ( array $style, string $classes ) use ( $border ): string {
			$css = $border['style'] ?? '';
			foreach ( array_filter( $style ) as $property => $value ) {
				$css .= ( $css && ! str_ends_with( $css, ';' ) ? ';' : '' ) . "$property:$value;";
			}
			return ' class="' . esc_attr( trim( $classes . ' ' . ( $border['class'] ?? '' ) ) ) . '" style="' . esc_attr( safecss_filter_attr( $css ) ) . '"';
		};

		$id    = $post['featured_media'] ?? 0;
		$sizes = $id ? wp_get_attachment_metadata( $id )['sizes'] ?? array() : array();
		$url   = $id ? wp_get_attachment_url( $id ) : '';
		if ( $url && isset( $sizes[ $attributes['sizeSlug'] ?? '' ] ) ) {
			$url = wp_get_attachment_image_url( $id, $attributes['sizeSlug'] );
		}
		if ( $url ) {
			$tag  = 'figure';
			$html = '<img src="' . esc_url( $url ) . '" alt=""' .
				$get_attributes( $style + array( 'object-fit' => $height || $aspect_ratio ? $attributes['scale'] ?? 'cover' : '' ), '' ) . '>';
		} else {
			$tag   = 'div';
			$class = 'components-placeholder block-editor-media-placeholder is-large has-illustration' . ( $height || $style['aspect-ratio'] ? ' has-custom-size' : '' );
			$html  = '<div' . $get_attributes( $style, $class ) . '>' .
				'<svg class="components-placeholder__illustration" fill="none" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 60" preserveAspectRatio="none"><path vector-effect="non-scaling-stroke" d="M60 60 0 0"></path></svg>' .
				'<div class="components-placeholder__label"></div><div class="components-placeholder__fieldset"></div></div>';
		}
		if ( ! empty( $attributes['isLink'] ) ) {
			$html = '<a href="' . esc_url( $post['link'] ) . "\">$html</a>";
		}
		$overlay = get_block_core_post_featured_image_overlay_element_markup( $attributes );
		return "<$tag " . get_block_wrapper_attributes() . ">$html$overlay</$tag>";
	}

	/**
	 * Renders the excerpt of a post in a query.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    Not used.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_post_excerpt( array $attributes, string $content, WP_Block $block ): string {
		$post    = $this->posts[ $block->context['postId'] ];
		$excerpt = $post['excerpt'] ?? array();
		$text    = trim( $excerpt['raw'] ?? '' );
		if ( '' === $text ) {
			$text = $excerpt['rendered'] ?? '';
			// The editor does not ask again for a post with a password, because the answer would be empty.
			if ( empty( $excerpt['protected'] ) ) {
				// The same length as in `edit.tsx`, which is longer than the block allows.
				$args = array(
					'include'        => array( $post['id'] ),
					'excerpt_length' => 101,
					'_fields'        => 'excerpt',
				);
				$text = self::get_posts( $post['type'], $args )[0]['excerpt']['rendered'] ?? $text;
			}
			$text = trim( html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		$words = implode( ' ', array_slice( preg_split( '/\s+/u', $text ), 0, (int) ( $attributes['excerptLength'] ?? 55 ) ) );
		$text  = $words === $text ? $text : $words . '…';
		$text  = esc_html( '' !== $text ? $text : __( 'No excerpt found' ) );
		$more  = '<a class="rich-text wp-block-post-excerpt__more-link">' . $this->get_rich_text( $attributes['moreText'] ?? '', __( 'Add "read more" link text' ) ) . '</a>';
		return '<div ' . get_block_wrapper_attributes() . '>' . ( $attributes['showMoreOnNewLine'] ?? true
			? "<p class=\"wp-block-post-excerpt__excerpt\">$text</p><p class=\"wp-block-post-excerpt__more-text\">$more</p>"
			: "<p class=\"wp-block-post-excerpt__excerpt is-inline\">$text</p> $more" ) . '</div>';
	}

	/**
	 * Renders the terms of a post in a query. The editor also says when there are none.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    The content.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_post_terms( array $attributes, string $content, WP_Block $block ): string {
		$html = render_block_core_post_terms( $attributes, $content, $block );
		if ( '' !== $html ) {
			return $html;
		}
		$taxonomy = get_taxonomy( $attributes['term'] ?? '' );
		$label    = $taxonomy && $taxonomy->publicly_queryable ? $taxonomy->labels->no_terms : __( 'Term items not found.' );
		$text     = '';
		foreach ( array( 'prefix', 'suffix' ) as $name ) {
			$text .= empty( $attributes[ $name ] ) ? '' : "<span class=\"wp-block-post-terms__$name\">" . wp_kses_post( $attributes[ $name ] ) . '</span>';
			$text .= 'prefix' === $name ? esc_html( $label ) : '';
		}
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'taxonomy-' . ( $attributes['term'] ?? '' ) ) ) . ">$text</div>";
	}

	/**
	 * Renders the link to the previous or the next page of a query.
	 *
	 * @param string   $name  Either 'previous' or 'next'.
	 * @param string   $label The HTML of the label.
	 * @param WP_Block $block The block.
	 * @return string The HTML.
	 */
	private static function render_pagination_link( string $name, string $label, WP_Block $block ): string {
		$type  = $block->context['paginationArrow'] ?? 'none';
		$arrow = array(
			'arrow'   => array(
				'previous' => '←',
				'next'     => '→',
			),
			'chevron' => array(
				'previous' => '«',
				'next'     => '»',
			),
		)[ $type ][ $name ] ?? '';
		$arrow = $arrow ? "<span class=\"wp-block-query-pagination-$name-arrow is-arrow-$type\">$arrow</span>" : '';
		$text  = ( $block->context['showLabel'] ?? true ) || ! $arrow ? "<span class=\"rich-text\">$label</span>" : '';
		return '<a href="#" ' . get_block_wrapper_attributes() . '>' . ( 'next' === $name ? $text . $arrow : $arrow . $text ) . '</a>';
	}

	/**
	 * Renders a social link. It is a button in the editor, and also there without an address.
	 *
	 * @param array    $attributes The attributes.
	 * @param string   $content    Not used.
	 * @param WP_Block $block      The block.
	 * @return string The HTML.
	 */
	private function render_social_link( array $attributes, string $content, WP_Block $block ): string {
		$service = $attributes['service'] ?? '';
		$label   = trim( $attributes['label'] ?? '' );
		$label   = '' !== $label ? $label : block_core_social_link_get_name( $service );
		$class   = "wp-social-link wp-block-social-link wp-social-link-$service" . block_core_social_link_get_color_classes( $block->context ) .
			( empty( $attributes['url'] ) ? ' wp-social-link__is-incomplete' : '' );
		return '<li class="' . esc_attr( $class ) . '" style="' . esc_attr( block_core_social_link_get_color_styles( $block->context ) ) . '">' .
			'<button ' . get_block_wrapper_attributes( array( 'class' => 'wp-block-social-link-anchor' ) ) . '>' . block_core_social_link_get_icon( $service ) .
			'<span class="wp-block-social-link-label' . ( empty( $block->context['showLabels'] ) ? ' screen-reader-text' : '' ) . '">' . esc_html( $label ) . '</span></button></li>';
	}

	/**
	 * Renders the form of a shortcode. The shortcode itself does not run.
	 *
	 * @param array  $attributes Not used.
	 * @param string $content    The shortcode.
	 * @return string The HTML.
	 */
	private function render_shortcode( array $attributes, string $content ): string {
		return '<div ' . get_block_wrapper_attributes() . '><div class="components-placeholder is-large">' .
			'<div class="components-placeholder__label">' .
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" width="24" height="24" style="fill:none"><path d="M8 4.75H4.75V19.25H8M16 4.75H19.25V19.25H16M10 17L14 7"/></svg>' . esc_html__( 'Shortcode' ) . '</div>' .
			'<div class="components-placeholder__fieldset"><textarea class="block-editor-plain-text blocks-shortcode__textarea">' .
			esc_textarea( trim( $content ) ) . '</textarea></div></div></div>';
	}
}
