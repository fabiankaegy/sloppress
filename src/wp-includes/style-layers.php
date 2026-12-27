<?php
/**
 * Cascade layers for stylesheets.
 *
 * Any stylesheet can say which layer it belongs to. When the theme supports `css-layers`,
 * WordPress puts its own CSS into the layers too.
 *
 * @package WordPress
 * @subpackage Dependencies
 */

/**
 * Checks if WordPress puts its own CSS into layers, because the theme supports it.
 *
 * @return bool Whether the theme supports layers.
 */
function wp_has_style_layers(): bool {
	return current_theme_supports( 'css-layers' );
}

/**
 * Returns the names of the layers, from the weakest to the strongest.
 *
 * @return string[] The names of the layers.
 */
function wp_get_style_layers(): array {
	/**
	 * Filters the names of the layers, from the weakest to the strongest.
	 *
	 * Add a name to get one more place in this order. WordPress needs its own four, in this order.
	 *
	 * @param string[] $layers The names of the layers.
	 */
	$layers = apply_filters( 'style_layers', array( 'base', 'blocks', 'components', 'utilities' ) );

	return array_values( array_filter( (array) $layers, '_wp_is_style_layer_name' ) );
}

/**
 * Returns the CSS that sets the order of the layers.
 *
 * In each of its layers, the CSS of WordPress is in the sublayer `wp`. It is the first one, so it is weaker
 * than all others, and CSS that is directly in the layer is stronger than any sublayer.
 *
 * @return string The CSS.
 */
function wp_get_style_layers_css(): string {
	$names = array_map(
		static fn( $layer ) => in_array( $layer, array( 'base', 'blocks', 'components', 'utilities' ), true ) ? "$layer.wp" : $layer,
		wp_get_style_layers()
	);

	return '@layer ' . implode( ', ', $names ) . ';';
}

/**
 * Prints the order of the layers, once for each page.
 *
 * It has to come before all CSS in a layer, because the browser sorts layers by their first use.
 */
function wp_print_style_layers(): void {
	$styles = wp_styles();
	if ( $styles->did_print_layers ) {
		return;
	}
	$styles->did_print_layers = true;
	printf( "<style id=\"wp-style-layers\">%s</style>\n", wp_get_style_layers_css() );
}

/**
 * Prints the order of the layers as early as possible, when the page can have layers.
 *
 * @access private
 */
function _wp_maybe_print_style_layers(): void {
	$styles = wp_styles();
	if ( $styles->uses_layers || ( ( $styles->is_for_content ?? ! is_admin() ) && wp_has_style_layers() ) ) {
		wp_print_style_layers();
	}
}

/**
 * Checks the name of a layer, such as `base` or `components.card`.
 *
 * @access private
 *
 * @param mixed $layer The name.
 * @return bool Whether a stylesheet can have this layer.
 */
function _wp_is_style_layer_name( $layer ): bool {
	return is_string( $layer ) && preg_match( '/^-?[a-z_][\w-]*(\.-?[a-z_][\w-]*)*$/iD', $layer );
}

/**
 * Splits the last argument of wp_register_style() and wp_enqueue_style().
 *
 * @access private
 *
 * @param string|array $args A media query, or an array with `media` and `layer`.
 * @return array{ 0: string, 1: ?string } The media query, and the name of the layer. It is empty for none, and null
 *                                        when nobody said anything.
 */
function _wp_parse_style_args( $args ): array {
	if ( ! is_array( $args ) ) {
		return array( $args, null );
	}

	return array( $args['media'] ?? 'all', $args['layer'] ?? null );
}

/**
 * Puts CSS into a layer.
 *
 * @access private
 *
 * @param string $css   The CSS.
 * @param string $layer The name of the layer. Without one, the CSS stays as it is.
 * @return string The CSS.
 */
function _wp_wrap_in_style_layer( string $css, string $layer ): string {
	// Only a comment, which something may look for and replace.
	if ( '' === $layer || '' === trim( $css ) || preg_match( '#^\s*/\*[^*]*\*+(?:[^/*][^*]*\*+)*/\s*$#', $css ) ) {
		return $css;
	}
	// It has to be the first thing in a file, so it can not be in a layer. The page has its own.
	$css = preg_replace( '/^(\xEF\xBB\xBF)?\s*@charset\s+["\'][^"\']*["\']\s*;/i', '', $css ) ?? $css;
	if ( 'utilities.wp' === $layer ) {
		// The layer makes the margins of a layout strong enough. In a layer, `!important` would even beat the one of a theme.
		$css = preg_replace( '/(margin-(?:left|right):\s*(?:auto|0))\s*!important/', '$1', $css ) ?? $css;
	}

	return "@layer $layer {\n$css\n}";
}

/**
 * Turns the link to a stylesheet into an import, because only that can have a layer.
 *
 * Browsers find such an import as early as a link, so it does not take longer.
 *
 * @access private
 *
 * @param string $tag   The HTML of the link.
 * @param string $layer The name of the layer.
 * @return string The HTML of a style element, or the link when it has something that an import can not have,
 *                such as `integrity`.
 */
function _wp_add_layer_to_style_link( string $tag, string $layer ): string {
	$link = new WP_HTML_Tag_Processor( $tag );
	if ( ! $link->next_tag( 'LINK' ) || 'stylesheet' !== $link->get_attribute( 'rel' ) ) {
		return $tag;
	}
	$href = $link->get_attribute( 'href' );
	$rest = array_diff( $link->get_attribute_names_with_prefix( '' ), array( 'rel', 'id', 'href', 'media', 'type' ) );
	if ( ! is_string( $href ) || $rest ) {
		return $tag;
	}

	$media = $link->get_attribute( 'media' );
	$media = is_string( $media ) && 'all' !== $media ? ' ' . str_replace( array( ';', '{', '}' ), '', $media ) : '';
	$style = new WP_HTML_Tag_Processor( '<style></style>' );
	$style->next_tag();
	if ( is_string( $link->get_attribute( 'id' ) ) ) {
		$style->set_attribute( 'id', $link->get_attribute( 'id' ) );
	}
	$style->set_modifiable_text(
		sprintf( '@import url("%s") layer(%s)%s;', str_replace( array( '\\', '"', "\n" ), array( '%5C', '%22', '' ), $href ), $layer, $media )
	);

	return $style->get_updated_html() . "\n";
}

/**
 * Returns the layer of a stylesheet that does not name one, for a theme that supports layers.
 *
 * Stylesheets of WordPress and of plugins have a layer. Those of the theme do not, because they can have
 * several layers inside. CSS without a layer is stronger than all layers.
 *
 * @access private
 *
 * @param string $handle The handle of the stylesheet.
 * @param mixed  $src    The address of the stylesheet.
 * @return string The name of the layer, or an empty string.
 */
function _wp_get_default_style_layer( string $handle, $src ): string {
	$layers = array(
		'global-styles-css-custom-properties' => 'base.wp',
		// The editor takes the styles of the admin away with these, and has the controls in blocks.
		'wp-reset-editor-styles'              => 'base.wp',
		'wp-editor-classic-layout-styles'     => 'base.wp',
		'wp-edit-blocks'                      => 'blocks.wp',
		'classic-theme-styles'                => 'blocks.wp',
		'block-style-variation-styles'        => 'components.wp',
		'core-block-supports'                 => 'utilities.wp',
		'core-block-supports-duotone'         => 'utilities.wp',
		'wp-block-custom-css'                 => 'utilities.wp',
	);
	if ( isset( $layers[ $handle ] ) ) {
		return $layers[ $handle ];
	}
	if ( str_starts_with( $handle, 'wp-style-engine-' ) ) {
		return 'utilities.wp';
	}
	if ( ! is_string( $src ) || '' === $src ) {
		// A block can have only inline styles.
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $block_type ) {
			if ( in_array( $handle, $block_type->style_handles, true ) ) {
				return 'blocks.wp';
			}
		}

		return '';
	}

	$path     = (string) wp_parse_url( $src, PHP_URL_PATH );
	$is_below = static fn( $url ) => str_starts_with( $path, trailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	if ( $is_below( plugins_url() ) || $is_below( WPMU_PLUGIN_URL ) ) {
		return 'blocks.wp';
	}

	// The CSS for the controls in the editor has no layer, so that the theme can not change them.
	return str_starts_with( $handle, 'wp-block-' ) && ! str_starts_with( $handle, 'wp-block-editor' ) && $is_below( includes_url() ) ? 'blocks.wp' : '';
}

/**
 * Tells a developer about a stylesheet of the theme that is in no layer, although the theme supports layers.
 *
 * It is stronger than all layers then, also than what someone chooses at a block, and nothing else shows why.
 * It never is about a plugin. With an empty name as its layer, a stylesheet has none on purpose.
 *
 * @access private
 */
function _wp_check_layers_of_theme_styles(): void {
	if ( ! WP_DEBUG || ! wp_has_style_layers() ) {
		return;
	}
	$styles = wp_styles();
	foreach ( $styles->queue as $handle ) {
		$style = $styles->registered[ $handle ] ?? null;
		if ( ! $style || isset( $style->extra['layer'] ) || ! _wp_is_theme_url( $style->src ) ) {
			continue;
		}
		$file = strtok( str_replace( array( get_stylesheet_directory_uri(), get_template_directory_uri() ), array( get_stylesheet_directory(), get_template_directory() ), $style->src ), '?' );
		$css  = is_readable( $file ) ? (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $file ) ) : '';
		if ( '' === trim( $css ) || preg_match( '/@layer\b|\blayer\s*\(/i', $css ) ) {
			continue;
		}
		_doing_it_wrong(
			'add_theme_support',
			sprintf(
				/* translators: 1: The handle of a stylesheet, 2: css-layers, 3: Example code, 4: @layer */
				esc_html__( 'The stylesheet %1$s of the theme is in no cascade layer, although the theme supports %2$s. So it is stronger than everything, also than what someone chooses at a block. Add %3$s when you enqueue it, or use %4$s in the file.' ),
				'<code>' . esc_html( $handle ) . '</code>',
				'<code>css-layers</code>',
				"<code>array( 'layer' => 'blocks.wp' )</code>",
				'<code>@layer</code>'
			),
			'7.3.0'
		);
	}
}

/**
 * Checks if an address belongs to the active theme or its parent.
 *
 * @access private
 *
 * @param mixed $src The address.
 * @return bool Whether it is from the theme.
 */
function _wp_is_theme_url( $src ): bool {
	return is_string( $src ) && (
		str_starts_with( $src, trailingslashit( get_stylesheet_directory_uri() ) ) ||
		str_starts_with( $src, trailingslashit( get_template_directory_uri() ) )
	);
}

/**
 * Removes `!important` from the classes for presets, such as `.has-large-font-size`.
 *
 * Their layer makes them strong enough. In a layer, `!important` would do the opposite.
 *
 * @access private
 *
 * @param string $css The CSS of the classes.
 * @return string The CSS.
 */
function _wp_remove_importance_of_presets( string $css ): string {
	return str_replace( ' !important', '', $css );
}

/**
 * Returns the parts of the global styles, each in its layer.
 *
 * It does not have the styles of blocks. wp_add_global_styles_for_blocks() adds those.
 *
 * @access private
 *
 * @return string The CSS.
 */
function _wp_get_layered_global_stylesheet(): string {
	$css = '';
	foreach ( _wp_get_global_styles_by_layer() as $layer => $part ) {
		$css .= _wp_wrap_in_style_layer( $part, $layer ) . "\n";
	}

	return $css;
}

/**
 * Returns the CSS of the global styles for each layer, without custom CSS.
 *
 * @access private
 *
 * @param bool $with_blocks Optional. Whether to return the styles of all blocks too. Default false.
 * @return array<string, string> The CSS, by the name of its layer.
 */
function _wp_get_global_styles_by_layer( bool $with_blocks = false ): array {
	$can_use_cached = ! wp_is_development_mode( 'theme' );
	$cache_key      = $with_blocks ? 'global_styles_by_layer_with_blocks' : 'global_styles_by_layer';
	$parts          = $can_use_cached ? wp_cache_get( $cache_key, 'theme_json' ) : false;
	if ( is_array( $parts ) ) {
		return $parts;
	}

	$is_filtered = has_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	if ( ! $is_filtered ) {
		add_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	}
	$parts = array(
		'base.wp'      => wp_get_global_stylesheet( array( 'variables' ) ),
		'blocks.wp'    => wp_get_global_stylesheet( array( 'styles' ) ),
		'utilities.wp' => _wp_remove_importance_of_presets( wp_get_global_stylesheet( array( 'presets' ) ) ),
	);
	if ( ! $is_filtered ) {
		remove_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	}
	list( $parts['blocks.wp'], $margins ) = _wp_split_layout_margins( $parts['blocks.wp'] );

	$parts['utilities.wp'] = $margins . $parts['utilities.wp'];
	if ( $with_blocks ) {
		$parts['components.wp'] = _wp_get_styles_of_blocks_css( WP_Theme_JSON_Resolver::resolve_theme_file_uris( WP_Theme_JSON_Resolver::get_merged_data() ) );
	}
	if ( $can_use_cached ) {
		wp_cache_set( $cache_key, $parts, 'theme_json' );
	}

	return $parts;
}

/**
 * Takes the margins that belong to a layout out of the global styles.
 *
 * These center a block, or remove its margin because it is the first or last one, or in a row or grid. A layout
 * does not work without them, so they have to win over the margins that a theme gives to a type of block.
 *
 * @access private
 *
 * @param string $css The CSS, without nested rules for these margins.
 * @return string[] The CSS without these margins, and the CSS for them.
 */
function _wp_split_layout_margins( string $css ): array {
	$margins = '';
	$rest    = preg_replace_callback(
		'/([^{}]+)\{([^{}]*\bmargin[^{}]*)\}/',
		static function ( $rule ) use ( &$margins ) {
			$pattern = preg_match( '/> (?::first-child|:last-child|:is\(\*, div\))\s*$/', $rule[1] )
				? '/margin(?:-block-start|-block-end)?: 0;?/'
				: '/margin-(?:left|right): (?:auto|0) !important;?/';
			if ( ! preg_match_all( $pattern, $rule[2], $found ) ) {
				return $rule[0];
			}
			$margins     .= $rule[1] . '{' . implode( '', $found[0] ) . '}';
			$declarations = preg_replace( $pattern, '', $rule[2] );

			return '' === trim( $declarations ) ? '' : "$rule[1]{{$declarations}}";
		},
		$css
	);

	return array( $rest ?? $css, $margins );
}

/**
 * Returns the CSS of all blocks in global styles.
 *
 * @access private
 *
 * @param WP_Theme_JSON $tree The global styles.
 * @return string The CSS.
 */
function _wp_get_styles_of_blocks_css( WP_Theme_JSON $tree ): string {
	return implode( '', array_map( array( $tree, 'get_styles_for_block' ), $tree->get_styles_block_nodes() ) );
}

/**
 * Adds CSS of WordPress that has to be in another layer than before.
 *
 * The classes for the alignment of text are what someone chose at a block, so a stylesheet for a block must
 * not win over them. It must win over the default styles of blocks, which come from `theme.json`.
 *
 * @access private
 */
function _wp_add_style_layers_to_block_library(): void {
	if ( ! wp_has_style_layers() ) {
		return;
	}
	$styles = array(
		'utilities.wp' => '.has-text-align-left{text-align: left;}.has-text-align-center{text-align: center;}.has-text-align-right{text-align: right;}',
		'blocks.wp'    => _wp_get_default_block_styles_css(),
	);
	foreach ( $styles as $layer => $css ) {
		// It is called for the page and for the canvas of the editor, which share their stylesheets.
		if ( ! in_array( $css, (array) wp_styles()->get_data( 'wp-block-library', 'after' ), true ) ) {
			wp_add_inline_style( 'wp-block-library', $css, $layer );
		}
	}
}

/**
 * Takes the default styles of blocks out of the global styles, such as the outline of a button.
 *
 * What a theme or a person changes about a block is stronger than a stylesheet for the block. These defaults
 * must be weaker, so they are together with the CSS of the blocks.
 *
 * @access private
 *
 * @param WP_Theme_JSON_Data $theme_json The default data.
 * @return WP_Theme_JSON_Data The data.
 */
function _wp_remove_default_block_styles( $theme_json ) {
	if ( ! wp_has_style_layers() || ! $theme_json instanceof WP_Theme_JSON_Data ) {
		return $theme_json;
	}
	$data = $theme_json->get_data();
	unset( $data['styles']['blocks'] );

	return new WP_Theme_JSON_Data( $data, 'default' );
}

/**
 * Returns the CSS for the default styles of blocks.
 *
 * @access private
 *
 * @return string The CSS.
 */
function _wp_get_default_block_styles_css(): string {
	$data = wp_json_file_decode( __DIR__ . '/theme.json', array( 'associative' => true ) );
	$tree = new WP_Theme_JSON(
		array(
			'version' => $data['version'],
			'styles'  => array( 'blocks' => $data['styles']['blocks'] ?? array() ),
		),
		'default'
	);

	$is_filtered = has_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	remove_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	$css = $tree->get_stylesheet(
		array( 'styles' ),
		array( 'default' ),
		array(
			'include_block_style_variations' => true,
			'skip_root_layout_styles'        => true,
		)
	);
	if ( $is_filtered ) {
		add_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	}

	/*
	 * A style of a block, such as the outline of a button, has to win over the styles of all buttons. Those come
	 * later on the page, with the same specificity.
	 */
	return preg_replace( '/:root(?= :where\([^{]*\.is-style-)/', 'html:root', $css ) ?? $css;
}

/**
 * Returns the stylesheets of the theme that have the name of a block, such as `styles/blocks/core/image.css`.
 *
 * A child theme can replace those of its parent. A theme with a build can have them in another folder:
 *
 *     add_theme_support( 'css-layers', array( 'block_styles' => 'dist/css/blocks' ) );
 *
 * @access private
 *
 * @return array<string, array{ handle: string, src: string, path: string }> The stylesheets, by the name of the block.
 */
function _wp_get_theme_block_styles(): array {
	static $cache = array();

	if ( ! wp_has_style_layers() ) {
		return array();
	}
	$support = get_theme_support( 'css-layers' );
	$folder  = trim( $support[0]['block_styles'] ?? 'styles/blocks', '/' );
	$key     = get_stylesheet_directory() . "/$folder";
	if ( isset( $cache[ $key ] ) && ! wp_is_development_mode( 'theme' ) ) {
		return $cache[ $key ];
	}

	$styles = array();
	$themes = array(
		get_template_directory()   => get_template_directory_uri(),
		get_stylesheet_directory() => get_stylesheet_directory_uri(),
	);
	foreach ( $themes as $directory => $uri ) {
		$files = glob( "$directory/$folder/*/*.css" );
		foreach ( $files ? $files : array() as $path ) {
			$file = substr( $path, strlen( $directory ) );
			$name = substr( $file, strlen( "/$folder/" ), -4 );
			if ( ! preg_match( '#^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$#D', $name ) || str_ends_with( $name, '-rtl' ) ) {
				continue;
			}
			$styles[ $name ] = array(
				'handle' => 'theme-block-' . str_replace( '/', '-', $name ),
				'src'    => $uri . $file,
				'path'   => $path,
			);
		}
	}
	$cache[ $key ] = $styles;

	return $styles;
}

/**
 * Enqueues the stylesheet that the theme has for a block, when the block is on the page.
 *
 * @access private
 *
 * @param string $content The HTML of the block.
 * @param array  $block   The parsed block.
 * @return string The HTML of the block.
 */
function _wp_enqueue_theme_block_style( $content, $block ) {
	$name = $block['blockName'] ?? null;
	if ( $name && isset( _wp_get_theme_block_styles()[ $name ] ) && wp_should_load_block_assets_on_demand() ) {
		_wp_enqueue_theme_block_style_file( _wp_get_theme_block_styles()[ $name ] );
	}

	return $content;
}

/**
 * Enqueues the stylesheets that the theme has for blocks, where nobody knows which blocks there will be.
 *
 * @access private
 */
function _wp_enqueue_all_theme_block_styles(): void {
	if ( wp_styles()->is_for_content || ! wp_should_load_block_assets_on_demand() ) {
		array_map( '_wp_enqueue_theme_block_style_file', _wp_get_theme_block_styles() );
	}
}

/**
 * Enqueues one stylesheet that the theme has for a block.
 *
 * @access private
 *
 * @param array{ handle: string, src: string, path: string } $style The stylesheet.
 */
function _wp_enqueue_theme_block_style_file( array $style ): void {
	wp_enqueue_style( $style['handle'], $style['src'], array(), wp_get_theme()->get( 'Version' ), array( 'layer' => 'blocks' ) );

	$rtl_path = substr( $style['path'], 0, -4 ) . '-rtl.css';
	if ( is_rtl() && file_exists( $rtl_path ) ) {
		wp_style_add_data( $style['handle'], 'rtl', 'replace' );
		$style['path'] = $rtl_path;
	}
	wp_style_add_data( $style['handle'], 'path', $style['path'] );
}
