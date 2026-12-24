<?php
/**
 * Shows a story on the site or in the editor, and tells Storybook what there is.
 */

namespace WP_Storybook;

use WP_Block_Editor_Context, WP_Block_Markup, WP_Block_Patterns_Registry, WP_Block_Styles_Registry, WP_Block_Type, WP_Block_Type_Registry, WP_Error, WP_Icons_Registry, WP_Post, WP_Theme_JSON_Resolver;

/** Answers a request with a document, or with JSON for the catalog. */
function respond( string $view, array $story ): void {
	header( 'Cache-Control: no-store' );
	if ( 'markup' === $view ) {
		$markup = create_markup( $story['blocks'] ?? array(), $story['canGuess'] ?? false );
		// For a block that has no JavaScript yet.
		$guess = is_wp_error( $markup ) ? create_markup( $story['blocks'] ?? array(), true ) : null;
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode(
			match ( true ) {
				! is_wp_error( $markup )                      => array( 'markup' => $markup ),
				'needs_editor' === $markup->get_error_code() => array( 'needsEditor' => true, 'guess' => is_wp_error( $guess ) ? null : $guess ),
				default                                       => array( 'error' => implode( "\n", $markup->get_error_messages() ) ),
			}
		);
		return;
	}
	if ( 'styles' === $view ) {
		// For components that are not blocks.
		header( 'Content-Type: text/css; charset=utf-8' );
		echo wp_get_global_stylesheet();
		return;
	}
	if ( 'catalog' === $view ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( get_catalog(), JSON_UNESCAPED_SLASHES );
		return;
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	$template = $story['template'] ?? null;
	$markup   = $story['markup'] ?? '';
	$post     = prepare_page( $template ? null : $markup );
	if ( 'editor' === $view ) {
		show_editor( $post, $story['globals'] ?? array(), $template, $markup );
	} else {
		show_site( $template ? $markup : null, $story['globals']['scheme'] ?? '' );
	}
}

/** Whether a React component renders a block in PHP. Its build also creates its `save` function, so it is known. */
function has_react_component( WP_Block_Type $type ): bool {
	return $type->render_callback instanceof \Closure && 'WordPress\React\Blocks' === ( new \ReflectionFunction( $type->render_callback ) )->getClosureScopeClass()?->name;
}

/**
 * Creates block markup from a list of blocks.
 *
 * Only the `save` function of a block in JavaScript knows its HTML, also for many blocks with a `render_callback`. For
 * blocks of core, some versions of WordPress have these functions in PHP, too.
 *
 * @param array[] $blocks Each with a `name`, `attributes` and `innerBlocks`, or with `markup`, or with the name of a
 *                        `pattern` or `template` to copy.
 * @param bool    $can_guess Whether it is fine to assume that a block with a `render_callback` saves nothing, because
 *                           there is no browser.
 */
function create_markup( array $blocks, bool $can_guess = false ): string|WP_Error {
	$parts = array();
	foreach ( $blocks as $block ) {
		if ( isset( $block['markup'] ) ) {
			$parts[] = $block['markup'];
			continue;
		}
		if ( isset( $block['pattern'] ) ) {
			// Its text is not a part of the story, so that a change to it shows up right away.
			$parts[] = make_relative( WP_Block_Patterns_Registry::get_instance()->get_registered( $block['pattern'] )['content'] ?? '' );
			continue;
		}
		if ( isset( $block['template'] ) ) {
			$parts[] = make_relative( get_block_template( get_stylesheet() . '//' . $block['template'] )->content ?? '' );
			continue;
		}
		$name       = $block['name'];
		$attributes = $block['attributes'] ?? array();
		$type       = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $type ) {
			return new WP_Error( 'unknown_block', "WordPress has no block $name. Does the plugin or theme register it, and did its build run?" );
		}
		if ( ! empty( $block['isExample'] ) ) {
			return new WP_Error( 'needs_editor' );
		}
		$inner = create_markup( $block['innerBlocks'] ?? array(), $can_guess );
		if ( is_wp_error( $inner ) ) {
			return $inner;
		}
		$is_core = str_starts_with( $name, 'core/' );
		if ( in_array( $name, array( 'core/block', 'core/slot' ), true ) || ( $type->is_dynamic() && ( $is_core || $can_guess || has_react_component( $type ) ) && ! array_filter( $type->attributes ?? array(), static fn ( $attribute ) => isset( $attribute['source'] ) ) && ( ! $is_core || '' === $inner ) ) ) {
			$parts[] = get_comment_delimited_block_content( $name, $attributes, '' === $inner ? '' : "\n$inner\n" );
			continue;
		}
		if ( ! $is_core || ! class_exists( 'WP_Block_Markup' ) ) {
			return new WP_Error( 'needs_editor' );
		}
		// Blocks of others can be inside of those of core, so they are added afterwards.
		$slot   = '' === $inner ? array() : array( array( 'name' => 'core/separator' ) );
		$markup = WP_Block_Markup::create( array( array( 'name' => $name, 'attributes' => $attributes, 'innerBlocks' => $slot ) ) );
		if ( is_wp_error( $markup ) ) {
			return $markup;
		}
		$parts[] = $slot ? preg_replace_callback( '#<!-- wp:separator -->.*?<!-- /wp:separator -->#s', static fn () => $inner, $markup, 1 ) : $markup;
	}
	return implode( "\n\n", $parts );
}

/** Whether a template has the content of a page or post. */
function has_post_content( string $markup ): bool {
	return str_contains( $markup, '<!-- wp:post-content' );
}

/** Whether a template shows something of one page or post, which is not in a list of posts. */
function is_single( string $markup ): bool {
	return 1 === preg_match( '/<!-- wp:(post-(title|date|content|excerpt|featured-image|author)|avatar|query-title|term-description)/', preg_replace( '/<!-- wp:query .*?<!-- \/wp:query -->/s', '', $markup ) );
}

/** Copies the patterns that others have in them, which can say what a template is for. */
function copy_patterns( string $markup ): string {
	return str_contains( $markup, '<!-- wp:pattern' ) ? serialize_blocks( resolve_pattern_blocks( parse_blocks( $markup ) ) ) : $markup;
}

/**
 * Whether a pattern is made for a template or a template part. In the content of a page, it would not work.
 *
 * @return ?array{kind: string, area?: string, isSingle?: bool}
 */
function get_template_kind( array $pattern ): ?array {
	foreach ( $pattern['blockTypes'] ?? array() as $block_type ) {
		if ( str_starts_with( $block_type, 'core/template-part' ) ) {
			return array( 'kind' => 'part', 'area' => substr( $block_type, 19 ) ?: 'uncategorized', 'isSingle' => is_single( copy_patterns( $pattern['content'] ) ) );
		}
	}
	$content = copy_patterns( $pattern['content'] );
	if ( ! empty( $pattern['templateTypes'] ) || array( 'wp_template' ) === ( $pattern['postTypes'] ?? null ) || has_post_content( $content ) || str_contains( $content, '"inherit":true' ) ) {
		return array( 'kind' => 'template', 'isSingle' => is_single( $content ) );
	}
	return null;
}

/**
 * Puts the story into a page that exists, so that everything that asks for the current post works.
 *
 * @param ?string $markup Null for a template, which is around the page.
 */
function prepare_page( ?string $markup ): WP_Post {
	$page = get_post( (int) get_option( 'storybook_page' ) );
	$markup ??= "<!-- wp:paragraph -->\n<p>The content of a page.</p>\n<!-- /wp:paragraph -->";
	$page->post_content = $markup;
	wp_cache_set( $page->ID, (object) $page->to_array(), 'posts' );
	query_posts( array( 'page_id' => $page->ID ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['wp_query']->posts[0]->post_content = $markup;
	$GLOBALS['wp_query']->post                   = $GLOBALS['wp_query']->posts[0];
	$GLOBALS['wp_query']->queried_object         = $GLOBALS['wp_query']->post;
	$GLOBALS['wp_query']->queried_object_id      = $page->ID;
	$GLOBALS['post']                             = $GLOBALS['wp_query']->post;
	return $GLOBALS['post'];
}

/** Shows the page in the dark or light mode, and not in that of the computer. This has to be before all other scripts. */
function print_color_scheme( string $scheme ): void {
	if ( in_array( $scheme, array( 'dark', 'light' ), true ) ) {
		wp_print_inline_script_tag( file_get_contents( dirname( __DIR__ ) . '/preview/color-scheme.js' ) . "window.setColorScheme( '$scheme' );" );
	}
}

/** Some space around the story. It is the same on both sides, so that these can be compared. */
const SPACE = '.wp-block-post-content.wp-block-post-content{padding-block:32px;margin-block:0}.wp-site-blocks,.is-root-container{display:flow-root}';

/**
 * The same document as on the site, with a template that only has the content.
 *
 * @param ?string $template The markup of a template or template part. It is not in the content, but around it, so other
 *                          layouts apply.
 */
function show_site( ?string $template, string $scheme ): void {
	if ( null !== $template ) {
		$content = copy_patterns( $template );
		if ( str_contains( $content, '"inherit":true' ) && ! has_post_content( $content ) ) {
			// The list of posts, as on the blog.
			query_posts( array( 'post_type' => 'post' ) );
			$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
		}
	}
	$log = tempnam( sys_get_temp_dir(), 'story' );
	ini_set( 'error_log', $log );
	$GLOBALS['_wp_current_template_id']      = get_stylesheet() . '//story';
	$GLOBALS['_wp_current_template_content'] = $template ?? '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->';
	add_action( 'wp_head', static fn () => print_color_scheme( $scheme ), PHP_INT_MIN );
	add_action( 'wp_head', static fn () => print( '<style>' . SPACE . '</style>' ), PHP_INT_MAX );
	add_action(
		'wp_footer',
		static function () use ( $log ): void {
			$errors = trim( (string) file_get_contents( $log ) );
			unlink( $log );
			if ( $errors ) {
				wp_print_inline_script_tag( wp_json_encode( $errors, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), array( 'type' => 'application/json', 'id' => 'story-errors' ) );
			}
		},
		PHP_INT_MAX
	);
	require ABSPATH . WPINC . '/template-canvas.php';
}

/** Returns a template or template part that only exists for a story, as the REST API would. */
function create_template( array $template, string $markup ): array {
	if ( 'part' === $template['kind'] && isset( $template['slug'] ) ) {
		// On the site, its element is around it.
		$markup = get_block_template( get_stylesheet() . '//' . $template['slug'], 'wp_template_part' )->content ?? '';
	}
	$text = static fn ( string $raw ) => array( 'raw' => $raw, 'rendered' => $raw );
	return array(
		'id'             => get_stylesheet() . '//' . ( $template['slug'] ?? 'story' ),
		'type'           => 'part' === $template['kind'] ? 'wp_template_part' : 'wp_template',
		'slug'           => $template['slug'] ?? 'story',
		'theme'          => get_stylesheet(),
		'area'           => $template['area'] ?? 'uncategorized',
		'source'         => 'theme',
		'origin'         => null,
		'status'         => 'publish',
		'has_theme_file' => true,
		'wp_id'          => 0,
		'title'          => $text( 'Story' ),
		'content'        => $text( $markup ),
		'description'    => '',
	);
}

/** The block editor with the story, without the rest of the screen. */
function show_editor( WP_Post $post, array $globals, ?array $template, string $markup ): void {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	// The admin has no main query, and plugins look at that, too.
	$GLOBALS['wp_query']     = new \WP_Query();
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	$GLOBALS['hook_suffix'] = 'post.php';
	set_current_screen( $post->post_type );
	get_current_screen()->is_block_editor( true );

	// Some functions read the global variables that these create.
	wp_styles();
	wp_scripts();
	$context  = new WP_Block_Editor_Context( array( 'post' => $post ) );
	$settings = get_block_editor_settings( array( 'supportsLayout' => wp_theme_has_theme_json() ), $context );
	$settings['styles'][] = array( 'css' => SPACE . '.editor-visual-editor__post-title-wrapper{display:none}' );
	// What the editor asks for when it starts. Everything else follows when it needs it.
	$styles = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	block_editor_rest_api_preload(
		array(
			'/wp/v2/types?context=view',
			'/wp/v2/types/page?context=edit',
			'/wp/v2/types/wp_block?context=edit',
			'/wp/v2/settings',
			array( '/wp/v2/settings', 'OPTIONS' ),
			array( '/wp/v2/pages', 'OPTIONS' ),
			array( '/wp/v2/media', 'OPTIONS' ),
			array( '/wp/v2/blocks', 'OPTIONS' ),
			'/wp/v2/themes?context=edit&status=active',
			'/wp/v2/global-styles/themes/' . get_stylesheet() . '?context=view',
			array( "/wp/v2/global-styles/$styles", 'OPTIONS' ),
			"/wp/v2/global-styles/$styles?context=edit",
			"/wp/v2/global-styles/$styles?context=view",
			'/wp/v2/block-patterns/categories',
		),
		$context
	);
	$sources = array_map(
		static fn ( $source ) => array(
			'name'        => $source->name,
			'label'       => $source->label,
			'usesContext' => $source->uses_context,
			'fields'      => method_exists( $source, 'get_fields' ) ? $source->get_fields() : array(),
		),
		array_values( get_all_registered_block_bindings_sources() )
	);
	wp_add_inline_script( 'wp-blocks', 'for ( const source of ' . wp_json_encode( $sources, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ' ) wp.blocks.registerBlockBindingsSource( source );' );
	wp_enqueue_script( 'wp-block-library' );
	wp_enqueue_script( 'wp-format-library' );
	wp_enqueue_script( 'wp-editor' );
	wp_enqueue_style( 'wp-edit-blocks' );
	wp_enqueue_style( 'wp-format-library' );
	wp_enqueue_style( 'wp-edit-post' );
	wp_add_inline_script( 'wp-blocks', 'wp.blocks.unstable__bootstrapServerSideBlockDefinitions(' . wp_json_encode( get_block_editor_server_block_settings(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ');' );
	wp_enqueue_registered_block_scripts_and_styles();
	do_action( 'enqueue_block_editor_assets' );
	// These belong to the screen around the editor.
	array_map( static fn ( $callback ) => remove_action( 'admin_enqueue_scripts', $callback ), array( 'wp_auth_check_load', 'wp_enqueue_command_palette_assets', array( 'WP_Internal_Pointers', 'enqueue_scripts' ) ) );
	do_action( 'admin_enqueue_scripts', 'post.php' );
	$data = array(
		'settings' => $settings + array( 'postLock' => array( 'isLocked' => false ) ),
		'globals'  => (object) $globals,
		'template' => $template ? create_template( $template, $markup ) : null,
		// With the content of the story, which is not in the database.
		'post'     => rest_preload_api_request( array(), rest_get_route_for_post( $post ) . '?context=edit' )[ rest_get_route_for_post( $post ) . '?context=edit' ]['body'],
	);
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<?php
	print_color_scheme( $globals['scheme'] ?? '' );
	wp_print_styles();
	wp_print_head_scripts();
	?>
	<style>
		body { margin: 0; }
		#editor { height: 100vh; }
		.interface-interface-skeleton { position: absolute; inset: 0; }
		.interface-interface-skeleton :is(.interface-interface-skeleton__header, .interface-interface-skeleton__sidebar, .interface-interface-skeleton__secondary-sidebar, .interface-interface-skeleton__footer, .components-notice-list, .components-editor-notices__snackbar) { display: none; }
		/* Template parts have a frame that people can resize. */
		.editor-visual-editor.editor-visual-editor { padding: 0; background: none; }
		.editor-resizable-editor.editor-resizable-editor { width: 100% !important; height: 100% !important; max-height: none !important; }
		.editor-resizable-editor > span, .resizable-editor__resize-handle { display: none; }
		/* On small screens, the toolbar is a bar above the content. It must not move the story. */
		.interface-interface-skeleton__content > .components-accessible-toolbar { position: absolute; z-index: 2; inset: 0 0 auto; background: #fff; }
		body:not(.has-selection) .interface-interface-skeleton__content > .components-accessible-toolbar { display: none; }
	</style>
</head>
<body class="wp-core-ui block-editor-page<?php echo is_rtl() ? ' rtl' : ''; ?>">
	<div id="editor"></div>
	<?php
	print_late_styles();
	print_footer_scripts();
	wp_print_inline_script_tag( 'window.story = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';' );
	wp_print_inline_script_tag( file_get_contents( dirname( __DIR__ ) . '/editor.js' ) );
	?>
</body>
</html>
	<?php
}

/** What the project has: the definitions of its blocks, its synced patterns with their options, and the styles of its theme. */
function get_catalog(): array {
	$blocks = array();
	$styles = WP_Block_Styles_Registry::get_instance();
	foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
		if ( str_starts_with( $name, 'core/' ) ) {
			continue;
		}
		$blocks[ $name ] = array(
			'title'         => $type->title,
			'description'   => $type->description,
			'attributes'    => (object) array_diff_key( $type->attributes ?? array(), array_flip( array( 'lock', 'metadata', 'className', 'style' ) ) ),
			'supports'      => (object) $type->supports,
			'styles'        => array_values( array_column( array( ...$type->styles, ...$styles->get_registered_styles_for_block( $name ) ), null, 'name' ) ),
			'allowedBlocks' => $type->allowed_blocks,
			'parent'        => $type->parent ?? $type->ancestor,
			'example'       => $type->example,
			// Since WordPress 6.5, they can also come from PHP.
			'variations'    => method_exists( $type, 'get_variations' ) ? $type->get_variations() : ( $type->variations ?? array() ),
		);
	}

	$styles_of_core = array();
	foreach ( $styles->get_all_registered() as $name => $registered ) {
		foreach ( str_starts_with( $name, 'core/' ) ? $registered : array() as $style ) {
			$styles_of_core[] = array(
				'block' => $name,
				'title'  => WP_Block_Type_Registry::get_instance()->get_registered( $name )->title ?? $name,
				'parent' => WP_Block_Type_Registry::get_instance()->get_registered( $name )->parent[0] ?? null,
				'name'  => $style['name'],
				'label' => $style['label'] ?? $style['name'],
			);
		}
	}

	$patterns = array();
	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
		$pattern   += array( 'synced' => false );
		$data       = array(
			'name'        => $pattern['name'],
			'title'       => $pattern['title'],
			'description' => $pattern['description'] ?? '',
			'width'       => $pattern['viewportWidth'] ?? null,
			'synced'      => (bool) $pattern['synced'],
			'template'    => $pattern['synced'] ? null : get_template_kind( $pattern ),
		);
		$parsed     = $data['synced'] ? parse_blocks( $pattern['content'] ) : array();
		$patterns[] = $data + ( $data['synced'] ? array(
			'options'   => array_map( static fn ( $option ) => array( 'default' => $option['default'] ?? array_key_first( $option['choices'] ) ) + $option, wp_get_pattern_options( $parsed ) ),
			'slots'     => get_slots( $parsed ),
			'overrides' => get_overrides( $parsed ),
		) : array() );
	}

	$images = array();
	foreach ( get_posts( array( 'post_type' => 'attachment', 'numberposts' => 3, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $image ) {
		$size     = wp_get_attachment_metadata( $image->ID );
		$images[] = array(
			'id'     => $image->ID,
			// Without the host, because Storybook can have another one.
			'url'    => wp_make_link_relative( wp_get_attachment_url( $image->ID ) ),
			'alt'    => get_post_meta( $image->ID, '_wp_attachment_image_alt', true ),
			'width'  => $size['width'],
			'height' => $size['height'],
		);
	}
	return array(
		'theme'      => get_stylesheet(),
		'themeTitle' => wp_get_theme()->get( 'Name' ),
		'themeRoot'  => wp_normalize_path( get_stylesheet_directory() ),
		'parts'      => array_map(
			static fn ( $part ) => array(
				'name'  => $part->slug,
				'title' => $part->title,
				'area'  => $part->area,
				'isSingle' => is_single( copy_patterns( $part->content ) ),
			),
			array_values( get_block_templates( array(), 'wp_template_part' ) )
		),
		'templates'  => array_map(
			static fn ( $template ) => array(
				'name'        => $template->slug,
				'title'       => $template->title,
				'description' => $template->description,
				'isSingle'    => is_single( copy_patterns( $template->content ) ),
			),
			array_values( get_block_templates() )
		),
		'styles'     => $styles_of_core,
		'blocks'     => (object) $blocks,
		'patterns'   => $patterns,
		'images'     => $images,
		'icons'      => method_exists( 'WP_Icons_Registry', 'get_registered_icons_by_collection' ) ? array_column( WP_Icons_Registry::get_instance()->get_registered_icons_by_collection( 'core' ), 'name' ) : array(),
		'variations' => array_map( static fn ( $variation ) => $variation['title'], get_variations() ),
		'colors'     => array_merge( ...array_values( array_reverse( (array) wp_get_global_settings( array( 'color', 'palette' ) ) ) ) ),
	);
}

/** Removes the host from addresses, because the browser can have another one. */
function make_relative( string $html ): string {
	return str_replace( content_url(), wp_make_link_relative( content_url() ), $html );
}

/**
 * The style variations of the theme by their slug. Those that only have fonts are not in here.
 *
 * @return array<string, array>
 */
function get_variations(): array {
	$variations = array();
	foreach ( WP_Theme_JSON_Resolver::get_style_variations() as $variation ) {
		$slug = sanitize_title( $variation['title'] ?? '' );
		// Themes can have the same one again, only with its colors.
		if ( isset( $variation['settings']['color'] ) && strlen( serialize( $variation ) ) > strlen( serialize( $variations[ $slug ] ?? array() ) ) ) {
			$variations[ $slug ] = $variation;
		}
	}
	return $variations;
}

function get_slots( array $blocks ): array {
	$slots = array();
	foreach ( $blocks as $block ) {
		$slot = _wp_get_pattern_slot( $block );
		if ( $slot ) {
			$slots[] = $slot + array( 'items' => array_map( static fn ( $item ) => make_relative( serialize_block( $item ) ), $block['innerBlocks'] ) );
		} else {
			array_push( $slots, ...get_slots( $block['innerBlocks'] ) );
		}
	}
	return $slots;
}

/** The texts and images that an instance can change, by the name of their block. */
function get_overrides( array $blocks ): array {
	$overrides = array();
	foreach ( $blocks as $block ) {
		$metadata = $block['attrs']['metadata'] ?? array();
		if ( isset( $metadata['name'], $metadata['bindings']['__default'] ) ) {
			$text                           = trim( wp_strip_all_tags( $block['innerHTML'] ) );
			$overrides[ $metadata['name'] ] = array(
				'block' => $block['blockName'],
				'text'  => html_entity_decode( $text ),
			);
		}
		if ( ! _wp_get_pattern_slot( $block ) ) {
			$overrides += get_overrides( $block['innerBlocks'] );
		}
	}
	return $overrides;
}
