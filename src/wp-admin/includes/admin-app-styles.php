<?php
/**
 * Admin app: the styles of the site.
 *
 * The screen is at `themes.php?page=styles`. PHP renders its frame, the list of sections and the
 * preview, which is the site itself. The controls are those of the block editor, and load after
 * that. A classic theme only has the Style Book. See `gutenberg/routes/admin-screen/styles/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the admin menu.
 */
function wp_admin_app_add_styles_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$is_block_theme = wp_is_block_theme();
	if ( ! $is_block_theme && ! current_theme_supports( 'editor-styles' ) && ! wp_theme_has_theme_json() ) {
		return;
	}
	$hook = wp_register_admin_app_page(
		'styles',
		array(
			'parent'     => 'themes.php',
			'title'      => $is_block_theme ? __( 'Styles' ) : __( 'Style Book' ),
			'capability' => 'edit_theme_options',
			// Below "Themes", "Add Theme" and "Editor", and before "Templates".
			'position'   => 3,
			'data'       => 'wp_admin_app_get_styles_screen',
			'script'     => 'wp-admin-app-styles',
		)
	);
	if ( $hook ) {
		add_action( "load-$hook", 'wp_admin_app_load_styles_screen' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_styles_page', 11 );

/**
 * Returns the theme that the screen shows, when it is not the active one.
 *
 * @return WP_Theme|null The theme.
 */
function wp_admin_app_get_previewed_theme() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	if ( empty( $_GET['wp_theme_preview'] ) || ! current_user_can( 'switch_themes' ) ) {
		return null;
	}
	$theme = wp_get_theme();
	// The option has the active theme, because the preview only changes what `get_stylesheet()` returns.
	return get_option( 'stylesheet' ) === $theme->get_stylesheet() ? null : $theme;
}

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `StylesData` in `gutenberg/routes/admin-screen/styles/types.ts`.
 */
function wp_admin_app_get_styles_screen() {
	$is_block_theme = wp_is_block_theme();
	$theme          = wp_admin_app_get_previewed_theme();
	$post_id        = $is_block_theme ? WP_Theme_JSON_Resolver::get_user_global_styles_post_id() : 0;
	$revisions      = $post_id ? wp_get_latest_revision_id_and_total_count( $post_id ) : null;
	// The browser can only change the styles of a page from the same origin.
	$is_same_origin = wp_parse_url( home_url(), PHP_URL_HOST ) === wp_parse_url( admin_url(), PHP_URL_HOST )
		&& wp_parse_url( home_url(), PHP_URL_PORT ) === wp_parse_url( admin_url(), PHP_URL_PORT )
		&& wp_parse_url( home_url(), PHP_URL_SCHEME ) === wp_parse_url( admin_url(), PHP_URL_SCHEME );

	$data = array(
		'url'          => wp_admin_app_get_styles_url( $theme ? $theme->get_stylesheet() : '' ),
		'isBlockTheme' => $is_block_theme,
		'previewUrl'   => $is_same_origin ? wp_get_styles_preview_url() : null,
		'pages'        => $is_same_origin && $is_block_theme ? wp_get_styles_preview_pages() : array(),
		'sections'     => $is_block_theme ? wp_admin_app_get_styles_sections() : array(),
		'revisions'    => is_array( $revisions ) ? $revisions['count'] : 0,
		'canEditCss'   => current_user_can( 'edit_css' ),
		'theme'        => null,
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
		'section'      => isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? wp_unslash( $_GET['section'] ) : '/',
		'choices'      => $is_block_theme ? wp_admin_app_get_styles_choices( $post_id ) : array(
			'variations' => array(),
			'base'       => array(),
			'user'       => array(),
		),
		'preview'      => in_array( $_GET['preview'] ?? '', array( 'site', 'stylebook' ), true ) ? $_GET['preview'] : null,
		// phpcs:enable
	);
	if ( $theme ) {
		$stylesheet    = $theme->get_stylesheet();
		$data['theme'] = array(
			/* translators: %s: Theme name. */
			'title'       => sprintf( __( 'Previewing %s' ), $theme->display( 'Name', false ) ),
			// Where someone came from, like in the Customizer.
			'closeUrl'    => isset( $_GET['return'] ) && is_string( $_GET['return'] ) ? wp_validate_redirect( wp_unslash( $_GET['return'] ), 'themes.php' ) : 'themes.php', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
			'activateUrl' => html_entity_decode( wp_nonce_url( 'themes.php?action=activate&stylesheet=' . rawurlencode( $stylesheet ), "switch-theme_$stylesheet" ) ),
		);
	}
	return $data;
}

/**
 * Returns what the lists of colors and fonts are made from. See `choices.ts` in the package `editor`.
 *
 * @param int $post_id The ID of the post with the changes of the user.
 * @return array[] {
 *     The styles, as in a `theme.json`.
 *
 *     @type array[] $variations The variations of the theme.
 *     @type array   $base       The colors and fonts of the theme. The rest of its styles is large, and no list needs it.
 *     @type array   $user       The changes of the user.
 * }
 */
function wp_admin_app_get_styles_choices( $post_id ) {
	$post  = get_post( $post_id );
	$user  = $post ? json_decode( $post->post_content, true ) : null;
	$theme = WP_Theme_JSON_Resolver::get_merged_data( 'theme' )->get_raw_data();
	$base  = array();
	foreach (
		array(
			array( 'settings', 'color', 'palette' ),
			array( 'settings', 'typography', 'fontFamilies' ),
			array( 'styles', 'color' ),
			array( 'styles', 'typography', 'fontFamily' ),
			array( 'styles', 'elements', 'heading', 'typography', 'fontFamily' ),
		) as $path
	) {
		$value = _wp_array_get( $theme, $path );
		if ( null !== $value ) {
			_wp_array_set( $base, $path, $value );
		}
	}
	return array(
		'variations' => WP_Theme_JSON_Resolver::get_style_variations(),
		'base'       => $base,
		'user'       => is_array( $user ) ? $user : array(),
	);
}

/**
 * Returns the sections that the theme has settings for, as the paths of their controls.
 *
 * These are the same rules as in the block editor, `root-menu.tsx` in `@wordpress/global-styles-ui`.
 *
 * @return string[] The paths.
 */
function wp_admin_app_get_styles_sections() {
	$settings   = wp_get_global_settings();
	$color      = $settings['color'] ?? array();
	$background = $settings['background'] ?? array();
	$typography = array_diff_key( $settings['typography'] ?? array(), array_flip( array( 'defaultFontSizes', 'defaultTextShadows', 'fluid', 'fontSizes', 'fontFamilies', 'textShadows' ) ) );
	$has_colors = ! empty( $color['custom'] ) || array_filter( $color['palette'] ?? array() );
	$sizes      = array_merge( $settings['layout'] ?? array(), $settings['spacing'] ?? array(), $settings['dimensions'] ?? array() );
	$sizes      = array_diff_key( $sizes, array_flip( array( 'defaultSpacingSizes', 'spacingScale', 'spacingSizes', 'units', 'customSpacingSize', 'defaultAspectRatios', 'aspectRatios', 'dimensionSizes', 'defaultDimensionSizes' ) ) );

	return array_keys(
		array_filter(
			array(
				'/variations' => WP_Theme_JSON_Resolver::get_style_variations(),
				'/typography' => array_filter( $typography ) || array_filter( $settings['typography']['fontSizes'] ?? array() ) || array_filter( $settings['typography']['fontFamilies'] ?? array() ),
				'/colors'     => $has_colors && array_filter( array_intersect_key( $color, array_flip( array( 'link', 'heading', 'button', 'caption' ) ) ) ),
				'/background' => array_filter( $background ) || ( $has_colors && ! empty( $color['background'] ) ),
				'/shadows'    => true,
				'/layout'     => array_filter( $sizes ),
				'/blocks'     => true,
			)
		)
	);
}

/**
 * Prepares the scripts for the controls. They are the ones of the block editor.
 */
function wp_admin_app_load_styles_screen() {
	get_current_screen()->is_block_editor( true );

	// The Site Editor was the screen for the styles, so this runs its hook.
	remove_action( 'load-site-editor.php', 'wp_set_up_cross_origin_isolation' );
	do_action_deprecated( 'load-site-editor.php', array(), '7.3.0', 'load-appearance_page_styles' );

	// Plugins can depend on the script of the Site Editor. `wp-edit-post` has what they use of it.
	wp_deregister_script( 'wp-edit-site' );
	wp_register_script( 'wp-edit-site', false, array( 'wp-edit-post' ), false, array( 'in_footer' => true ) );

	wp_admin_app_enqueue_styles_controls();
}

/**
 * Adds the scripts, the styles and the data of the controls to the page.
 */
function wp_admin_app_enqueue_styles_controls() {
	$context  = new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) );
	$settings = get_block_editor_settings(
		array(
			'styles'         => get_block_editor_theme_styles(),
			'supportsLayout' => wp_theme_has_theme_json(),
		),
		$context
	);

	$stylesheet = get_stylesheet();
	$styles     = '/wp/v2/global-styles/' . WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	block_editor_rest_api_preload(
		array(
			'/wp/v2/themes?context=edit&status=active',
			array( $styles, 'OPTIONS' ),
			"$styles?context=edit",
			"/wp/v2/global-styles/themes/$stylesheet?context=view",
			"/wp/v2/global-styles/themes/$stylesheet/variations?context=view",
			array( rest_get_route_for_post_type_items( 'attachment' ), 'OPTIONS' ),
		),
		$context
	);
	// The page has `wp-api-fetch` already when another screen was open before, but not the editor.
	$inline = wp_scripts()->get_data( 'wp-api-fetch', 'after' );
	wp_add_inline_script( 'wp-editor', array_pop( $inline ), 'before' );
	wp_scripts()->add_data( 'wp-api-fetch', 'after', $inline );

	wp_add_inline_script(
		'wp-blocks',
		'wp.blocks.unstable__bootstrapServerSideBlockDefinitions(' . wp_json_encode( get_block_editor_server_block_settings(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ');'
	);
	wp_add_inline_script(
		'wp-blocks',
		sprintf( 'wp.blocks.setCategories( %s );', wp_json_encode( $settings['blockCategories'] ?? array(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) ),
		'after'
	);

	wp_enqueue_script( 'wp-editor' );
	wp_enqueue_script( 'wp-block-library' );
	wp_enqueue_script( 'wp-format-library' );
	wp_enqueue_style( 'wp-editor' );
	wp_enqueue_style( 'wp-edit-blocks' );
	wp_enqueue_style( 'wp-format-library' );
	wp_enqueue_media();

	/** This action is documented in wp-admin/edit-form-blocks.php */
	do_action( 'enqueue_block_editor_assets' );

	add_action(
		'admin_print_footer_scripts',
		static function () use ( $settings ) {
			wp_print_inline_script_tag(
				sprintf(
					'( () => {
						wp.blockLibrary.registerCoreBlocks();
						wp.data.dispatch( "core/editor" ).updateEditorSettings( %s );
						window.wpStylesControls = wp.editor.privateApis;
						window.dispatchEvent( new Event( "wp-styles-controls" ) );
					} )();',
					wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
				),
				array( 'id' => 'wp-styles-controls-js' )
			);
		},
		// After the scripts of plugins, because the screen reads the blocks once.
		PHP_INT_MAX
	);
}
