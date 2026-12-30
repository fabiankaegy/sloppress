<?php
/**
 * The canvas of the post editor, made on the server.
 *
 * The editor needs a moment to start. Until then, `post.php?post=<ID>&action=canvas` can
 * show the title and the content of the post as they will look in it. It is a picture:
 * without scripts, and nothing in it can be used. It locks and saves nothing.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the blocks that look the same in the editor and on the server.
 *
 * @since 7.3.0
 *
 * @return string[] The names of the block types.
 */
function wp_get_editor_canvas_block_types(): array {
	$block_types = array(
		'core/audio',
		'core/button',
		'core/buttons',
		'core/code',
		'core/column',
		'core/columns',
		'core/cover',
		'core/details',
		'core/gallery',
		'core/group',
		'core/heading',
		'core/image',
		'core/list',
		'core/list-item',
		'core/media-text',
		'core/paragraph',
		'core/post-date',
		'core/post-excerpt',
		'core/post-featured-image',
		'core/post-template',
		'core/post-terms',
		'core/post-title',
		'core/preformatted',
		'core/pullquote',
		'core/query',
		'core/query-no-results',
		'core/query-pagination',
		'core/query-pagination-next',
		'core/query-pagination-numbers',
		'core/query-pagination-previous',
		'core/quote',
		'core/read-more',
		'core/separator',
		'core/shortcode',
		'core/social-link',
		'core/social-links',
		'core/spacer',
		'core/table',
		'core/verse',
		'core/video',
	);

	/**
	 * Filters the blocks that look the same in the editor and on the server.
	 *
	 * The canvas ends in front of the first block that is not in this list, because the content
	 * would jump when the editor replaces it. Add a block of a plugin when its `edit` and its
	 * HTML on the site have the same elements and sizes, and rendering it changes nothing.
	 *
	 * @since 7.3.0
	 *
	 * @param string[] $block_types The names of the block types.
	 */
	return apply_filters( 'editor_canvas_block_types', $block_types );
}

/**
 * Checks whether the editor will show a post in a way that the server knows.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post The post.
 * @return bool Whether it does.
 */
function _wp_can_make_editor_canvas( WP_Post $post ): bool {
	global $wpdb;

	if (
		/** This filter is documented in wp-admin/post.php */
		true === apply_filters( 'replace_editor', false, $post ) ||
		in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ||
		// These have an editor of their own.
		in_array( $post->post_type, array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part' ), true ) ||
		! use_block_editor_for_post( $post )
	) {
		return false;
	}

	$preferences = get_user_meta( get_current_user_id(), $wpdb->get_blog_prefix() . 'persisted_preferences', true );
	$supports    = get_all_post_type_supports( $post->post_type )['editor'] ?? array();
	$mode        = $preferences['core']['renderingModes'][ get_stylesheet() ][ $post->post_type ]
		?? ( is_array( $supports ) ? array_column( $supports, 'default-mode' )[0] ?? null : null );
	$fields_view = wp_add_fields_view_editor_setting( array(), new WP_Block_Editor_Context( array( 'post' => $post ) ) )['fieldsView'] ?? null;
	if (
		// The template is around the post.
		( $mode && 'post-only' !== $mode ) ||
		'text' === ( $preferences['core']['editorMode'] ?? '' ) ||
		// The "Fields" view has a form in front of the content.
		( $fields_view && ( $preferences['core']['fieldsViews'][ $post->post_type ] ?? $fields_view['isDefault'] ) ) ||
		false === ( $preferences['core/edit-post']['themeStyles'] ?? true ) ||
		// Notes are next to the content, which is narrower then.
		get_comments(
			array(
				'post_id' => $post->ID,
				'type'    => 'note',
				'status'  => 'hold',
				'count'   => true,
			)
		)
	) {
		return false;
	}

	return true;
}

/**
 * Checks whether a block looks the same in the editor and on the server, with the blocks in it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $block       The parsed block.
 * @param int[] $block_types The blocks that can be the same, as keys.
 * @param bool  $in_query    Whether the block is in a query.
 * @param bool  $in_loop     Whether the block shows a post of a query.
 * @return bool Whether it does.
 */
function _wp_is_editor_canvas_block( array $block, array $block_types, bool $in_query = false, bool $in_loop = false ): bool {
	$name = $block['blockName'];
	if ( null === $name ) {
		return '' === trim( $block['innerHTML'] );
	}
	$attributes = $block['attrs'];
	$html       = $block['innerHTML'];
	$query      = $attributes['query'] ?? array();
	$type       = get_post_type_object( $query['postType'] ?? 'post' );
	$has_file   = str_contains( $html, ' src="' );
	$has_text   = '' !== trim( strip_tags( $html ) );
	if (
		! isset( $block_types[ $name ] ) || ! empty( $attributes['useFeaturedImage'] ) ||
		// The dates of posts always have a binding, and the server knows its value.
		array_diff( array_column( $attributes['metadata']['bindings'] ?? array(), 'source' ), 'core/post-date' === $name ? array( 'core/post-data' ) : array() ) ||
		// The editor also shows blocks that the site hides.
		isset( $attributes['metadata']['blockVisibility'] ) ||
		// JavaScript finds the size of a text that fills its line.
		! empty( $attributes['fitText'] ) ||
		// Live values of plugins could ask other sites.
		preg_match( '~<data\b(?=[^>]*\bwp-bit\b)(?![^>]*\bvalue="core/)|#wp-bit=(?!core/)~', $html )
	) {
		return false;
	}
	// Without content, the editor shows a form or a button to add some.
	$is_known = match ( $name ) {
		'core/audio', 'core/image', 'core/video' => $has_file,
		'core/button', 'core/code', 'core/preformatted', 'core/pullquote', 'core/verse', 'core/shortcode' => $has_text,
		'core/buttons', 'core/column', 'core/columns', 'core/cover', 'core/gallery', 'core/group', 'core/list', 'core/quote', 'core/social-links' => (bool) $block['innerBlocks'],
		'core/details' => $has_text && $block['innerBlocks'],
		'core/media-text' => $has_file && $block['innerBlocks'],
		// Plugins change the queries that have a namespace.
		'core/query' => $block['innerBlocks'] && empty( $attributes['namespace'] ) && ( $query['perPage'] ?? 1 ) <= 100 &&
			$type?->show_in_rest && current_user_can( $type->cap->edit_posts ),
		'core/post-template' => $in_query && $block['innerBlocks'],
		'core/query-no-results', 'core/query-pagination' => $in_query && $block['innerBlocks'],
		'core/query-pagination-next', 'core/query-pagination-numbers', 'core/query-pagination-previous' => $in_query,
		'core/post-date', 'core/post-terms', 'core/post-title', 'core/read-more' => $in_loop,
		'core/post-featured-image' => $in_loop && empty( $attributes['useFirstImageFromPost'] ),
		// In some languages, the length is a number of characters.
		'core/post-excerpt' => $in_loop && 'words' === _x( 'words', 'Word count type. Do not translate!' ),
		default => true,
	};
	return $is_known && array_all(
		$block['innerBlocks'],
		static fn( $inner_block ) => _wp_is_editor_canvas_block( $inner_block, $block_types, $in_query || 'core/query' === $name, $in_loop || 'core/post-template' === $name )
	);
}

/**
 * Returns a block as the editor opens it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $block       The parsed block.
 * @param int[] $block_types The blocks that can be the same, as keys.
 * @return array|null The block, or null when it could look different in the editor.
 */
function _wp_get_editor_canvas_block( array $block, array $block_types ): ?array {
	if ( ! isset( $block_types[ $block['blockName'] ] ) ) {
		return null;
	}
	$content  = serialize_block( $block );
	$problems = array();
	foreach ( WP_Block_Markup::validate( $content ) as $problem ) {
		// PHP cannot check blocks of plugins. The plugin said with the filter that it is fine to show them.
		if ( 'not_checked' !== $problem['code'] || preg_match( '#\(core/[^)]*\)$#', $problem['path'] ) ) {
			$problems[] = $problem['code'];
		}
	}
	if ( array_intersect( $problems, array( 'invalid_markup', 'unknown_block', 'html_outside_blocks', 'not_checked', 'wrong_nesting' ) ) ) {
		return null;
	}
	if ( in_array( 'outdated_markup', $problems, true ) ) {
		// The editor also keeps spaces and new lines around the text, and in it, when it updates a block.
		if ( preg_match( '#<(?:p|h[1-6])\b[^>]*>\s|\s</(?:p|h[1-6])>|<(p|h[1-6])\b[^>]*>(?:(?!</\1>).)*?[\n\t]#s', $content ) ) {
			return null;
		}
		$block = parse_blocks( WP_Block_Markup::update( $content ) )[0];
	}
	return _wp_is_editor_canvas_block( $block, $block_types ) ? $block : null;
}

/**
 * Returns the blocks that the canvas can show, up to the first one that could look different in the editor.
 *
 * Nothing in front of that block moves when the editor replaces the canvas. So the canvas ends
 * there, with a quiet area in its place.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $blocks The parsed blocks.
 * @return array {
 *     @type array[] $0 The blocks.
 *     @type bool    $1 Whether these are all of them.
 * }
 */
function _wp_get_editor_canvas_blocks( array $blocks ): array {
	$block_types = array_flip( wp_get_editor_canvas_block_types() );
	$shown       = array();
	foreach ( $blocks as $block ) {
		if ( null === $block['blockName'] && '' === trim( $block['innerHTML'] ) ) {
			continue;
		}
		$known = _wp_get_editor_canvas_block( $block, $block_types );
		if ( $known ) {
			$shown[] = $known;
			continue;
		}
		$align   = $block['attrs']['align'] ?? '';
		$class   = 'wp-block' . ( in_array( $align, array( 'wide', 'full' ), true ) ? " align$align" : '' );
		$rest    = "<div class=\"$class\" data-wp-canvas-rest></div>";
		$shown[] = array(
			'blockName'    => null,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $rest,
			'innerContent' => array( $rest ),
		);
		return array( $shown, false );
	}
	return array( $shown, true );
}

/**
 * Returns how the template of a post shows its content, which sets the width of the canvas.
 *
 * Finds the template like `getTemplateId()` in Gutenberg.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post     The post.
 * @param array   $settings The settings of the editor.
 * @return array {
 *     @type array|null $attributes The attributes of the block with the content. Null if there is none.
 *     @type bool       $is_root    Whether the block is not inside of another one.
 * }
 */
function _wp_get_editor_canvas_template( WP_Post $post, array $settings ): array {
	$template = null;
	if ( current_theme_supports( 'block-templates' ) && is_post_type_viewable( $post->post_type ) ) {
		$is_page   = 'page' === $post->post_type;
		$slug      = ( $is_page ? 'page' : "single-$post->post_type" ) . ( $post->post_name ? "-$post->post_name" : '' );
		$hierarchy = get_template_hierarchy( $slug );
		if ( $is_page && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $post->ID ) {
			$hierarchy = get_template_hierarchy( 'home' );
		} elseif ( get_page_template_slug( $post ) ) {
			array_unshift( $hierarchy, get_page_template_slug( $post ) );
		}
		if ( $is_page && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) {
			array_unshift( $hierarchy, 'front-page' );
		}
		$template = resolve_block_template( $slug, $hierarchy, '' );
	}
	if ( ! $template ) {
		return array(
			'attributes' => $settings['postContentAttributes'] ?? null,
			'is_root'    => false,
		);
	}
	$blocks = resolve_pattern_blocks( parse_blocks( $template->content ) );
	return array(
		'attributes' => wp_get_first_block( $blocks, 'core/post-content' )['attrs'] ?? null,
		'is_root'    => in_array( 'core/post-content', array_column( $blocks, 'blockName' ), true ),
	);
}

/**
 * Returns the styles that themes and plugins add to the page of the editor, but mean for the canvas.
 *
 * The editor copies them, see `get-compatibility-styles.ts` in Gutenberg. This has the same rules.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The HTML of the styles.
 */
function _wp_get_editor_canvas_compatibility_styles(): string {
	ob_start();
	/** This action is documented in wp-admin/admin-header.php */
	do_action( 'admin_enqueue_scripts', 'post.php' );
	/** This action is documented in wp-admin/edit-form-blocks.php */
	do_action( 'enqueue_block_editor_assets' );
	ob_clean();

	$styles = wp_styles();
	$styles->all_deps( $styles->queue );
	foreach ( $styles->to_do as $handle ) {
		$src = (string) $styles->registered[ $handle ]->src;
		// Those of core have a path as their address.
		if ( str_starts_with( $handle, 'wp-' ) || ! str_contains( $src, '//' ) && $src || 'global-styles-css-custom-properties' === $handle ) {
			continue;
		}
		$css  = implode( '', (array) $styles->get_data( $handle, 'after' ) );
		$file = str_replace( array( plugins_url(), content_url() ), array( WP_PLUGIN_DIR, WP_CONTENT_DIR ), strtok( $src, '?' ) );
		$css .= is_file( $file ) ? file_get_contents( $file ) : '';
		if ( str_contains( $css, '.wp-block' ) || str_contains( $css, '.editor-styles-wrapper' ) ) {
			$styles->do_item( $handle );
		}
	}
	return ob_get_clean();
}

/**
 * Renders blocks with the elements that they have in the editor.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content       Block markup.
 * @param string $root_layout   The type of the layout around the blocks.
 * @param array  $theme_layout  The layout of the theme, from `theme.json`.
 * @return string The HTML.
 */
function _wp_render_editor_canvas_blocks( string $content, string $root_layout, array $theme_layout ): string {
	require_once ABSPATH . 'wp-admin/includes/class-wp-editor-canvas-blocks.php';
	$has_layout = wp_theme_has_theme_json();

	$get_layout = static function ( WP_Block $block ): array {
		if ( 'core/post-template' === $block->name ) {
			// Its layout is for the posts, and not for the blocks in them.
			return array( 'type' => 'default' );
		}
		$layout = $block->parsed_block['attrs']['layout'] ?? array();
		$type   = ! empty( $layout['inherit'] ) || ! empty( $layout['contentSize'] )
			? 'constrained'
			: $layout['type'] ?? $block->block_type->supports['layout']['default']['type'] ?? 'default';
		return array( 'type' => $type ) + $layout;
	};

	// The editor only aligns a block if the layout around it allows that, see `useAvailableAlignments()`.
	// Images and galleries do it on their own.
	$get_align = static function ( array $block, ?WP_Block $parent_block ) use ( $get_layout, $has_layout, $root_layout, $theme_layout ): string {
		$align = $block['attrs']['align'] ?? '';
		if ( 'core/image' === $block['blockName'] ) {
			return $align;
		}
		$type       = $parent_block ? $get_layout( $parent_block )['type'] : $root_layout;
		$is_offered = match ( $align ) {
			'left', 'center', 'right' => true,
			'wide', 'full'            => $has_layout
				? 'constrained' === $type && ( 'full' === $align || ! empty( $theme_layout['wideSize'] ) )
				: get_theme_support( 'align-wide' ),
			default                   => false,
		};
		return $is_offered && in_array( $type, array( 'default', 'constrained' ), true ) ? $align : '';
	};

	$prepare_data = static function ( array $block, array $source, ?WP_Block $parent_block ) use ( $get_align, $get_layout ): array {
		if ( block_has_support( WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ), 'align' ) ) {
			$block['attrs']['align'] = $get_align( $block, $parent_block );
		}
		if ( 'core/image' === $block['blockName'] ) {
			// Enlarging images adds a container to them, only on the site.
			$block['attrs']['lightbox'] = array( 'enabled' => false );
		}
		$layout = 'core/spacer' === $block['blockName'] && $parent_block ? $get_layout( $parent_block ) : array( 'type' => 'default' );
		if ( 'flex' === $layout['type'] ) {
			// Spacers have another size in the editor when they are in a row or a stack.
			$css = 'min-width:48px';
			if ( 'vertical' !== ( $layout['orientation'] ?? 'horizontal' ) ) {
				$css = 'height:24px';
				if ( empty( $block['attrs']['style']['layout'] ) ) {
					$size = $block['attrs']['width'] ?? $block['attrs']['height'] ?? '100px';
					$css .= ';' . safecss_filter_attr( 'flex-basis:' . preg_replace( '#^var:preset\|spacing\|#', 'var(--wp--preset--spacing--', $size, 1, $count ) . ( $count ? ')' : '' ) );
				}
			}
			$processor = new WP_HTML_Tag_Processor( $block['innerHTML'] );
			$processor->next_tag();
			$processor->set_attribute( 'style', $processor->get_attribute( 'style' ) . ";$css" );
			$block['innerHTML']    = $processor->get_updated_html();
			$block['innerContent'] = array( $block['innerHTML'] );
		}
		return $block;
	};

	// Nothing moves while the images load.
	$set_size = static function ( WP_HTML_Tag_Processor $processor, int $id ): void {
		$metadata = $id ? wp_get_attachment_metadata( $id ) : false;
		$size     = $metadata ? wp_image_src_get_dimensions( $processor->get_attribute( 'src' ), $metadata, $id ) : false;
		if ( $size && ! $processor->get_attribute( 'width' ) ) {
			$processor->set_attribute( 'width', (string) $size[0] );
			$processor->set_attribute( 'height', (string) $size[1] );
		}
	};

	$blocks       = new WP_Editor_Canvas_Blocks();
	$prepare_html = static function ( string $html, array $block ) use ( $blocks, $has_layout, $set_size ): string {
		if ( doing_filter( 'get_the_excerpt' ) ) {
			// Only the text of this block is needed, and what the editor adds would count as words.
			return $html;
		}
		$name       = $block['blockName'];
		$class      = wp_get_block_default_classname( $name );
		$is_wrapped = false;
		$is_text    = in_array( $name, array( 'core/heading', 'core/list-item', 'core/paragraph' ), true ) && ! $block['innerBlocks'];
		if ( $is_text ) {
			// The editor removes spaces like `collapseWhiteSpace()`, and shows all others, also at the end of a line.
			$keeps_last = preg_match( '#\s</\w+>[\n\t]\s*</\w+>\s*$#', $html );
			$html       = preg_replace( array( '#[\n\t\r\f ]+#', '#^ ?(<[^>]*>(?:<\w[^>]*>)*) #', '# (</\w+>) ?$#' ), array( ' ', '$1', '$1' ), $html );
			$html       = $keeps_last ? $html : preg_replace( '# ((?:</\w+>)+)$#', '$1', $html );
		}
		$processor = new WP_HTML_Tag_Processor( $html );

		// The first element has what the editor adds, and editor styles select. In a social link, it is the button.
		if ( $processor->next_tag( 'core/social-link' === $name ? 'BUTTON' : null ) ) {
			$processor->set_attribute( 'data-block', '' );
			$processor->set_attribute( 'data-type', $name );
			if ( block_has_support( WP_Block_Type_Registry::get_instance()->get_registered( $name ), 'align' ) ) {
				// Without layouts, the editor aligns an element around the block.
				$is_wrapped = ! $has_layout && $block['attrs']['align'];
				foreach ( array( 'left', 'center', 'right', 'wide', 'full' ) as $align ) {
					if ( 'core/gallery' !== $name && ( $is_wrapped || $align !== $block['attrs']['align'] ) ) {
						$processor->remove_class( "align$align" );
					}
				}
			}
			$processor->remove_class( 'align' );
			$processor->add_class( $class );
			if ( $is_text ) {
				$processor->set_attribute( 'style', 'white-space:pre-wrap;' . $processor->get_attribute( 'style' ) );
			}
			// Themes have selectors for how the attribute starts.
			$processor->set_attribute( 'class', 'block-editor-block-list__block ' . ( $is_wrapped ? '' : 'wp-block ' ) . $processor->get_attribute( 'class' ) );
		}
		// The editor adds these to the elements in the block.
		while ( in_array( $name, array( 'core/image', 'core/media-text', 'core/post-featured-image', 'core/pullquote', 'core/quote', 'core/table' ), true ) && $processor->next_tag() ) {
			match ( "$name " . $processor->get_tag() ) {
				'core/image IMG', 'core/media-text IMG'  => $set_size( $processor, $block['attrs']['id'] ?? $block['attrs']['mediaId'] ?? 0 ),
				'core/post-featured-image IMG'           => $set_size( $processor, attachment_url_to_postid( $processor->get_attribute( 'src' ) ) ),
				'core/image A'                           => $processor->set_attribute( 'style', $processor->get_attribute( 'style' ) . ';display:inline' ),
				'core/pullquote P'                       => $processor->add_class( 'rich-text' ),
				'core/pullquote CITE', 'core/quote CITE' => $processor->add_class( "{$class}__citation" ),
				'core/table TD', 'core/table TH'         => $processor->add_class( 'wp-block-table__cell-content' ),
				default                                  => null,
			};
		}
		$html = $processor->get_updated_html();

		if ( 'core/button' === $name ) {
			// The editor has no link there, which themes could underline.
			$html = preg_replace( '#<(a|button)\b(.*)</\1>#s', '<div$2</div>', $html );
		} elseif ( 'core/table' === $name ) {
			$html = preg_replace( '#(<(t[dh])\b[^>]*>)(.*?)(?=</\2>)#s', '$1<div>$3</div>', $html );
		}
		$placeholder = $block['attrs']['placeholder'] ?? match ( $name ) {
			'core/heading'   => __( 'Heading' ),
			'core/list-item' => __( 'List' ),
			'core/paragraph' => __( 'Type / to choose a block' ),
			default          => '',
		};
		if ( $placeholder && preg_match( '#^\s*<(?:p|h[1-6]|li)\b[^>]*>(?=</|<[ou]l)#', $html, $matches ) ) {
			$processor = new WP_HTML_Tag_Processor( $matches[0] );
			$processor->next_tag();
			$processor->add_class( 'rich-text' );
			if ( 'core/paragraph' === $name ) {
				$processor->set_attribute( 'data-empty', 'true' );
				$processor->set_attribute( 'data-custom-placeholder', isset( $block['attrs']['placeholder'] ) ? 'true' : false );
			}
			$html = ( $blocks->is_preview ? $matches[0] : $processor->get_updated_html() ) . $blocks->get_rich_text( '', $placeholder ) . substr( $html, strlen( $matches[0] ) );
		}
		// A line break at the end starts a new line in the editor, but not in a preview. The blocks around it must not change that.
		$html = preg_replace( '#<br\s*/?>(?=</)#', $blocks->is_preview ? '<br data-is-preview>' : "$0\u{FEFF}", $html );
		return $is_wrapped ? '<div class="wp-block" data-align="' . $block['attrs']['align'] . '">' . $html . '</div>' : $html;
	};

	// Live values are elements in the editor. The attribute with the saved text has styles, and is there when they show another one.
	// The class has another name until the end, because the blocks around would render the value again.
	$prepare_bit = static function ( string $html, array $bit, WP_Block $block ) use ( $blocks ): string {
		$has_value = ! $blocks->is_preview && null !== _wp_get_bit_html( $bit, $block );
		$attribute = $has_value ? ' data-rich-text-inner-html="' . esc_attr( $bit['fallback'] ) . '"' : '';
		// Dates have no element of their own there.
		$html = preg_replace( '#^<time[^>]*>(.*)</time>$#s', '$1', $html );
		return "<data class=\"wp-canvas-bit\"$attribute>$html</data>";
	};

	// The editor never asks people who can edit a post for its password, also in a list of posts.
	$needs_password = static fn( $required, $post ) => $required && ! ( $post && current_user_can( 'edit_post', $post->ID ) );

	add_filter( 'post_password_required', $needs_password, PHP_INT_MAX, 2 );
	add_filter( 'render_block_data', $prepare_data, PHP_INT_MAX, 3 );
	// These filters are the last ones, after those that add elements in themes without a `theme.json`.
	$block_types = wp_get_editor_canvas_block_types();
	foreach ( $block_types as $name ) {
		add_filter( "render_block_$name", $prepare_html, PHP_INT_MAX, 2 );
	}
	remove_filter( 'render_block_core/image', 'wp_restore_image_outer_container', 10 );
	add_filter( 'render_bit', $prepare_bit, PHP_INT_MAX, 3 );
	$registry  = WP_Block_Type_Registry::get_instance();
	$callbacks = array();
	foreach ( $blocks->get_renderers() as $name => $renderer ) {
		$callbacks[ $name ] = $registry->get_registered( $name )->render_callback;

		$registry->get_registered( $name )->render_callback = $renderer;
	}
	$html = do_blocks( $content );
	foreach ( $callbacks as $name => $callback ) {
		$registry->get_registered( $name )->render_callback = $callback;
	}
	remove_filter( 'render_bit', $prepare_bit, PHP_INT_MAX );
	add_filter( 'render_block_core/image', 'wp_restore_image_outer_container', 10, 2 );
	foreach ( $block_types as $name ) {
		remove_filter( "render_block_$name", $prepare_html, PHP_INT_MAX );
	}
	remove_filter( 'render_block_data', $prepare_data, PHP_INT_MAX );
	remove_filter( 'post_password_required', $needs_password, PHP_INT_MAX );
	return str_replace( '<data class="wp-canvas-bit"', '<data class="wp-bit"', $html );
}

/**
 * Returns the canvas of the editor for a post, as an HTML document.
 *
 * It follows `visual-editor/index.tsx` and `iframe/index.tsx` in Gutenberg.
 *
 * @since 7.3.0
 *
 * @param WP_Post $post The post.
 * @return string|null The document, or null when nothing in it would surely look like the editor.
 */
function wp_get_editor_canvas( WP_Post $post ): ?string {
	// What plugins print in filters, also as warnings, would be in front of the document and change its layout.
	ob_start();
	list( $blocks, $is_complete ) = _wp_can_make_editor_canvas( $post )
		? _wp_get_editor_canvas_blocks( parse_blocks( $post->post_content ) )
		: array( array(), false );
	// A quiet area alone says nothing.
	if ( ! $is_complete && count( $blocks ) < ( post_type_supports( $post->post_type, 'title' ) ? 1 : 2 ) ) {
		ob_end_clean();
		return null;
	}
	$content = serialize_blocks( $blocks );
	if ( '' === $content ) {
		/** This filter is documented in wp-admin/edit-form-blocks.php */
		$placeholder = apply_filters( 'write_your_story', __( 'Type / to choose a block' ), $post );
		$content     = get_comment_delimited_block_content( 'core/paragraph', array( 'placeholder' => html_entity_decode( $placeholder ) ), '<p></p>' );
	}

	$settings     = get_block_editor_settings( array(), new WP_Block_Editor_Context( array( 'post' => $post ) ) );
	$features     = $settings['__experimentalFeatures'];
	$has_layout   = wp_theme_has_theme_json();
	$theme_layout = $features['layout'] ?? array();
	$template     = _wp_get_editor_canvas_template( $post, $settings );
	$attributes   = $template['attributes'] ?? array();
	$layout       = $attributes['layout'] ?? array();
	$type         = 'constrained' === ( $layout['type'] ?? '' ) || ! empty( $layout['inherit'] ) || ! empty( $layout['contentSize'] ) || ! empty( $layout['wideSize'] )
		? 'constrained'
		: 'default';

	$html = _wp_render_editor_canvas_blocks( $content, null === $template['attributes'] ? 'constrained' : $type, $theme_layout );

	$css  = array();
	$svgs = '';
	foreach ( $settings['styles'] as $style ) {
		if ( 'svgs' === ( $style['__unstableType'] ?? '' ) ) {
			$svgs .= $style['assets'];
		} else {
			$rules = isset( $style['baseURL'] ) ? _wp_normalize_relative_css_links( $style['css'], $style['baseURL'] ) : $style['css'];
			$css[] = _wp_wrap_in_style_layer( $rules, $style['layer'] ?? '' );
		}
	}
	// The same layers as in the editor.
	$components = wp_has_style_layers() ? 'components.wp' : '';
	$supports   = wp_has_style_layers() ? 'utilities.wp' : '';
	// The styles and filters of the rendered blocks.
	WP_Duotone::output_block_styles();
	ob_start();
	WP_Duotone::output_footer_assets();
	$svgs .= ob_get_clean();
	$css[] = _wp_wrap_in_style_layer( implode( "\n", (array) wp_styles()->get_data( 'block-style-variation-styles', 'after' ) ), $components );
	$css[] = _wp_wrap_in_style_layer( wp_style_engine_get_stylesheet_from_context( 'block-supports' ), $supports );
	$css[] = _wp_wrap_in_style_layer( implode( "\n", (array) wp_styles()->get_data( 'wp-block-custom-css', 'after' ) ), $supports );
	$css[] = ':where(.block-editor-iframe__body){display:flow-root;}.is-root-container{display:flow-root;}';
	$css[] = ':root :where(.editor-styles-wrapper)::after{content:"";display:block;height:40vh;}';
	$css[] = '[data-wp-canvas-rest]{height:60vh;border-radius:2px;background:linear-gradient(currentColor,transparent);opacity:.06;}';

	$padding_class = '';
	if ( ! empty( $features['useRootPaddingAwareAlignments'] ) ) {
		$padding_class = ' has-global-padding';
		if ( wp_is_block_theme() ) {
			// In block themes, the editor makes the global styles, with this for the canvas.
			$css[] = ':where(body){padding-top:var(--wp--style--root--padding-top);padding-bottom:var(--wp--style--root--padding-bottom);}';
		}
	}

	$root_classes = "is-root-container is-desktop-preview wp-block-post-content block-editor-block-list__layout$padding_class";
	if ( $has_layout && empty( $settings['disableLayoutStyles'] ) ) {
		$has_gap      = isset( $features['spacing']['blockGap'] );
		$align        = $attributes['align'] ?? '';
		$layout       = array( 'type' => $type ) + $layout;
		$fallback     = array( 'type' => 'constrained' ) + $theme_layout;
		$layout_class = 'constrained' === $type ? 'is-layout-constrained' : 'is-layout-flow';
		$root         = '.block-editor-block-list__layout.is-root-container';

		$root_classes .= " $layout_class wp-block-post-content-$layout_class" . ( $align ? " align$align" : '' );
		$root_classes .= isset( $layout['justifyContent'] ) ? ' is-content-justification-' . _wp_to_kebab_case( $layout['justifyContent'] ) : '';

		$css[] = _wp_wrap_in_style_layer( wp_get_layout_style( '.editor-visual-editor__post-title-wrapper', $fallback, $has_gap ), $supports );
		// The width comes from the theme when the template does not have it at its first level.
		$css[] = _wp_wrap_in_style_layer( wp_get_layout_style( $root, 'default' === $type && ! $template['is_root'] ? $fallback : $layout + $fallback, $has_gap ), $supports );
		if ( $align ) {
			$width = 'full' === $align ? 'none' : 'var(--wp--style--global--wide-size)';
			$rules = ".is-root-container.align$align{max-width:$width;margin-left:auto;margin-right:auto;}" .
				".is-root-container.align$align:where(.is-layout-flow) > :not(.alignleft):not(.alignright){max-width:$width;}";
			$css[] = _wp_wrap_in_style_layer( $rules, $supports );
		}
		$css[] = _wp_wrap_in_style_layer( wp_get_layout_style( $root, $layout, $has_gap, $attributes['style']['spacing']['blockGap'] ?? null ), $supports );
	} else {
		$root_classes .= ' is-layout-flow';
	}

	$body_classes  = "block-editor-iframe__body editor-styles-wrapper post-type-$post->post_type";
	$body_classes .= ' admin-color-' . sanitize_html_class( get_user_option( 'admin_color' ), 'modern' );
	$body_classes .= current_theme_supports( 'responsive-embeds' ) ? ' wp-embed-responsive' : '';

	$title = '';
	if ( post_type_supports( $post->post_type, 'title' ) ) {
		$title = '' === $post->post_title
			/** This filter is documented in wp-admin/edit-form-advanced.php */
			? '<span data-rich-text-placeholder="' . esc_attr( apply_filters( 'enter_title_here', __( 'Add title' ), $post ) ) . "\">\u{FEFF}</span>"
			: wp_kses_post( $post->post_title );
		$title = "<div class=\"editor-visual-editor__post-title-wrapper edit-post-visual-editor__post-title-wrapper$padding_class\" style=\"margin-top:4rem\">" .
			"<h1 class=\"wp-block wp-block-post-title block-editor-block-list__block editor-post-title editor-post-title__input rich-text\" style=\"white-space:pre-wrap\">$title</h1></div>";
	}

	$canvas = '<!DOCTYPE html><html class="block-editor-iframe__html" data-wp-canvas' . ( $is_complete ? '' : '="start"' ) . ( is_rtl() ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8">' .
		'<style>html{height:auto!important;min-height:100%}@layer wp-canvas{:where(body){margin:0;background-color:white}}</style>' .
		$settings['__unstableResolvedAssets']['styles'] . _wp_get_editor_canvas_compatibility_styles() .
		'</head><body class="' . esc_attr( $body_classes ) . '" inert>' .
		'<style>' . str_replace( '</style', '<\/style', implode( "\n", $css ) ) . '</style>' .
		$title . '<div class="' . esc_attr( $root_classes ) . '">' . $html . '</div>' . $svgs . '</body></html>';
	ob_end_clean();
	return $canvas;
}

/**
 * Sends the canvas of the editor for a post.
 *
 * The document has the attribute `data-wp-canvas` when it looks like the editor. Its value is
 * `start` when it ends in front of a block that the server does not know. Without the
 * attribute, there is nothing to show.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $post_id The ID of the post.
 */
function _wp_send_editor_canvas( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
		wp_die( __( 'Sorry, you are not allowed to edit this item.' ), 403 );
	}

	setup_postdata( $post );
	get_current_screen()->is_block_editor( true );
	header( "Content-Security-Policy: script-src 'none'; frame-ancestors 'self'" );
	echo wp_get_editor_canvas( $post ) ?? '<!DOCTYPE html><title></title>';
	exit;
}
add_action( 'post_action_canvas', '_wp_send_editor_canvas' );

/**
 * Keeps the browser from painting the page of the editor until there is something to see. The script below
 * removes this element, and without it, the page paints when it is complete.
 *
 * @since 7.3.0
 * @access private
 */
function wp_print_editor_first_frame_blocker(): void {
	echo '<link id="wp-editor-first-frame-blocker" rel="expect" href="#wp-editor-first-frame-blocker-end" blocking="render">' . "\n";
}

/**
 * Prints the script that shows a post until its editor is ready, before the first paint.
 *
 * @since 7.3.0
 * @access private
 *
 * @global WP_Post $post The post in the editor.
 */
function wp_print_editor_first_frame(): void {
	global $post;
	wp_print_inline_script_tag(
		file_get_contents( ABSPATH . 'wp-admin/js/editor-first-frame' . wp_scripts_get_suffix() . '.js' ) .
			sprintf( 'wpEditorFirstFrame.open( %d, %s );', 'auto-draft' === $post->post_status ? 0 : $post->ID, wp_json_encode( $post->post_type, JSON_HEX_TAG ) )
	);
}
