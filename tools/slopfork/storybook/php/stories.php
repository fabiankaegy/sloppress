<?php
/**
 * Shows a story on the site or in the editor, and tells Storybook what there is.
 */

namespace WP_Storybook;

use WP_Block_Editor_Context, WP_Block_Markup, WP_Block_Patterns_Registry, WP_Block_Styles_Registry, WP_Block_Type_Registry, WP_Error, WP_Icons_Registry, WP_Post, WP_Theme_JSON_Resolver;

/** Answers a request with a document, or with JSON for the catalog. */
function respond( string $view, array $story ): void {
	header( 'Cache-Control: no-store' );
	if ( 'markup' === $view ) {
		$markup = create_markup( $story['blocks'] ?? array() );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( is_wp_error( $markup ) ? array( 'error' => implode( "\n", $markup->get_error_messages() ) ) : array( 'markup' => $markup ) );
		return;
	}
	if ( 'catalog' === $view ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( get_catalog(), JSON_UNESCAPED_SLASHES );
		return;
	}
	$markup = isset( $story['markup'] ) ? $story['markup'] : create_markup( $story['blocks'] ?? array() );
	if ( is_wp_error( $markup ) ) {
		http_response_code( 422 );
		show_error( implode( "\n", $markup->get_error_messages() ) );
		return;
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	$post = prepare_page( $markup );
	if ( 'editor' === $view ) {
		show_editor( $post, $story['globals'] ?? array() );
	} else {
		show_site();
	}
}

/**
 * Creates block markup from a list of blocks.
 *
 * Blocks with a component save only their attributes, so they need no HTML around their inner blocks.
 *
 * @param array[] $blocks Each with a `name`, `attributes` and `innerBlocks`, or with `markup`.
 */
function create_markup( array $blocks ): string|WP_Error {
	$parts = array();
	foreach ( $blocks as $block ) {
		if ( isset( $block['markup'] ) ) {
			$parts[] = $block['markup'];
			continue;
		}
		$name = $block['name'];
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			return new WP_Error( 'unknown_block', "There is no block $name. Is it in the build?" );
		}
		if ( ! str_starts_with( $name, 'core/' ) || in_array( $name, array( 'core/block', 'core/slot' ), true ) ) {
			$inner = create_markup( $block['innerBlocks'] ?? array() );
			if ( is_wp_error( $inner ) ) {
				return $inner;
			}
			$parts[] = get_comment_delimited_block_content( $name, $block['attributes'] ?? array(), '' === $inner ? '' : "\n$inner\n" );
			continue;
		}
		// Blocks of others can be inside of those of core, so they are added afterwards.
		$inner = create_markup( $block['innerBlocks'] ?? array() );
		if ( is_wp_error( $inner ) ) {
			return $inner;
		}
		$slot   = empty( $block['innerBlocks'] ) ? array() : array( array( 'name' => 'core/separator' ) );
		$markup = WP_Block_Markup::create( array( array( 'name' => $name, 'attributes' => $block['attributes'] ?? array(), 'innerBlocks' => $slot ) ) );
		if ( is_wp_error( $markup ) ) {
			return $markup;
		}
		$parts[] = $slot ? preg_replace_callback( '#<!-- wp:separator -->.*?<!-- /wp:separator -->#s', static fn () => $inner, $markup, 1 ) : $markup;
	}
	return implode( "\n\n", $parts );
}

/** Puts the story into a page that exists, so that everything that asks for the current post works. */
function prepare_page( string $markup ): WP_Post {
	$page = get_post( (int) get_option( 'storybook_page' ) );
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

/** Some space around the story. It is the same on both sides, so that these can be compared. */
const SPACE = '.wp-block-post-content.wp-block-post-content{padding-block:32px;margin-block:0}';

/** The same document as on the site, with a template that only has the content. */
function show_site(): void {
	$log = tempnam( sys_get_temp_dir(), 'story' );
	ini_set( 'error_log', $log );
	$GLOBALS['_wp_current_template_id']      = get_stylesheet() . '//story';
	$GLOBALS['_wp_current_template_content'] = '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /-->';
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

/** The block editor with the story, without the rest of the screen. */
function show_editor( WP_Post $post, array $globals ): void {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	set_current_screen( 'post' );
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
			'fields'      => $source->get_fields(),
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
	$data = array(
		'settings' => $settings + array( 'postLock' => array( 'isLocked' => false ) ),
		'globals'  => (object) $globals,
		// With the content of the story, which is not in the database.
		'post'     => rest_preload_api_request( array(), rest_get_route_for_post( $post ) . '?context=edit' )[ rest_get_route_for_post( $post ) . '?context=edit' ]['body'],
	);
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<?php
	wp_print_styles();
	wp_print_head_scripts();
	?>
	<style>
		body { margin: 0; }
		#editor { height: 100vh; }
		.interface-interface-skeleton { position: absolute; inset: 0; }
		.interface-interface-skeleton :is(.interface-interface-skeleton__header, .interface-interface-skeleton__sidebar, .interface-interface-skeleton__secondary-sidebar, .interface-interface-skeleton__footer, .components-notice-list, .components-editor-notices__snackbar) { display: none; }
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

function show_error( string $message ): void {
	echo '<!DOCTYPE html><meta charset="utf-8"><pre id="story-error" style="margin:0;padding:24px;white-space:pre-wrap;font:14px/1.6 ui-monospace,monospace;color:#8a2424">' . esc_html( $message ) . '</pre>';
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
			'parent'        => $type->parent,
			'example'       => $type->example,
		);
	}

	$patterns = array();
	foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
		if ( empty( $pattern['synced'] ) ) {
			continue;
		}
		$parsed     = parse_blocks( $pattern['content'] );
		$patterns[] = array(
			'name'        => $pattern['name'],
			'title'       => $pattern['title'],
			'description' => $pattern['description'] ?? '',
			'width'       => $pattern['viewportWidth'] ?? null,
			'options'     => array_map( static fn ( $option ) => array( 'default' => $option['default'] ?? array_key_first( $option['choices'] ) ) + $option, wp_get_pattern_options( $parsed ) ),
			'slots'       => get_slots( $parsed ),
			'overrides'   => get_overrides( $parsed ),
		);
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
		'theme'      => wp_get_theme()->get( 'Name' ),
		'blocks'     => (object) $blocks,
		'patterns'   => $patterns,
		'images'     => $images,
		'icons'      => array_column( WP_Icons_Registry::get_instance()->get_registered_icons_by_collection( 'core' ), 'name' ),
		'variations' => array_map( static fn ( $variation ) => $variation['title'], get_variations() ),
		'colors'     => array_merge( ...array_values( array_reverse( wp_get_global_settings( array( 'color', 'palette' ) ) ) ) ),
	);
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
			$slots[] = $slot + array( 'items' => array_map( static fn ( $item ) => str_replace( content_url(), wp_make_link_relative( content_url() ), serialize_block( $item ) ), $block['innerBlocks'] ) );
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
